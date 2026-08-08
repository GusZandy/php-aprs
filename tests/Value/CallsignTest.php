<?php

declare(strict_types=1);

namespace Aprs\Tests\Value;

use Aprs\Exception\InvalidCallsignException;
use Aprs\Value\Callsign;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CallsignTest extends TestCase
{
    public function testParsesBaseCallsignWithoutSsid(): void
    {
        $callsign = Callsign::fromString('YC2UTC');

        self::assertSame('YC2UTC', $callsign->base);
        self::assertSame(0, $callsign->ssid);
        self::assertFalse($callsign->hasSsid());
        self::assertSame('YC2UTC', $callsign->toString());
    }

    public function testParsesCallsignWithSsid(): void
    {
        $callsign = Callsign::fromString('YC2UTC-9');

        self::assertSame('YC2UTC', $callsign->base);
        self::assertSame(9, $callsign->ssid);
        self::assertTrue($callsign->hasSsid());
        self::assertSame('YC2UTC-9', (string) $callsign);
    }

    public function testUpperCasesAndTrims(): void
    {
        self::assertSame('YC2UTC-1', Callsign::fromString('  yc2utc-1 ')->toString());
    }

    public function testWithoutSsidStripsTheSsid(): void
    {
        self::assertSame('YC2UTC', Callsign::fromString('YC2UTC-15')->withoutSsid()->toString());
    }

    public function testEqualityComparesSsidButIsSameStationDoesNot(): void
    {
        $a = Callsign::fromString('YC2UTC-9');
        $b = Callsign::fromString('YC2UTC-7');

        self::assertFalse($a->equals($b));
        self::assertTrue($a->isSameStation($b));
        self::assertTrue($a->equals(Callsign::fromString('YC2UTC-9')));
    }

    #[DataProvider('invalidCallsigns')]
    public function testRejectsInvalidCallsigns(string $input): void
    {
        $this->expectException(InvalidCallsignException::class);

        Callsign::fromString($input);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCallsigns(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => ['ABCDEFG'];
        yield 'ssid out of range' => ['YC2UTC-16'];
        yield 'non numeric ssid' => ['YC2UTC-A'];
        yield 'empty ssid' => ['YC2UTC-'];
        yield 'punctuation' => ['YC2/UTC'];
    }

    public function testTryFromStringReturnsNullOnFailure(): void
    {
        self::assertNull(Callsign::tryFromString('not a callsign'));
        self::assertNotNull(Callsign::tryFromString('APRS'));
    }
}
