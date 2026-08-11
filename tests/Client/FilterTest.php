<?php

declare(strict_types=1);

namespace Aprs\Tests\Client;

use Aprs\Client\Filter;
use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use PHPUnit\Framework\TestCase;

final class FilterTest extends TestCase
{
    public function testEmptyFilter(): void
    {
        $filter = Filter::create();

        self::assertTrue($filter->isEmpty());
        self::assertSame('', $filter->toString());
    }

    public function testRange(): void
    {
        self::assertSame('r/-7.8/110.37/100', Filter::create()->range(-7.8, 110.37, 100)->toString());
    }

    public function testWithinUsesCoordinate(): void
    {
        $filter = Filter::create()->within(new Coordinate(-7.8, 110.37), 50);

        self::assertSame('r/-7.8/110.37/50', $filter->toString());
    }

    public function testArea(): void
    {
        self::assertSame('a/-6/105/-9/115', Filter::create()->area(-6, 105, -9, 115)->toString());
    }

    public function testBudlistAcceptsStringsAndCallsigns(): void
    {
        $filter = Filter::create()->budlist('yc2utc-9', Callsign::fromString('YB0ABC'), 'YD1*');

        self::assertSame('b/YC2UTC-9/YB0ABC/YD1*', $filter->toString());
    }

    public function testPrefixAndObjectAndDigipeater(): void
    {
        self::assertSame('p/YC/YD', Filter::create()->prefix('YC', 'YD')->toString());
        self::assertSame('o/NET*', Filter::create()->object('NET*')->toString());
        self::assertSame('d/YB0X-1', Filter::create()->digipeater('YB0X-1')->toString());
        self::assertSame('e/YC2UTC', Filter::create()->entryStation('YC2UTC')->toString());
        self::assertSame('g/YC2UTC', Filter::create()->group('YC2UTC')->toString());
    }

    public function testType(): void
    {
        self::assertSame('t/poimq', Filter::create()->type('poimq')->toString());
        self::assertSame('t/w', Filter::create()->type('W')->toString());
    }

    public function testSymbol(): void
    {
        self::assertSame('s/>', Filter::create()->symbol('>')->toString());
        self::assertSame('s/>/#', Filter::create()->symbol('>', '#')->toString());
        self::assertSame('s//#/A', Filter::create()->symbol('', '#', 'A')->toString());
    }

    public function testMyRangeAndFriendRange(): void
    {
        self::assertSame('m/25', Filter::create()->myRange(25)->toString());
        self::assertSame('f/YB0ABC/50', Filter::create()->friendRange('YB0ABC', 50)->toString());
    }

    public function testRawClause(): void
    {
        self::assertSame('u/APDR16', Filter::create()->raw(' u/APDR16 ')->toString());
    }

    public function testClausesCombineWithSpaces(): void
    {
        $filter = Filter::create()
            ->range(-7.8, 110.37, 100)
            ->budlist('YC2UTC*')
            ->type('poimq');

        self::assertSame('r/-7.8/110.37/100 b/YC2UTC* t/poimq', $filter->toString());
        self::assertCount(3, $filter->clauses());
        self::assertFalse($filter->isEmpty());
    }

    public function testIsImmutable(): void
    {
        $base = Filter::create()->range(-7.8, 110.37, 100);
        $extended = $base->type('p');

        self::assertSame('r/-7.8/110.37/100', $base->toString());
        self::assertSame('r/-7.8/110.37/100 t/p', $extended->toString());
    }

    public function testFormatsNumbersWithoutTrailingZeros(): void
    {
        self::assertSame('r/0/0/1', Filter::create()->range(0.0, 0.0, 1.0)->toString());
        self::assertSame('r/-7.123456/110/1.5', Filter::create()->range(-7.123456, 110.0, 1.5)->toString());
    }

    public function testRejectsInvalidLatitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->range(-91, 110, 10);
    }

    public function testRejectsInvalidLongitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->range(-7, 181, 10);
    }

    public function testRejectsNonPositiveDistance(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->range(-7.8, 110.37, 0);
    }

    public function testRejectsInvertedArea(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->area(-9, 105, -6, 115);
    }

    public function testRejectsUnknownTypeLetter(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->type('pxq');
    }

    public function testRejectsEmptyType(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->type('  ');
    }

    public function testRejectsInvalidCallsignPattern(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->budlist('YC2UTC/9');
    }

    public function testRejectsEmptyBudlist(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->budlist();
    }

    public function testRejectsEmptyRawClause(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Filter::create()->raw('   ');
    }
}
