<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Codec\Base91;
use Aprs\Exception\ParseException;
use Aprs\Value\Coordinate;

/**
 * Decodes the 13-byte compressed position format (APRS 101, chapter 9).
 *
 * Layout:
 *
 *     / YYYY XXXX $ cs T
 *     ^table      ^code ^compression type
 *
 * `YYYY` and `XXXX` are base91, with `YYYY = 380926 * (90 - latitude)` and
 * `XXXX = 190463 * (180 + longitude)`. That gives roughly 0.3 m resolution —
 * far finer than the uncompressed format — in fewer bytes.
 *
 * The two `cs` bytes are overloaded: they carry course/speed, a radio range,
 * or a GPS altitude, and which one is decided by the `c` byte together with
 * the NMEA source bits of the compression type byte.
 */
final class CompressedPosition
{
    public const LENGTH = 13;

    private const LATITUDE_SCALE = 380926;
    private const LONGITUDE_SCALE = 190463;

    /** Sentinel in the `c` byte meaning "no course, speed or range follows". */
    private const NO_CS = ' ';

    /** Value of the `c` byte that marks the `s` byte as a radio range. */
    private const RANGE_MARKER = '{';

    /** NMEA source value in the compression type byte meaning a GGA sentence. */
    private const NMEA_GGA = 2;

    public function __construct(
        public readonly Coordinate $coordinate,
        public readonly string $symbolTable,
        public readonly string $symbolCode,
        public readonly ?string $overlay,
        public readonly ?int $course,
        public readonly ?float $speed,
        public readonly ?float $rangeMiles,
        public readonly ?int $altitudeFeet,
        public readonly bool $gpsFixCurrent,
        public readonly int $nmeaSource,
        public readonly string $remainder,
    ) {
    }

    /**
     * Whether a position body looks compressed rather than uncompressed.
     *
     * An uncompressed report always starts with a latitude digit, so anything
     * else at that position means the byte is a symbol table identifier and
     * the report is compressed.
     */
    public static function looksCompressed(string $body): bool
    {
        return $body !== '' && !ctype_digit($body[0]);
    }

    /**
     * @param string $body position data starting at the symbol table byte
     * @param string $raw  the full packet, for error reporting
     *
     * @throws ParseException on malformed input
     */
    public static function parse(string $body, string $raw): self
    {
        if (strlen($body) < self::LENGTH) {
            throw ParseException::malformed($raw, sprintf(
                'Compressed position needs %d characters, got %d',
                self::LENGTH,
                strlen($body),
            ));
        }

        $tableByte = $body[0];
        $symbolCode = $body[9];
        $c = $body[10];
        $s = $body[11];
        $typeByte = $body[12];

        $latitudeDigits = substr($body, 1, 4);
        $longitudeDigits = substr($body, 5, 4);

        if (!Base91::isValid($latitudeDigits) || !Base91::isValid($longitudeDigits)) {
            throw ParseException::malformed($raw, 'Compressed position contains non-base91 coordinate digits');
        }

        $latitude = 90.0 - Base91::decode($latitudeDigits) / self::LATITUDE_SCALE;
        $longitude = -180.0 + Base91::decode($longitudeDigits) / self::LONGITUDE_SCALE;

        if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
            throw ParseException::malformed($raw, 'Compressed position decodes to an impossible coordinate');
        }

        [$symbolTable, $overlay] = self::decodeTable($tableByte);

        $type = ord($typeByte) - Base91::FIRST;

        if ($type < 0) {
            throw ParseException::malformed($raw, 'Compressed position has an invalid compression type byte');
        }

        $nmeaSource = ($type >> 3) & 0x03;
        $gpsFixCurrent = (($type >> 5) & 0x01) === 1;

        $course = null;
        $speed = null;
        $rangeMiles = null;
        $altitudeFeet = null;

        if ($c !== self::NO_CS) {
            $cValue = ord($c) - Base91::FIRST;
            $sValue = ord($s) - Base91::FIRST;

            if ($cValue < 0 || $sValue < 0) {
                throw ParseException::malformed($raw, 'Compressed position has invalid course/speed bytes');
            }

            if ($nmeaSource === self::NMEA_GGA) {
                // cs holds altitude as 1.002 ^ (c * 91 + s), in feet.
                $altitudeFeet = (int) round(1.002 ** ($cValue * 91 + $sValue));
            } elseif ($c === self::RANGE_MARKER) {
                $rangeMiles = round(2 * 1.08 ** $sValue, 6);
            } else {
                $degrees = $cValue * 4;
                // Course 0 encodes "unknown"; 360 is due north.
                $course = $degrees === 0 ? null : $degrees;
                $speed = round(1.08 ** $sValue - 1, 6);
            }
        }

        return new self(
            coordinate: new Coordinate(round($latitude, 8), round($longitude, 8)),
            symbolTable: $symbolTable,
            symbolCode: $symbolCode,
            overlay: $overlay,
            course: $course,
            speed: $speed,
            rangeMiles: $rangeMiles,
            altitudeFeet: $altitudeFeet,
            gpsFixCurrent: $gpsFixCurrent,
            nmeaSource: $nmeaSource,
            remainder: substr($body, self::LENGTH),
        );
    }

    /**
     * Split the table byte into a table identifier and an optional overlay.
     *
     * Compressed reports cannot send a digit overlay directly, because the
     * table byte has to sort above the digits used by uncompressed latitudes;
     * `a`-`j` stand in for overlays `0`-`9`.
     *
     * @return array{0: string, 1: string|null}
     */
    private static function decodeTable(string $tableByte): array
    {
        if ($tableByte === '/' || $tableByte === '\\') {
            return [$tableByte, null];
        }

        if ($tableByte >= 'a' && $tableByte <= 'j') {
            return ['\\', chr(ord($tableByte) - ord('a') + ord('0'))];
        }

        return ['\\', $tableByte];
    }
}
