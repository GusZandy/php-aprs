<?php

declare(strict_types=1);

namespace Aprs\Client;

use Aprs\Exception\ConnectionException;

/**
 * A {@see Connection} backed by a PHP stream socket.
 *
 * This uses core stream functions rather than `ext-sockets`, so the library
 * needs no PHP extensions at all. The read timeout is what keeps a receive
 * loop responsive: `readLine()` gives up after that long and returns null, so
 * the caller can do periodic work (keepalives, stop checks) on an idle feed.
 */
final class StreamConnection implements Connection
{
    /** @var resource|null */
    private $stream;

    /**
     * @param float $connectTimeout seconds to wait for the TCP handshake
     * @param float $readTimeout    seconds a read may block before returning null
     */
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly float $connectTimeout = 10.0,
        private readonly float $readTimeout = 30.0,
    ) {
    }

    public function connect(): void
    {
        if ($this->isConnected()) {
            return;
        }

        $errorNumber = 0;
        $errorMessage = '';

        $stream = @stream_socket_client(
            sprintf('tcp://%s:%d', $this->host, $this->port),
            $errorNumber,
            $errorMessage,
            $this->connectTimeout,
            \STREAM_CLIENT_CONNECT,
        );

        if ($stream === false) {
            throw ConnectionException::cannotConnect(
                $this->remoteAddress(),
                $errorMessage !== '' ? $errorMessage : sprintf('error %d', $errorNumber),
            );
        }

        $this->stream = $stream;

        stream_set_blocking($stream, true);
        $this->applyReadTimeout($stream);
    }

    public function isConnected(): bool
    {
        return is_resource($this->stream);
    }

    public function readLine(): ?string
    {
        $stream = $this->requireStream();
        $line = fgets($stream);

        if ($line !== false) {
            return rtrim($line, "\r\n");
        }

        $meta = stream_get_meta_data($stream);

        // A timeout means the feed is merely idle; let the caller loop again.
        if ($meta['timed_out'] === true) {
            return null;
        }

        if (feof($stream)) {
            throw ConnectionException::disconnected($this->remoteAddress());
        }

        return null;
    }

    public function write(string $data): void
    {
        $stream = $this->requireStream();
        $remaining = strlen($data);

        while ($remaining > 0) {
            $written = @fwrite($stream, substr($data, strlen($data) - $remaining));

            if ($written === false || $written === 0) {
                throw ConnectionException::writeFailed($this->remoteAddress());
            }

            $remaining -= $written;
        }
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }

        $this->stream = null;
    }

    public function remoteAddress(): string
    {
        return sprintf('%s:%d', $this->host, $this->port);
    }

    /**
     * @return resource
     */
    private function requireStream()
    {
        if (!is_resource($this->stream)) {
            throw ConnectionException::notConnected();
        }

        return $this->stream;
    }

    /**
     * @param resource $stream
     */
    private function applyReadTimeout($stream): void
    {
        $seconds = (int) floor($this->readTimeout);
        $microseconds = (int) round(($this->readTimeout - $seconds) * 1_000_000);

        stream_set_timeout($stream, $seconds, $microseconds);
    }
}
