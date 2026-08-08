<?php

declare(strict_types=1);

namespace Aprs\Tests\Value;

use Aprs\Exception\ParseException;
use Aprs\Value\Digipeater;
use Aprs\Value\Path;
use PHPUnit\Framework\TestCase;

final class PathTest extends TestCase
{
    public function testParsesSimplePath(): void
    {
        $path = Path::fromString('WIDE1-1,WIDE2-1');

        self::assertCount(2, $path);
        self::assertSame('WIDE1-1', $path->hops[0]->call);
        self::assertFalse($path->hops[0]->used);
        self::assertSame('WIDE1-1,WIDE2-1', $path->toString());
    }

    public function testEmptyPath(): void
    {
        $path = Path::fromString('');

        self::assertTrue($path->isEmpty());
        self::assertCount(0, $path);
        self::assertSame('', $path->toString());
        self::assertNull($path->lastUsed());
    }

    public function testTracksUsedHops(): void
    {
        $path = Path::fromString('YB0X-1*,WIDE2-1');

        self::assertTrue($path->hops[0]->used);
        self::assertCount(1, $path->used());
        self::assertCount(1, $path->unused());
        self::assertSame('YB0X-1', $path->lastUsed()?->call);
        self::assertSame('YB0X-1*,WIDE2-1', $path->toString());
    }

    public function testRecognisesAliasesAndQConstructs(): void
    {
        $path = Path::fromString('WIDE1-1,qAR,T2SYDNEY');

        self::assertTrue($path->hops[0]->isAlias());
        self::assertTrue($path->hops[1]->isQConstruct());
        self::assertFalse($path->hops[2]->isQConstruct());
        self::assertTrue($path->hasQConstruct());
    }

    public function testHopConvertsToCallsignWhenValid(): void
    {
        self::assertSame('YB0X-1', Digipeater::fromString('YB0X-1*')->toCallsign()?->toString());
        self::assertNull(Digipeater::fromString('T2SYDNEY')->toCallsign());
    }

    public function testMarkUsedIsImmutable(): void
    {
        $hop = Digipeater::fromString('WIDE2-1');
        $used = $hop->markUsed();

        self::assertFalse($hop->used);
        self::assertTrue($used->used);
        self::assertSame('WIDE2-1*', $used->toString());
    }

    public function testWithAppendsImmutably(): void
    {
        $path = Path::fromString('WIDE1-1');
        $extended = $path->with(Digipeater::fromString('WIDE2-1'));

        self::assertCount(1, $path);
        self::assertCount(2, $extended);
    }

    public function testRejectsEmptyElement(): void
    {
        $this->expectException(ParseException::class);

        Path::fromString('WIDE1-1,,WIDE2-1');
    }

    public function testIsIterable(): void
    {
        $calls = [];

        foreach (Path::fromString('A,B,C') as $hop) {
            $calls[] = $hop->call;
        }

        self::assertSame(['A', 'B', 'C'], $calls);
    }
}
