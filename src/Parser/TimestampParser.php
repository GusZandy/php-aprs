<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\ParseException;

/**
 * Decodes the 7-character APRS timestamp field (APRS 101, chapter 6).
 *
 * APRS timestamps carry no year and often no month, so they are resolved
 * against a reference instant — "now" by default. A timestamp that would land
 * more than a day in the future is assumed to belong to the previous month,
 * which handles packets received across a month boundary.
 */
final class TimestampParser
{
    /**
     * @param string                  $field     the 7-character timestamp
     * @param \DateTimeImmutable|null $reference instant to resolve against, defaults to now (UTC)
     *
     * @throws ParseException on malformed input
     */
    public function parse(string $field, ?\DateTimeImmutable $reference = null): \DateTimeImmutable
    {
        if (strlen($field) !== 7) {
            throw ParseException::malformed($field, 'Timestamp must be 7 characters');
        }

        $reference ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $digits = substr($field, 0, 6);
        $suffix = $field[6];

        if (!ctype_digit($digits)) {
            throw ParseException::malformed($field, 'Timestamp digits must be numeric');
        }

        return match ($suffix) {
            'z' => $this->fromDayHourMinute($field, $digits, $reference, new \DateTimeZone('UTC')),
            '/' => $this->fromDayHourMinute($field, $digits, $reference, $reference->getTimezone()),
            'h' => $this->fromHourMinuteSecond($field, $digits, $reference),
            default => throw ParseException::malformed(
                $field,
                sprintf('Unsupported timestamp suffix "%s", expected z, / or h', $suffix),
            ),
        };
    }

    /**
     * `DDHHMM` — day of month, hour, minute.
     */
    private function fromDayHourMinute(
        string $field,
        string $digits,
        \DateTimeImmutable $reference,
        \DateTimeZone $timezone,
    ): \DateTimeImmutable {
        $day = (int) substr($digits, 0, 2);
        $hour = (int) substr($digits, 2, 2);
        $minute = (int) substr($digits, 4, 2);

        $this->assertRange($field, $day, 1, 31, 'day');
        $this->assertRange($field, $hour, 0, 23, 'hour');
        $this->assertRange($field, $minute, 0, 59, 'minute');

        $reference = $reference->setTimezone($timezone);
        $candidate = $this->build($field, (int) $reference->format('Y'), (int) $reference->format('n'), $day, $hour, $minute, 0, $timezone);

        // Rolled into the future: the packet belongs to the previous month.
        if ($candidate > $reference->modify('+1 day')) {
            $previous = $reference->modify('first day of previous month');
            $candidate = $this->build($field, (int) $previous->format('Y'), (int) $previous->format('n'), $day, $hour, $minute, 0, $timezone);
        }

        return $candidate;
    }

    /**
     * `HHMMSS` — hour, minute, second on the reference day (always UTC).
     */
    private function fromHourMinuteSecond(string $field, string $digits, \DateTimeImmutable $reference): \DateTimeImmutable
    {
        $hour = (int) substr($digits, 0, 2);
        $minute = (int) substr($digits, 2, 2);
        $second = (int) substr($digits, 4, 2);

        $this->assertRange($field, $hour, 0, 23, 'hour');
        $this->assertRange($field, $minute, 0, 59, 'minute');
        $this->assertRange($field, $second, 0, 59, 'second');

        $utc = new \DateTimeZone('UTC');
        $reference = $reference->setTimezone($utc);

        $candidate = $this->build(
            $field,
            (int) $reference->format('Y'),
            (int) $reference->format('n'),
            (int) $reference->format('j'),
            $hour,
            $minute,
            $second,
            $utc,
        );

        // More than an hour ahead: the packet is from the previous day.
        if ($candidate > $reference->modify('+1 hour')) {
            $candidate = $candidate->modify('-1 day');
        }

        return $candidate;
    }

    private function build(
        string $field,
        int $year,
        int $month,
        int $day,
        int $hour,
        int $minute,
        int $second,
        \DateTimeZone $timezone,
    ): \DateTimeImmutable {
        if (!checkdate($month, $day, $year)) {
            // e.g. day 31 in a 30-day month; fall back to the previous month.
            $month = $month === 1 ? 12 : $month - 1;
            $year = $month === 12 ? $year - 1 : $year;

            if (!checkdate($month, $day, $year)) {
                throw ParseException::malformed($field, 'Timestamp does not correspond to a real date');
            }
        }

        $built = (new \DateTimeImmutable('now', $timezone))
            ->setDate($year, $month, $day)
            ->setTime($hour, $minute, $second);

        return $built;
    }

    private function assertRange(string $field, int $value, int $min, int $max, string $name): void
    {
        if ($value < $min || $value > $max) {
            throw ParseException::malformed($field, sprintf('Timestamp %s %d is outside %d-%d', $name, $value, $min, $max));
        }
    }
}
