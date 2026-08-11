<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\Packet;
use Aprs\Packet\TelemetryPacket;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Decodes telemetry reports (`T#`), for example:
 *
 *     T#005,199,000,255,073,123,01101001
 *
 * That is a sequence number, five analog channels and eight digital bits.
 * Real-world senders are loose about this format — some omit the `#`, some
 * send fewer channels, some append a comment — so parsing is tolerant of
 * everything except an outright missing sequence field.
 */
final class TelemetryParser implements PayloadParser
{
    private const ANALOG_CHANNELS = 5;

    public function supports(DataType $type): bool
    {
        return $type === DataType::Telemetry;
    }

    public function parse(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): Packet {
        // Skip the `T` and an optional `#`.
        $body = substr($payload, 1);

        if ($body !== '' && $body[0] === '#') {
            $body = substr($body, 1);
        }

        if (trim($body) === '') {
            throw ParseException::malformed($raw, 'Telemetry packet has no data');
        }

        $parts = explode(',', $body);
        $sequence = trim(array_shift($parts));

        if ($sequence === '') {
            throw ParseException::malformed($raw, 'Telemetry packet has no sequence number');
        }

        $analog = [];
        $comment = '';

        for ($i = 0; $i < self::ANALOG_CHANNELS; ++$i) {
            $value = trim($parts[$i] ?? '');

            if ($value === '' || !is_numeric($value)) {
                break;
            }

            $analog[] = (float) $value;
        }

        $digital = '';
        $digitalIndex = count($analog);

        if (isset($parts[$digitalIndex])) {
            $candidate = trim($parts[$digitalIndex]);

            // The digital field is a run of bits, sometimes with a comment
            // appended directly after it.
            if (preg_match('/^([01]{1,8})(.*)$/', $candidate, $m) === 1) {
                $digital = $m[1];
                $comment = trim($m[2]);
            } else {
                $comment = $candidate;
            }
        }

        // Anything past the digital field is comment too.
        $trailing = array_slice($parts, $digitalIndex + 1);

        if ($trailing !== []) {
            $comment = trim($comment . ',' . implode(',', $trailing), ',');
        }

        return new TelemetryPacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            sequence: $sequence,
            analog: $analog,
            digital: str_pad($digital, 8, '0'),
            comment: $comment,
        );
    }
}
