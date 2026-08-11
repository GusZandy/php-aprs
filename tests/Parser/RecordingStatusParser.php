<?php

declare(strict_types=1);

namespace Aprs\Tests\Parser;

use Aprs\Packet\DataType;
use Aprs\Packet\Packet;
use Aprs\Packet\UnknownPacket;
use Aprs\Parser\PayloadParser;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * A stand-in status parser that deliberately returns an {@see UnknownPacket}.
 *
 * Because the built-in parser would return a StatusPacket, seeing an
 * UnknownPacket proves this registered parser took precedence — including for
 * packets nested inside third-party traffic.
 */
final class RecordingStatusParser implements PayloadParser
{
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
        return new UnknownPacket($source, $destination, $path, $payload, $raw);
    }
}
