<?php

declare(strict_types=1);

namespace Aprs\Tests\Codec;

use Aprs\Codec\Base91;
use Aprs\Exception\EncodeException;
use Aprs\Exception\ParseException;
use PHPUnit\Framework\TestCase;

final class Base91Test extends TestCase
{
    public function testDecodesKnownValues(): void
    {
        self::assertSame(0, Base91::decode('!'));
        self::assertSame(90, Base91::decode('{'));
        self::assertSame(0, Base91::decode('!!!!'));
        // '.'=46 '('=40 'M'=77 '4'=52 -> 13,7,44,19
        self::assertSame(13 * 91 ** 3 + 7 * 91 ** 2 + 44 * 91 + 19, Base91::decode('.(M4'));
    }

    public function testEncodesToFixedWidth(): void
    {
        self::assertSame('!!!!', Base91::encode(0, 4));
        self::assertSame('!!!"', Base91::encode(1, 4));
        self::assertSame('{{{{', Base91::encode(91 ** 4 - 1, 4));
    }

    public function testEncodeDecodeRoundTrip(): void
    {
        foreach ([0, 1, 90, 91, 8280, 8281, 753570, 753571, 9858413, 30651086, 91 ** 4 - 1] as $value) {
            self::assertSame($value, Base91::decode(Base91::encode($value, 4)), sprintf('value %d', $value));
        }
    }

    public function testRoundTripsEveryThreeDigitValue(): void
    {
        for ($value = 0; $value < 91 ** 3; $value += 997) {
            self::assertSame($value, Base91::decode(Base91::encode($value, 3)));
        }
    }

    public function testIsValid(): void
    {
        self::assertTrue(Base91::isValid('.(M4'));
        self::assertTrue(Base91::isValid('!{'));
        self::assertFalse(Base91::isValid(''));
        self::assertFalse(Base91::isValid(' '));
        self::assertFalse(Base91::isValid('|'));
        self::assertFalse(Base91::isValid("\x7F"));
    }

    public function testRejectsInvalidDigits(): void
    {
        $this->expectException(ParseException::class);

        Base91::decode('ab|c');
    }

    public function testRejectsEmptyInput(): void
    {
        $this->expectException(ParseException::class);

        Base91::decode('');
    }

    public function testRejectsValueThatDoesNotFit(): void
    {
        $this->expectException(EncodeException::class);

        Base91::encode(91 ** 4, 4);
    }

    public function testRejectsNegativeValue(): void
    {
        $this->expectException(EncodeException::class);

        Base91::encode(-1, 4);
    }
}
