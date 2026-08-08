<?php

declare(strict_types=1);

namespace Aprs\Value;

use Aprs\Exception\ParseException;

/**
 * One hop in a digipeater path, e.g. `WIDE2-1` or a used hop `YB0X-1*`.
 *
 * Path elements are stored leniently as text rather than as {@see Callsign},
 * because a real APRS-IS path also carries aliases and q-constructs
 * (`WIDE1-1`, `TCPIP*`, `qAR`, `T2SYDNEY`) that are not valid callsigns.
 * Use {@see toCallsign()} when a hop really is a station.
 */
final class Digipeater implements \Stringable
{
    public readonly string $call;

    /**
     * @param string $call the hop identifier without the has-been-repeated `*`
     * @param bool   $used whether the hop carries the has-been-repeated flag
     */
    public function __construct(string $call, public readonly bool $used = false)
    {
        $call = trim($call);

        if (!preg_match('/^[A-Za-z0-9]{1,9}(-[0-9A-Za-z]{1,2})?$/', $call)) {
            throw ParseException::malformed($call, 'Not a valid digipeater path element');
        }

        $this->call = $call;
    }

    /**
     * Parse a single path element, honouring a trailing `*`.
     */
    public static function fromString(string $element): self
    {
        $element = trim($element);
        $used = str_ends_with($element, '*');

        return new self($used ? substr($element, 0, -1) : $element, $used);
    }

    /**
     * True for the generic `WIDEn-N` / `TRACEn-N` style flooding aliases.
     */
    public function isAlias(): bool
    {
        return (bool) preg_match('/^(WIDE|TRACE|RELAY|ECHO|GATE)[0-9]?(-[0-9]+)?$/i', $this->call);
    }

    /**
     * True for APRS-IS q-constructs such as `qAR` or `qAC`.
     */
    public function isQConstruct(): bool
    {
        return (bool) preg_match('/^q[A-Z]{2}$/', $this->call);
    }

    /**
     * The hop as a {@see Callsign}, or null if it is not a valid callsign.
     */
    public function toCallsign(): ?Callsign
    {
        return Callsign::tryFromString($this->call);
    }

    public function markUsed(): self
    {
        return $this->used ? $this : new self($this->call, true);
    }

    public function toString(): string
    {
        return $this->used ? $this->call . '*' : $this->call;
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
