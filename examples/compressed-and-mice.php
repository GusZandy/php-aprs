<?php

declare(strict_types=1);

/**
 * Decode real compressed and Mic-E packets, then build equivalents with the
 * encoders and confirm they survive a round trip.
 *
 * Usage:
 *   php examples/compressed-and-mice.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Aprs\Encoder\CompressedPositionEncoder;
use Aprs\Encoder\MicEEncoder;
use Aprs\Encoder\PositionEncoder;
use Aprs\Packet\MicEMessageType;
use Aprs\Packet\MicEPacket;
use Aprs\Packet\PositionPacket;
use Aprs\Parser\PacketParser;

$parser = new PacketParser();

echo "Real packets", PHP_EOL, str_repeat('=', 72), PHP_EOL;

$samples = [
    'compressed (balloon at 12 km)' => 'M0XER-4>APRS64,TF3RPF,WIDE2*,qAR,TF3SUT-2:!/.(M4I^C,O `DXa/A=040849|#B>@"v90!+|',
    'Mic-E (Tokyo, off duty)' => "FROMCALL>SUSUR1:`CF\"l#![/`\"3z}_ ",
];

foreach ($samples as $label => $raw) {
    $packet = $parser->parse($raw);

    printf('%s%s  %s%s', PHP_EOL, $label, $raw, PHP_EOL);

    if (!$packet instanceof PositionPacket) {
        continue;
    }

    printf(
        "  position  %.6f, %.6f   symbol %s%s",
        $packet->latitude(),
        $packet->longitude(),
        $packet->displaySymbol(),
        PHP_EOL,
    );

    if ($packet->compressed) {
        printf("  compressed, GPS fix %s%s", $packet->gpsFixCurrent ? 'current' : 'stale', PHP_EOL);
    }

    if ($packet instanceof MicEPacket) {
        printf(
            "  Mic-E     %s (bits %s)%s%s",
            $packet->messageType->label(),
            $packet->messageBits,
            $packet->isEmergency() ? '  *** EMERGENCY ***' : '',
            PHP_EOL,
        );
    }

    if ($packet->course !== null) {
        printf("  motion    %d deg at %.1f km/h%s", $packet->course, $packet->speedKmh() ?? 0.0, PHP_EOL);
    }

    if ($packet->altitudeFeet !== null) {
        printf("  altitude  %.0f m%s", $packet->altitudeMeters(), PHP_EOL);
    }

    if ($packet->comment !== '') {
        printf("  comment   %s%s", $packet->comment, PHP_EOL);
    }
}

echo PHP_EOL, 'Encoding the same position three ways', PHP_EOL, str_repeat('=', 72), PHP_EOL;

$latitude = 35.586833;
$longitude = 139.701;

$uncompressed = PositionEncoder::atDegrees($latitude, $longitude)->symbol('/', '[')->toTnc2('YC2UTC-9');
$compressed = CompressedPositionEncoder::atDegrees($latitude, $longitude)->symbol('/', '[')->toTnc2('YC2UTC-9');
$mice = MicEEncoder::atDegrees($latitude, $longitude)
    ->symbol('/', '[')
    ->courseSpeed(305, 0.0)
    ->messageType(MicEMessageType::OffDuty)
    ->toTnc2('YC2UTC-9');

foreach (['uncompressed' => $uncompressed, 'compressed' => $compressed, 'Mic-E' => $mice] as $label => $raw) {
    $packet = $parser->parse($raw);
    $payload = strlen($packet->payload);

    // Mic-E carries position bytes that are not printable, so show them safely.
    $display = preg_replace_callback(
        '/[\x00-\x1F\x7F]/',
        static fn (array $m): string => sprintf('<%02X>', ord($m[0])),
        $raw,
    );

    printf('%s%-14s %s%s', PHP_EOL, $label, $display, PHP_EOL);
    printf('%-14s payload %d bytes%s', '', $payload, PHP_EOL);

    if ($packet instanceof PositionPacket) {
        printf(
            "%-14s decodes to %.6f, %.6f  (error %.1f m)%s",
            '',
            $packet->latitude(),
            $packet->longitude(),
            $packet->coordinate->distanceTo(new \Aprs\Value\Coordinate($latitude, $longitude)) * 1000,
            PHP_EOL,
        );
    }
}

echo PHP_EOL;
