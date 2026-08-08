<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Immutable base type for every decoded packet.
 *
 * A packet always exposes its TNC2 envelope (source, destination, path) and
 * the untouched raw text and payload, regardless of whether the payload
 * itself could be interpreted.
 */
abstract class Packet implements \Stringable
{
    public function __construct(
        public readonly Callsign $source,
        public readonly Callsign $destination,
        public readonly Path $path,
        public readonly string $payload,
        public readonly string $raw,
    ) {
    }

    /**
     * The Data Type Identifier of this payload, if it is a recognised one.
     */
    public function dataType(): ?DataType
    {
        return DataType::fromPayload($this->payload);
    }

    /**
     * Re-render the packet in TNC2 form. This reproduces the original text for
     * any packet obtained from the parser.
     */
    public function toTnc2(): string
    {
        $header = $this->source->toString() . '>' . $this->destination->toString();

        if (!$this->path->isEmpty()) {
            $header .= ',' . $this->path->toString();
        }

        return $header . ':' . $this->payload;
    }

    public function __toString(): string
    {
        return $this->toTnc2();
    }
}
