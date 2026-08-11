<?php

declare(strict_types=1);

namespace Aprs\Value;

/**
 * A decoded APRS weather observation.
 *
 * APRS transmits weather in US customary units — miles per hour, Fahrenheit,
 * hundredths of an inch — so the raw fields are kept in those units and metric
 * equivalents are offered as methods. That way nothing is lost to conversion
 * before the caller decides what they want.
 *
 * Every field is optional: stations report only the sensors they have.
 */
final class WeatherData
{
    /**
     * @param int|null   $windDirection  degrees true, 0-360
     * @param int|null   $windSpeedMph   sustained wind over one minute
     * @param int|null   $windGustMph    peak wind over the last five minutes
     * @param int|null   $temperatureF   degrees Fahrenheit
     * @param int|null   $rain1h         hundredths of an inch in the last hour
     * @param int|null   $rain24h        hundredths of an inch in the last 24 hours
     * @param int|null   $rainSinceMidnight hundredths of an inch since midnight
     * @param int|null   $humidity       percent, 1-100
     * @param float|null $pressureMillibars barometric pressure
     * @param int|null   $luminosity     watts per square metre
     * @param int|null   $snow24h        snowfall in inches over 24 hours
     * @param int|null   $rainCounter    raw rain gauge counter
     * @param float|null $waterHeightFeet river or tide level
     * @param float|null $batteryVolts   station battery voltage
     */
    public function __construct(
        public readonly ?int $windDirection = null,
        public readonly ?int $windSpeedMph = null,
        public readonly ?int $windGustMph = null,
        public readonly ?int $temperatureF = null,
        public readonly ?int $rain1h = null,
        public readonly ?int $rain24h = null,
        public readonly ?int $rainSinceMidnight = null,
        public readonly ?int $humidity = null,
        public readonly ?float $pressureMillibars = null,
        public readonly ?int $luminosity = null,
        public readonly ?int $snow24h = null,
        public readonly ?int $rainCounter = null,
        public readonly ?float $waterHeightFeet = null,
        public readonly ?float $batteryVolts = null,
    ) {
    }

    public function temperatureC(): ?float
    {
        return $this->temperatureF === null ? null : round(($this->temperatureF - 32) * 5 / 9, 4);
    }

    public function windSpeedKmh(): ?float
    {
        return $this->windSpeedMph === null ? null : round($this->windSpeedMph * 1.609344, 4);
    }

    public function windGustKmh(): ?float
    {
        return $this->windGustMph === null ? null : round($this->windGustMph * 1.609344, 4);
    }

    public function windSpeedMs(): ?float
    {
        return $this->windSpeedMph === null ? null : round($this->windSpeedMph * 0.44704, 5);
    }

    public function windGustMs(): ?float
    {
        return $this->windGustMph === null ? null : round($this->windGustMph * 0.44704, 5);
    }

    public function rain1hMm(): ?float
    {
        return self::hundredthsToMm($this->rain1h);
    }

    public function rain24hMm(): ?float
    {
        return self::hundredthsToMm($this->rain24h);
    }

    public function rainSinceMidnightMm(): ?float
    {
        return self::hundredthsToMm($this->rainSinceMidnight);
    }

    public function waterHeightMeters(): ?float
    {
        return $this->waterHeightFeet === null ? null : round($this->waterHeightFeet * 0.3048, 4);
    }

    /**
     * True if no sensor reported anything at all.
     */
    public function isEmpty(): bool
    {
        foreach (get_object_vars($this) as $value) {
            if ($value !== null) {
                return false;
            }
        }

        return true;
    }

    private static function hundredthsToMm(?int $hundredths): ?float
    {
        return $hundredths === null ? null : round($hundredths * 0.254, 4);
    }
}
