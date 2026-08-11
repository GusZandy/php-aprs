<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\ObjectPacket;
use Aprs\Packet\Packet;
use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;

/**
 * Decodes object (`;`) and item (`)`) reports.
 *
 * Object: `;NAME_____*DDHHMMz` then a position.
 * Item:   `)NAME!` then a position, with no timestamp.
 *
 * The character after the name is the live/killed flag: `*` or `!` for live,
 * `_` for killed. Both forms then carry exactly the same position data as a
 * plain position report, compressed or not, so that decoding is delegated
 * rather than duplicated.
 */
final class ObjectParser implements PayloadParser
{
    private const OBJECT_NAME_LENGTH = 9;
    private const TIMESTAMP_LENGTH = 7;
    private const UNCOMPRESSED_LENGTH = 19;

    public function __construct(
        private readonly TimestampParser $timestampParser = new TimestampParser(),
        private readonly ?\DateTimeImmutable $referenceTime = null,
        private readonly WeatherDecoder $weatherDecoder = new WeatherDecoder(),
    ) {
    }

    public function supports(DataType $type): bool
    {
        return $type === DataType::Object || $type === DataType::Item;
    }

    public function parse(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): Packet {
        return $type === DataType::Object
            ? $this->parseObject($source, $destination, $path, $payload, $raw)
            : $this->parseItem($source, $destination, $path, $payload, $raw);
    }

    private function parseObject(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): ObjectPacket {
        // 1 identifier + 9 name + 1 flag + 7 timestamp
        if (strlen($payload) < 1 + self::OBJECT_NAME_LENGTH + 1 + self::TIMESTAMP_LENGTH) {
            throw ParseException::malformed($raw, 'Object report is too short');
        }

        $name = rtrim(substr($payload, 1, self::OBJECT_NAME_LENGTH));
        $flag = $payload[1 + self::OBJECT_NAME_LENGTH];

        if ($flag !== '*' && $flag !== '_') {
            throw ParseException::malformed($raw, sprintf(
                'Object live/killed flag must be "*" or "_", got "%s"',
                $flag,
            ));
        }

        if ($name === '') {
            throw ParseException::malformed($raw, 'Object name is empty');
        }

        $offset = 1 + self::OBJECT_NAME_LENGTH + 1;
        $timestamp = $this->timestampParser->parse(
            substr($payload, $offset, self::TIMESTAMP_LENGTH),
            $this->referenceTime,
        );

        return $this->buildPacket(
            $source,
            $destination,
            $path,
            $payload,
            $raw,
            substr($payload, $offset + self::TIMESTAMP_LENGTH),
            $name,
            $flag === '*',
            false,
            $timestamp,
        );
    }

    private function parseItem(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): ObjectPacket {
        // Item names are 3-9 characters, terminated by the live/killed flag.
        if (preg_match('/^\)([^!_]{3,9})([!_])/', $payload, $m) !== 1) {
            throw ParseException::malformed(
                $raw,
                'Item name must be 3-9 characters followed by "!" or "_"',
            );
        }

        return $this->buildPacket(
            $source,
            $destination,
            $path,
            $payload,
            $raw,
            substr($payload, strlen($m[0])),
            $m[1],
            $m[2] === '!',
            true,
            null,
        );
    }

    /**
     * Decode the position half, which is identical to a plain position report.
     */
    private function buildPacket(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        string $body,
        string $name,
        bool $alive,
        bool $isItem,
        ?\DateTimeImmutable $timestamp,
    ): ObjectPacket {
        if ($body === '') {
            throw ParseException::malformed($raw, 'Object or item has no position data');
        }

        if (CompressedPosition::looksCompressed($body)) {
            $compressed = CompressedPosition::parse($body, $raw);

            return new ObjectPacket(
                source: $source,
                destination: $destination,
                path: $path,
                payload: $payload,
                raw: $raw,
                coordinate: $compressed->coordinate,
                symbolTable: $compressed->symbolTable,
                symbolCode: $compressed->symbolCode,
                comment: rtrim($compressed->remainder),
                name: $name,
                alive: $alive,
                isItem: $isItem,
                timestamp: $timestamp,
                course: $compressed->course,
                speed: $compressed->speed,
                altitudeFeet: $compressed->altitudeFeet,
                rangeMiles: $compressed->rangeMiles,
                overlay: $compressed->overlay,
                compressed: true,
            );
        }

        if (strlen($body) < self::UNCOMPRESSED_LENGTH) {
            throw ParseException::malformed($raw, 'Object or item position is truncated');
        }

        $coordinate = Coordinate::fromAprs(substr($body, 0, 8), substr($body, 9, 9));
        $symbolTable = $body[8];
        $symbolCode = $body[18];
        $rest = substr($body, self::UNCOMPRESSED_LENGTH);

        $course = null;
        $speed = null;
        $phg = null;
        $range = null;
        $consumed = 0;

        if (strlen($rest) >= 7) {
            $field = substr($rest, 0, 7);

            if (preg_match('/^(\d{3})\/(\d{3})$/', $field, $m) === 1) {
                $course = (int) $m[1] === 0 ? null : (int) $m[1];
                $speed = (float) $m[2];
                $consumed = 7;
            } elseif (preg_match('/^PHG(\d{4})$/', $field, $m) === 1) {
                $phg = $m[1];
                $consumed = 7;
            } elseif (preg_match('/^RNG(\d{4})$/', $field, $m) === 1) {
                $range = (float) $m[1];
                $consumed = 7;
            }
        }

        $comment = substr($rest, $consumed);
        $altitude = null;

        if (preg_match('#/A=(-\d{5}|\d{6})#', $comment, $m, PREG_OFFSET_CAPTURE) === 1) {
            $altitude = (int) $m[1][0];
            $offset = (int) $m[0][1];
            $comment = substr($comment, 0, $offset) . substr($comment, $offset + strlen($m[0][0]));
        }

        $weather = null;

        if ($symbolCode === '_') {
            [$weather, $comment] = $this->weatherDecoder->decode($comment);
            $course = null;
            $speed = null;
        }

        return new ObjectPacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            coordinate: $coordinate,
            symbolTable: $symbolTable,
            symbolCode: $symbolCode,
            comment: rtrim($comment),
            name: $name,
            alive: $alive,
            isItem: $isItem,
            timestamp: $timestamp,
            course: $course,
            speed: $speed,
            altitudeFeet: $altitude,
            phg: $phg,
            rangeMiles: $range,
            weather: $weather,
        );
    }
}
