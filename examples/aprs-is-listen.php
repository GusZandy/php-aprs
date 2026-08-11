<?php

declare(strict_types=1);

/**
 * Connect to APRS-IS, filter by area, and log decoded packets until Ctrl-C.
 *
 * Usage:
 *   php examples/aprs-is-listen.php YC2UTC              # 100 km around Yogyakarta
 *   php examples/aprs-is-listen.php YC2UTC -7.8 110.37 250
 *
 * The login is read-only, so no passcode is needed and nothing is ever
 * transmitted. Use your own callsign: APRS-IS logs it.
 */

require __DIR__ . '/../vendor/autoload.php';

use Aprs\Client\AprsIsClient;
use Aprs\Client\ClientOptions;
use Aprs\Client\Filter;
use Aprs\Exception\ConnectionException;
use Aprs\Exception\ParseException;
use Aprs\Packet\MessagePacket;
use Aprs\Packet\Packet;
use Aprs\Packet\PositionPacket;

$callsign = $argv[1] ?? 'N0CALL';
$latitude = (float) ($argv[2] ?? -7.8);
$longitude = (float) ($argv[3] ?? 110.37);
$radiusKm = (float) ($argv[4] ?? 100);

$filter = Filter::create()->range($latitude, $longitude, $radiusKm);
$options = ClientOptions::readOnly($callsign, $filter);

printf("Connecting to %s:%d as %s%s", $options->host, $options->port, $callsign, PHP_EOL);
printf("Filter: %s%s%s", $filter, PHP_EOL, PHP_EOL);

$client = new AprsIsClient($options);
$client->onServerMessage(static function (string $line): void {
    printf("[server] %s%s", $line, PHP_EOL);
});

$counts = ['position' => 0, 'message' => 0, 'other' => 0, 'malformed' => 0];
$started = time();

// Ctrl-C leaves the loop cleanly so the summary still prints.
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGINT, static function () use ($client): void {
        echo PHP_EOL, 'Stopping...', PHP_EOL;
        $client->stop();
    });
}

try {
    $client->connect();

    printf(
        "Logged in (%s) via %s%s%s",
        $client->isVerified() ? 'verified' : 'read-only',
        $client->serverSoftware() ?? 'unknown server',
        PHP_EOL,
        PHP_EOL,
    );

    $client->run(
        function (Packet $packet) use (&$counts): void {
            if ($packet instanceof PositionPacket) {
                ++$counts['position'];
                printf(
                    "%-9s %9.5f,%10.5f  %s%s%s",
                    $packet->source,
                    $packet->latitude(),
                    $packet->longitude(),
                    $packet->symbolTable . $packet->symbolCode,
                    $packet->comment !== '' ? '  ' . $packet->comment : '',
                    PHP_EOL,
                );
            } elseif ($packet instanceof MessagePacket) {
                ++$counts['message'];
                printf(
                    "%-9s -> %-9s %s: %s%s",
                    $packet->source,
                    $packet->addressee,
                    $packet->kind->value,
                    $packet->text,
                    PHP_EOL,
                );
            } else {
                ++$counts['other'];
                printf("%-9s %s%s", $packet->source, $packet->payload, PHP_EOL);
            }
        },
        function (ParseException $e) use (&$counts): void {
            ++$counts['malformed'];
        },
        static function (): void {
            // Read timed out; nothing to do but keep waiting.
        },
    );
} catch (ConnectionException $e) {
    fprintf(STDERR, 'Connection error: %s%s', $e->getMessage(), PHP_EOL);
    exit(1);
} finally {
    $client->close();
}

printf(
    "%s%d positions, %d messages, %d other, %d malformed in %d seconds%s",
    PHP_EOL,
    $counts['position'],
    $counts['message'],
    $counts['other'],
    $counts['malformed'],
    time() - $started,
    PHP_EOL,
);
