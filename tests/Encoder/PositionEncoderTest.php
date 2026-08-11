<?php

declare(strict_types=1);

namespace Aprs\Tests\Encoder;

use Aprs\Encoder\PositionEncoder;
use Aprs\Encoder\TimestampFormat;
use Aprs\Exception\EncodeException;
use Aprs\Value\Coordinate;
use PHPUnit\Framework\TestCase;

final class PositionEncoderTest extends TestCase
{
    private const YOGYAKARTA_LAT = -7.8;
    private const YOGYAKARTA_LON = 110.366667;

    private function yogyakarta(): PositionEncoder
    {
        return PositionEncoder::atDegrees(self::YOGYAKARTA_LAT, self::YOGYAKARTA_LON);
    }

    public function testMinimalPosition(): void
    {
        self::assertSame('!0748.00S/11022.00E>', $this->yogyakarta()->encode());
    }

    public function testDataTypeIdentifierMatrix(): void
    {
        $base = $this->yogyakarta();
        $moment = new \DateTimeImmutable('2026-08-09 23:45:00', new \DateTimeZone('UTC'));

        self::assertSame('!', $base->dataTypeIdentifier());
        self::assertSame('=', $base->messagingCapable()->dataTypeIdentifier());
        self::assertSame('/', $base->withTimestamp($moment)->dataTypeIdentifier());
        self::assertSame('@', $base->withTimestamp($moment)->messagingCapable()->dataTypeIdentifier());
    }

    public function testMessagingCapablePosition(): void
    {
        self::assertSame('=0748.00S/11022.00E>', $this->yogyakarta()->messagingCapable()->encode());
    }

    public function testTimestampZulu(): void
    {
        $moment = new \DateTimeImmutable('2026-08-09 23:45:00', new \DateTimeZone('UTC'));

        self::assertSame('/092345z0748.00S/11022.00E>', $this->yogyakarta()->withTimestamp($moment)->encode());
    }

    public function testTimestampHourMinuteSecond(): void
    {
        $moment = new \DateTimeImmutable('2026-08-09 23:45:07', new \DateTimeZone('UTC'));
        $encoded = $this->yogyakarta()->withTimestamp($moment, TimestampFormat::HourMinuteSecondZulu)->encode();

        self::assertSame('/234507h0748.00S/11022.00E>', $encoded);
    }

    public function testTimestampConvertsToUtc(): void
    {
        // 06:45 on 10 August in Jakarta is 23:45 on 9 August UTC.
        $moment = new \DateTimeImmutable('2026-08-10 06:45:00', new \DateTimeZone('Asia/Jakarta'));

        self::assertSame('/092345z0748.00S/11022.00E>', $this->yogyakarta()->withTimestamp($moment)->encode());
    }

    public function testTimestampCanBeCleared(): void
    {
        $moment = new \DateTimeImmutable('2026-08-09 23:45:00', new \DateTimeZone('UTC'));
        $encoder = $this->yogyakarta()->withTimestamp($moment)->withTimestamp(null);

        self::assertSame('!0748.00S/11022.00E>', $encoder->encode());
    }

    public function testSymbol(): void
    {
        self::assertSame('!0748.00S\\11022.00E#', $this->yogyakarta()->symbol('\\', '#')->encode());
        self::assertSame('!0748.00SY11022.00E#', $this->yogyakarta()->symbol('Y', '#')->encode());
    }

    public function testCourseSpeed(): void
    {
        self::assertSame(
            '!0748.00S/11022.00E>088/036',
            $this->yogyakarta()->courseSpeed(88, 36)->encode(),
        );
    }

    public function testCourseSpeedRoundsSpeedAndHandlesUnknownCourse(): void
    {
        self::assertSame('!0748.00S/11022.00E>000/037', $this->yogyakarta()->courseSpeed(null, 36.6)->encode());
        self::assertSame('!0748.00S/11022.00E>360/010', $this->yogyakarta()->courseSpeed(360, 10)->encode());
    }

    public function testPhgAndRange(): void
    {
        self::assertSame('!0748.00S/11022.00E>PHG5132', $this->yogyakarta()->phg('5132')->encode());
        self::assertSame('!0748.00S/11022.00E>RNG0050', $this->yogyakarta()->range(50)->encode());
    }

    public function testExtensionsAreMutuallyExclusive(): void
    {
        $encoder = $this->yogyakarta()->courseSpeed(88, 36)->phg('5132')->range(50);

        self::assertSame('!0748.00S/11022.00E>RNG0050', $encoder->encode());
    }

    public function testCourseSpeedWithBothNullClearsTheExtension(): void
    {
        $encoder = $this->yogyakarta()->courseSpeed(88, 36)->courseSpeed(null, null);

        self::assertSame('!0748.00S/11022.00E>', $encoder->encode());
    }

    public function testAltitude(): void
    {
        self::assertSame('!0748.00S/11022.00E>/A=000123', $this->yogyakarta()->altitude(123)->encode());
        self::assertSame('!0748.00S/11022.00E>/A=001234', $this->yogyakarta()->altitude(1234)->encode());
    }

    public function testNegativeAltitude(): void
    {
        self::assertSame('!0748.00S/11022.00E>/A=-00123', $this->yogyakarta()->altitude(-123)->encode());
    }

    public function testComment(): void
    {
        self::assertSame(
            '!0748.00S/11022.00E>Driving home',
            $this->yogyakarta()->comment('Driving home')->encode(),
        );
    }

    public function testEverythingTogether(): void
    {
        $encoded = $this->yogyakarta()
            ->symbol('/', '>')
            ->messagingCapable()
            ->courseSpeed(88, 36)
            ->altitude(123)
            ->comment('Driving home')
            ->encode();

        self::assertSame('=0748.00S/11022.00E>088/036/A=000123Driving home', $encoded);
    }

    public function testPositionAmbiguityIsPreserved(): void
    {
        $coordinate = Coordinate::fromAprs('0748.  S', '11022.  E');

        self::assertSame('!0748.  S/11022.  E>', PositionEncoder::at($coordinate)->encode());
    }

    public function testToTnc2UsesDefaults(): void
    {
        self::assertSame(
            'YC2UTC-9>APZPHP,WIDE1-1,WIDE2-1:!0748.00S/11022.00E>',
            $this->yogyakarta()->toTnc2('YC2UTC-9'),
        );
    }

    public function testToTnc2WithExplicitDestinationAndPath(): void
    {
        self::assertSame(
            'YC2UTC-9>APDR16,TCPIP*:!0748.00S/11022.00E>',
            $this->yogyakarta()->toTnc2('YC2UTC-9', 'APDR16', 'TCPIP*'),
        );
    }

    public function testToTnc2WithoutPath(): void
    {
        self::assertSame(
            'YC2UTC-9>APZPHP:!0748.00S/11022.00E>',
            $this->yogyakarta()->toTnc2('YC2UTC-9', 'APZPHP', null),
        );
    }

    public function testEncoderIsImmutable(): void
    {
        $base = $this->yogyakarta();
        $withComment = $base->comment('Hello');

        self::assertSame('!0748.00S/11022.00E>', $base->encode());
        self::assertSame('!0748.00S/11022.00E>Hello', $withComment->encode());
    }

    public function testRejectsInvalidSymbolTable(): void
    {
        $this->expectException(EncodeException::class);

        $this->yogyakarta()->symbol('!', '>');
    }

    public function testRejectsMultiCharacterSymbol(): void
    {
        $this->expectException(EncodeException::class);

        $this->yogyakarta()->symbol('//', '>');
    }

    public function testRejectsOutOfRangeCourse(): void
    {
        $this->expectException(EncodeException::class);

        $this->yogyakarta()->courseSpeed(361, 10);
    }

    public function testRejectsOutOfRangeSpeed(): void
    {
        $this->expectException(EncodeException::class);

        $this->yogyakarta()->courseSpeed(90, 1000);
    }

    public function testRejectsMalformedPhg(): void
    {
        $this->expectException(EncodeException::class);

        $this->yogyakarta()->phg('513');
    }

    public function testRejectsOutOfRangeAltitude(): void
    {
        $this->expectException(EncodeException::class);

        $this->yogyakarta()->altitude(1_000_000);
    }

    public function testRejectsCommentWithNewline(): void
    {
        $this->expectException(EncodeException::class);

        $this->yogyakarta()->comment("Line one\nLine two");
    }
}
