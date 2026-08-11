<?php

declare(strict_types=1);

namespace Aprs\Tests\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\MicEMessageType;
use Aprs\Packet\MicEPacket;
use Aprs\Parser\PacketParser;
use PHPUnit\Framework\TestCase;

final class MicEParserTest extends TestCase
{
    /**
     * The expected values here are those published by the reference Python
     * implementation (aprslib) for this exact packet.
     *
     * That reference uses the placeholder source `FROMCALL`, which is eight
     * characters and so not a legal AX.25 callsign. A real callsign is used
     * here instead; the source plays no part in Mic-E decoding, which reads
     * the position out of the *destination*, so the reference values still
     * apply unchanged.
     */
    private const REAL_PACKET = "YC2UTC>SUSUR1:`CF\"l#![/`\"3z}_ ";

    private PacketParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PacketParser();
    }

    private function parseMicE(string $raw): MicEPacket
    {
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(MicEPacket::class, $packet);

        return $packet;
    }

    public function testDecodesRealMicEPacket(): void
    {
        $packet = $this->parseMicE(self::REAL_PACKET);

        self::assertEqualsWithDelta(35.58683333333333, $packet->latitude(), 1e-8);
        self::assertEqualsWithDelta(139.701, $packet->longitude(), 1e-8);
        self::assertSame(305, $packet->course);
        self::assertEqualsWithDelta(0.0, $packet->speed, 1e-9);
        self::assertSame('/', $packet->symbolTable);
        self::assertSame('[', $packet->symbolCode);
    }

    public function testDecodesMessageType(): void
    {
        $packet = $this->parseMicE(self::REAL_PACKET);

        self::assertSame('111', $packet->messageBits);
        self::assertSame(MicEMessageType::OffDuty, $packet->messageType);
        self::assertFalse($packet->messageType->isCustom());
        self::assertFalse($packet->isEmergency());
    }

    public function testDecodesAltitudeAndComment(): void
    {
        $packet = $this->parseMicE(self::REAL_PACKET);

        // The packet carries 8 metres; the library normalises altitude to feet.
        self::assertEqualsWithDelta(8.0, $packet->altitudeMeters(), 0.5);
        self::assertSame('`_', $packet->comment);
    }

    public function testGpsValidityFollowsTheTypeByte(): void
    {
        self::assertTrue($this->parseMicE(self::REAL_PACKET)->gpsDataValid);

        $old = $this->parseMicE("YC2UTC>SUSUR1:'CF\"l#![/");
        self::assertFalse($old->gpsDataValid);
    }

    public function testSouthAndWestFlags(): void
    {
        // Destination '335577' has every flag bit clear: south, no offset, east.
        $packet = $this->parseMicE("YC2UTC>335577:`CF\"l#![/");

        self::assertLessThan(0, $packet->latitude());
        self::assertGreaterThan(0, $packet->longitude());
    }

    public function testCustomMessageBits(): void
    {
        // 'A'-'J' in the first three characters select the custom message set.
        $packet = $this->parseMicE("YC2UTC>DFAUR1:`CF\"l#![/");

        self::assertTrue($packet->messageType->isCustom());
        self::assertSame(MicEMessageType::Custom0, $packet->messageType);
    }

    public function testEmergencyIsFlagged(): void
    {
        // All three message bits clear means emergency.
        $packet = $this->parseMicE("YC2UTC>350UR1:`CF\"l#![/");

        self::assertSame(MicEMessageType::Emergency, $packet->messageType);
        self::assertTrue($packet->isEmergency());
        self::assertSame('EMERGENCY', $packet->messageType->label());
    }

    public function testPositionAmbiguity(): void
    {
        // 'Z' and 'L' blank a latitude digit while still carrying their bit.
        $packet = $this->parseMicE("YC2UTC>SUSUZL:`CF\"l#![/");

        self::assertSame(2, $packet->coordinate->ambiguity);
    }

    public function testMicEPacketIsAPositionPacket(): void
    {
        $packet = $this->parseMicE(self::REAL_PACKET);

        self::assertInstanceOf(\Aprs\Packet\PositionPacket::class, $packet);
        self::assertFalse($packet->compressed);
        self::assertNull($packet->timestamp);
    }

    public function testTruncatedPayloadThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessageMatches('/at least 9 characters/');

        $this->parser->parse('YC2UTC>SUSUR1:`CF"l');
    }

    public function testInvalidDestinationCharacterThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessageMatches('/not valid in a Mic-E destination/');

        // 'M' falls in the gap between the K/L and P-Z ranges.
        $this->parser->parse("YC2UTC>SUSUMR:`CF\"l#![/");
    }
}
