<?php

declare(strict_types=1);

namespace Aprs\Encoder;

use Aprs\Exception\EncodeException;
use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;

/**
 * Builds uncompressed position report payloads.
 *
 * ```php
 * $packet = PositionEncoder::at(new Coordinate(-7.8, 110.366667))
 *     ->symbol('/', '>')
 *     ->courseSpeed(88, 36)
 *     ->altitude(123)
 *     ->comment('Driving home')
 *     ->messagingCapable()
 *     ->toTnc2('YC2UTC-9');
 * // YC2UTC-9>APZPHP,WIDE1-1,WIDE2-1:=0748.00S/11022.00E>088/036/A=000123Driving home
 * ```
 *
 * Every method returns a new instance, so a configured encoder can be reused
 * as a template for repeated beacons.
 *
 * The Data Type Identifier is chosen for you from two flags: whether a
 * timestamp is set, and whether the station is messaging-capable.
 *
 * |                     | no timestamp | timestamp |
 * |---------------------|--------------|-----------|
 * | not messaging       | `!`          | `/`       |
 * | messaging capable   | `=`          | `@`       |
 */
final class PositionEncoder
{
    private const MAX_COMMENT_LENGTH = 200;

    private function __construct(
        private readonly Coordinate $coordinate,
        private readonly string $symbolTable = '/',
        private readonly string $symbolCode = '>',
        private readonly ?\DateTimeImmutable $timestamp = null,
        private readonly TimestampFormat $timestampFormat = TimestampFormat::DayHourMinuteZulu,
        private readonly bool $messagingCapable = false,
        private readonly ?string $extension = null,
        private readonly ?int $altitudeFeet = null,
        private readonly string $comment = '',
    ) {
    }

    public static function at(Coordinate $coordinate): self
    {
        return new self($coordinate);
    }

    /**
     * Convenience factory taking decimal degrees.
     */
    public static function atDegrees(float $latitude, float $longitude, int $ambiguity = 0): self
    {
        return new self(new Coordinate($latitude, $longitude, $ambiguity));
    }

    /**
     * @param string $table `/` primary, `\` alternate, or an overlay character 0-9 A-Z
     * @param string $code  the symbol within that table, a printable ASCII character
     */
    public function symbol(string $table, string $code): self
    {
        if (strlen($table) !== 1 || strlen($code) !== 1) {
            throw EncodeException::invalidSymbol($table, $code);
        }

        $isTable = $table === '/' || $table === '\\' || preg_match('/^[0-9A-Z]$/', $table) === 1;
        $isCode = preg_match('/^[\x21-\x7E]$/', $code) === 1;

        if (!$isTable || !$isCode) {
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

    /**
     * Flag the station as able to receive APRS messages.
     */
    public function messagingCapable(bool $capable = true): self
    {
        return $this->with(messagingCapable: $capable);
    }

    /**
     * Course over ground and speed. Replaces any PHG or range extension —
     * a position report carries at most one data extension.
     *
     * @param int|null   $courseDegrees 1-360 true, or null/0 for unknown
     * @param float|null $speedKnots    0-999 knots
     */
    public function courseSpeed(?int $courseDegrees, ?float $speedKnots): self
    {
        if ($courseDegrees === null && $speedKnots === null) {
            return $this->with(extension: null, clearExtension: true);
        }

        $course = $courseDegrees ?? 0;
        $speed = $speedKnots ?? 0.0;

        if ($course < 0 || $course > 360) {
            throw EncodeException::outOfRange('Course', sprintf('%d is not within 0-360 degrees', $course));
        }

        if ($speed < 0.0 || $speed > 999.0) {
            throw EncodeException::outOfRange('Speed', sprintf('%.1f is not within 0-999 knots', $speed));
        }

        // Course 000 is the wire encoding for "unknown"; 360 means due north.
        return $this->with(extension: sprintf('%03d/%03d', $course % 1000, (int) round($speed)));
    }

    /**
     * Transmitter power, antenna height, gain and directivity, as the four
     * encoded PHG digits. Replaces any course/speed or range extension.
     */
    public function phg(string $phg): self
    {
        if (preg_match('/^\d{4}$/', $phg) !== 1) {
            throw EncodeException::outOfRange('PHG', sprintf('"%s" must be exactly four digits', $phg));
        }

        return $this->with(extension: 'PHG' . $phg);
    }

    /**
     * Omnidirectional radio range in statute miles. Replaces any course/speed
     * or PHG extension.
     */
    public function range(int $miles): self
    {
        if ($miles < 0 || $miles > 9999) {
            throw EncodeException::outOfRange('Range', sprintf('%d is not within 0-9999 miles', $miles));
        }

        return $this->with(extension: sprintf('RNG%04d', $miles));
    }

    /**
     * Altitude above mean sea level, in feet.
     */
    public function altitude(?int $feet): self
    {
        if ($feet !== null && ($feet < -99999 || $feet > 999999)) {
            throw EncodeException::outOfRange('Altitude', sprintf('%d feet cannot be encoded in six characters', $feet));
        }

        return $this->with(altitudeFeet: $feet, clearAltitude: $feet === null);
    }

    /**
     * Free-text comment appended after the position and any extensions.
     */
    public function comment(string $comment): self
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $comment) === 1) {
            throw EncodeException::controlCharacters('Comment');
        }

        if (strlen($comment) > self::MAX_COMMENT_LENGTH) {
            throw EncodeException::tooLong('Comment', strlen($comment), self::MAX_COMMENT_LENGTH);
        }

        return $this->with(comment: $comment);
    }

    /**
     * The Data Type Identifier this configuration will produce.
     */
    public function dataTypeIdentifier(): string
    {
        if ($this->timestamp !== null) {
            return $this->messagingCapable ? '@' : '/';
        }

        return $this->messagingCapable ? '=' : '!';
    }

    /**
     * Build the information field, without the TNC2 envelope.
     */
    public function encode(): string
    {
        $payload = $this->dataTypeIdentifier();

        if ($this->timestamp !== null) {
            $payload .= $this->timestampFormat->format($this->timestamp);
        }

        $payload .= $this->coordinate->toAprsLatitude()
            . $this->symbolTable
            . $this->coordinate->toAprsLongitude()
            . $this->symbolCode;

        if ($this->extension !== null) {
            $payload .= $this->extension;
        }

        if ($this->altitudeFeet !== null) {
            $payload .= $this->formatAltitude($this->altitudeFeet);
        }

        return $payload . $this->comment;
    }

    /**
     * Build a complete TNC2 packet.
     */
    public function toTnc2(
        Callsign|string $source,
        Callsign|string $destination = PacketEncoder::DEFAULT_DESTINATION,
        Path|string|null $path = PacketEncoder::DEFAULT_PATH,
    ): string {
        return PacketEncoder::encode($source, $this->encode(), $destination, $path);
    }

    /**
     * `/A=` takes six characters: six digits, or a minus and five digits.
     */
    private function formatAltitude(int $feet): string
    {
        return $feet < 0
            ? sprintf('/A=-%05d', -$feet)
            : sprintf('/A=%06d', $feet);
    }

    /**
     * Copy-with-changes helper. The explicit `clear*` flags exist because null
     * is a meaningful value here and cannot double as "leave unchanged".
     */
    private function with(
        ?string $symbolTable = null,
        ?string $symbolCode = null,
        ?\DateTimeImmutable $timestamp = null,
        ?TimestampFormat $timestampFormat = null,
        ?bool $messagingCapable = null,
        ?string $extension = null,
        ?int $altitudeFeet = null,
        ?string $comment = null,
        bool $clearTimestamp = false,
        bool $clearExtension = false,
        bool $clearAltitude = false,
    ): self {
        return new self(
            coordinate: $this->coordinate,
            symbolTable: $symbolTable ?? $this->symbolTable,
            symbolCode: $symbolCode ?? $this->symbolCode,
            timestamp: $clearTimestamp ? null : ($timestamp ?? $this->timestamp),
            timestampFormat: $timestampFormat ?? $this->timestampFormat,
            messagingCapable: $messagingCapable ?? $this->messagingCapable,
            extension: $clearExtension ? null : ($extension ?? $this->extension),
            altitudeFeet: $clearAltitude ? null : ($altitudeFeet ?? $this->altitudeFeet),
            comment: $comment ?? $this->comment,
        );
    }
}
