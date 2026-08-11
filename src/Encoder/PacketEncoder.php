<?php

declare(strict_types=1);

namespace Aprs\Encoder;

use Aprs\Exception\EncodeException;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Wraps an information field in a TNC2 envelope: `SOURCE>DEST,PATH:payload`.
 *
 * The encoders in this namespace produce payloads; this class turns one into a
 * complete packet ready to hand to {@see \Aprs\Client\AprsIsClient::send()}.
 */
final class PacketEncoder
{
    /**
     * Destination (tocall) used when none is given.
     *
     * `APZ` is the reserved prefix for experimental and unregistered software,
     * which is what an application built on this library is until it registers
     * its own tocall with the APRS working group.
     */
    public const DEFAULT_DESTINATION = 'APZPHP';

    /**
     * A conservative default path: one local hop plus one wide hop. Deeper
     * paths flood the network and are considered poor practice on the
     * congested 2 m APRS channel.
     */
    public const DEFAULT_PATH = 'WIDE1-1,WIDE2-1';

    /** APRS-IS accepts information fields up to 256 bytes. */
    private const MAX_PAYLOAD_LENGTH = 256;

    /**
     * @param bool $allowControlCharacters permit bytes below 0x20 other than
     *        CR and LF. Only Mic-E needs this: its longitude and course bytes
     *        legitimately fall in the control range for some positions, and
     *        rejecting them would make those positions unencodable. CR and LF
     *        stay forbidden regardless, because they would break framing.
     */
    public static function encode(
        Callsign|string $source,
        string $payload,
        Callsign|string $destination = self::DEFAULT_DESTINATION,
        Path|string|null $path = self::DEFAULT_PATH,
        bool $allowControlCharacters = false,
    ): string {
        if ($payload === '') {
            throw EncodeException::empty('Payload');
        }

        if (strlen($payload) > self::MAX_PAYLOAD_LENGTH) {
            throw EncodeException::tooLong('Payload', strlen($payload), self::MAX_PAYLOAD_LENGTH);
        }

        $forbidden = $allowControlCharacters ? '/[\r\n]/' : '/[\x00-\x1F\x7F]/';

        if (preg_match($forbidden, $payload) === 1) {
            throw EncodeException::controlCharacters('Payload');
        }

        $source = $source instanceof Callsign ? $source : Callsign::fromString($source);
        $destination = $destination instanceof Callsign ? $destination : Callsign::fromString($destination);

        $header = $source->toString() . '>' . $destination->toString();
        $path = self::normalisePath($path);

        if (!$path->isEmpty()) {
            $header .= ',' . $path->toString();
        }

        return $header . ':' . $payload;
    }

    private static function normalisePath(Path|string|null $path): Path
    {
        if ($path === null) {
            return new Path();
        }

        return $path instanceof Path ? $path : Path::fromString($path);
    }
}
