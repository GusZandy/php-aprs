<?php

declare(strict_types=1);

namespace Aprs\Tests\Client;

use Aprs\Client\AprsIsClient;
use Aprs\Client\ClientOptions;
use Aprs\Client\Filter;
use Aprs\Exception\ConnectionException;
use Aprs\Exception\ParseException;
use Aprs\Packet\MessagePacket;
use Aprs\Packet\Packet;
use Aprs\Packet\PositionPacket;
use PHPUnit\Framework\TestCase;

final class AprsIsClientTest extends TestCase
{
    private const BANNER = '# aprsc 2.1.19-g730c5c0';
    private const LOGRESP_VERIFIED = '# logresp YC2UTC verified, server T2SYDNEY';
    private const LOGRESP_UNVERIFIED = '# logresp YC2UTC unverified, server T2SYDNEY';

    public function testConnectSendsLoginLine(): void
    {
        $connection = new FakeConnection([self::BANNER, self::LOGRESP_VERIFIED]);
        $options = ClientOptions::readOnly('YC2UTC', Filter::create()->range(-7.8, 110.37, 100));
        $client = new AprsIsClient($options, $connection);

        $client->connect();

        self::assertSame(1, $connection->connectCalls);
        self::assertSame("user YC2UTC pass -1 vers php-aprs 0.1 filter r/-7.8/110.37/100\r\n", $connection->written[0]);
        self::assertTrue($client->isLoggedIn());
        self::assertTrue($client->isVerified());
        self::assertSame('T2SYDNEY', $client->serverSoftware());
    }

    public function testReadOnlyLoginAcceptsUnverifiedResponse(): void
    {
        $connection = new FakeConnection([self::BANNER, self::LOGRESP_UNVERIFIED]);
        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);

        $client->connect();

        self::assertTrue($client->isLoggedIn());
        self::assertFalse($client->isVerified());
    }

    public function testAuthenticatedLoginRejectsUnverifiedResponse(): void
    {
        $connection = new FakeConnection([self::BANNER, self::LOGRESP_UNVERIFIED]);
        $client = new AprsIsClient(ClientOptions::authenticated('YC2UTC'), $connection);

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessageMatches('/rejected the login/');

        $client->connect();
    }

    public function testLoginTimeoutThrows(): void
    {
        $connection = new FakeConnection([self::BANNER, null]);
        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessageMatches('/Timed out/');

        $client->connect();
    }

    public function testServerMessagesGoToTheHandlerNotThePacketStream(): void
    {
        $connection = new FakeConnection([
            self::BANNER,
            self::LOGRESP_VERIFIED,
            '# keepalive',
            'YC2UTC-9>APDR16:!0748.00S/11022.00E>Hello',
        ]);

        $seen = [];
        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->onServerMessage(function (string $line) use (&$seen): void {
            $seen[] = $line;
        });

        $client->connect();
        $packet = $client->readPacket();

        self::assertInstanceOf(PositionPacket::class, $packet);
        self::assertSame([self::BANNER, self::LOGRESP_VERIFIED, '# keepalive'], $seen);
    }

    public function testReadPacketReturnsNullOnTimeout(): void
    {
        $connection = new FakeConnection([self::BANNER, self::LOGRESP_VERIFIED, null]);
        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);

        $client->connect();

        self::assertNull($client->readPacket());
    }

    public function testRunDeliversPacketsAndStops(): void
    {
        $connection = new FakeConnection([
            self::BANNER,
            self::LOGRESP_VERIFIED,
            'YC2UTC-9>APDR16:!0748.00S/11022.00E>First',
            'YC2UTC>APRS::YB0ABC   :Second',
            'YC2UTC-9>APDR16:!0748.00S/11022.00E>Third',
        ]);

        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->connect();

        /** @var list<Packet> $received */
        $received = [];

        $client->run(function (Packet $packet) use (&$received, $client): void {
            $received[] = $packet;

            if (count($received) === 2) {
                $client->stop();
            }
        });

        self::assertCount(2, $received);
        self::assertInstanceOf(PositionPacket::class, $received[0]);
        self::assertInstanceOf(MessagePacket::class, $received[1]);
    }

    public function testRunRoutesMalformedPacketsWithoutStopping(): void
    {
        $connection = new FakeConnection([
            self::BANNER,
            self::LOGRESP_VERIFIED,
            'this line is not a packet',
            'YC2UTC-9>APDR16:!0748.00S/11022.00E>Good',
        ]);

        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->connect();

        $malformed = [];
        $good = 0;

        $client->run(
            function (Packet $packet) use (&$good, $client): void {
                ++$good;
                $client->stop();
            },
            function (ParseException $e, string $line) use (&$malformed): void {
                $malformed[] = $line;
            },
        );

        self::assertSame(['this line is not a packet'], $malformed);
        self::assertSame(1, $good);
    }

    public function testRunCallsIdleHandlerOnTimeout(): void
    {
        $connection = new FakeConnection([
            self::BANNER,
            self::LOGRESP_VERIFIED,
            null,
            null,
            'YC2UTC-9>APDR16:!0748.00S/11022.00E>Finally',
        ]);

        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->connect();

        $idle = 0;

        $client->run(
            function (Packet $packet) use ($client): void {
                $client->stop();
            },
            null,
            function () use (&$idle): void {
                ++$idle;
            },
        );

        self::assertSame(2, $idle);
    }

    public function testRunPropagatesDisconnection(): void
    {
        $connection = new FakeConnection([self::BANNER, self::LOGRESP_VERIFIED]);
        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->connect();

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessageMatches('/closed by the peer/');

        $client->run(static function (Packet $packet): void {
        });
    }

    public function testReadOnlyClientRefusesToSend(): void
    {
        $connection = new FakeConnection([self::BANNER, self::LOGRESP_VERIFIED]);
        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->connect();

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessageMatches('/read-only/');

        $client->send('YC2UTC>APRS:>hello');
    }

    public function testAuthenticatedClientSendsRawAndTypedPackets(): void
    {
        $connection = new FakeConnection([
            self::BANNER,
            '# logresp YC2UTC verified, server T2SYDNEY',
            'YC2UTC-9>APDR16:!0748.00S/11022.00E>Beacon',
        ]);

        $client = new AprsIsClient(ClientOptions::authenticated('YC2UTC'), $connection);
        $client->connect();

        $client->send('YC2UTC>APRS:>Raw status');
        self::assertSame('YC2UTC>APRS:>Raw status', $connection->lastWrite());

        $packet = $client->readPacket();
        self::assertInstanceOf(Packet::class, $packet);

        $client->send($packet);
        self::assertSame('YC2UTC-9>APDR16:!0748.00S/11022.00E>Beacon', $connection->lastWrite());
    }

    public function testSendRejectsEmptyPacket(): void
    {
        $connection = new FakeConnection([self::BANNER, self::LOGRESP_VERIFIED]);
        $client = new AprsIsClient(ClientOptions::authenticated('YC2UTC'), $connection);
        $client->connect();

        $this->expectException(\InvalidArgumentException::class);

        $client->send('   ');
    }

    public function testCloseResetsState(): void
    {
        $connection = new FakeConnection([self::BANNER, self::LOGRESP_VERIFIED]);
        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);
        $client->connect();

        self::assertTrue($client->isConnected());

        $client->close();

        self::assertFalse($client->isConnected());
        self::assertFalse($client->isLoggedIn());
        self::assertFalse($client->isVerified());
        self::assertSame(1, $connection->closeCalls);
    }

    public function testConnectFailurePropagates(): void
    {
        $connection = new FakeConnection([], failToConnect: true);
        $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC'), $connection);

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessageMatches('/Could not connect/');

        $client->connect();
    }
}
