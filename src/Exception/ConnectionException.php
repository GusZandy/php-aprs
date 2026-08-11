<?php

declare(strict_types=1);

namespace Aprs\Exception;

/**
 * Thrown when an APRS-IS connection cannot be established, is lost, or the
 * server refuses the login.
 */
final class ConnectionException extends \RuntimeException implements AprsException
{
    public static function cannotConnect(string $address, string $reason): self
    {
        return new self(sprintf('Could not connect to %s: %s', $address, $reason));
    }

    public static function notConnected(): self
    {
        return new self('Not connected — call connect() first');
    }

    public static function disconnected(string $address): self
    {
        return new self(sprintf('Connection to %s was closed by the peer', $address));
    }

    public static function writeFailed(string $address): self
    {
        return new self(sprintf('Failed to write to %s', $address));
    }

    public static function loginRejected(string $response): self
    {
        return new self(sprintf('APRS-IS server rejected the login: %s', $response));
    }

    public static function loginTimedOut(): self
    {
        return new self('Timed out waiting for the APRS-IS login response');
    }

    public static function readOnly(): self
    {
        return new self('This client logged in read-only and cannot send packets');
    }
}
