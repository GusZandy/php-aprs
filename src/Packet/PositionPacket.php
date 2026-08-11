<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;

/**
 * A position report (`!`, `=`, `/`, `@`).
 *
 * Course/speed, PHG, radio range and altitude are optional data extensions
 * that may appear at the start of the comment field; when present they are
 * decoded here and stripped from {@see $comment}.
 */
class PositionPacket extends Packet
{
    /**
     * @param string                  $symbolTable   `/` primary, `\` alternate, or an overlay character
     * @param string                  $symbolCode    the symbol within the chosen table
     * @param int|null                $course        course over ground in degrees true, 1-360
     * @param float|null              $speed         speed over ground in knots
     * @param int|null                $altitudeFeet  altitude in feet above mean sea level
     * @param string|null             $phg           raw PHG value, e.g. `5132`
     * @param float|null              $rangeMiles    omnidirectional radio range in statute miles
     */
    public function __construct(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        public readonly Coordinate $coordinate,
        public readonly string $symbolTable,
        public readonly string $symbolCode,
        public readonly string $comment = '',
        public readonly ?\DateTimeImmutable $timestamp = null,
        public readonly bool $messagingCapable = false,
        public readonly ?int $course = null,
        public readonly ?float $speed = null,
        public readonly ?int $altitudeFeet = null,
        public readonly ?string $phg = null,
        public readonly ?float $rangeMiles = null,
        public readonly ?string $overlay = null,
        public readonly bool $compressed = false,
        public readonly ?bool $gpsFixCurrent = null,
        public readonly ?\Aprs\Value\WeatherData $weather = null,
    ) {
        parent::__construct($source, $destination, $path, $payload, $raw);
    }

    /**
     * True when this position also carries a weather observation, which APRS
     * signals with the `_` symbol code.
     */
    public function hasWeather(): bool
    {
        return $this->weather !== null;
    }

    /**
     * The symbol as a table/code pair, resolving a compressed overlay back to
     * the overlay character actually intended for display.
     */
    public function displaySymbol(): string
    {
        return ($this->overlay ?? $this->symbolTable) . $this->symbolCode;
    }

    public function latitude(): float
    {
        return $this->coordinate->latitude;
    }

    public function longitude(): float
    {
        return $this->coordinate->longitude;
    }

    /**
     * True when the report carried a course/speed extension.
     */
    public function isMoving(): bool
    {
        return $this->speed !== null && $this->speed > 0.0;
    }

    /**
     * Speed converted from knots to kilometres per hour.
     */
    public function speedKmh(): ?float
    {
        return $this->speed === null ? null : round($this->speed * 1.852, 3);
    }

    /**
     * Altitude converted from feet to metres.
     */
    public function altitudeMeters(): ?float
    {
        // Four decimals keeps the conversion exact for whole feet; three would
        // quietly round 123 ft from 37.4904 m to 37.490 m.
        return $this->altitudeFeet === null ? null : round($this->altitudeFeet * 0.3048, 4);
    }
}
