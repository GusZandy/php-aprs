<?php

declare(strict_types=1);

namespace Aprs\Parser;

/**
 * Implemented by payload parsers that need to parse packets themselves.
 *
 * Third-party traffic carries a whole packet inside its payload, so its parser
 * has to call back into the {@see PacketParser}. Rather than build a second
 * parser and lose any custom payload parsers the caller registered, the parser
 * hands itself over through this interface.
 */
interface ParserAware
{
    public function setPacketParser(PacketParser $parser): void;
}
