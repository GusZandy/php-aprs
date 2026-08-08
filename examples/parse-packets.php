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
use Aprs\Packet\PositionPacket;
use Aprs\Packet\UnknownPacket;
use Aprs\Parser\PacketParser;

$samples = [
    'YC2UTC-9>APDR16,WIDE1-1,WIDE2-1:!0748.00S/11022.00E>088/036/A=000123Driving home',
    'YC2UTC>APRS,TCPIP*,qAC,T2SYDNEY:=0748.00S/11022.00E-Home station',
    'YC2UTC>APRS:@092345z0748.00S/11022.00E#PHG5132Digipeater',
    'YC2UTC>APRS::YB0ABC-1 :Hello world{003',
    'YB0ABC-1>APRS::YC2UTC   :ack003',
    'YC2UTC>APRS::BLN3WX   :Heavy rain expected tonight',
    'YC2UTC>APRS:>Just a status report',
    'YC2UTC>APRS:this is not a valid payload at all',
];

$lines = ($argv[1] ?? null) === '-'
    ? array_filter(array_map('rtrim', file('php://stdin')))
    : $samples;

$parser = new PacketParser();
$counts = ['position' => 0, 'message' => 0, 'other' => 0, 'malformed' => 0];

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

    if ($packet instanceof PositionPacket) {
        ++$counts['position'];
        printf("  position : %.6f, %.6f%s", $packet->latitude(), $packet->longitude(), PHP_EOL);
        printf("  symbol   : %s%s%s", $packet->symbolTable, $packet->symbolCode, PHP_EOL);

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

        if ($packet->comment !== '') {
            printf("  comment  : %s%s", $packet->comment, PHP_EOL);
        }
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
    } elseif ($packet instanceof UnknownPacket) {
        ++$counts['other'];
        printf("  undecoded: %s%s", $packet->dataType()?->label() ?? 'unrecognised data type', PHP_EOL);
    }
}

echo str_repeat('=', 72), PHP_EOL;
printf(
    "%d positions, %d messages, %d undecoded, %d malformed%s",
    $counts['position'],
    $counts['message'],
    $counts['other'],
    $counts['malformed'],
    PHP_EOL,
);
