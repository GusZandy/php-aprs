<?php

declare(strict_types=1);

namespace Aprs\Tests\Value;

use Aprs\Exception\ParseException;
use Aprs\Value\Coordinate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CoordinateTest extends TestCase
{
    public function testDecodesNorthEast(): void
    {
        $coordinate = Coordinate::fromAprs('4903.50N', '07201.75E');

        // 49 + 3.50/60 and 72 + 1.75/60
        self::assertEqualsWithDelta(49.058333, $coordinate->latitude, 1e-6);
        self::assertEqualsWithDelta(72.029167, $coordinate->longitude, 1e-6);
        self::assertSame(0, $coordinate->ambiguity);
    }

    public function testDecodesSouthWest(): void
    {
        $coordinate = Coordinate::fromAprs('0748.00S', '11022.00W');

        self::assertEqualsWithDelta(-7.8, $coordinate->latitude, 1e-6);
        self::assertEqualsWithDelta(-110.366667, $coordinate->longitude, 1e-6);
    }

    public function testRoundTripsThroughAprsText(): void
    {
        $coordinate = Coordinate::fromAprs('4903.50N', '07201.75W');

        self::assertSame('4903.50N', $coordinate->toAprsLatitude());
        self::assertSame('07201.75W', $coordinate->toAprsLongitude());
    }

    /**
     * Each ambiguity level should report the centre of the ambiguous area and
     * re-encode to exactly the digits that were received.
     */
    #[DataProvider('ambiguousPositions')]
    public function testAmbiguityIsDecodedAndReEncoded(string $latitude, int $expectedAmbiguity, float $expectedDegrees): void
    {
        $coordinate = Coordinate::fromAprs($latitude, '07201.75W');

        self::assertSame($expectedAmbiguity, $coordinate->ambiguity);
        self::assertEqualsWithDelta($expectedDegrees, $coordinate->latitude, 1e-6);
        self::assertSame($latitude, $coordinate->toAprsLatitude());
    }

    /**
     * @return iterable<string, array{string, int, float}>
     */
    public static function ambiguousPositions(): iterable
    {
        // 49 03.50 exactly
        yield 'none' => ['4903.50N', 0, 49.058333];
        // 49 03.5_ -> centre 49 03.55
        yield 'one digit' => ['4903.5 N', 1, 49.059167];
        // 49 03.__ -> centre 49 03.50
        yield 'two digits' => ['4903.  N', 2, 49.058333];
        // 49 0_.__ -> centre 49 05.00
        yield 'three digits' => ['490 .  N', 3, 49.083333];
        // 49 __.__ -> centre 49 30.00
        yield 'four digits' => ['49  .  N', 4, 49.5];
    }

    public function testRejectsNonContiguousAmbiguity(): void
    {
        $this->expectException(ParseException::class);

        Coordinate::fromAprs('490 .5 N', '07201.75W');
    }

    #[DataProvider('malformedFields')]
    public function testRejectsMalformedFields(string $latitude, string $longitude): void
    {
        $this->expectException(ParseException::class);

        Coordinate::fromAprs($latitude, $longitude);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedFields(): iterable
    {
        yield 'short latitude' => ['4903.5N', '07201.75W'];
        yield 'bad hemisphere' => ['4903.50X', '07201.75W'];
        yield 'longitude given as latitude' => ['07201.75W', '07201.75W'];
        yield 'minutes over 60' => ['4963.50N', '07201.75W'];
        yield 'missing decimal point' => ['490350.N', '07201.75W'];
    }

    public function testRejectsOutOfRangeConstruction(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Coordinate(91.0, 0.0);
    }

    public function testDistanceAndBearing(): void
    {
        $jakarta = new Coordinate(-6.2088, 106.8456);
        $yogyakarta = new Coordinate(-7.7956, 110.3695);

        // Great-circle distance is roughly 430 km, bearing roughly east-south-east.
        self::assertEqualsWithDelta(430.0, $jakarta->distanceTo($yogyakarta), 15.0);
        self::assertEqualsWithDelta(114.0, $jakarta->bearingTo($yogyakarta), 5.0);
        self::assertEqualsWithDelta(0.0, $jakarta->distanceTo($jakarta), 1e-9);
    }
}
