<?php

declare(strict_types=1);

namespace Aprs\Tests\Encoder;

use Aprs\Encoder\CompressedPositionEncoder;
use Aprs\Encoder\MicEEncoder;
use Aprs\Packet\MicEMessageType;
use Aprs\Packet\MicEPacket;
use Aprs\Packet\PositionPacket;
use Aprs\Parser\PacketParser;
use Aprs\Value\Coordinate;
use PHPUnit\Framework\TestCase;

/**
 * Compressed and Mic-E are the two formats where a single wrong constant
 * produces plausible-looking but badly wrong positions, so both encoders are
 * checked against the parser rather than against themselves.
 */
final class Phase4RoundTripTest extends TestCase
{
    private PacketParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PacketParser();
    }

    // ---------------------------------------------------------------- compressed

    public function testCompressedPositionSurvivesRoundTrip(): void
    {
        $raw = CompressedPositionEncoder::atDegrees(64.11987, -19.07065)
            ->symbol('/', 'O')
            ->comment('Balloon')
            ->toTnc2('M0XER-4');

        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertTrue($packet->compressed);
        // Compressed positions resolve to roughly 0.3 m, far finer than the
        // uncompressed format's 18 m.
        self::assertEqualsWithDelta(64.11987, $packet->latitude(), 1e-5);
        self::assertEqualsWithDelta(-19.07065, $packet->longitude(), 1e-5);
        self::assertSame('/', $packet->symbolTable);
        self::assertSame('O', $packet->symbolCode);
        self::assertSame('Balloon', $packet->comment);
    }

    public function testCompressedPositionsAcrossTheGlobeSurviveRoundTrip(): void
    {
        $points = [
            [0.0, 0.0],
            [-7.8, 110.366667],
            [51.5, -0.116667],
            [-33.866667, 151.2],
            [64.133333, -21.933333],
            [89.9, 179.9],
            [-89.9, -179.9],
        ];

        foreach ($points as [$latitude, $longitude]) {
            $raw = CompressedPositionEncoder::atDegrees($latitude, $longitude)->toTnc2('YC2UTC');
            $packet = $this->parser->parse($raw);

            self::assertInstanceOf(PositionPacket::class, $packet);
            self::assertEqualsWithDelta($latitude, $packet->latitude(), 1e-5, sprintf('latitude %F', $latitude));
            self::assertEqualsWithDelta($longitude, $packet->longitude(), 1e-5, sprintf('longitude %F', $longitude));
        }
    }

    public function testCompressedCourseAndSpeedSurviveRoundTrip(): void
    {
        // Course quantises to 4 degrees and speed to roughly 8%, so the
        // tolerances here reflect the format, not sloppy arithmetic.
        foreach ([[0, 0.0], [88, 36.0], [180, 5.0], [356, 120.0], [360, 1.0]] as [$course, $speed]) {
            $raw = CompressedPositionEncoder::atDegrees(-7.8, 110.366667)
                ->courseSpeed($course, $speed)
                ->toTnc2('YC2UTC');

            $packet = $this->parser->parse($raw);
            self::assertInstanceOf(PositionPacket::class, $packet);

            if ($course > 0 && $course < 360) {
                self::assertEqualsWithDelta($course, $packet->course ?? 0, 2.0, sprintf('course %d', $course));
            }

            self::assertEqualsWithDelta($speed, $packet->speed ?? 0.0, max(0.5, $speed * 0.09), sprintf('speed %F', $speed));
        }
    }

    public function testCompressedRangeSurvivesRoundTrip(): void
    {
        $raw = CompressedPositionEncoder::atDegrees(-7.8, 110.366667)->range(50)->toTnc2('YC2UTC');

        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertNull($packet->course);
        self::assertEqualsWithDelta(50.0, $packet->rangeMiles ?? 0.0, 4.0);
    }

    public function testCompressedDigitOverlaySurvivesRoundTrip(): void
    {
        $raw = CompressedPositionEncoder::atDegrees(-7.8, 110.366667)->symbol('7', '#')->toTnc2('YC2UTC');

        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(PositionPacket::class, $packet);

        self::assertSame('7', $packet->overlay);
        self::assertSame('\\', $packet->symbolTable);
        self::assertSame('#', $packet->symbolCode);
    }

    public function testCompressedGpsFixFlagSurvivesRoundTrip(): void
    {
        $current = $this->parser->parse(
            CompressedPositionEncoder::atDegrees(-7.8, 110.366667)->gpsFixCurrent(true)->toTnc2('YC2UTC'),
        );
        $stale = $this->parser->parse(
            CompressedPositionEncoder::atDegrees(-7.8, 110.366667)->gpsFixCurrent(false)->toTnc2('YC2UTC'),
        );

        self::assertInstanceOf(PositionPacket::class, $current);
        self::assertInstanceOf(PositionPacket::class, $stale);
        self::assertTrue($current->gpsFixCurrent);
        self::assertFalse($stale->gpsFixCurrent);
    }

    public function testCompressedIsShorterThanUncompressed(): void
    {
        $compressed = CompressedPositionEncoder::atDegrees(-7.8, 110.366667)->encode();
        $uncompressed = \Aprs\Encoder\PositionEncoder::atDegrees(-7.8, 110.366667)->encode();

        self::assertLessThan(strlen($uncompressed), strlen($compressed));
    }

    // -------------------------------------------------------------------- Mic-E

    /**
     * The strongest single check in this phase: the encoder must reproduce the
     * exact destination callsign and information field of the real reference
     * packet, byte for byte.
     */
    public function testMicEReproducesTheReferencePacketBytes(): void
    {
        $encoder = MicEEncoder::atDegrees(35.586833, 139.701)
            ->symbol('/', '[')
            ->courseSpeed(305, 0.0)
            ->messageType(MicEMessageType::OffDuty);

        self::assertSame('SUSUR1', $encoder->destination()->toString());
        self::assertSame("`CF\"l#![/", $encoder->encode());
    }

    public function testMicEPositionSurvivesRoundTrip(): void
    {
        $raw = MicEEncoder::atDegrees(35.586833, 139.701)
            ->symbol('/', '[')
            ->courseSpeed(305, 0.0)
            ->toTnc2('YC2UTC-9');

        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(MicEPacket::class, $packet);

        self::assertEqualsWithDelta(35.586833, $packet->latitude(), 1e-4);
        self::assertEqualsWithDelta(139.701, $packet->longitude(), 1e-4);
        self::assertSame(305, $packet->course);
        self::assertEqualsWithDelta(0.0, $packet->speed, 1e-9);
        self::assertSame('/', $packet->symbolTable);
        self::assertSame('[', $packet->symbolCode);
    }

    /**
     * Longitude is the fiddly part of Mic-E: the offset bit is not simply
     * "degrees >= 100", because two decode rules are only reachable when it is
     * set. These values straddle every boundary.
     */
    public function testMicELongitudeEdgeCasesSurviveRoundTrip(): void
    {
        $longitudes = [0.0, 0.5, 9.99, 10.0, 45.25, 99.99, 100.0, 105.5, 109.99, 110.0, 179.9,
            -0.5, -9.99, -100.0, -105.5, -179.9];

        foreach ($longitudes as $longitude) {
            $raw = MicEEncoder::atDegrees(35.5, $longitude)->toTnc2('YC2UTC');
            $packet = $this->parser->parse($raw);

            self::assertInstanceOf(MicEPacket::class, $packet);
            self::assertEqualsWithDelta($longitude, $packet->longitude(), 1e-3, sprintf('longitude %F', $longitude));
        }
    }

    public function testMicELatitudeHemispheresSurviveRoundTrip(): void
    {
        foreach ([35.586833, -35.586833, 0.5, -0.5, 89.9, -89.9] as $latitude) {
            $raw = MicEEncoder::atDegrees($latitude, 139.701)->toTnc2('YC2UTC');
            $packet = $this->parser->parse($raw);

            self::assertInstanceOf(MicEPacket::class, $packet);
            self::assertEqualsWithDelta($latitude, $packet->latitude(), 1e-3, sprintf('latitude %F', $latitude));
        }
    }

    public function testMicESpeedAndCourseSurviveRoundTrip(): void
    {
        foreach ([[0, 0.0], [305, 0.0], [90, 45.0], [359, 799.0], [180, 100.0], [45, 5.0]] as [$course, $speed]) {
            $raw = MicEEncoder::atDegrees(35.5, 139.7)->courseSpeed($course, $speed)->toTnc2('YC2UTC');
            $packet = $this->parser->parse($raw);

            self::assertInstanceOf(MicEPacket::class, $packet);
            self::assertSame($course === 0 ? null : $course, $packet->course, sprintf('course %d', $course));
            self::assertEqualsWithDelta($speed, $packet->speed, 1e-9, sprintf('speed %F', $speed));
        }
    }

    public function testMicEEveryMessageTypeSurvivesRoundTrip(): void
    {
        $types = [
            MicEMessageType::OffDuty, MicEMessageType::EnRoute, MicEMessageType::InService,
            MicEMessageType::Returning, MicEMessageType::Committed, MicEMessageType::Special,
            MicEMessageType::Priority, MicEMessageType::Emergency,
            MicEMessageType::Custom0, MicEMessageType::Custom1, MicEMessageType::Custom2,
            MicEMessageType::Custom3, MicEMessageType::Custom4, MicEMessageType::Custom5,
            MicEMessageType::Custom6,
        ];

        foreach ($types as $type) {
            $raw = MicEEncoder::atDegrees(35.5, 139.7)->messageType($type)->toTnc2('YC2UTC');
            $packet = $this->parser->parse($raw);

            self::assertInstanceOf(MicEPacket::class, $packet);
            self::assertSame($type->bits(), $packet->messageBits, sprintf('bits for %s', $type->name));
            self::assertSame($type, $packet->messageType, sprintf('type %s', $type->name));
        }
    }

    public function testMicEAltitudeSurvivesRoundTrip(): void
    {
        foreach ([0, 26, 1000, 40849, -100] as $feet) {
            $raw = MicEEncoder::atDegrees(35.5, 139.7)->altitude($feet)->toTnc2('YC2UTC');
            $packet = $this->parser->parse($raw);

            self::assertInstanceOf(MicEPacket::class, $packet);
            // Mic-E stores whole metres, so a foot or two is lost each way.
            self::assertEqualsWithDelta($feet, $packet->altitudeFeet ?? 0, 4.0, sprintf('%d feet', $feet));
        }
    }

    public function testMicEAmbiguitySurvivesRoundTrip(): void
    {
        for ($ambiguity = 0; $ambiguity <= 4; ++$ambiguity) {
            $raw = MicEEncoder::at(new Coordinate(35.586833, 139.701, $ambiguity))->toTnc2('YC2UTC');
            $packet = $this->parser->parse($raw);

            self::assertInstanceOf(MicEPacket::class, $packet);
            self::assertSame($ambiguity, $packet->coordinate->ambiguity, sprintf('ambiguity %d', $ambiguity));
        }
    }

    public function testMicECommentSurvivesRoundTrip(): void
    {
        $raw = MicEEncoder::atDegrees(35.5, 139.7)->comment('Hello from PHP')->toTnc2('YC2UTC');

        $packet = $this->parser->parse($raw);
        self::assertInstanceOf(MicEPacket::class, $packet);

        self::assertSame('Hello from PHP', $packet->comment);
    }

    public function testMicEGpsValidityFlagSurvivesRoundTrip(): void
    {
        $valid = $this->parser->parse(MicEEncoder::atDegrees(35.5, 139.7)->gpsDataValid(true)->toTnc2('YC2UTC'));
        $stale = $this->parser->parse(MicEEncoder::atDegrees(35.5, 139.7)->gpsDataValid(false)->toTnc2('YC2UTC'));

        self::assertInstanceOf(MicEPacket::class, $valid);
        self::assertInstanceOf(MicEPacket::class, $stale);
        self::assertTrue($valid->gpsDataValid);
        self::assertFalse($stale->gpsDataValid);
    }
}
