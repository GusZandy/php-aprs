<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\Packet;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Decodes one family of APRS payloads.
 *
 * Implementations are registered with {@see PacketParser}, which dispatches on
 * the Data Type Identifier and hands over the already-decoded TNC2 envelope.
 */
interface PayloadParser
{
    /**
     * Whether this parser handles the given Data Type Identifier.
     */
    public function supports(DataType $type): bool;

    /**
     * @param string $payload the information field, including its identifier byte
     * @param string $raw     the complete original packet, for error reporting
     *
     * @throws ParseException if the payload is malformed
     */
    public function parse(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): Packet;
}
