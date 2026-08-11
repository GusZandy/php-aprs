<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * A status report (`>`) — free text describing what a station is doing.
 *
 * A status may optionally lead with a zulu timestamp, or with a Maidenhead
 * grid locator and symbol, but not both.
 */
final class StatusPacket extends Packet
{
    public function __construct(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        public readonly string $text,
        public readonly ?\DateTimeImmutable $timestamp = null,
        public readonly ?string $maidenhead = null,
        public readonly ?string $symbolTable = null,
        public readonly ?string $symbolCode = null,
    ) {
        parent::__construct($source, $destination, $path, $payload, $raw);
    }

    public function hasMaidenhead(): bool
    {
        return $this->maidenhead !== null;
    }

    /**
     * Approximate centre of the Maidenhead grid square, if one was given.
     *
     * A 4-character locator is a 2 by 1 degree box, so this is a coarse
     * position — useful for a map pin, not for navigation.
     *
     * @return array{0: float, 1: float}|null latitude and longitude
     */
    public function maidenheadCentre(): ?array
    {
        if ($this->maidenhead === null) {
            return null;
        }

        $grid = strtoupper($this->maidenhead);

        $longitude = (ord($grid[0]) - ord('A')) * 20.0 - 180.0;
        $latitude = (ord($grid[1]) - ord('A')) * 10.0 - 90.0;

        $longitude += (int) $grid[2] * 2.0;
        $latitude += (int) $grid[3] * 1.0;

        if (strlen($grid) >= 6) {
            $longitude += (ord($grid[4]) - ord('A')) * (2.0 / 24.0);
            $latitude += (ord($grid[5]) - ord('A')) * (1.0 / 24.0);
            // Centre of a subsquare.
            $longitude += 1.0 / 24.0;
            $latitude += 0.5 / 24.0;
        } else {
            // Centre of a square.
            $longitude += 1.0;
            $latitude += 0.5;
        }

        return [round($latitude, 6), round($longitude, 6)];
    }
}
