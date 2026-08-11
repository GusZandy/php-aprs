<?php

declare(strict_types=1);

namespace Aprs\Tests\Client;

use Aprs\Client\AprsIsClient;
use Aprs\Client\ClientOptions;
use Aprs\Client\Filter;
use Aprs\Client\ReconnectPolicy;
use Aprs\Exception\ConnectionException;
use Aprs\Packet\Packet;
use PHPUnit\Framework\TestCase;

final class ReconnectTest extends TestCase
{
    private const BANNER = '# aprsc 2.1.19-g730c5c0';
    private const LOGRESP = '# logresp YC2UTC verified, server T2SYDNEY';

    // ------------------------------------------------------------ the policy

    public function testDelayGrowsGeometricallyAndIsCapped(): void
    {
        $policy = new ReconnectPolicy(initialDelay: 1.0, multiplier: 2.0, maxDelay: 10.0, jitter: 0.0);

        self::assertEqualsWithDelta(1.0, $policy->delayFor(1), 1e-9);
        self::assertEqualsWithDelta(2.0, $policy->delayFor(2), 1e-9);
        self::assertEqualsWithDelta(4.0, $policy->delayFor(3), 1e-9);
        self::assertEqualsWithDelta(8.0, $policy->delayFor(4), 1e-9);
        self::assertEqualsWithDelta(10.0, $policy->delayFor(5), 1e-9);
        self::assertEqualsWithDelta(10.0, $policy->delayFor(50), 1e-9);
    }

    public function testJitterStaysWithinItsBand(): void
    {
        $policy = new ReconnectPolicy(initialDelay: 10.0, multiplier: 1.0, maxDelay: 10.0, jitter: 0.2);

        for ($i = 0; $i < 200; ++$i) {
            $delay = $policy->delayFor(1);

            // +/- half of a 20% band around 10 seconds.
            self::assertGreaterThanOrEqual(9.0, $delay);
            self::assertLessThanOrEqual(11.0, $delay);
        }
    }

    public function testUnlimitedByDefault(): void
    {
        $policy = ReconnectPolicy::persistent();

        self::assertTrue($policy->shouldRetry(0));
        self::assertTrue($policy->shouldRetry(1_000_000));
    }

    public function testAttemptLimit(): void
    {
        $policy = ReconnectPolicy::upTo(3);

        self::assertTrue($policy->shouldRetry(0));
        self::assertTrue($policy->shouldRetry(2));
        self::assertFalse($policy->shouldRetry(3));
    }

    public function testRejectsNonsensicalSettings(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReconnectPolicy(initialDelay: 10.0, maxDelay: 1.0);
    }

    public function testRejectsOutOfRangeJitter(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReconnectPolicy(jitter: 1.5);
    }

    // ------------------------------------------------------------- the client

    public function testRunForeverReconnectsAfterADrop(): void
    {
        // Two lines, then the inbox empties, which the double reports as a
        // dropped connection.
        $connection = new ReconnectingFakeConnection([
            [self::BANNER, self::LOGRESP, 'YC2UTC-9>APDR16:!0748.00S/11022.00E>First'],
            [self::BANNER, self::LOGRESP, 'YC2UTC-9>APDR16:!0748.00S/11022.00E>Second'],
        ]);

        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $delays = [];
        $client->setSleeper(function (float $seconds) use (&$delays): void {
            $delays[] = $seconds;
        });

        $received = [];
        $drops = [];

        $client->runForever(
            function (Packet $packet) use (&$received, $client): void {
                $received[] = $packet->payload;

                if (count($received) === 2) {
                    $client->stop();
                }
            },
            new ReconnectPolicy(initialDelay: 1.0, jitter: 0.0),
            function (ConnectionException $e, int $failures) use (&$drops): void {
                $drops[] = $failures;
            },
        );

        self::assertCount(2, $received);
        self::assertSame(2, $connection->connectCalls);
        self::assertSame([1], $drops);
        self::assertSame([1.0], $delays);
    }

    public function testBackoffResetsAfterASuccessfulReconnect(): void
    {
        $connection = new ReconnectingFakeConnection([
            [self::BANNER, self::LOGRESP, 'YC2UTC>APZPHP:>one'],
            [self::BANNER, self::LOGRESP, 'YC2UTC>APZPHP:>two'],
            [self::BANNER, self::LOGRESP, 'YC2UTC>APZPHP:>three'],
        ]);

        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $delays = [];
        $client->setSleeper(function (float $seconds) use (&$delays): void {
            $delays[] = $seconds;
        });

        $seen = 0;
        $client->runForever(
            function (Packet $packet) use (&$seen, $client): void {
                if (++$seen === 3) {
                    $client->stop();
                }
            },
            new ReconnectPolicy(initialDelay: 1.0, multiplier: 2.0, jitter: 0.0),
        );

        // Each reconnection succeeded, so the delay never grew past the first step.
        self::assertSame([1.0, 1.0], $delays);
    }

    public function testRunForeverGivesUpAfterTheAttemptLimit(): void
    {
        // Never yields a usable session: the inbox is empty every time.
        $connection = new ReconnectingFakeConnection([[], [], [], []]);

        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->setSleeper(static function (float $seconds): void {
        });

        $drops = [];

        $this->expectException(ConnectionException::class);

        try {
            $client->runForever(
                static function (Packet $packet): void {
                },
                ReconnectPolicy::upTo(3),
                function (ConnectionException $e, int $failures) use (&$drops): void {
                    $drops[] = $failures;
                },
            );
        } finally {
            self::assertSame([1, 2, 3], $drops);
        }
    }

    public function testStopDuringReconnectEndsTheLoop(): void
    {
        $connection = new ReconnectingFakeConnection([
            [self::BANNER, self::LOGRESP, 'YC2UTC>APZPHP:>one'],
            [self::BANNER, self::LOGRESP, 'YC2UTC>APZPHP:>two'],
        ]);

        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->setSleeper(static function (float $seconds): void {
        });

        $client->runForever(
            static function (Packet $packet): void {
            },
            ReconnectPolicy::persistent(),
            function (ConnectionException $e, int $failures) use ($client): void {
                $client->stop();
            },
        );

        self::assertSame(1, $connection->connectCalls);
    }

    // -------------------------------------------------------- filter additions

    public function testUnprotoFilter(): void
    {
        self::assertSame('u/APDR16/APZPHP', Filter::create()->unproto('APDR16', 'APZPHP')->toString());
    }

    public function testQConstructFilter(): void
    {
        self::assertSame('q/AC', Filter::create()->qConstruct('AC')->toString());
        self::assertSame('q/AC/I', Filter::create()->qConstruct('ac', true)->toString());
    }

    public function testQConstructRejectsNonLetters(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->qConstruct('A1');
    }
}
