<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\Packet;
use Aprs\Packet\WeatherPacket;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Decodes positionless weather reports (`_`).
 *
 * The payload is `_` followed by an eight-digit `MMDDHHMM` timestamp and then
 * the weather fields. Note this timestamp carries a month but no year, unlike
 * every other APRS timestamp, so it is resolved against a reference instant
 * the same way.
 */
final class WeatherParser implements PayloadParser
{
    private const TIMESTAMP_LENGTH = 8;

    public function __construct(
        private readonly WeatherDecoder $decoder = new WeatherDecoder(),
        private readonly ?\DateTimeImmutable $referenceTime = null,
    ) {
    }

    public function supports(DataType $type): bool
    {
        return $type === DataType::WeatherNoPosition;
    }

    public function parse(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): Packet {
        $body = substr($payload, 1);

        if (strlen($body) < self::TIMESTAMP_LENGTH) {
            throw ParseException::malformed($raw, 'Weather report is too short to contain a timestamp');
        }

        $stamp = substr($body, 0, self::TIMESTAMP_LENGTH);

        if (!ctype_digit($stamp)) {
            throw ParseException::malformed($raw, 'Weather timestamp must be eight digits (MMDDHHMM)');
        }

        $timestamp = $this->resolveTimestamp($stamp, $raw);
        [$weather, $comment] = $this->decoder->decode(substr($body, self::TIMESTAMP_LENGTH));

        return new WeatherPacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            weather: $weather,
            timestamp: $timestamp,
            comment: $comment,
        );
    }

    /**
     * `MMDDHHMM` has no year. Assume the reference year, then step back one if
     * that would put the observation in the future.
     */
    private function resolveTimestamp(string $stamp, string $raw): \DateTimeImmutable
    {
        $month = (int) substr($stamp, 0, 2);
        $day = (int) substr($stamp, 2, 2);
        $hour = (int) substr($stamp, 4, 2);
        $minute = (int) substr($stamp, 6, 2);

        $reference = $this->referenceTime ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $reference = $reference->setTimezone(new \DateTimeZone('UTC'));
        $year = (int) $reference->format('Y');

        if (!checkdate($month, $day, $year)) {
            throw ParseException::malformed($raw, 'Weather timestamp is not a real date');
        }

        if ($hour > 23 || $minute > 59) {
            throw ParseException::malformed($raw, 'Weather timestamp has an impossible time');
        }

        $moment = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->setDate($year, $month, $day)
            ->setTime($hour, $minute);

        if ($moment > $reference->modify('+1 day')) {
            $moment = $moment->modify('-1 year');
        }

        return $moment;
    }
}
