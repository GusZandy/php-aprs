<?php

declare(strict_types=1);

namespace Aprs\Client;

use Aprs\Exception\ConnectionException;

/**
 * A line-oriented transport to an APRS-IS server.
 *
 * Kept as an interface so {@see AprsIsClient} can be driven by a real socket
 * in production and by a scripted double in tests, and so alternative
 * transports (TLS, a local proxy, a replay of a capture file) can be dropped
 * in without touching the client.
 */
interface Connection
{
    /**
     * Open the transport. Calling this on an already-open connection is a
     * no-op.
     *
     * @throws ConnectionException if the connection cannot be established
     */
    public function connect(): void;

    public function isConnected(): bool;

    /**
     * Read one line, without its trailing newline.
     *
     * Returns null when the read timeout elapsed with no data — that is an
     * idle connection, not an error, and the caller should simply try again.
     *
     * @throws ConnectionException if the peer closed the connection
     *
     * @phpstan-impure each call consumes input, so repeated calls differ
     */
    public function readLine(): ?string;

    /**
     * Write raw bytes. The caller is responsible for line endings.
     *
     * @throws ConnectionException if the write fails
     */
    public function write(string $data): void;

    public function close(): void;

    /**
     * A human-readable description of the peer, for error messages.
     */
    public function remoteAddress(): string;
}
