<?php

declare(strict_types=1);

namespace Aprs\Value;

use Aprs\Exception\InvalidCallsignException;

/**
 * An AX.25 station callsign with an optional SSID.
 *
 * The base callsign is 1-6 alphanumeric characters (upper-cased on
 * construction) and the SSID is an integer 0-15, where 0 means "no SSID" and
 * is omitted from the string form.
 *
 * Example: `YC2UTC-9` -> base `YC2UTC`, ssid `9`.
 */
final class Callsign implements \Stringable
{
    public readonly string $base;

    public readonly int $ssid;

    public function __construct(string $base, int $ssid = 0)
    {
        $base = strtoupper(trim($base));

        if ($base === '') {
            throw new InvalidCallsignException($base, 'base callsign is empty');
        }

        if (!preg_match('/^[A-Z0-9]{1,6}$/', $base)) {
            throw new InvalidCallsignException(
                $base,
                'base callsign must be 1-6 alphanumeric characters',
            );
        }

        if ($ssid < 0 || $ssid > 15) {
            throw new InvalidCallsignException($base, sprintf('SSID %d is outside the range 0-15', $ssid));
        }

        $this->base = $base;
        $this->ssid = $ssid;
    }

    /**
     * Parse a callsign in `BASE` or `BASE-SSID` form.
     *
     * @throws InvalidCallsignException if the input is not a valid callsign
     */
    public static function fromString(string $callsign): self
    {
        $callsign = trim($callsign);

        if (!str_contains($callsign, '-')) {
            return new self($callsign);
        }

        [$base, $ssid] = explode('-', $callsign, 2);

        if ($ssid === '' || !ctype_digit($ssid)) {
            throw new InvalidCallsignException($callsign, 'SSID must be a number between 0 and 15');
        }

        return new self($base, (int) $ssid);
    }

    /**
     * Like {@see fromString()} but returns null instead of throwing.
     */
    public static function tryFromString(string $callsign): ?self
    {
        try {
            return self::fromString($callsign);
        } catch (InvalidCallsignException) {
            return null;
        }
    }

    public function hasSsid(): bool
    {
        return $this->ssid !== 0;
    }

    /**
     * The callsign without its SSID — this is what the APRS-IS passcode is
     * derived from.
     */
    public function withoutSsid(): self
    {
        return $this->ssid === 0 ? $this : new self($this->base);
    }

    public function withSsid(int $ssid): self
    {
        return new self($this->base, $ssid);
    }

    /**
     * Compare two callsigns including SSID.
     */
    public function equals(self $other): bool
    {
        return $this->base === $other->base && $this->ssid === $other->ssid;
    }

    /**
     * Compare ignoring SSID, e.g. `YC2UTC-9` matches `YC2UTC-7`.
     */
    public function isSameStation(self $other): bool
    {
        return $this->base === $other->base;
    }

    public function toString(): string
    {
        return $this->ssid === 0 ? $this->base : $this->base . '-' . $this->ssid;
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
