<?php

declare(strict_types=1);

namespace Aprs\Encoder;

/**
 * The three timestamp forms an APRS position report may carry.
 *
 * Zulu day/hour/minute is the sane default: it is unambiguous worldwide, and
 * the local form is widely discouraged precisely because a receiver has no way
 * to know which local zone the sender meant.
 */
enum TimestampFormat: string
{
    /** `DDHHMMz` — day of month, hour, minute, UTC. */
    case DayHourMinuteZulu = 'z';

    /** `DDHHMM/` — day of month, hour, minute, sender's local time. */
    case DayHourMinuteLocal = '/';

    /** `HHMMSSh` — hour, minute, second, UTC. */
    case HourMinuteSecondZulu = 'h';

    /**
     * Render an instant in this format, including the trailing type character.
     */
    public function format(\DateTimeImmutable $moment): string
    {
        return match ($this) {
            self::DayHourMinuteZulu => $moment->setTimezone(new \DateTimeZone('UTC'))->format('dHi') . 'z',
            self::DayHourMinuteLocal => $moment->format('dHi') . '/',
            self::HourMinuteSecondZulu => $moment->setTimezone(new \DateTimeZone('UTC'))->format('His') . 'h',
        };
    }
}
