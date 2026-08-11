<?php

declare(strict_types=1);

namespace Aprs\Encoder;

use Aprs\Codec\Base91;
use Aprs\Exception\EncodeException;
use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;

/**
 * Builds compressed (base91) position report payloads.
 *
 * ```php
 * $raw = CompressedPositionEncoder::at(new Coordinate(64.11987, -19.07065))
 *     ->symbol('/', 'O')
 *     ->courseSpeed(88, 36)
 *     ->toTnc2('YC2UTC-9');
 * ```
 *
 * Compressed reports are 13 bytes against the uncompressed format's 19, and
 * carry far more positional precision (about 0.3 m rather than 18 m), so they
 * are the better choice whenever the receiving software understands them.
 *
 * They cannot express position ambiguity, and course/speed and range share the
 * same two bytes, so only one of them can be sent.
 */
final class CompressedPositionEncoder
{
    private const LATITUDE_SCALE = 380926;
    private const LONGITUDE_SCALE = 190463;

    /** Compression origin: "software", the honest answer for this library. */
    private const ORIGIN_SOFTWARE = 2;

    private function __construct(
        private readonly Coordinate $coordinate,
        private readonly string $symbolTable = '/',
        private readonly string $symbolCode = '>',
        private readonly ?\DateTimeImmutable $timestamp = null,
        private readonly TimestampFormat $timestampFormat = TimestampFormat::DayHourMinuteZulu,
        private readonly bool $messagingCapable = false,
        private readonly ?int $course = null,
        private readonly ?float $speed = null,
        private readonly ?float $rangeMiles = null,
        private readonly bool $gpsFixCurrent = true,
        private readonly string $comment = '',
    ) {
    }

    public static function at(Coordinate $coordinate): self
    {
        return new self($coordinate);
    }

    public static function atDegrees(float $latitude, float $longitude): self
    {
        return new self(new Coordinate($latitude, $longitude));
    }

    /**
     * @param string $table `/` primary, `\` alternate, or an overlay character
     *                      0-9 A-Z, which is encoded as `a`-`j` for digits
     */
    public function symbol(string $table, string $code): self
    {
        if (strlen($table) !== 1 || strlen($code) !== 1) {
            throw EncodeException::invalidSymbol($table, $code);
        }

        $isTable = $table === '/' || $table === '\\' || preg_match('/^[0-9A-Z]$/', $table) === 1;

        if (!$isTable || preg_match('/^[\x21-\x7E]$/', $code) !== 1) {
            throw EncodeException::invalidSymbol($table, $code);
        }

        return $this->with(symbolTable: $table, symbolCode: $code);
    }

    public function withTimestamp(
        ?\DateTimeImmutable $moment,
        TimestampFormat $format = TimestampFormat::DayHourMinuteZulu,
    ): self {
        return $this->with(timestamp: $moment, timestampFormat: $format, clearTimestamp: $moment === null);
    }

    public function messagingCapable(bool $capable = true): self
    {
        return $this->with(messagingCapable: $capable);
    }

    /**
     * Course in degrees true and speed in knots. Replaces any range.
     *
     * Both are stored logarithmically in one byte each, so they come back
     * quantised: course to the nearest 4 degrees, speed to roughly 8%.
     */
    public function courseSpeed(?int $courseDegrees, ?float $speedKnots): self
    {
        if ($courseDegrees === null && $speedKnots === null) {
            return $this->with(clearCourseSpeed: true);
        }

        $course = $courseDegrees ?? 0;
        $speed = $speedKnots ?? 0.0;

        if ($course < 0 || $course > 360) {
            throw EncodeException::outOfRange('Course', sprintf('%d is not within 0-360 degrees', $course));
        }

        if ($speed < 0.0) {
            throw EncodeException::outOfRange('Speed', sprintf('%.1f cannot be negative', $speed));
        }

        return $this->with(course: $course, speed: $speed, clearRange: true);
    }

    /**
     * Omnidirectional radio range in statute miles. Replaces any course/speed.
     */
    public function range(float $miles): self
    {
        if ($miles <= 0.0) {
            throw EncodeException::outOfRange('Range', sprintf('%.1f must be greater than zero', $miles));
        }

        return $this->with(rangeMiles: $miles, clearCourseSpeed: true);
    }

    /**
     * Whether the GPS fix is current rather than stale.
     */
    public function gpsFixCurrent(bool $current = true): self
    {
        return $this->with(gpsFixCurrent: $current);
    }

    public function comment(string $comment): self
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $comment) === 1) {
            throw EncodeException::controlCharacters('Comment');
        }

        return $this->with(comment: $comment);
    }

    public function dataTypeIdentifier(): string
    {
        if ($this->timestamp !== null) {
            return $this->messagingCapable ? '@' : '/';
        }

        return $this->messagingCapable ? '=' : '!';
    }

    public function encode(): string
    {
        $payload = $this->dataTypeIdentifier();

        if ($this->timestamp !== null) {
            $payload .= $this->timestampFormat->format($this->timestamp);
        }

        $y = (int) round(self::LATITUDE_SCALE * (90.0 - $this->coordinate->latitude));
        $x = (int) round(self::LONGITUDE_SCALE * (180.0 + $this->coordinate->longitude));

        // Guard the extremes, where rounding can push the value one past the
        // largest 4-digit base91 number.
        $y = max(0, min(Base91::RADIX ** 4 - 1, $y));
        $x = max(0, min(Base91::RADIX ** 4 - 1, $x));

        return $payload
            . $this->encodeTable()
            . Base91::encode($y, 4)
            . Base91::encode($x, 4)
            . $this->symbolCode
            . $this->encodeCourseSpeed()
            . $this->encodeType()
            . $this->comment;
    }

    public function toTnc2(
        Callsign|string $source,
        Callsign|string $destination = PacketEncoder::DEFAULT_DESTINATION,
        Path|string|null $path = PacketEncoder::DEFAULT_PATH,
    ): string {
        return PacketEncoder::encode($source, $this->encode(), $destination, $path);
    }

    /**
     * Digit overlays travel as `a`-`j`, because the table byte must not look
     * like the leading digit of an uncompressed latitude.
     */
    private function encodeTable(): string
    {
        if ($this->symbolTable >= '0' && $this->symbolTable <= '9') {
            return chr(ord($this->symbolTable) - ord('0') + ord('a'));
        }

        return $this->symbolTable;
    }

    private function encodeCourseSpeed(): string
    {
        if ($this->rangeMiles !== null) {
            $s = (int) round(log($this->rangeMiles / 2, 1.08));
            $s = max(0, min(90, $s));

            return '{' . chr(Base91::FIRST + $s);
        }

        if ($this->course === null && $this->speed === null) {
            // A space in the first byte tells the receiver to ignore both.
            return ' s';
        }

        $course = $this->course ?? 0;
        $speed = $this->speed ?? 0.0;

        // 360 degrees and 0 degrees both land on byte value 0; the parser
        // reports that as "unknown", matching the uncompressed convention.
        $c = (int) round($course / 4) % 90;
        $s = $speed <= 0.0 ? 0 : (int) round(log($speed + 1, 1.08));
        $s = max(0, min(90, $s));

        return chr(Base91::FIRST + $c) . chr(Base91::FIRST + $s);
    }

    private function encodeType(): string
    {
        $type = ($this->gpsFixCurrent ? 1 : 0) << 5;
        $type |= 0 << 3;              // NMEA source: other
        $type |= self::ORIGIN_SOFTWARE;

        return chr(Base91::FIRST + $type);
    }

    private function with(
        ?string $symbolTable = null,
        ?string $symbolCode = null,
        ?\DateTimeImmutable $timestamp = null,
        ?TimestampFormat $timestampFormat = null,
        ?bool $messagingCapable = null,
        ?int $course = null,
        ?float $speed = null,
        ?float $rangeMiles = null,
        ?bool $gpsFixCurrent = null,
        ?string $comment = null,
        bool $clearTimestamp = false,
        bool $clearCourseSpeed = false,
        bool $clearRange = false,
    ): self {
        return new self(
            coordinate: $this->coordinate,
            symbolTable: $symbolTable ?? $this->symbolTable,
            symbolCode: $symbolCode ?? $this->symbolCode,
            timestamp: $clearTimestamp ? null : ($timestamp ?? $this->timestamp),
            timestampFormat: $timestampFormat ?? $this->timestampFormat,
            messagingCapable: $messagingCapable ?? $this->messagingCapable,
            course: $clearCourseSpeed ? null : ($course ?? $this->course),
            speed: $clearCourseSpeed ? null : ($speed ?? $this->speed),
            rangeMiles: $clearRange ? null : ($rangeMiles ?? $this->rangeMiles),
            gpsFixCurrent: $gpsFixCurrent ?? $this->gpsFixCurrent,
            comment: $comment ?? $this->comment,
        );
    }
}
