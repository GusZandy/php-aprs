<?php

declare(strict_types=1);

namespace Aprs\Tests\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\PositionPacket;
use Aprs\Parser\PacketParser;
use PHPUnit\Framework\TestCase;

final class CompressedPositionTest extends TestCase
{
    /**
     * A real balloon packet. The expected latitude and longitude are the
     * values the reference Python implementation (aprslib) publishes for it,
     * which makes this an independent check rather than a self-consistent one.
     */
    private const REAL_PACKET = 'M0XER-4>APRS64,TF3RPF,WIDE2*,qAR,TF3SUT-2:!/.(M4I^C,O `DXa/A=040849|#B>@"v90!+|';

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

    public function testDecodesRealCompressedPacket(): void
    {
        $packet = $this->parsePosition(self::REAL_PACKET);

        self::assertTrue($packet->compressed);
        self::assertEqualsWithDelta(64.11987367625208, $packet->latitude(), 1e-7);
        self::assertEqualsWithDelta(-19.070654142799384, $packet->longitude(), 1e-7);
        self::assertSame('/', $packet->symbolTable);
        self::assertSame('O', $packet->symbolCode);
        self::assertNull($packet->overlay);
        self::assertTrue($packet->gpsFixCurrent);
    }

    public function testRealPacketHasNoCourseOrSpeed(): void
    {
        $packet = $this->parsePosition(self::REAL_PACKET);

        // The cs field is " `" — a space means "no course, speed or range".
        self::assertNull($packet->course);
        self::assertNull($packet->speed);
        self::assertNull($packet->rangeMiles);
    }

    public function testRealPacketAltitudeComesFromTheCommentExtension(): void
    {
        $packet = $this->parsePosition(self::REAL_PACKET);

        self::assertSame(40849, $packet->altitudeFeet);
        // Base91 telemetry is not decoded until a later phase, so it stays in
        // the comment rather than being silently dropped.
        self::assertSame('Xa|#B>@"v90!+|', $packet->comment);
    }

    public function testCourseAndSpeed(): void
    {
        // c='6' (21) -> 21*4 = 84 degrees; s='>' (29) -> 1.08^29 - 1 knots
        $packet = $this->parsePosition('YC2UTC>APZPHP:!/5L!!<*e7>6>{Test');

        self::assertSame(84, $packet->course);
        self::assertEqualsWithDelta(1.08 ** 29 - 1, $packet->speed, 1e-6);
        self::assertSame('Test', $packet->comment);
    }

    public function testRadioRange(): void
    {
        // c='{' marks the s byte as a range: 2 * 1.08^s miles.
        $packet = $this->parsePosition('YC2UTC>APZPHP:!/5L!!<*e7>{4{Digi');

        self::assertNull($packet->course);
        self::assertEqualsWithDelta(2 * 1.08 ** 19, $packet->rangeMiles, 1e-6);
        self::assertSame('Digi', $packet->comment);
    }

    public function testDigitOverlayIsDecoded(): void
    {
        // Table byte 'a' means overlay '0' on the alternate table.
        $packet = $this->parsePosition('YC2UTC>APZPHP:!a5L!!<*e7> sTOverlay');

        self::assertSame('\\', $packet->symbolTable);
        self::assertSame('0', $packet->overlay);
        self::assertSame('\\>', $packet->symbolTable . $packet->symbolCode);
        self::assertSame('0>', $packet->displaySymbol());
    }

    public function testLetterOverlayIsDecoded(): void
    {
        $packet = $this->parsePosition('YC2UTC>APZPHP:!T5L!!<*e7> sTOverlay');

        self::assertSame('\\', $packet->symbolTable);
        self::assertSame('T', $packet->overlay);
    }

    public function testMessagingCapableAndTimestampVariants(): void
    {
        $packet = $this->parsePosition('YC2UTC>APZPHP:=/5L!!<*e7> sT');
        self::assertTrue($packet->messagingCapable);
        self::assertNull($packet->timestamp);

        $timestamped = $this->parsePosition('YC2UTC>APZPHP:@092345z/5L!!<*e7> sT');
        self::assertTrue($timestamped->compressed);
        self::assertNotNull($timestamped->timestamp);
        self::assertTrue($timestamped->messagingCapable);
    }

    public function testTruncatedCompressedPositionThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessageMatches('/Compressed position needs/');

        $this->parser->parse('YC2UTC>APZPHP:!/5L!!<*e');
    }

    public function testNonBase91CoordinateDigitsThrow(): void
    {
        $this->expectException(ParseException::class);

        $this->parser->parse('YC2UTC>APZPHP:!/5L|!<*e7> sT');
    }
}
