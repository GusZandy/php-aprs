<?php

declare(strict_types=1);

/**
 * Decode a handful of sample packets and print what the parser made of them.
 *
 * Usage:
 *   php examples/parse-packets.php              # built-in samples
 *   cat capture.log | php examples/parse-packets.php -   # one packet per line
 */

require __DIR__ . '/../vendor/autoload.php';

use Aprs\Exception\ParseException;
use Aprs\Packet\MessagePacket;
use Aprs\Packet\MicEPacket;
use Aprs\Packet\ObjectPacket;
use Aprs\Packet\PositionPacket;
use Aprs\Packet\StatusPacket;
use Aprs\Packet\TelemetryPacket;
use Aprs\Packet\ThirdPartyPacket;
use Aprs\Packet\UnknownPacket;
use Aprs\Packet\WeatherPacket;
use Aprs\Parser\PacketParser;

$samples = [
    'YC2UTC-9>APDR16,WIDE1-1,WIDE2-1:!0748.00S/11022.00E>088/036/A=000123Driving home',
    'YC2UTC>APRS,TCPIP*,qAC,T2SYDNEY:=0748.00S/11022.00E-Home station',
    'YC2UTC>APRS:@092345z0748.00S/11022.00E#PHG5132Digipeater',
    'YC2UTC>APRS::YB0ABC-1 :Hello world{003',
    'YB0ABC-1>APRS::YC2UTC   :ack003',
    'YC2UTC>APRS::BLN3WX   :Heavy rain expected tonight',
    'YC2UTC>APRS:>Just a status report',
    'YC2UTC>APRS:>IO91SX/- Grid square and symbol',
    'YC2UTC>APRS:_10090556c220s004g005t077r000p000P000h50b09900wRSW',
    'YC2UTC>APRS:;LEADER   *092345z4903.50N/07201.75W>088/036',
    'YC2UTC>APRS:)AID#2!4903.50N/07201.75WAHazard ahead',
    'YC2UTC>APRS:T#005,199,000,255,073,123,01101001',
    // Mic-E hides the latitude in the destination, so it cannot be `APRS`:
    // `SUSUR1` decodes to 35 35.21 N, off duty, longitude east of 100 degrees.
    'YC2UTC>SUSUR1:`CF"l#![/`"3z}_ ',
    // Third-party traffic: an igate relaying someone else's packet.
    'YB0IGT>APRS,TCPIP*:}YC2UTC-9>APDR16,TCPIP,YB0IGT*:!0748.00S/11022.00E>Relayed',
    'YC2UTC>APRS:this is not a valid payload at all',
];

$lines = ($argv[1] ?? null) === '-'
    ? array_filter(array_map('rtrim', file('php://stdin')))
    : $samples;

$parser = new PacketParser();
$counts = [
    'position' => 0, 'message' => 0, 'status' => 0, 'weather' => 0,
    'object' => 0, 'telemetry' => 0, 'relayed' => 0, 'other' => 0, 'malformed' => 0,
];

/**
 * Print the fields every position report shares. Objects, items and Mic-E all
 * extend PositionPacket, so they reuse this.
 */
$printPosition = static function (PositionPacket $packet): void {
    printf("  position : %.6f, %.6f%s", $packet->latitude(), $packet->longitude(), PHP_EOL);
    printf("  symbol   : %s%s", $packet->displaySymbol(), PHP_EOL);

    if ($packet->compressed) {
        printf("  encoding : compressed (base91)%s", PHP_EOL);
    }

    if ($packet->coordinate->ambiguity > 0) {
        printf("  ambiguity: %d digit(s) blanked%s", $packet->coordinate->ambiguity, PHP_EOL);
    }

    if ($packet->timestamp !== null) {
        printf("  time     : %s%s", $packet->timestamp->format(DATE_ATOM), PHP_EOL);
    }

    if ($packet->isMoving()) {
        printf("  motion   : %d deg at %.1f km/h%s", $packet->course ?? 0, $packet->speedKmh(), PHP_EOL);
    }

    if ($packet->altitudeFeet !== null) {
        printf("  altitude : %.1f m%s", $packet->altitudeMeters(), PHP_EOL);
    }

    if ($packet->phg !== null) {
        printf("  PHG      : %s%s", $packet->phg, PHP_EOL);
    }

    if ($packet->hasWeather()) {
        printf(
            "  weather  : %s degC, wind %s deg at %s km/h, humidity %s%%%s",
            $packet->weather->temperatureC() ?? '?',
            $packet->weather->windDirection ?? '?',
            $packet->weather->windSpeedKmh() ?? '?',
            $packet->weather->humidity ?? '?',
            PHP_EOL,
        );
    }

    if ($packet->comment !== '') {
        printf("  comment  : %s%s", $packet->comment, PHP_EOL);
    }
};

foreach ($lines as $line) {
    echo str_repeat('-', 72), PHP_EOL, $line, PHP_EOL;

    try {
        $packet = $parser->parse($line);
    } catch (ParseException $e) {
        ++$counts['malformed'];
        printf("  MALFORMED: %s%s", $e->reason, PHP_EOL);
        continue;
    }

    printf(
        "  %s > %s via [%s]%s",
        $packet->source,
        $packet->destination,
        $packet->path->isEmpty() ? 'direct' : (string) $packet->path,
        PHP_EOL,
    );

    if ($packet instanceof ThirdPartyPacket) {
        ++$counts['relayed'];
        printf(
            "  relayed  : originally from %s (%d wrapper%s)%s",
            $packet->originalSource(),
            $packet->depth(),
            $packet->depth() === 1 ? '' : 's',
            PHP_EOL,
        );

        $inner = $packet->innermost();
        printf("  inner    : %s%s", $inner->payload, PHP_EOL);

        if ($inner instanceof PositionPacket) {
            $printPosition($inner);
        }
    // Objects, items and Mic-E all extend PositionPacket, so they have to be
    // matched before it or they would be swallowed by the position branch.
    } elseif ($packet instanceof ObjectPacket) {
        ++$counts['object'];
        printf(
            "  %-9s: %s%s%s",
            $packet->isItem ? 'item' : 'object',
            $packet->name,
            $packet->isKilled() ? '  (KILLED)' : '',
            PHP_EOL,
        );
        $printPosition($packet);
    } elseif ($packet instanceof MicEPacket) {
        ++$counts['position'];
        printf(
            "  Mic-E    : %s (bits %s)%s%s",
            $packet->messageType->label(),
            $packet->messageBits,
            $packet->isEmergency() ? '  *** EMERGENCY ***' : '',
            PHP_EOL,
        );
        $printPosition($packet);
    } elseif ($packet instanceof PositionPacket) {
        ++$counts['position'];
        $printPosition($packet);
    } elseif ($packet instanceof MessagePacket) {
        ++$counts['message'];
        printf("  %-8s : to %s%s", $packet->kind->value, $packet->addressee, PHP_EOL);

        if ($packet->isBulletin()) {
            printf("  bulletin : id %s, group %s%s", $packet->bulletinId(), $packet->bulletinGroup() ?? '-', PHP_EOL);
        }

        if ($packet->text !== '') {
            printf("  text     : %s%s", $packet->text, PHP_EOL);
        }

        if ($packet->messageId !== null) {
            printf("  msg no   : %s (ack expected: %s)%s", $packet->messageId, $packet->expectsAck() ? 'yes' : 'no', PHP_EOL);
        }
    } elseif ($packet instanceof StatusPacket) {
        ++$counts['status'];
        printf("  status   : %s%s", $packet->text, PHP_EOL);

        if ($packet->hasMaidenhead()) {
            [$latitude, $longitude] = $packet->maidenheadCentre();
            printf("  grid     : %s (~%.4f, %.4f)%s", $packet->maidenhead, $latitude, $longitude, PHP_EOL);
        }

        if ($packet->timestamp !== null) {
            printf("  time     : %s%s", $packet->timestamp->format(DATE_ATOM), PHP_EOL);
        }
    } elseif ($packet instanceof WeatherPacket) {
        ++$counts['weather'];
        printf(
            "  weather  : %s degC, wind %s deg at %s km/h (gust %s), humidity %s%%, %s mb%s",
            $packet->weather->temperatureC() ?? '?',
            $packet->weather->windDirection ?? '?',
            $packet->weather->windSpeedKmh() ?? '?',
            $packet->weather->windGustKmh() ?? '?',
            $packet->weather->humidity ?? '?',
            $packet->weather->pressureMillibars ?? '?',
            PHP_EOL,
        );

        if ($packet->comment !== '') {
            printf("  comment  : %s%s", $packet->comment, PHP_EOL);
        }
    } elseif ($packet instanceof TelemetryPacket) {
        ++$counts['telemetry'];
        printf("  sequence : %s%s", $packet->sequence, PHP_EOL);
        printf("  analog   : %s%s", implode(', ', $packet->analog), PHP_EOL);
        printf("  digital  : %s%s", $packet->digital, PHP_EOL);
    } elseif ($packet instanceof UnknownPacket) {
        ++$counts['other'];
        printf("  undecoded: %s%s", $packet->dataType()?->label() ?? 'unrecognised data type', PHP_EOL);
    }
}

echo str_repeat('=', 72), PHP_EOL;
printf(
    "%d positions, %d messages, %d status, %d weather, %d objects, %d telemetry, %d relayed, %d undecoded, %d malformed%s",
    $counts['position'],
    $counts['message'],
    $counts['status'],
    $counts['weather'],
    $counts['object'],
    $counts['telemetry'],
    $counts['relayed'],
    $counts['other'],
    $counts['malformed'],
    PHP_EOL,
);

$total = array_sum($counts);
printf("%d packets in, %d accounted for%s%s", count($lines), $total, $total === count($lines) ? '' : '  <-- MISMATCH', PHP_EOL);
