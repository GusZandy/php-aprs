<?php

declare(strict_types=1);

namespace Aprs\Client;

use Aprs\Value\Callsign;

/**
 * Computes the APRS-IS login passcode for a callsign.
 *
 * The passcode is a deterministic 15-bit hash of the *base* callsign — the
 * SSID is ignored, so `YC2UTC`, `YC2UTC-9` and `YC2UTC-15` all share a single
 * passcode. It is an identity check rather than a secret: it only shows that
 * the login matches the callsign being claimed, and anyone can compute it.
 *
 * Passing {@see READ_ONLY} instead logs in without claiming transmit rights.
 */
final class Passcode
{
    /** Read-only login: receive traffic, but the server rejects anything sent. */
    public const READ_ONLY = -1;

    private const SEED = 0x73E2;
    private const MASK = 0x7FFF;

    /**
     * @param Callsign|string $callsign a callsign, with or without an SSID
     */
    public static function generate(Callsign|string $callsign): int
    {
        $base = $callsign instanceof Callsign
            ? $callsign->base
            : strtoupper(explode('-', trim($callsign), 2)[0]);

        $hash = self::SEED;
        $length = strlen($base);

        // Characters are consumed in pairs, high byte first. An odd-length
        // callsign XORs its last character against an implicit trailing NUL,
        // which is what the reference C implementation does by reading one
        // past the end of the null-terminated string.
        for ($i = 0; $i < $length; $i += 2) {
            $hash ^= ord($base[$i]) << 8;
            $hash ^= $i + 1 < $length ? ord($base[$i + 1]) : 0;
        }

        return $hash & self::MASK;
    }

    /**
     * Whether a passcode is the correct one for a callsign.
     */
    public static function verify(Callsign|string $callsign, int $passcode): bool
    {
        return $passcode === self::generate($callsign);
    }
}
