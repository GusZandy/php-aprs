<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;
use Aprs\Value\WeatherData;

/**
 * An object (`;`) or item (`)`) report.
 *
 * Objects and items are positions a station reports on behalf of something
 * that is not itself a station — a repeater, an event, a hazard, a lost
 * hiker. The difference is small: objects carry a timestamp and a fixed
 * 9-character name, items have no timestamp and a variable-length name.
 *
 * Either can be *killed*, which tells receivers to stop displaying it. Check
 * {@see $alive} before putting anything on a map.
 */
final class ObjectPacket extends PositionPacket
{
    public function __construct(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        Coordinate $coordinate,
        string $symbolTable,
        string $symbolCode,
        string $comment,
        public readonly string $name,
        public readonly bool $alive,
        public readonly bool $isItem,
        ?\DateTimeImmutable $timestamp = null,
        ?int $course = null,
        ?float $speed = null,
        ?int $altitudeFeet = null,
        ?string $phg = null,
        ?float $rangeMiles = null,
        ?string $overlay = null,
        bool $compressed = false,
        ?WeatherData $weather = null,
    ) {
        parent::__construct(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            coordinate: $coordinate,
            symbolTable: $symbolTable,
            symbolCode: $symbolCode,
            comment: $comment,
            timestamp: $timestamp,
            messagingCapable: false,
            course: $course,
            speed: $speed,
            altitudeFeet: $altitudeFeet,
            phg: $phg,
            rangeMiles: $rangeMiles,
            overlay: $overlay,
            compressed: $compressed,
            gpsFixCurrent: null,
            weather: $weather,
        );
    }

    /**
     * True when the sender has killed this object or item, meaning receivers
     * should remove it rather than display it.
     */
    public function isKilled(): bool
    {
        return !$this->alive;
    }
}
