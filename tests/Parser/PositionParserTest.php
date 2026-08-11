<?php

declare(strict_types=1);

namespace Aprs\Tests\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\PositionPacket;
use Aprs\Parser\PacketParser;
use PHPUnit\Framework\TestCase;

final class PositionParserTest extends TestCase
{
    private PacketParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PacketParser();
    }

    private function parsePosition(string $raw): PositionPacket
    {
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(PositionPacket::class, $packet);

        return $packet;
    }

    public function testParsesUncompressedPositionWithoutTimestamp(): void
    {
        $packet = $this->parsePosition('YC2UTC-9>APDR16,WIDE1-1:!0748.00S/11022.00E>Mobile in Yogyakarta');

        self::assertEqualsWithDelta(-7.8, $packet->latitude(), 1e-6);
        self::assertEqualsWithDelta(110.366667, $packet->longitude(), 1e-6);
        self::assertSame('/', $packet->symbolTable);
        self::assertSame('>', $packet->symbolCode);
        self::assertSame('Mobile in Yogyakarta', $packet->comment);
        self::assertNull($packet->timestamp);
        self::assertFalse($packet->messagingCapable);
        self::assertNull($packet->course);
        self::assertNull($packet->speed);
    }

    public function testMessagingCapableIdentifier(): void
    {
        $packet = $this->parsePosition('YC2UTC>APRS:=0748.00S/11022.00E-Home station');

        self::assertTrue($packet->messagingCapable);
        self::assertSame('-', $packet->symbolCode);
        self::assertSame('Home station', $packet->comment);
    }

    public function testParsesCourseSpeedAndAltitude(): void
    {
        $packet = $this->parsePosition('YC2UTC-9>APDR16:!0748.00S/11022.00E>088/036/A=000123Driving');

        self::assertSame(88, $packet->course);
        self::assertEqualsWithDelta(36.0, $packet->speed, 1e-9);
        self::assertEqualsWithDelta(66.672, $packet->speedKmh(), 1e-3);
        self::assertTrue($packet->isMoving());
        self::assertSame(123, $packet->altitudeFeet);
        self::assertEqualsWithDelta(37.4904, $packet->altitudeMeters(), 1e-4);
        self::assertSame('Driving', $packet->comment);
    }

    public function testZeroCourseMeansUnknown(): void
    {
        $packet = $this->parsePosition('YC2UTC-9>APDR16:!0748.00S/11022.00E>000/000Stopped');

        self::assertNull($packet->course);
        self::assertEqualsWithDelta(0.0, $packet->speed, 1e-9);
        self::assertFalse($packet->isMoving());
        self::assertSame('Stopped', $packet->comment);
    }

    public function testParsesPhgExtension(): void
    {
        $packet = $this->parsePosition('YC2UTC>APRS:!0748.00S/11022.00E#PHG5132Digipeater');

        self::assertSame('5132', $packet->phg);
        self::assertNull($packet->rangeMiles);
        self::assertSame('Digipeater', $packet->comment);
    }

    public function testParsesRangeExtension(): void
    {
        $packet = $this->parsePosition('YC2UTC>APRS:!0748.00S/11022.00E#RNG0050Fill-in');

        self::assertEqualsWithDelta(50.0, $packet->rangeMiles, 1e-9);
        self::assertSame('Fill-in', $packet->comment);
    }

    public function testParsesTimestampedPosition(): void
    {
        $reference = new \DateTimeImmutable('2026-08-09 23:59:00', new \DateTimeZone('UTC'));
        $parser = new PacketParser([
            new \Aprs\Parser\PositionParser(new \Aprs\Parser\TimestampParser(), $reference),
        ]);

        $packet = $parser->parse('YC2UTC>APRS:@092345z0748.00S/11022.00E>Beacon');
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertNotNull($packet->timestamp);
        self::assertSame('2026-08-09T23:45:00+00:00', $packet->timestamp->format(\DATE_ATOM));
        self::assertTrue($packet->messagingCapable);
        self::assertSame('Beacon', $packet->comment);
    }

    public function testTimestampRollsBackToPreviousMonth(): void
    {
        $reference = new \DateTimeImmutable('2026-08-02 10:00:00', new \DateTimeZone('UTC'));
        $parser = new PacketParser([
            new \Aprs\Parser\PositionParser(new \Aprs\Parser\TimestampParser(), $reference),
        ]);

        $packet = $parser->parse('YC2UTC>APRS:@302345z0748.00S/11022.00E>Late');
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertSame('2026-07-30T23:45:00+00:00', $packet->timestamp?->format(\DATE_ATOM));
    }

    public function testPreservesPositionAmbiguity(): void
    {
        $packet = $this->parsePosition('YC2UTC>APRS:!0748.  S/11022.  E>Fuzzy');

        self::assertSame(2, $packet->coordinate->ambiguity);
        self::assertSame('0748.  S', $packet->coordinate->toAprsLatitude());
    }

    /**
     * Compressed positions were rejected in the first release of the parser
     * and are now decoded. This guards the handover: a compressed body must
     * reach the compressed path rather than being misread as uncompressed.
     */
    public function testCompressedPositionIsDecodedNotRejected(): void
    {
        $packet = $this->parsePosition('YC2UTC>APRS:!/5L!!<*e7> sT');

        self::assertTrue($packet->compressed);
        self::assertEqualsWithDelta(49.5, $packet->latitude(), 1e-4);
        self::assertSame('/', $packet->symbolTable);
        self::assertSame('>', $packet->symbolCode);
    }

    public function testTruncatedPositionThrows(): void
    {
        $this->expectException(ParseException::class);

        $this->parser->parse('YC2UTC>APRS:!0748.00S/110');
    }

    public function testBadTimestampThrows(): void
    {
        $this->expectException(ParseException::class);

        $this->parser->parse('YC2UTC>APRS:@992345z0748.00S/11022.00E>');
    }
}
