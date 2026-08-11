<?php

declare(strict_types=1);

namespace Aprs\Tests\Client;

use Aprs\Client\Passcode;
use Aprs\Value\Callsign;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasscodeTest extends TestCase
{
    /**
     * `N0CALL` -> 13023 is the widely published reference value for this
     * algorithm and pins the implementation to the canonical one.
     */
    public function testKnownReferenceVector(): void
    {
        self::assertSame(13023, Passcode::generate('N0CALL'));
    }

    #[DataProvider('callsigns')]
    public function testGeneratesExpectedPasscode(string $callsign, int $expected): void
    {
        self::assertSame($expected, Passcode::generate($callsign));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function callsigns(): iterable
    {
        yield 'N0CALL' => ['N0CALL', 13023];
        yield 'even length' => ['YC2UTC', 19639];
        yield 'odd length' => ['G0RDH', 11926];
        yield 'four characters' => ['W1AW', 25988];
        yield 'seven characters' => ['VK2XYZ', 20139];
    }

    public function testSsidIsIgnored(): void
    {
        $expected = Passcode::generate('YC2UTC');

        self::assertSame($expected, Passcode::generate('YC2UTC-9'));
        self::assertSame($expected, Passcode::generate('YC2UTC-15'));
        self::assertSame($expected, Passcode::generate(Callsign::fromString('YC2UTC-1')));
    }

    public function testCaseIsIgnored(): void
    {
        self::assertSame(Passcode::generate('YC2UTC'), Passcode::generate('yc2utc'));
    }

    public function testPasscodeIsAlwaysFifteenBits(): void
    {
        foreach (['N0CALL', 'YC2UTC', 'W1AW', 'ZZ9ZZZ', 'A', 'G0RDH'] as $callsign) {
            $passcode = Passcode::generate($callsign);

            self::assertGreaterThanOrEqual(0, $passcode);
            self::assertLessThanOrEqual(0x7FFF, $passcode);
        }
    }

    public function testVerify(): void
    {
        self::assertTrue(Passcode::verify('N0CALL', 13023));
        self::assertFalse(Passcode::verify('N0CALL', 13024));
        self::assertFalse(Passcode::verify('N0CALL', Passcode::READ_ONLY));
    }

    public function testReadOnlyConstant(): void
    {
        self::assertSame(-1, Passcode::READ_ONLY);
    }
}
