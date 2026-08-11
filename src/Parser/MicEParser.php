<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Codec\Base91;
use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\MicEMessageType;
use Aprs\Packet\MicEPacket;
use Aprs\Packet\Packet;
use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;

/**
 * Decodes Mic-E position reports (APRS 101, chapter 10).
 *
 * Mic-E splits a position across two places. Latitude and several flag bits
 * hide in the *destination callsign*, encoded so the result is still a legal
 * AX.25 address; longitude, speed, course and symbol live in the information
 * field, offset by 28 to keep the bytes printable.
 *
 * Destination character encoding, per character:
 *
 * | Characters | Digit | Bit | Meaning of the bit                    |
 * |------------|-------|-----|---------------------------------------|
 * | `0`-`9`    | 0-9   | 0   | standard message bit clear            |
 * | `A`-`J`    | 0-9   | 1   | custom message bit set                |
 * | `K`        | space | 1   | custom, position ambiguity            |
 * | `L`        | space | 0   | position ambiguity                    |
 * | `P`-`Y`    | 0-9   | 1   | standard message bit set              |
 * | `Z`        | space | 1   | standard, position ambiguity          |
 *
 * The bits of characters 1-3 form the message type; character 4 is
 * north/south, character 5 adds 100 to the longitude degrees, and character 6
 * is west/east.
 */
final class MicEParser implements PayloadParser
{
    /** Data type identifier, longitude (3), speed/course (3), symbol (2). */
    private const MINIMUM_LENGTH = 9;

    public function supports(DataType $type): bool
    {
        return $type->isMicE();
    }

    public function parse(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): Packet {
        if (strlen($payload) < self::MINIMUM_LENGTH) {
            throw ParseException::malformed($raw, sprintf(
                'Mic-E packet needs at least %d characters, got %d',
                self::MINIMUM_LENGTH,
                strlen($payload),
            ));
        }

        [$latitudeField, $bits, $custom] = $this->decodeDestination($destination, $raw);

        $longitudeOffset = $bits[4] === '1';
        $west = $bits[5] === '1';

        $degrees = ord($payload[1]) - 28;
        $minutes = ord($payload[2]) - 28;
        $hundredths = ord($payload[3]) - 28;

        if ($longitudeOffset) {
            $degrees += 100;
        }

        // Two ranges are remapped so that low degree values can still be sent
        // as printable bytes.
        if ($degrees >= 180 && $degrees <= 189) {
            $degrees -= 80;
        } elseif ($degrees >= 190 && $degrees <= 199) {
            $degrees -= 190;
        }

        if ($minutes >= 60) {
            $minutes -= 60;
        }

        if ($degrees < 0 || $degrees > 179 || $minutes < 0 || $minutes > 59 || $hundredths < 0 || $hundredths > 99) {
            throw ParseException::malformed($raw, 'Mic-E longitude bytes are out of range');
        }

        $longitudeField = sprintf('%03d%02d.%02d%s', $degrees, $minutes, $hundredths, $west ? 'W' : 'E');

        // Reuse the uncompressed coordinate decoder so Mic-E gets exactly the
        // same position-ambiguity handling as every other position format.
        $coordinate = Coordinate::fromAprs($latitudeField, $longitudeField);

        [$course, $speed] = $this->decodeSpeedCourse($payload, $raw);

        $symbolCode = $payload[7];
        $symbolTable = $payload[8];

        [$comment, $altitude] = $this->extractAltitude(substr($payload, 9));

        return new MicEPacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            coordinate: $coordinate,
            symbolTable: $symbolTable,
            symbolCode: $symbolCode,
            comment: rtrim($comment),
            messageType: MicEMessageType::fromBits(substr($bits, 0, 3), $custom),
            messageBits: substr($bits, 0, 3),
            gpsDataValid: $type === DataType::CurrentMicE,
            course: $course,
            speed: $speed,
            altitudeFeet: $altitude,
        );
    }

    /**
     * Pull the latitude digits and the six flag bits out of the destination.
     *
     * @return array{0: string, 1: string, 2: bool} the latitude as a `DDMM.HHN`
     *         field with spaces for ambiguous digits, the six bits, and whether
     *         the message bits came from the custom range
     */
    private function decodeDestination(Callsign $destination, string $raw): array
    {
        $text = $destination->base;

        if (strlen($text) < 6) {
            throw ParseException::malformed($raw, sprintf(
                'Mic-E destination "%s" must be at least 6 characters',
                $text,
            ));
        }

        $digits = '';
        $bits = '';
        $custom = false;

        for ($i = 0; $i < 6; ++$i) {
            $character = $text[$i];

            if ($character >= '0' && $character <= '9') {
                $digits .= $character;
                $bits .= '0';
            } elseif ($character >= 'A' && $character <= 'J') {
                $digits .= chr(ord($character) - ord('A') + ord('0'));
                $bits .= '1';
                $custom = $custom || $i < 3;
            } elseif ($character === 'K') {
                $digits .= ' ';
                $bits .= '1';
                $custom = $custom || $i < 3;
            } elseif ($character === 'L') {
                $digits .= ' ';
                $bits .= '0';
            } elseif ($character >= 'P' && $character <= 'Y') {
                $digits .= chr(ord($character) - ord('P') + ord('0'));
                $bits .= '1';
            } elseif ($character === 'Z') {
                $digits .= ' ';
                $bits .= '1';
            } else {
                throw ParseException::malformed($raw, sprintf(
                    'Character "%s" is not valid in a Mic-E destination',
                    $character,
                ));
            }
        }

        $north = $bits[3] === '1';

        // DDMM.HH, with blanks preserved so Coordinate can read the ambiguity.
        $latitudeField = substr($digits, 0, 4) . '.' . substr($digits, 4, 2) . ($north ? 'N' : 'S');

        return [$latitudeField, $bits, $custom];
    }

    /**
     * Speed and course are packed across three bytes, with 800 knots and 400
     * degrees available as offsets so senders can keep the bytes printable.
     *
     * @return array{0: int|null, 1: float}
     */
    private function decodeSpeedCourse(string $payload, string $raw): array
    {
        $sp = ord($payload[4]) - 28;
        $dc = ord($payload[5]) - 28;
        $se = ord($payload[6]) - 28;

        if ($sp < 0 || $dc < 0 || $se < 0) {
            throw ParseException::malformed($raw, 'Mic-E speed/course bytes are out of range');
        }

        $speed = $sp * 10 + intdiv($dc, 10);
        $course = ($dc % 10) * 100 + $se;

        if ($speed >= 800) {
            $speed -= 800;
        }

        if ($course >= 400) {
            $course -= 400;
        }

        return [$course === 0 ? null : $course, (float) $speed];
    }

    /**
     * Mic-E altitude is three base91 digits followed by `}`, offset by 10000
     * so it can express positions below sea level. It sits at the start of the
     * comment, but a type byte may precede it, so scan for the terminator.
     *
     * @return array{0: string, 1: int|null} the comment without the altitude, and feet
     */
    private function extractAltitude(string $comment): array
    {
        $terminator = strpos($comment, '}');

        if ($terminator === false || $terminator < 3) {
            return [$comment, null];
        }

        $digits = substr($comment, $terminator - 3, 3);

        if (!Base91::isValid($digits)) {
            return [$comment, null];
        }

        $metres = Base91::decode($digits) - 10000;
        $stripped = substr($comment, 0, $terminator - 3) . substr($comment, $terminator + 1);

        // Mic-E altitude is metres; the rest of the library works in feet.
        return [$stripped, (int) round($metres / 0.3048)];
    }
}
