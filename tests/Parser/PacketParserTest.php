<?php

declare(strict_types=1);

namespace Aprs\Tests\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\StatusPacket;
use Aprs\Packet\UnknownPacket;
use Aprs\Parser\PacketParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PacketParserTest extends TestCase
{
    private PacketParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PacketParser();
    }

    public function testParsesTnc2Envelope(): void
    {
        $packet = $this->parser->parse('YC2UTC-9>APDR16,WIDE1-1,WIDE2-1:!0748.00S/11022.00E>Hello');

        self::assertSame('YC2UTC-9', $packet->source->toString());
        self::assertSame('APDR16', $packet->destination->toString());
        self::assertSame('WIDE1-1,WIDE2-1', $packet->path->toString());
        self::assertSame('!0748.00S/11022.00E>Hello', $packet->payload);
        self::assertSame(DataType::PositionNoTimestamp, $packet->dataType());
    }

    public function testParsesEnvelopeWithoutPath(): void
    {
        $packet = $this->parser->parse('YC2UTC>APRS:>Status text');

        self::assertTrue($packet->path->isEmpty());
        self::assertSame(DataType::Status, $packet->dataType());
        // Status reports gained a parser of their own, so this is no longer an
        // UnknownPacket. The envelope handling under test is unchanged.
        self::assertInstanceOf(StatusPacket::class, $packet);
    }

    public function testRoundTripsToTnc2(): void
    {
        $raw = 'YC2UTC-9>APDR16,WIDE1-1,qAR,YB0X-1:!0748.00S/11022.00E>Hello';

        self::assertSame($raw, $this->parser->parse($raw)->toTnc2());
    }

    public function testStripsTrailingNewline(): void
    {
        $packet = $this->parser->parse("YC2UTC>APRS:>Status\r\n");

        self::assertSame('>Status', $packet->payload);
    }

    public function testUnrecognisedPayloadBecomesUnknownPacketRatherThanError(): void
    {
        $packet = $this->parser->parse('YC2UTC>APRS:~totally unknown payload');

        self::assertInstanceOf(UnknownPacket::class, $packet);
        self::assertNull($packet->dataType());
        self::assertSame('~totally unknown payload', $packet->payload);
    }

    #[DataProvider('malformedLines')]
    public function testMalformedLinesThrowWithRawPreserved(string $line): void
    {
        try {
            $this->parser->parse($line);
            self::fail('Expected a ParseException');
        } catch (ParseException $e) {
            self::assertSame(rtrim($line, "\r\n"), $e->raw);
            self::assertNotSame('', $e->reason);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'empty' => [''];
        yield 'server comment' => ['# aprsc 2.1.19 server line'];
        yield 'no colon' => ['YC2UTC>APRS!0748.00S/11022.00E>'];
        yield 'no arrow' => ['YC2UTC,WIDE1-1:!0748.00S/11022.00E>'];
        yield 'empty payload' => ['YC2UTC>APRS:'];
        yield 'no destination' => ['YC2UTC>:!0748.00S/11022.00E>'];
        yield 'bad source callsign' => ['YC2UTC-99>APRS:>hi'];
        yield 'empty path element' => ['YC2UTC>APRS,,WIDE2-1:>hi'];
    }

    public function testTryParseReturnsNullInsteadOfThrowing(): void
    {
        self::assertNull($this->parser->tryParse('# server comment'));
        self::assertNotNull($this->parser->tryParse('YC2UTC>APRS:>hi'));
    }
}
