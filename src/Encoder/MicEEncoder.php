<?php

declare(strict_types=1);

namespace Aprs\Encoder;

use Aprs\Codec\Base91;
use Aprs\Exception\EncodeException;
use Aprs\Packet\MicEMessageType;
use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;

/**
 * Builds Mic-E position reports.
 *
 * ```php
 * $raw = MicEEncoder::at(new Coordinate(35.586833, 139.701))
 *     ->symbol('/', '[')
 *     ->courseSpeed(305, 0)
 *     ->messageType(MicEMessageType::OffDuty)
 *     ->toTnc2('YC2UTC-9');
 * // YC2UTC-9>SUSUR1,WIDE1-1,WIDE2-1:`CF"l#![/
 * ```
 *
 * Mic-E is unusual in that the encoder produces *both* halves of the packet:
 * the destination callsign carries the latitude and flags, and the information
 * field carries everything else. {@see destination()} exposes the generated
 * callsign if you need to build the frame yourself.
 *
 * Two caveats inherent to the format, not to this implementation:
 *
 * - Longitude hundredths of 0-3 and course values whose last two digits are
 *   0-4 encode to non-printable bytes. They are still valid on air, and this
 *   encoder emits them, but they will look like control characters in a TNC
 *   monitor.
 * - The format has no timestamp field at all.
 */
final class MicEEncoder
{
    private function __construct(
        private readonly Coordinate $coordinate,
        private readonly string $symbolTable = '/',
        private readonly string $symbolCode = '>',
        private readonly MicEMessageType $messageType = MicEMessageType::OffDuty,
        private readonly ?int $course = null,
        private readonly ?float $speed = null,
        private readonly ?int $altitudeFeet = null,
        private readonly bool $gpsDataValid = true,
        private readonly string $comment = '',
    ) {
    }

    public static function at(Coordinate $coordinate): self
    {
        return new self($coordinate);
    }

    public static function atDegrees(float $latitude, float $longitude, int $ambiguity = 0): self
    {
        return new self(new Coordinate($latitude, $longitude, $ambiguity));
    }

    /**
     * Note the argument order: this takes the usual table-then-code order, and
     * handles the fact that Mic-E puts them on the wire the other way round.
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

    public function messageType(MicEMessageType $type): self
    {
        return $this->with(messageType: $type);
    }

    /**
     * @param int|null   $courseDegrees 0-360, where 0 means unknown
     * @param float|null $speedKnots    0-799 knots
     */
    public function courseSpeed(?int $courseDegrees, ?float $speedKnots): self
    {
        $course = $courseDegrees ?? 0;
        $speed = $speedKnots ?? 0.0;

        if ($course < 0 || $course > 360) {
            throw EncodeException::outOfRange('Course', sprintf('%d is not within 0-360 degrees', $course));
        }

        if ($speed < 0.0 || $speed > 799.0) {
            throw EncodeException::outOfRange('Speed', sprintf('%.1f is not within 0-799 knots', $speed));
        }

        return $this->with(course: $course, speed: $speed);
    }

    /**
     * Altitude in feet. Mic-E stores it in metres relative to 10000 m below
     * sea level, so the usable range is about -32808 to +265748 feet.
     */
    public function altitude(?int $feet): self
    {
        if ($feet !== null) {
            $metres = (int) round($feet * 0.3048);

            if ($metres < -10000 || $metres + 10000 >= Base91::RADIX ** 3) {
                throw EncodeException::outOfRange('Altitude', sprintf('%d feet cannot be encoded by Mic-E', $feet));
            }
        }

        return $this->with(altitudeFeet: $feet, clearAltitude: $feet === null);
    }

    /**
     * Whether the GPS fix is valid. This selects the `` ` `` type byte rather
     * than `'`, which modern receivers also read as "message capable".
     */
    public function gpsDataValid(bool $valid = true): self
    {
        return $this->with(gpsDataValid: $valid);
    }

    public function comment(string $comment): self
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $comment) === 1) {
            throw EncodeException::controlCharacters('Comment');
        }

        return $this->with(comment: $comment);
    }

    /**
     * The synthetic destination callsign carrying latitude and the flag bits.
     */
    public function destination(): Callsign
    {
        $latitude = abs($this->coordinate->latitude);
        $degrees = (int) floor($latitude);
        $minutesTotal = ($latitude - $degrees) * 60.0;
        $minutes = (int) floor($minutesTotal);
        $hundredths = (int) round(($minutesTotal - $minutes) * 100.0);

        if ($hundredths === 100) {
            $hundredths = 0;
            ++$minutes;
        }

        if ($minutes === 60) {
            $minutes = 0;
            ++$degrees;
        }

        $digits = [
            intdiv($degrees, 10), $degrees % 10,
            intdiv($minutes, 10), $minutes % 10,
            intdiv($hundredths, 10), $hundredths % 10,
        ];

        [$offsetBit] = $this->longitudeEncoding();

        $bits = array_map('intval', str_split($this->messageType->bits()));
        $bits[] = $this->coordinate->latitude < 0 ? 0 : 1;   // north/south
        $bits[] = $offsetBit;                                 // +100 degrees
        $bits[] = $this->coordinate->longitude < 0 ? 1 : 0;   // west/east

        $custom = $this->messageType->isCustom();
        $ambiguity = $this->coordinate->ambiguity;
        $callsign = '';

        for ($i = 0; $i < 6; ++$i) {
            $bit = $bits[$i];
            // Ambiguity blanks the low-order digits, exactly as in the
            // uncompressed format.
            $isAmbiguous = $i >= 6 - $ambiguity;

            if ($isAmbiguous) {
                // The blanking characters each carry a fixed bit value, so the
                // right one has to be chosen to preserve this position's flag.
                $callsign .= $bit === 0 ? 'L' : ($custom && $i < 3 ? 'K' : 'Z');
            } elseif ($bit === 0) {
                $callsign .= chr(ord('0') + $digits[$i]);
            } elseif ($custom && $i < 3) {
                $callsign .= chr(ord('A') + $digits[$i]);
            } else {
                $callsign .= chr(ord('P') + $digits[$i]);
            }
        }

        return new Callsign($callsign);
    }

    /**
     * Build the information field.
     */
    public function encode(): string
    {
        [, $degreeByte] = $this->longitudeEncoding();

        $longitude = abs($this->coordinate->longitude);
        $degrees = (int) floor($longitude);
        $minutesTotal = ($longitude - $degrees) * 60.0;
        $minutes = (int) floor($minutesTotal);
        $hundredths = (int) round(($minutesTotal - $minutes) * 100.0);

        if ($hundredths === 100) {
            $hundredths = 0;
            ++$minutes;
        }

        if ($minutes === 60) {
            $minutes = 0;
        }

        $minuteByte = $minutes + 28;

        // Minutes below 10 would land on unprintable bytes; the decoder's
        // "subtract 60 if 60 or more" rule gives a printable alternative.
        if ($minuteByte < 33) {
            $minuteByte = $minutes + 88;
        }

        $payload = ($this->gpsDataValid ? '`' : "'")
            . chr($degreeByte)
            . chr($minuteByte)
            . chr($hundredths + 28)
            . $this->encodeSpeedCourse()
            . $this->symbolCode
            . $this->symbolTable;

        if ($this->altitudeFeet !== null) {
            $metres = (int) round($this->altitudeFeet * 0.3048);
            $payload .= Base91::encode($metres + 10000, 3) . '}';
        }

        return $payload . $this->comment;
    }

    /**
     * Build the complete packet, using the generated destination callsign.
     */
    public function toTnc2(
        Callsign|string $source,
        Path|string|null $path = PacketEncoder::DEFAULT_PATH,
    ): string {
        // Mic-E position bytes can legitimately land below 0x20, so the usual
        // control-character rejection is relaxed here.
        return PacketEncoder::encode($source, $this->encode(), $this->destination(), $path, true);
    }

    /**
     * Work out the longitude degree byte together with the offset bit.
     *
     * These cannot be decided independently: the decoder's 180-189 and 190-199
     * remapping rules only apply when the offset bit is set, so the bit is part
     * of the longitude encoding rather than a plain "degrees >= 100" flag.
     *
     * @return array{0: int, 1: int} the offset bit and the degree byte
     */
    private function longitudeEncoding(): array
    {
        $degrees = (int) floor(abs($this->coordinate->longitude));

        if ($degrees < 10) {
            // Reached through the 190-199 rule, keeping the byte printable.
            return [1, $degrees + 118];
        }

        if ($degrees < 100) {
            return [0, $degrees + 28];
        }

        if ($degrees <= 109) {
            // Reached through the 180-189 rule.
            return [1, $degrees + 8];
        }

        return [1, $degrees - 72];
    }

    /**
     * Pack speed and course into three bytes, using the 800 knot and 400
     * degree offsets where they keep the result printable.
     */
    private function encodeSpeedCourse(): string
    {
        $speed = (int) round($this->speed ?? 0.0);
        $course = $this->course ?? 0;

        $speedValue = $speed;

        if (intdiv($speedValue, 10) + 28 < 33) {
            $speedValue = $speed + 800;
        }

        $courseValue = $course;
        $dc = ($speedValue % 10) * 10 + intdiv($courseValue, 100);

        if ($dc + 28 < 33) {
            $courseValue = $course + 400;
            $dc = ($speedValue % 10) * 10 + intdiv($courseValue, 100);
        }

        return chr(intdiv($speedValue, 10) + 28)
            . chr($dc + 28)
            . chr($courseValue % 100 + 28);
    }

    private function with(
        ?string $symbolTable = null,
        ?string $symbolCode = null,
        ?MicEMessageType $messageType = null,
        ?int $course = null,
        ?float $speed = null,
        ?int $altitudeFeet = null,
        ?bool $gpsDataValid = null,
        ?string $comment = null,
        bool $clearAltitude = false,
    ): self {
        return new self(
            coordinate: $this->coordinate,
            symbolTable: $symbolTable ?? $this->symbolTable,
            symbolCode: $symbolCode ?? $this->symbolCode,
            messageType: $messageType ?? $this->messageType,
            course: $course ?? $this->course,
            speed: $speed ?? $this->speed,
            altitudeFeet: $clearAltitude ? null : ($altitudeFeet ?? $this->altitudeFeet),
            gpsDataValid: $gpsDataValid ?? $this->gpsDataValid,
            comment: $comment ?? $this->comment,
        );
    }
}
