<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Packet\DataType;
use Aprs\Packet\Packet;
use Aprs\Packet\StatusPacket;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Decodes status reports (`>`), which are free text with two optional
 * prefixes (APRS 101, chapter 16).
 *
 * A status may begin with a `DDHHMMz` timestamp, or with a Maidenhead grid
 * locator followed by a symbol table and code, but never both. Anything that
 * matches neither shape is treated as text, which is the safe reading — a
 * status field is human-readable by definition.
 */
final class StatusParser implements PayloadParser
{
    public function __construct(
        private readonly TimestampParser $timestampParser = new TimestampParser(),
        private readonly ?\DateTimeImmutable $referenceTime = null,
    ) {
    }

    public function supports(DataType $type): bool
    {
        return $type === DataType::Status;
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
        $maidenhead = null;
        $symbolTable = null;
        $symbolCode = null;

        // Status timestamps are always zulu day/hour/minute.
        if (preg_match('/^\d{6}z/', $body) === 1) {
            $timestamp = $this->timestampParser->parse(substr($body, 0, 7), $this->referenceTime);
            $body = substr($body, 7);
        } elseif (preg_match('/^([A-Ra-r]{2}[0-9]{2}(?:[A-Xa-x]{2})?)(.)(.)/', $body, $m) === 1) {
            $maidenhead = $m[1];
            $symbolTable = $m[2];
            $symbolCode = $m[3];
            $body = substr($body, strlen($m[0]));
        }

        return new StatusPacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            text: trim($body),
            timestamp: $timestamp,
            maidenhead: $maidenhead,
            symbolTable: $symbolTable,
            symbolCode: $symbolCode,
        );
    }
}
