<?php

declare(strict_types=1);

namespace Aprs\Packet;

/**
 * Distinguishes the three forms an APRS message payload can take.
 */
enum MessageKind: string
{
    /** An ordinary message, optionally carrying a message number. */
    case Message = 'message';

    /** An acknowledgement of a previously received message number. */
    case Ack = 'ack';

    /** A rejection of a previously received message number. */
    case Reject = 'rej';
}
