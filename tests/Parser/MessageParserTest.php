<?php

declare(strict_types=1);

namespace Aprs\Tests\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\MessageKind;
use Aprs\Packet\MessagePacket;
use Aprs\Parser\PacketParser;
use PHPUnit\Framework\TestCase;

final class MessageParserTest extends TestCase
{
    private PacketParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PacketParser();
    }

    private function parseMessage(string $raw): MessagePacket
    {
        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(MessagePacket::class, $packet);

        return $packet;
    }

    public function testParsesMessageWithNumber(): void
    {
        $packet = $this->parseMessage('YC2UTC>APRS,TCPIP*::YB0ABC-1 :Hello world{003');

        self::assertSame('YB0ABC-1', $packet->addressee);
        self::assertSame('YB0ABC-1', $packet->addresseeCallsign()?->toString());
        self::assertSame('Hello world', $packet->text);
        self::assertSame('003', $packet->messageId);
        self::assertSame(MessageKind::Message, $packet->kind);
        self::assertTrue($packet->expectsAck());
    }

    public function testParsesMessageWithoutNumber(): void
    {
        $packet = $this->parseMessage('YC2UTC>APRS::YB0ABC   :No ack needed');

        self::assertSame('YB0ABC', $packet->addressee);
        self::assertSame('No ack needed', $packet->text);
        self::assertNull($packet->messageId);
        self::assertFalse($packet->expectsAck());
    }

    public function testParsesAck(): void
    {
        $packet = $this->parseMessage('YB0ABC>APRS::YC2UTC   :ack003');

        self::assertSame(MessageKind::Ack, $packet->kind);
        self::assertSame('003', $packet->messageId);
        self::assertSame('', $packet->text);
        self::assertFalse($packet->expectsAck());
    }

    public function testParsesReject(): void
    {
        $packet = $this->parseMessage('YB0ABC>APRS::YC2UTC   :rej003');

        self::assertSame(MessageKind::Reject, $packet->kind);
        self::assertSame('003', $packet->messageId);
    }

    public function testRecognisesBulletin(): void
    {
        $packet = $this->parseMessage('YC2UTC>APRS::BLN3WX   :Heavy rain expected tonight');

        self::assertTrue($packet->isBulletin());
        self::assertSame('3', $packet->bulletinId());
        self::assertSame('WX', $packet->bulletinGroup());
        self::assertNull($packet->addresseeCallsign());
        self::assertFalse($packet->expectsAck());
    }

    public function testGeneralBulletinHasNoGroup(): void
    {
        $packet = $this->parseMessage('YC2UTC>APRS::BLN1     :Net tonight at 20:00 local');

        self::assertTrue($packet->isBulletin());
        self::assertSame('1', $packet->bulletinId());
        self::assertNull($packet->bulletinGroup());
    }

    public function testBraceInsideTextIsNotTreatedAsMessageNumber(): void
    {
        $packet = $this->parseMessage('YC2UTC>APRS::YB0ABC   :JSON-ish {not a message number here}');

        self::assertNull($packet->messageId);
        self::assertSame('JSON-ish {not a message number here}', $packet->text);
    }

    public function testColonInMessageTextIsPreserved(): void
    {
        $packet = $this->parseMessage('YC2UTC>APRS::YB0ABC   :Meet at 19:30 sharp');

        self::assertSame('Meet at 19:30 sharp', $packet->text);
    }

    public function testShortAddresseeThrows(): void
    {
        $this->expectException(ParseException::class);

        $this->parser->parse('YC2UTC>APRS::YB0ABC:Hello');
    }

    public function testEmptyAddresseeThrows(): void
    {
        $this->expectException(ParseException::class);

        $this->parser->parse('YC2UTC>APRS::         :Hello');
    }
}
