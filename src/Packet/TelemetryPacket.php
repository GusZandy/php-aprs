<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * A telemetry report (`T#`).
 *
 * Carries a sequence number, five analog channels and eight digital bits. The
 * analog values are raw counts, normally 0-255: turning them into volts,
 * degrees or packet counts needs the station's `PARM.`, `UNIT.` and `EQNS.`
 * definitions, which arrive separately as messages.
 */
final class TelemetryPacket extends Packet
{
    /**
     * @param list<float> $analog five raw channel values
     * @param string      $digital eight characters, each '0' or '1'
     */
    public function __construct(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        public readonly string $sequence,
        public readonly array $analog,
        public readonly string $digital,
        public readonly string $comment = '',
    ) {
        parent::__construct($source, $destination, $path, $payload, $raw);
    }

    /**
     * One analog channel, numbered 1-5 as in the APRS documentation.
     */
    public function channel(int $number): ?float
    {
        return $this->analog[$number - 1] ?? null;
    }

    /**
     * One digital bit, numbered 1-8.
     */
    public function bit(int $number): ?bool
    {
        if ($number < 1 || $number > strlen($this->digital)) {
            return null;
        }

        return $this->digital[$number - 1] === '1';
    }

    /**
     * The digital bits as booleans, in order.
     *
     * @return list<bool>
     */
    public function bits(): array
    {
        return array_map(
            static fn (string $bit): bool => $bit === '1',
            str_split($this->digital) ?: [],
        );
    }

    /**
     * The sequence number as an integer, when it is numeric. Some stations
     * send a non-numeric sequence, which is why the raw value is kept too.
     */
    public function sequenceNumber(): ?int
    {
        return ctype_digit($this->sequence) ? (int) $this->sequence : null;
    }
}
