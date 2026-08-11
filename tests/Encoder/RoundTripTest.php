<?php

declare(strict_types=1);

namespace Aprs\Tests\Encoder;

use Aprs\Encoder\MessageEncoder;
use Aprs\Encoder\PositionEncoder;
use Aprs\Encoder\TimestampFormat;
use Aprs\Packet\MessageKind;
use Aprs\Packet\MessagePacket;
use Aprs\Packet\PositionPacket;
use Aprs\Parser\PacketParser;
use Aprs\Value\Coordinate;
use PHPUnit\Framework\TestCase;

/**
 * The encoder and the parser are written independently, so feeding one into
 * the other is the strongest check available that both agree on the wire
 * format. Anything that survives a round trip unchanged is very unlikely to be
 * wrong in the same way twice.
 */
final class RoundTripTest extends TestCase
{
    private PacketParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PacketParser();
    }

    public function testPositionSurvivesRoundTrip(): void
    {
        $encoded = PositionEncoder::atDegrees(-7.8, 110.366667)
            ->symbol('/', '>')
            ->messagingCapable()
            ->courseSpeed(88, 36)
            ->altitude(123)
            ->comment('Driving home')
            ->toTnc2('YC2UTC-9', 'APDR16', 'WIDE1-1,WIDE2-1');

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertSame('YC2UTC-9', $packet->source->toString());
        self::assertSame('APDR16', $packet->destination->toString());
        self::assertSame('WIDE1-1,WIDE2-1', $packet->path->toString());
        self::assertEqualsWithDelta(-7.8, $packet->latitude(), 1e-6);
        self::assertEqualsWithDelta(110.366667, $packet->longitude(), 1e-6);
        self::assertSame('/', $packet->symbolTable);
        self::assertSame('>', $packet->symbolCode);
        self::assertTrue($packet->messagingCapable);
        self::assertSame(88, $packet->course);
        self::assertEqualsWithDelta(36.0, $packet->speed, 1e-9);
        self::assertSame(123, $packet->altitudeFeet);
        self::assertSame('Driving home', $packet->comment);
    }

    public function testMinimalPositionSurvivesRoundTrip(): void
    {
        $encoded = PositionEncoder::atDegrees(-7.8, 110.366667)->toTnc2('YC2UTC');

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertEqualsWithDelta(-7.8, $packet->latitude(), 1e-6);
        self::assertSame('', $packet->comment);
        self::assertNull($packet->course);
        self::assertNull($packet->altitudeFeet);
        self::assertFalse($packet->messagingCapable);
    }

    public function testTimestampedPositionSurvivesRoundTrip(): void
    {
        $moment = new \DateTimeImmutable('2026-08-09 23:45:00', new \DateTimeZone('UTC'));

        $encoded = PositionEncoder::atDegrees(-7.8, 110.366667)
            ->withTimestamp($moment, TimestampFormat::DayHourMinuteZulu)
            ->toTnc2('YC2UTC');

        $parser = new PacketParser([
            new \Aprs\Parser\PositionParser(new \Aprs\Parser\TimestampParser(), $moment),
        ]);

        $packet = $parser->parse($encoded);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertSame(
            $moment->format(\DATE_ATOM),
            $packet->timestamp?->format(\DATE_ATOM),
        );
    }

    public function testPhgPositionSurvivesRoundTrip(): void
    {
        $encoded = PositionEncoder::atDegrees(-7.8, 110.366667)
            ->symbol('/', '#')
            ->phg('5132')
            ->comment('Digipeater')
            ->toTnc2('YC2UTC');

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertSame('5132', $packet->phg);
        self::assertSame('Digipeater', $packet->comment);
    }

    public function testRangePositionSurvivesRoundTrip(): void
    {
        $encoded = PositionEncoder::atDegrees(-7.8, 110.366667)->range(50)->toTnc2('YC2UTC');

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertEqualsWithDelta(50.0, $packet->rangeMiles, 1e-9);
    }

    public function testNegativeAltitudeSurvivesRoundTrip(): void
    {
        $encoded = PositionEncoder::atDegrees(-7.8, 110.366667)->altitude(-123)->toTnc2('YC2UTC');

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertSame(-123, $packet->altitudeFeet);
    }

    /**
     * Ambiguity is the subtlest part of the coordinate handling, so it gets
     * its own round trip at every level.
     */
    public function testAmbiguousPositionsSurviveRoundTrip(): void
    {
        foreach (['0748.00S', '0748.0 S', '0748.  S', '074 .  S', '07  .  S'] as $latitude) {
            $coordinate = Coordinate::fromAprs($latitude, '11022.00E');
            $encoded = PositionEncoder::at($coordinate)->toTnc2('YC2UTC');

            $packet = $this->parser->parse($encoded);
            self::assertInstanceOf(PositionPacket::class, $packet);

            self::assertSame($latitude, $packet->coordinate->toAprsLatitude());
            self::assertSame($coordinate->ambiguity, $packet->coordinate->ambiguity);
            self::assertEqualsWithDelta($coordinate->latitude, $packet->latitude(), 1e-6);
        }
    }

    public function testAssortedCoordinatesSurviveRoundTrip(): void
    {
        $points = [
            [0.0, 0.0],
            [-7.8, 110.366667],
            [51.5, -0.116667],
            [-33.866667, 151.2],
            [64.133333, -21.933333],
            [89.983333, 179.983333],
            [-89.983333, -179.983333],
        ];

        foreach ($points as [$latitude, $longitude]) {
            $encoded = PositionEncoder::atDegrees($latitude, $longitude)->toTnc2('YC2UTC');
            $packet = $this->parser->parse($encoded);

            self::assertInstanceOf(PositionPacket::class, $packet);
            self::assertEqualsWithDelta($latitude, $packet->latitude(), 1e-5, sprintf('latitude %F', $latitude));
            self::assertEqualsWithDelta($longitude, $packet->longitude(), 1e-5, sprintf('longitude %F', $longitude));
        }
    }

    public function testMessageSurvivesRoundTrip(): void
    {
        $encoded = MessageEncoder::toTnc2('YC2UTC', MessageEncoder::message('YB0ABC-1', 'Meet at the repeater', '003'));

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(MessagePacket::class, $packet);

        self::assertSame('YB0ABC-1', $packet->addressee);
        self::assertSame('Meet at the repeater', $packet->text);
        self::assertSame('003', $packet->messageId);
        self::assertSame(MessageKind::Message, $packet->kind);
        self::assertTrue($packet->expectsAck());
    }

    public function testMessageWithoutNumberSurvivesRoundTrip(): void
    {
        $encoded = MessageEncoder::toTnc2('YC2UTC', MessageEncoder::message('YB0ABC', 'No ack please'));

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(MessagePacket::class, $packet);

        self::assertNull($packet->messageId);
        self::assertSame('No ack please', $packet->text);
        self::assertFalse($packet->expectsAck());
    }

    public function testAckSurvivesRoundTrip(): void
    {
        $encoded = MessageEncoder::toTnc2('YB0ABC-1', MessageEncoder::ack('YC2UTC', '003'));

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(MessagePacket::class, $packet);

        self::assertSame(MessageKind::Ack, $packet->kind);
        self::assertSame('003', $packet->messageId);
        self::assertSame('YC2UTC', $packet->addressee);
    }

    public function testRejectSurvivesRoundTrip(): void
    {
        $encoded = MessageEncoder::toTnc2('YB0ABC-1', MessageEncoder::reject('YC2UTC', '003'));

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(MessagePacket::class, $packet);

        self::assertSame(MessageKind::Reject, $packet->kind);
        self::assertSame('003', $packet->messageId);
    }

    public function testBulletinSurvivesRoundTrip(): void
    {
        $encoded = MessageEncoder::toTnc2('YC2UTC', MessageEncoder::bulletin(3, 'Heavy rain expected', 'WX'));

        $packet = $this->parser->parse($encoded);
        self::assertInstanceOf(MessagePacket::class, $packet);

        self::assertTrue($packet->isBulletin());
        self::assertSame('3', $packet->bulletinId());
        self::assertSame('WX', $packet->bulletinGroup());
        self::assertSame('Heavy rain expected', $packet->text);
        self::assertFalse($packet->expectsAck());
    }

    public function testEncodedPacketReEncodesIdentically(): void
    {
        $encoded = PositionEncoder::atDegrees(-7.8, 110.366667)
            ->comment('Round trip')
            ->toTnc2('YC2UTC-9', 'APDR16', 'WIDE1-1,WIDE2-1');

        self::assertSame($encoded, $this->parser->parse($encoded)->toTnc2());
    }
}
