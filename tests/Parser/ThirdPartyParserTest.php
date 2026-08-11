<?php

declare(strict_types=1);

namespace Aprs\Tests\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\MessagePacket;
use Aprs\Packet\PositionPacket;
use Aprs\Packet\ThirdPartyPacket;
use Aprs\Parser\PacketParser;
use PHPUnit\Framework\TestCase;

final class ThirdPartyParserTest extends TestCase
{
    private PacketParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PacketParser();
    }

    private function parseThirdParty(string $raw): ThirdPartyPacket
    {
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(ThirdPartyPacket::class, $packet);

        return $packet;
    }

    public function testUnwrapsARelayedPosition(): void
    {
        $raw = 'YB0IGT>APRS,TCPIP*:}YC2UTC-9>APDR16,TCPIP,YB0IGT*:!0748.00S/11022.00E>Relayed';
        $packet = $this->parseThirdParty($raw);

        // The envelope is the relaying station.
        self::assertSame('YB0IGT', $packet->source->toString());

        $inner = $packet->inner;
        self::assertInstanceOf(PositionPacket::class, $inner);
        self::assertSame('YC2UTC-9', $inner->source->toString());
        self::assertSame('APDR16', $inner->destination->toString());
        self::assertEqualsWithDelta(-7.8, $inner->latitude(), 1e-6);
        self::assertEqualsWithDelta(110.366667, $inner->longitude(), 1e-6);
        self::assertSame('Relayed', $inner->comment);
    }

    /**
     * The whole point of decoding this type: attribute the position to the
     * station that sent it, not to the gateway that passed it along.
     */
    public function testOriginalSourceIsTheRelayedStationNotTheGateway(): void
    {
        $raw = 'YB0IGT>APRS,TCPIP*:}YC2UTC-9>APDR16,TCPIP,YB0IGT*:!0748.00S/11022.00E>Relayed';
        $packet = $this->parseThirdParty($raw);

        self::assertSame('YB0IGT', $packet->source->toString());
        self::assertSame('YC2UTC-9', $packet->originalSource()->toString());
        self::assertNotSame($packet->source->toString(), $packet->originalSource()->toString());
    }

    public function testUnwrapsARelayedMessage(): void
    {
        $raw = 'YB0IGT>APRS,TCPIP*:}YC2UTC>APRS,TCPIP*::YB0ABC-1 :Relayed hello{007';
        $packet = $this->parseThirdParty($raw);

        $inner = $packet->inner;
        self::assertInstanceOf(MessagePacket::class, $inner);
        self::assertSame('YB0ABC-1', $inner->addressee);
        self::assertSame('Relayed hello', $inner->text);
        self::assertSame('007', $inner->messageId);
    }

    public function testInnerPathIsPreserved(): void
    {
        $raw = 'YB0IGT>APRS,TCPIP*:}YC2UTC-9>APDR16,WIDE1-1,YB0IGT*:!0748.00S/11022.00E>Hi';
        $packet = $this->parseThirdParty($raw);

        self::assertSame('TCPIP*', $packet->path->toString());
        self::assertSame('WIDE1-1,YB0IGT*', $packet->inner->path->toString());
    }

    public function testDepthAndInnermostForASingleWrapper(): void
    {
        $raw = 'YB0IGT>APRS,TCPIP*:}YC2UTC-9>APDR16,TCPIP*:!0748.00S/11022.00E>Hi';
        $packet = $this->parseThirdParty($raw);

        self::assertSame(1, $packet->depth());
        self::assertSame($packet->inner, $packet->innermost());
    }

    public function testNestedThirdPartyTraffic(): void
    {
        // Two gateways in sequence, which does happen when networks bridge.
        $raw = 'YB0IGT>APRS,TCPIP*:}YB1GW>APRS,TCPIP*:}YC2UTC-9>APDR16,TCPIP*:!0748.00S/11022.00E>Deep';
        $packet = $this->parseThirdParty($raw);

        self::assertSame(2, $packet->depth());
        self::assertInstanceOf(ThirdPartyPacket::class, $packet->inner);

        $innermost = $packet->innermost();
        self::assertInstanceOf(PositionPacket::class, $innermost);
        self::assertSame('YC2UTC-9', $innermost->source->toString());
        self::assertSame('Deep', $innermost->comment);
        self::assertSame('YC2UTC-9', $packet->originalSource()->toString());
    }

    /**
     * Recursion has to be bounded: a relay loop would otherwise exhaust the
     * stack on hostile or broken input.
     */
    public function testExcessiveNestingIsRejected(): void
    {
        $raw = 'A>APRS:}B>APRS:}C>APRS:}D>APRS:}E>APRS:!0748.00S/11022.00E>Too deep';

        $this->expectException(ParseException::class);
        $this->expectExceptionMessageMatches('/relay loop/');

        $this->parser->parse($raw);
    }

    public function testEmptyInnerPacketIsRejected(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessageMatches('/no inner packet/');

        $this->parser->parse('YB0IGT>APRS,TCPIP*:}');
    }

    public function testMalformedInnerPacketSaysWhichHalfFailed(): void
    {
        $raw = 'YB0IGT>APRS,TCPIP*:}this is not a packet';

        try {
            $this->parser->parse($raw);
            self::fail('Expected a ParseException');
        } catch (ParseException $e) {
            self::assertStringContainsString('Third-party inner packet', $e->reason);
            // The raw must be the outer line, so the caller can log what
            // actually arrived rather than a fragment of it.
            self::assertSame($raw, $e->raw);
        }
    }

    public function testDepthCounterResetsBetweenPackets(): void
    {
        $deep = 'A>APRS:}B>APRS:}C>APRS:}D>APRS:}E>APRS:!0748.00S/11022.00E>Too deep';
        $shallow = 'YB0IGT>APRS,TCPIP*:}YC2UTC-9>APDR16,TCPIP*:!0748.00S/11022.00E>Fine';

        self::assertNull($this->parser->tryParse($deep));

        // A rejected packet must not leave the recursion counter raised.
        $packet = $this->parseThirdParty($shallow);
        self::assertSame('YC2UTC-9', $packet->originalSource()->toString());
    }

    public function testCustomParsersReachInnerPackets(): void
    {
        // A parser registered on the outer instance must also be used when
        // decoding what is inside a third-party wrapper.
        $parser = new PacketParser();
        $parser->register(new RecordingStatusParser());

        $packet = $parser->parse('YB0IGT>APRS,TCPIP*:}YC2UTC>APRS,TCPIP*:>Inner status');
        self::assertInstanceOf(ThirdPartyPacket::class, $packet);

        self::assertInstanceOf(\Aprs\Packet\UnknownPacket::class, $packet->inner);
        self::assertSame('>Inner status', $packet->inner->payload);
    }

    public function testRoundTripsToTnc2(): void
    {
        $raw = 'YB0IGT>APRS,TCPIP*:}YC2UTC-9>APDR16,TCPIP*:!0748.00S/11022.00E>Hi';

        self::assertSame($raw, $this->parseThirdParty($raw)->toTnc2());
    }
}
