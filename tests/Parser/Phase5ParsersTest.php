<?php

declare(strict_types=1);

namespace Aprs\Tests\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\ObjectPacket;
use Aprs\Packet\PositionPacket;
use Aprs\Packet\StatusPacket;
use Aprs\Packet\TelemetryPacket;
use Aprs\Packet\WeatherPacket;
use Aprs\Parser\PacketParser;
use PHPUnit\Framework\TestCase;

final class Phase5ParsersTest extends TestCase
{
    private PacketParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PacketParser();
    }

    // ------------------------------------------------------------------ status

    public function testPlainStatus(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:>Just a status report');
        self::assertInstanceOf(StatusPacket::class, $packet);

        self::assertSame('Just a status report', $packet->text);
        self::assertNull($packet->timestamp);
        self::assertFalse($packet->hasMaidenhead());
    }

    public function testStatusWithTimestamp(): void
    {
        $reference = new \DateTimeImmutable('2026-08-09 23:59:00', new \DateTimeZone('UTC'));
        $parser = new PacketParser([new \Aprs\Parser\StatusParser(new \Aprs\Parser\TimestampParser(), $reference)]);

        $packet = $parser->parse('YC2UTC>APZPHP:>092345zNet tonight');
        self::assertInstanceOf(StatusPacket::class, $packet);

        self::assertSame('2026-08-09T23:45:00+00:00', $packet->timestamp?->format(\DATE_ATOM));
        self::assertSame('Net tonight', $packet->text);
    }

    public function testStatusWithMaidenheadAndSymbol(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:>IO91SX/- Home QTH');
        self::assertInstanceOf(StatusPacket::class, $packet);

        self::assertSame('IO91SX', $packet->maidenhead);
        self::assertSame('/', $packet->symbolTable);
        self::assertSame('-', $packet->symbolCode);
        self::assertSame('Home QTH', $packet->text);
    }

    public function testMaidenheadCentre(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:>IO91/- Reading');
        self::assertInstanceOf(StatusPacket::class, $packet);

        // IO91 is the London/Reading square: roughly 51.5 N, 1 W.
        [$latitude, $longitude] = $packet->maidenheadCentre();
        self::assertEqualsWithDelta(51.5, $latitude, 0.01);
        self::assertEqualsWithDelta(-1.0, $longitude, 0.01);
    }

    public function testStatusWithoutMaidenheadReturnsNullCentre(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:>Plain text');
        self::assertInstanceOf(StatusPacket::class, $packet);

        self::assertNull($packet->maidenheadCentre());
    }

    // ----------------------------------------------------------------- weather

    /**
     * Expected values are those aprslib publishes for this packet.
     */
    public function testPositionlessWeatherReport(): void
    {
        $raw = 'YC2UTC>APZPHP:_10090556c220s004g005t077r000p000P000h50b09900wRSW';
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(WeatherPacket::class, $packet);

        $weather = $packet->weather;
        self::assertSame(220, $weather->windDirection);
        self::assertSame(4, $weather->windSpeedMph);
        self::assertSame(5, $weather->windGustMph);
        self::assertSame(77, $weather->temperatureF);
        self::assertSame(50, $weather->humidity);
        self::assertEqualsWithDelta(990.0, $weather->pressureMillibars, 1e-9);
        self::assertSame('wRSW', $packet->comment);
    }

    public function testWeatherUnitConversionsMatchTheReference(): void
    {
        $raw = 'YC2UTC>APZPHP:_10090556c220s004g005t077r000p000P000h50b09900wRSW';
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(WeatherPacket::class, $packet);

        self::assertEqualsWithDelta(25.0, $packet->weather->temperatureC(), 1e-4);
        self::assertEqualsWithDelta(1.78816, $packet->weather->windSpeedMs(), 1e-5);
        self::assertEqualsWithDelta(2.2352, $packet->weather->windGustMs(), 1e-5);
        self::assertEqualsWithDelta(0.0, $packet->weather->rain1hMm(), 1e-9);
    }

    public function testWeatherCarriedInAPositionReport(): void
    {
        $raw = 'YC2UTC>APZPHP:=4903.50N/07201.75W_225/000g000t050r000p001...h00b10138dU2k';
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertTrue($packet->hasWeather());
        self::assertSame('_', $packet->symbolCode);
        // For a weather station the extension slot is wind, not course/speed.
        self::assertNull($packet->course);
        self::assertNull($packet->speed);
        self::assertSame(225, $packet->weather->windDirection);
        self::assertSame(0, $packet->weather->windSpeedMph);
        self::assertEqualsWithDelta(10.0, $packet->weather->temperatureC(), 1e-4);
        self::assertEqualsWithDelta(0.254, $packet->weather->rain24hMm(), 1e-4);
        self::assertSame(100, $packet->weather->humidity);
        self::assertEqualsWithDelta(1013.8, $packet->weather->pressureMillibars, 1e-9);
        self::assertSame('...dU2k', $packet->comment);
    }

    public function testNegativeTemperature(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:_10090556t-05');
        self::assertInstanceOf(WeatherPacket::class, $packet);

        self::assertSame(-5, $packet->weather->temperatureF);
        self::assertEqualsWithDelta(-20.5556, $packet->weather->temperatureC(), 1e-3);
    }

    public function testLuminosityAboveOneThousand(): void
    {
        $low = $this->parser->parse('YC2UTC>APZPHP:_10090556L050');
        $high = $this->parser->parse('YC2UTC>APZPHP:_10090556l050');
        self::assertInstanceOf(WeatherPacket::class, $low);
        self::assertInstanceOf(WeatherPacket::class, $high);

        self::assertSame(50, $low->weather->luminosity);
        self::assertSame(1050, $high->weather->luminosity);
    }

    public function testMalformedWeatherTimestampThrows(): void
    {
        $this->expectException(ParseException::class);

        $this->parser->parse('YC2UTC>APZPHP:_abcdefghc220');
    }

    // ------------------------------------------------------------ object/item

    public function testObjectReport(): void
    {
        $raw = 'YC2UTC>APZPHP:;LEADER   *092345z4903.50N/07201.75W>088/036';
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(ObjectPacket::class, $packet);

        self::assertSame('LEADER', $packet->name);
        self::assertTrue($packet->alive);
        self::assertFalse($packet->isItem);
        self::assertEqualsWithDelta(49.05833333, $packet->latitude(), 1e-6);
        self::assertEqualsWithDelta(-72.02916667, $packet->longitude(), 1e-6);
        self::assertSame(88, $packet->course);
        self::assertEqualsWithDelta(36.0, $packet->speed, 1e-9);
        self::assertNotNull($packet->timestamp);
    }

    public function testKilledObject(): void
    {
        $raw = 'YC2UTC>APZPHP:;LEADER   _092345z4903.50N/07201.75W>';
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(ObjectPacket::class, $packet);

        self::assertFalse($packet->alive);
        self::assertTrue($packet->isKilled());
    }

    public function testItemReport(): void
    {
        $raw = 'YC2UTC>APZPHP:)AID#2!4903.50N/07201.75WAHazard ahead';
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(ObjectPacket::class, $packet);

        self::assertSame('AID#2', $packet->name);
        self::assertTrue($packet->alive);
        self::assertTrue($packet->isItem);
        self::assertNull($packet->timestamp);
        self::assertSame('A', $packet->symbolCode);
        self::assertSame('Hazard ahead', $packet->comment);
    }

    public function testKilledItem(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:)AID#2_4903.50N/07201.75WA');
        self::assertInstanceOf(ObjectPacket::class, $packet);

        self::assertTrue($packet->isKilled());
    }

    public function testCompressedObject(): void
    {
        $raw = 'YC2UTC>APZPHP:;LEADER   *092345z/5L!!<*e7> sTCompressed';
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(ObjectPacket::class, $packet);

        self::assertTrue($packet->compressed);
        self::assertSame('LEADER', $packet->name);
        self::assertSame('Compressed', $packet->comment);
    }

    public function testObjectWithBadFlagThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessageMatches('/live\/killed flag/');

        $this->parser->parse('YC2UTC>APZPHP:;LEADER   X092345z4903.50N/07201.75W>');
    }

    public function testItemWithTooShortNameThrows(): void
    {
        $this->expectException(ParseException::class);

        $this->parser->parse('YC2UTC>APZPHP:)AB!4903.50N/07201.75WA');
    }

    // --------------------------------------------------------------- telemetry

    public function testTelemetryReport(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:T#005,199,000,255,073,123,01101001');
        self::assertInstanceOf(TelemetryPacket::class, $packet);

        self::assertSame('005', $packet->sequence);
        self::assertSame(5, $packet->sequenceNumber());
        self::assertSame([199.0, 0.0, 255.0, 73.0, 123.0], $packet->analog);
        self::assertSame('01101001', $packet->digital);
        self::assertEqualsWithDelta(199.0, $packet->channel(1), 1e-9);
        self::assertEqualsWithDelta(123.0, $packet->channel(5), 1e-9);
        self::assertNull($packet->channel(6));
    }

    public function testTelemetryBits(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:T#005,199,000,255,073,123,01101001');
        self::assertInstanceOf(TelemetryPacket::class, $packet);

        // 01101001
        self::assertFalse($packet->bit(1));
        self::assertTrue($packet->bit(2));
        self::assertFalse($packet->bit(4));
        self::assertTrue($packet->bit(8));
        self::assertNull($packet->bit(9));
        self::assertSame([false, true, true, false, true, false, false, true], $packet->bits());
    }

    public function testTelemetryWithNonNumericSequence(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:T#MIC,199,000,255,073,123,01101001');
        self::assertInstanceOf(TelemetryPacket::class, $packet);

        self::assertSame('MIC', $packet->sequence);
        self::assertNull($packet->sequenceNumber());
        self::assertSame([199.0, 0.0, 255.0, 73.0, 123.0], $packet->analog);
    }

    public function testTelemetryWithFewerChannels(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:T#005,199,000');
        self::assertInstanceOf(TelemetryPacket::class, $packet);

        self::assertSame([199.0, 0.0], $packet->analog);
        self::assertSame('00000000', $packet->digital);
    }

    public function testTelemetryWithoutHashIsAccepted(): void
    {
        $packet = $this->parser->parse('YC2UTC>APZPHP:T005,199,000,255,073,123,01101001');
        self::assertInstanceOf(TelemetryPacket::class, $packet);

        self::assertSame('005', $packet->sequence);
    }

    public function testEmptyTelemetryThrows(): void
    {
        $this->expectException(ParseException::class);

        $this->parser->parse('YC2UTC>APZPHP:T#');
    }
}
