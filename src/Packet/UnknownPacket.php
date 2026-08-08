<?php

declare(strict_types=1);

namespace Aprs\Packet;

/**
 * A packet whose TNC2 envelope parsed cleanly but whose payload this version
 * of the library does not decode.
 *
 * This is deliberately not an error: the envelope is still useful, and the
 * payload is preserved verbatim.
 */
final class UnknownPacket extends Packet
{
}
