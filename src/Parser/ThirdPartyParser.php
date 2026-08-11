<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\Packet;
use Aprs\Packet\ThirdPartyPacket;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Decodes third-party traffic (`}`), which carries a whole packet inside
 * another one (APRS 101, chapter 17).
 *
 * The payload after `}` is itself a complete TNC2 line, so decoding is just
 * recursion:
 *
 *     YB0IGATE>APRS,TCPIP*:}YC2UTC-9>APRS,TCPIP,YB0IGATE*:!0748.00S/11022.00E>Hi
 *     ^ relaying station                ^ original packet, parsed in full
 *
 * Without this, a live APRS-IS feed hands you an undecodable payload that has
 * a perfectly good position report inside it.
 */
final class ThirdPartyParser implements PayloadParser, ParserAware
{
    /**
     * Relayed traffic can legitimately cross two or three gateways. Beyond
     * that it is far more likely to be a loop than a real path, and recursing
     * without a limit on hostile input would exhaust the stack.
     */
    private const MAX_DEPTH = 3;

    private ?PacketParser $parser = null;

    private int $depth = 0;

    public function setPacketParser(PacketParser $parser): void
    {
        $this->parser = $parser;
    }

    public function supports(DataType $type): bool
    {
        return $type === DataType::ThirdPartyTraffic;
    }

    public function parse(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): Packet {
        $innerLine = substr($payload, 1);

        if (trim($innerLine) === '') {
            throw ParseException::malformed($raw, 'Third-party traffic carries no inner packet');
        }

        if ($this->depth >= self::MAX_DEPTH) {
            throw ParseException::malformed($raw, sprintf(
                'Third-party traffic is nested more than %d deep, which suggests a relay loop',
                self::MAX_DEPTH,
            ));
        }

        $parser = $this->parser ?? new PacketParser();

        ++$this->depth;

        try {
            $inner = $parser->parse($innerLine);
        } catch (ParseException $e) {
            // Say which half failed. Without this the message describes the
            // inner line while the raw shows the outer one, which reads as a
            // contradiction.
            throw new ParseException($raw, 'Third-party inner packet: ' . $e->reason, $e);
        } finally {
            --$this->depth;
        }

        return new ThirdPartyPacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            inner: $inner,
        );
    }
}
