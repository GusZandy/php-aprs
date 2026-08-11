<?php

declare(strict_types=1);

namespace Aprs\Tests\Client;

use Aprs\Client\ClientOptions;
use Aprs\Client\Filter;
use Aprs\Client\Passcode;
use PHPUnit\Framework\TestCase;

final class ClientOptionsTest extends TestCase
{
    public function testReadOnlyDefaults(): void
    {
        $options = ClientOptions::readOnly('YC2UTC-9');

        self::assertTrue($options->isReadOnly());
        self::assertSame(Passcode::READ_ONLY, $options->passcode);
        self::assertSame('rotate.aprs2.net', $options->host);
        self::assertSame(14580, $options->port);
    }

    public function testAuthenticatedDerivesPasscodeFromBaseCallsign(): void
    {
        $options = ClientOptions::authenticated('YC2UTC-9');

        self::assertFalse($options->isReadOnly());
        self::assertSame(19639, $options->passcode);
    }

    public function testLoginLineWithoutFilter(): void
    {
        $options = ClientOptions::readOnly('YC2UTC-9');

        self::assertSame('user YC2UTC-9 pass -1 vers php-aprs 0.1', $options->loginLine());
    }

    public function testLoginLineWithFilter(): void
    {
        $options = ClientOptions::readOnly('YC2UTC', Filter::create()->range(-7.8, 110.37, 100)->type('poimq'));

        self::assertSame(
            'user YC2UTC pass -1 vers php-aprs 0.1 filter r/-7.8/110.37/100 t/poimq',
            $options->loginLine(),
        );
    }

    public function testLoginLineOmitsAnEmptyFilter(): void
    {
        $options = ClientOptions::readOnly('YC2UTC', Filter::create());

        self::assertSame('user YC2UTC pass -1 vers php-aprs 0.1', $options->loginLine());
    }

    public function testLoginLineUsesCustomSoftware(): void
    {
        $options = ClientOptions::readOnly('YC2UTC')->withSoftware('my-tracker', '2.1');

        self::assertSame('user YC2UTC pass -1 vers my-tracker 2.1', $options->loginLine());
    }

    public function testWithServerAndWithFilterAreImmutable(): void
    {
        $base = ClientOptions::readOnly('YC2UTC');
        $moved = $base->withServer('asia.aprs2.net', 14579);
        $filtered = $base->withFilter(Filter::create()->myRange(30));

        self::assertSame('rotate.aprs2.net', $base->host);
        self::assertNull($base->filter);
        self::assertSame('asia.aprs2.net', $moved->host);
        self::assertSame(14579, $moved->port);
        self::assertSame('m/30', (string) $filtered->filter);
    }

    public function testRejectsInvalidPort(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ClientOptions::readOnly('YC2UTC')->withServer('example.org', 0);
    }

    public function testRejectsSoftwareNameWithWhitespace(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ClientOptions::readOnly('YC2UTC')->withSoftware('my tracker', '1.0');
    }
}
