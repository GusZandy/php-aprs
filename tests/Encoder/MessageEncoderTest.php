<?php

declare(strict_types=1);

namespace Aprs\Tests\Encoder;

use Aprs\Encoder\MessageEncoder;
use Aprs\Exception\EncodeException;
use Aprs\Value\Callsign;
use PHPUnit\Framework\TestCase;

final class MessageEncoderTest extends TestCase
{
    public function testMessageWithoutMessageNumber(): void
    {
        self::assertSame(
            ':YB0ABC-1 :Meet at the repeater',
            MessageEncoder::message('YB0ABC-1', 'Meet at the repeater'),
        );
    }

    public function testMessageWithMessageNumber(): void
    {
        self::assertSame(
            ':YB0ABC-1 :Meet at the repeater{003',
            MessageEncoder::message('YB0ABC-1', 'Meet at the repeater', '003'),
        );
    }

    public function testAddresseeIsPaddedToNineCharacters(): void
    {
        self::assertSame(':YB0ABC   :Hi', MessageEncoder::message('YB0ABC', 'Hi'));
        self::assertSame(':A        :Hi', MessageEncoder::message('A', 'Hi'));
        // Exactly nine characters needs no padding.
        self::assertSame(':YB0ABCD-1:Hi', MessageEncoder::message('YB0ABCD-1', 'Hi'));
    }

    public function testAddresseeAcceptsCallsignObjectAndIsUpperCased(): void
    {
        self::assertSame(':YB0ABC-1 :Hi', MessageEncoder::message(Callsign::fromString('YB0ABC-1'), 'Hi'));
        self::assertSame(':YB0ABC   :Hi', MessageEncoder::message('yb0abc', 'Hi'));
    }

    public function testAck(): void
    {
        self::assertSame(':YB0ABC-1 :ack003', MessageEncoder::ack('YB0ABC-1', '003'));
    }

    public function testReject(): void
    {
        self::assertSame(':YB0ABC-1 :rej003', MessageEncoder::reject('YB0ABC-1', '003'));
    }

    public function testEmptyMessageTextIsAllowed(): void
    {
        self::assertSame(':YB0ABC   :', MessageEncoder::message('YB0ABC', ''));
    }

    public function testGeneralBulletin(): void
    {
        self::assertSame(':BLN1     :Net tonight at 20:00 local', MessageEncoder::bulletin(1, 'Net tonight at 20:00 local'));
    }

    public function testGroupBulletin(): void
    {
        self::assertSame(':BLN3WX   :Heavy rain expected', MessageEncoder::bulletin(3, 'Heavy rain expected', 'wx'));
    }

    public function testToTnc2(): void
    {
        $payload = MessageEncoder::message('YB0ABC-1', 'Hello', '003');

        self::assertSame(
            'YC2UTC>APZPHP,WIDE1-1,WIDE2-1::YB0ABC-1 :Hello{003',
            MessageEncoder::toTnc2('YC2UTC', $payload),
        );

        self::assertSame(
            'YC2UTC>APZPHP,TCPIP*::YB0ABC-1 :Hello{003',
            MessageEncoder::toTnc2('YC2UTC', $payload, 'APZPHP', 'TCPIP*'),
        );
    }

    public function testRejectsEmptyAddressee(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::message('   ', 'Hi');
    }

    public function testRejectsOverlongAddressee(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::message('YB0ABCDEFG', 'Hi');
    }

    public function testRejectsAddresseeWithInvalidCharacters(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::message('YB0/ABC', 'Hi');
    }

    public function testRejectsOverlongText(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::message('YB0ABC', str_repeat('x', 68));
    }

    public function testAcceptsTextAtTheLengthLimit(): void
    {
        $text = str_repeat('x', 67);

        self::assertSame(':YB0ABC   :' . $text, MessageEncoder::message('YB0ABC', $text));
    }

    /**
     * `{` would be read as the start of a message number, and `|` and `~` are
     * reserved, so none of them can appear in message text.
     */
    public function testRejectsForbiddenCharactersInText(): void
    {
        foreach (['{', '|', '~'] as $character) {
            try {
                MessageEncoder::message('YB0ABC', 'bad' . $character . 'text');
                self::fail(sprintf('Expected "%s" to be rejected in message text', $character));
            } catch (EncodeException $e) {
                self::assertStringContainsString('Message text', $e->getMessage());
            }
        }
    }

    public function testRejectsControlCharactersInText(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::message('YB0ABC', "line\nbreak");
    }

    public function testRejectsOverlongMessageNumber(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::message('YB0ABC', 'Hi', '123456');
    }

    public function testRejectsNonAlphanumericMessageNumber(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::ack('YB0ABC', '00-3');
    }

    public function testRejectsOutOfRangeBulletinId(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::bulletin(10, 'Too high');
    }

    public function testRejectsInvalidBulletinGroup(): void
    {
        $this->expectException(EncodeException::class);

        MessageEncoder::bulletin(1, 'Hi', 'TOOLONGGROUP');
    }
}
