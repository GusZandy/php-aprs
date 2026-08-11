<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Third-party traffic (`}`) — a complete packet carried inside another.
 *
 * This is how a station relays traffic it did not originate: an igate passing
 * an RF packet to APRS-IS, or a gateway bridging another network. The envelope
 * identifies the *relaying* station; {@see $inner} is the original packet, with
 * its own source, path and payload.
 *
 * When attributing a position to a station, read it from `$inner`. Using the
 * outer source would credit every relayed packet to the igate.
 */
final class ThirdPartyPacket extends Packet
{
    public function __construct(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        public readonly Packet $inner,
    ) {
        parent::__construct($source, $destination, $path, $payload, $raw);
    }

    /**
     * The original packet, unwrapping any nested third-party envelopes.
     *
     * Relayed traffic occasionally passes through more than one gateway, so
     * the first `inner` is not always the original.
     */
    public function innermost(): Packet
    {
        $packet = $this->inner;

        while ($packet instanceof self) {
            $packet = $packet->inner;
        }

        return $packet;
    }

    /**
     * The station that originated the traffic, as opposed to the one relaying
     * it.
     */
    public function originalSource(): Callsign
    {
        return $this->innermost()->source;
    }

    /**
     * How many third-party envelopes wrap the original packet.
     */
    public function depth(): int
    {
        $depth = 1;
        $packet = $this->inner;

        while ($packet instanceof self) {
            ++$depth;
            $packet = $packet->inner;
        }

        return $depth;
    }
}
