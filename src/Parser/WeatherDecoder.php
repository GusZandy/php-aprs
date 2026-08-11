<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Value\WeatherData;

/**
 * Pulls APRS weather fields out of a string (APRS 101, chapter 12).
 *
 * Weather is a run of single-letter fields, each with a fixed digit count:
 * `c220s004g005t077r000p000P000h50b09900`. Anything left over is comment,
 * conventionally a software and weather-unit identifier such as `wRSW`.
 *
 * The letter `s` is genuinely ambiguous — it means wind speed in the wind
 * group and snowfall later on — so the first `s` is read as wind speed and any
 * subsequent one as snow, which matches how stations actually transmit.
 */
final class WeatherDecoder
{
    /**
     * Decode weather fields, returning the data and whatever text was left.
     *
     * @return array{0: WeatherData, 1: string} the observation and the remaining comment
     */
    public function decode(string $input): array
    {
        $fields = [
            'windDirection' => null,
            'windSpeedMph' => null,
            'windGustMph' => null,
            'temperatureF' => null,
            'rain1h' => null,
            'rain24h' => null,
            'rainSinceMidnight' => null,
            'humidity' => null,
            'pressureMillibars' => null,
            'luminosity' => null,
            'snow24h' => null,
            'rainCounter' => null,
            'waterHeightFeet' => null,
            'batteryVolts' => null,
        ];

        $length = strlen($input);
        $position = 0;
        $leftovers = '';
        $seenWindSpeed = false;

        while ($position < $length) {
            $letter = $input[$position];
            $rest = substr($input, $position + 1);
            $consumed = 0;

            switch ($letter) {
                case 'c':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['windDirection'] = $value % 361;
                        $consumed = 3;
                    }
                    break;

                case 's':
                    if ($this->readInt($rest, 3, $value)) {
                        if ($seenWindSpeed) {
                            $fields['snow24h'] = $value;
                        } else {
                            $fields['windSpeedMph'] = $value;
                            $seenWindSpeed = true;
                        }
                        $consumed = 3;
                    }
                    break;

                case 'g':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['windGustMph'] = $value;
                        $consumed = 3;
                    }
                    break;

                case 't':
                    // Temperature may be negative, written as `t-05`.
                    if (preg_match('/^(-\d{2}|\d{3})/', $rest, $m) === 1) {
                        $fields['temperatureF'] = (int) $m[1];
                        $consumed = 3;
                    }
                    break;

                case 'r':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['rain1h'] = $value;
                        $consumed = 3;
                    }
                    break;

                case 'p':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['rain24h'] = $value;
                        $consumed = 3;
                    }
                    break;

                case 'P':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['rainSinceMidnight'] = $value;
                        $consumed = 3;
                    }
                    break;

                case 'h':
                    if ($this->readInt($rest, 2, $value)) {
                        // 00 means 100% — there is no 0% humidity.
                        $fields['humidity'] = $value === 0 ? 100 : $value;
                        $consumed = 2;
                    }
                    break;

                case 'b':
                    if ($this->readInt($rest, 5, $value)) {
                        // Sent in tenths of a millibar.
                        $fields['pressureMillibars'] = round($value / 10, 1);
                        $consumed = 5;
                    }
                    break;

                case 'L':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['luminosity'] = $value;
                        $consumed = 3;
                    }
                    break;

                case 'l':
                    if ($this->readInt($rest, 3, $value)) {
                        // Lower case carries the 1000+ range.
                        $fields['luminosity'] = $value + 1000;
                        $consumed = 3;
                    }
                    break;

                case 'S':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['snow24h'] = $value;
                        $consumed = 3;
                    }
                    break;

                case '#':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['rainCounter'] = $value;
                        $consumed = 3;
                    }
                    break;

                case 'F':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['waterHeightFeet'] = (float) $value;
                        $consumed = 3;
                    }
                    break;

                case 'f':
                    if ($this->readInt($rest, 3, $value)) {
                        // Metres on the wire; the value object stores feet.
                        $fields['waterHeightFeet'] = round($value / 0.3048, 4);
                        $consumed = 3;
                    }
                    break;

                case 'V':
                    if ($this->readInt($rest, 3, $value)) {
                        $fields['batteryVolts'] = round($value / 10, 2);
                        $consumed = 3;
                    }
                    break;
            }

            if ($consumed === 0) {
                $leftovers .= $letter;
                ++$position;
                continue;
            }

            $position += $consumed + 1;
        }

        return [new WeatherData(...$fields), $leftovers];
    }

    /**
     * Read a fixed-width run of digits, treating APRS's `...` placeholder for
     * "sensor not reporting" as absent rather than as zero.
     */
    private function readInt(string $rest, int $width, ?int &$value): bool
    {
        if (strlen($rest) < $width) {
            return false;
        }

        $candidate = substr($rest, 0, $width);

        if (!ctype_digit($candidate)) {
            return false;
        }

        $value = (int) $candidate;

        return true;
    }
}
