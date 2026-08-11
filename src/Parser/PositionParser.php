<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\Packet;
use Aprs\Packet\PositionPacket;
use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;

/**
 * Decodes uncompressed position reports (`!`, `=`, `/`, `@`).
 *
 * Layout after the Data Type Identifier (and the 7-character timestamp, for
 * `/` and `@`):
 *
 *     DDMM.MMN  /  DDDMM.MMW  $  [extension]  [comment]
 *     ^lat 8    ^tbl ^lon 9  ^code  ^7 chars
 *
 * Compressed (base91) positions are recognised and rejected with a clear
 * message; they are handled in a later phase.
 */
final class PositionParser implements PayloadParser
{
    private const UNCOMPRESSED_LENGTH = 19;
    private const TIMESTAMP_LENGTH = 7;
    private const EXTENSION_LENGTH = 7;

    public function __construct(
        private readonly TimestampParser $timestampParser = new TimestampParser(),
        private readonly ?\DateTimeImmutable $referenceTime = null,
        private readonly WeatherDecoder $weatherDecoder = new WeatherDecoder(),
    ) {
    }

    public function supports(DataType $type): bool
    {
        return $type->isPosition();
    }

    public function parse(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): Packet {
        $body = substr($payload, 1);
        $timestamp = null;

        if ($type->hasTimestamp()) {
            if (strlen($body) < self::TIMESTAMP_LENGTH) {
                throw ParseException::malformed($raw, 'Position report is too short to contain a timestamp');
            }

            $timestamp = $this->timestampParser->parse(
                substr($body, 0, self::TIMESTAMP_LENGTH),
                $this->referenceTime,
            );
            $body = substr($body, self::TIMESTAMP_LENGTH);
        }

        if ($body === '') {
            throw ParseException::malformed($raw, 'Position report has no position data');
        }

        if (CompressedPosition::looksCompressed($body)) {
            return $this->parseCompressed($type, $source, $destination, $path, $payload, $raw, $body, $timestamp);
        }

        if (strlen($body) < self::UNCOMPRESSED_LENGTH) {
            throw ParseException::malformed($raw, 'Position report is shorter than an uncompressed position');
        }

        $coordinate = Coordinate::fromAprs(substr($body, 0, 8), substr($body, 9, 9));
        $symbolTable = $body[8];
        $symbolCode = $body[18];
        $rest = substr($body, self::UNCOMPRESSED_LENGTH);

        $extension = $this->parseExtension($rest);
        $comment = substr($rest, $extension['consumed']);

        [$comment, $altitude] = $this->extractAltitude($comment);

        $course = $extension['course'];
        $speed = $extension['speed'];
        $weather = null;

        // The `_` symbol marks a weather station. For those the 7-character
        // extension is wind direction and speed rather than course and speed,
        // and the comment is a run of weather fields.
        if ($symbolCode === '_') {
            [$weather, $comment] = $this->decodeWeather($comment, $extension);
            $course = null;
            $speed = null;
        }

        return new PositionPacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            coordinate: $coordinate,
            symbolTable: $symbolTable,
            symbolCode: $symbolCode,
            comment: rtrim($comment),
            timestamp: $timestamp,
            messagingCapable: $type->supportsMessaging(),
            course: $course,
            speed: $speed,
            altitudeFeet: $altitude,
            phg: $extension['phg'],
            rangeMiles: $extension['range'],
            weather: $weather,
        );
    }

    /**
     * Decode the weather run that follows a `_` symbol, folding in the wind
     * direction and speed that were carried in the data extension slot.
     *
     * @param array{course: int|null, speed: float|null, phg: string|null, range: float|null, consumed: int} $extension
     *
     * @return array{0: \Aprs\Value\WeatherData, 1: string}
     */
    private function decodeWeather(string $comment, array $extension): array
    {
        [$weather, $leftovers] = $this->weatherDecoder->decode($comment);

        $windDirection = $weather->windDirection ?? $extension['course'];
        $windSpeed = $weather->windSpeedMph ?? ($extension['speed'] === null ? null : (int) round($extension['speed']));

        return [
            new \Aprs\Value\WeatherData(
                windDirection: $windDirection,
                windSpeedMph: $windSpeed,
                windGustMph: $weather->windGustMph,
                temperatureF: $weather->temperatureF,
                rain1h: $weather->rain1h,
                rain24h: $weather->rain24h,
                rainSinceMidnight: $weather->rainSinceMidnight,
                humidity: $weather->humidity,
                pressureMillibars: $weather->pressureMillibars,
                luminosity: $weather->luminosity,
                snow24h: $weather->snow24h,
                rainCounter: $weather->rainCounter,
                waterHeightFeet: $weather->waterHeightFeet,
                batteryVolts: $weather->batteryVolts,
            ),
            $leftovers,
        ];
    }

    /**
     * Build a packet from the 13-byte compressed form.
     *
     * Compressed reports have no 7-character data extension: course/speed and
     * range live in the two `cs` bytes instead, so everything after the
     * position is comment.
     */
    private function parseCompressed(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        string $body,
        ?\DateTimeImmutable $timestamp,
    ): PositionPacket {
        $compressed = CompressedPosition::parse($body, $raw);

        [$comment, $altitude] = $this->extractAltitude($compressed->remainder);

        return new PositionPacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            coordinate: $compressed->coordinate,
            symbolTable: $compressed->symbolTable,
            symbolCode: $compressed->symbolCode,
            comment: rtrim($comment),
            timestamp: $timestamp,
            messagingCapable: $type->supportsMessaging(),
            course: $compressed->course,
            speed: $compressed->speed,
            // A `/A=` comment extension wins over the cs altitude, because a
            // station that sends both means the explicit one.
            altitudeFeet: $altitude ?? $compressed->altitudeFeet,
            phg: null,
            rangeMiles: $compressed->rangeMiles,
            overlay: $compressed->overlay,
            compressed: true,
            gpsFixCurrent: $compressed->gpsFixCurrent,
        );
    }

    /**
     * Decode the optional 7-character data extension that may directly follow
     * the symbol code: course/speed, PHG, RNG or DFS.
     *
     * @return array{course: int|null, speed: float|null, phg: string|null, range: float|null, consumed: int}
     */
    private function parseExtension(string $rest): array
    {
        $none = ['course' => null, 'speed' => null, 'phg' => null, 'range' => null, 'consumed' => 0];

        if (strlen($rest) < self::EXTENSION_LENGTH) {
            return $none;
        }

        $field = substr($rest, 0, self::EXTENSION_LENGTH);

        if (preg_match('/^(\d{3})\/(\d{3})$/', $field, $m) === 1) {
            $course = (int) $m[1];
            $speed = (float) $m[2];

            return [
                // Course 000 means "unknown"; 360 means due north.
                'course' => $course === 0 ? null : $course,
                'speed' => $speed,
                'phg' => null,
                'range' => null,
                'consumed' => self::EXTENSION_LENGTH,
            ];
        }

        if (preg_match('/^PHG(\d{4})$/', $field, $m) === 1) {
            return ['course' => null, 'speed' => null, 'phg' => $m[1], 'range' => null, 'consumed' => self::EXTENSION_LENGTH];
        }

        if (preg_match('/^RNG(\d{4})$/', $field, $m) === 1) {
            return ['course' => null, 'speed' => null, 'phg' => null, 'range' => (float) $m[1], 'consumed' => self::EXTENSION_LENGTH];
        }

        if (preg_match('/^DFS\d{4}$/', $field) === 1) {
            return ['course' => null, 'speed' => null, 'phg' => null, 'range' => null, 'consumed' => self::EXTENSION_LENGTH];
        }

        return $none;
    }

    /**
     * Pull a `/A=aaaaaa` altitude token out of the comment.
     *
     * @return array{0: string, 1: int|null} the comment without the token, and feet
     */
    private function extractAltitude(string $comment): array
    {
        if (preg_match('#/A=(-\d{5}|\d{6})#', $comment, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [$comment, null];
        }

        $token = $m[0][0];
        $offset = (int) $m[0][1];
        $stripped = substr($comment, 0, $offset) . substr($comment, $offset + strlen($token));

        return [$stripped, (int) $m[1][0]];
    }
}
