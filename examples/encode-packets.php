<?php

declare(strict_types=1);

/**
 * Build packets with the encoder and prove each one survives a round trip
 * through the parser.
 *
 * Usage:
 *   php examples/encode-packets.php
 *
 * Nothing is transmitted — this only prints. See aprs-is-beacon.php for the
 * version that actually sends.
 */

require __DIR__ . '/../vendor/autoload.php';

use Aprs\Encoder\MessageEncoder;
use Aprs\Encoder\PositionEncoder;
use Aprs\Encoder\TimestampFormat;
use Aprs\Packet\MessagePacket;
use Aprs\Packet\PositionPacket;
use Aprs\Parser\PacketParser;

$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

$packets = [
    'plain position' => PositionEncoder::atDegrees(-7.8, 110.366667)
        ->comment('Home station')
        ->toTnc2('YC2UTC'),

    'moving station' => PositionEncoder::atDegrees(-7.8, 110.366667)
        ->symbol('/', '>')
        ->messagingCapable()
        ->courseSpeed(88, 36)
        ->altitude(123)
        ->comment('Driving home')
        ->toTnc2('YC2UTC-9', 'APDR16'),

    'digipeater with PHG' => PositionEncoder::atDegrees(-7.8, 110.366667)
        ->symbol('/', '#')
        ->phg('5132')
        ->comment('Fill-in digi')
        ->toTnc2('YC2UTC-1'),

    'timestamped beacon' => PositionEncoder::atDegrees(-7.8, 110.366667)
        ->withTimestamp($now, TimestampFormat::DayHourMinuteZulu)
        ->comment('Beacon')
        ->toTnc2('YC2UTC'),

    'message' => MessageEncoder::toTnc2(
        'YC2UTC',
        MessageEncoder::message('YB0ABC-1', 'Meet at the repeater', '003'),
    ),

    'acknowledgement' => MessageEncoder::toTnc2('YB0ABC-1', MessageEncoder::ack('YC2UTC', '003')),

    'bulletin' => MessageEncoder::toTnc2('YC2UTC', MessageEncoder::bulletin(3, 'Heavy rain expected', 'WX')),
];

$parser = new PacketParser();

foreach ($packets as $label => $raw) {
    printf("%s%-22s %s%s", PHP_EOL, $label . ':', $raw, PHP_EOL);

    $packet = $parser->parse($raw);

    if ($packet instanceof PositionPacket) {
        printf(
            "  decoded -> %.6f, %.6f  symbol %s%s%s%s",
            $packet->latitude(),
            $packet->longitude(),
            $packet->symbolTable,
            $packet->symbolCode,
            $packet->comment !== '' ? '  "' . $packet->comment . '"' : '',
            PHP_EOL,
        );

        if ($packet->isMoving()) {
            printf("  motion  -> %d deg at %.1f km/h%s", $packet->course ?? 0, $packet->speedKmh(), PHP_EOL);
        }

        if ($packet->altitudeFeet !== null) {
            printf("  height  -> %.1f m%s", $packet->altitudeMeters(), PHP_EOL);
        }
    } elseif ($packet instanceof MessagePacket) {
        printf(
            "  decoded -> %s to %s%s%s",
            $packet->kind->value,
            $packet->addressee,
            $packet->text !== '' ? ': "' . $packet->text . '"' : '',
            PHP_EOL,
        );
    }

    // The parser re-rendering the packet byte-for-byte is a decent proof that
    // the encoder and parser agree on the wire format.
    printf(
        "  round trip -> %s%s",
        $packet->toTnc2() === $raw ? 'identical' : 'DIFFERS: ' . $packet->toTnc2(),
        PHP_EOL,
    );
}

echo PHP_EOL;
