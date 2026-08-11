<?php

declare(strict_types=1);

namespace Aprs\Client;

use Aprs\Value\Callsign;

/**
 * Connection and login settings for {@see AprsIsClient}.
 *
 * Use {@see readOnly()} for receive-only tools — the overwhelmingly common
 * case — and {@see authenticated()} when the client also needs to inject
 * packets, which requires a real passcode and a licence to transmit.
 */
final class ClientOptions
{
    /** Rotating DNS pool that spreads load across the tier-2 server network. */
    public const DEFAULT_HOST = 'rotate.aprs2.net';

    /** The filtered-feed port. Port 14580 is the one that honours `filter`. */
    public const DEFAULT_PORT = 14580;

    public function __construct(
        public readonly Callsign $callsign,
        public readonly int $passcode = Passcode::READ_ONLY,
        public readonly ?Filter $filter = null,
        public readonly string $host = self::DEFAULT_HOST,
        public readonly int $port = self::DEFAULT_PORT,
        public readonly string $softwareName = 'php-aprs',
        public readonly string $softwareVersion = '0.1',
        public readonly float $connectTimeout = 10.0,
        public readonly float $readTimeout = 30.0,
    ) {
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException(sprintf('Port %d is outside 1..65535', $port));
        }

        if (trim($host) === '') {
            throw new \InvalidArgumentException('Host cannot be empty');
        }

        // The login line is whitespace-delimited, so these must not contain spaces.
        if (preg_match('/^\S+$/', $softwareName) !== 1) {
            throw new \InvalidArgumentException('Software name cannot be empty or contain whitespace');
        }

        if (preg_match('/^\S+$/', $softwareVersion) !== 1) {
            throw new \InvalidArgumentException('Software version cannot be empty or contain whitespace');
        }
    }

    /**
     * A receive-only login. The server accepts the connection but will not
     * gate anything this client sends.
     */
    public static function readOnly(Callsign|string $callsign, ?Filter $filter = null): self
    {
        return new self(
            callsign: $callsign instanceof Callsign ? $callsign : Callsign::fromString($callsign),
            passcode: Passcode::READ_ONLY,
            filter: $filter,
        );
    }

    /**
     * A transmit-capable login, with the passcode derived from the callsign.
     *
     * Only use this if you hold the licence for the callsign — injecting
     * packets under someone else's callsign is both antisocial and, in most
     * jurisdictions, illegal.
     */
    public static function authenticated(Callsign|string $callsign, ?Filter $filter = null): self
    {
        $callsign = $callsign instanceof Callsign ? $callsign : Callsign::fromString($callsign);

        return new self(
            callsign: $callsign,
            passcode: Passcode::generate($callsign),
            filter: $filter,
        );
    }

    public function withServer(string $host, int $port = self::DEFAULT_PORT): self
    {
        return new self(
            callsign: $this->callsign,
            passcode: $this->passcode,
            filter: $this->filter,
            host: $host,
            port: $port,
            softwareName: $this->softwareName,
            softwareVersion: $this->softwareVersion,
            connectTimeout: $this->connectTimeout,
            readTimeout: $this->readTimeout,
        );
    }

    public function withFilter(?Filter $filter): self
    {
        return new self(
            callsign: $this->callsign,
            passcode: $this->passcode,
            filter: $filter,
            host: $this->host,
            port: $this->port,
            softwareName: $this->softwareName,
            softwareVersion: $this->softwareVersion,
            connectTimeout: $this->connectTimeout,
            readTimeout: $this->readTimeout,
        );
    }

    public function withSoftware(string $name, string $version): self
    {
        return new self(
            callsign: $this->callsign,
            passcode: $this->passcode,
            filter: $this->filter,
            host: $this->host,
            port: $this->port,
            softwareName: $name,
            softwareVersion: $version,
            connectTimeout: $this->connectTimeout,
            readTimeout: $this->readTimeout,
        );
    }

    public function isReadOnly(): bool
    {
        return $this->passcode < 0;
    }

    /**
     * Build the APRS-IS login line, without its trailing newline.
     *
     * Format: `user CALL pass PASSCODE vers NAME VERSION [filter CLAUSES]`
     */
    public function loginLine(): string
    {
        $line = sprintf(
            'user %s pass %d vers %s %s',
            $this->callsign->toString(),
            $this->passcode,
            $this->softwareName,
            $this->softwareVersion,
        );

        if ($this->filter !== null && !$this->filter->isEmpty()) {
            $line .= ' filter ' . $this->filter->toString();
        }

        return $line;
    }
}
