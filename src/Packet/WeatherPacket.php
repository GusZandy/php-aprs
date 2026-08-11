<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Path;
use Aprs\Value\WeatherData;

/**
 * A positionless weather report (`_`).
 *
 * Stations that already beacon their position separately send weather this
 * way to avoid repeating the coordinates in every observation. When weather
 * accompanies a position instead, it arrives as a {@see PositionPacket} with
 * the `_` symbol and a populated `weather` property.
 */
final class WeatherPacket extends Packet
{
    public function __construct(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        public readonly WeatherData $weather,
        public readonly ?\DateTimeImmutable $timestamp = null,
        public readonly string $comment = '',
    ) {
        parent::__construct($source, $destination, $path, $payload, $raw);
    }
}
