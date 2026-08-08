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

        if (!ctype_digit($body[0])) {
            throw ParseException::malformed(
                $raw,
                'Compressed position reports are not supported yet (expected a digit at the start of the latitude)',
            );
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
            course: $extension['course'],
            speed: $extension['speed'],
            altitudeFeet: $altitude,
            phg: $extension['phg'],
            rangeMiles: $extension['range'],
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
