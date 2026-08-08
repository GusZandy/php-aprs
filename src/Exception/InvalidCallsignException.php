<?php

declare(strict_types=1);

namespace Aprs\Exception;

/**
 * Thrown when a string cannot be interpreted as a valid AX.25/APRS callsign.
 */
final class InvalidCallsignException extends \InvalidArgumentException implements AprsException
{
    public function __construct(public readonly string $input, string $reason)
    {
        parent::__construct(sprintf('Invalid callsign "%s": %s', $input, $reason));
    }
}
