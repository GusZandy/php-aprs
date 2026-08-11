<?php

declare(strict_types=1);

namespace Aprs\Tests\Client;

use Aprs\Client\Connection;
use Aprs\Exception\ConnectionException;

/**
 * A scripted {@see Connection} for testing the client without a socket.
 *
 * Queue up the lines the server should "send"; a null entry simulates a read
 * timeout, and running out of lines simulates the peer disconnecting.
 */
final class FakeConnection implements Connection
{
    /** @var list<string|null> */
    private array $inbox;

    /** @var list<string> */
    public array $written = [];

    public bool $connected = false;

    public int $connectCalls = 0;

    public int $closeCalls = 0;

    /**
     * @param list<string|null> $inbox
     */
    public function __construct(array $inbox = [], public readonly bool $failToConnect = false)
    {
        $this->inbox = $inbox;
    }

    /**
     * Queue more lines mid-test.
     *
     * @param list<string|null> $lines
     */
    public function push(array $lines): void
    {
        foreach ($lines as $line) {
            $this->inbox[] = $line;
        }
    }

    public function connect(): void
    {
        ++$this->connectCalls;

        if ($this->failToConnect) {
            throw ConnectionException::cannotConnect($this->remoteAddress(), 'refused by test double');
        }

        $this->connected = true;
    }

    public function isConnected(): bool
    {
        return $this->connected;
    }

    public function readLine(): ?string
    {
        if (!$this->connected) {
            throw ConnectionException::notConnected();
        }

        if ($this->inbox === []) {
            throw ConnectionException::disconnected($this->remoteAddress());
        }

        return array_shift($this->inbox);
    }

    public function write(string $data): void
    {
        if (!$this->connected) {
            throw ConnectionException::notConnected();
        }

        $this->written[] = $data;
    }

    public function close(): void
    {
        ++$this->closeCalls;
        $this->connected = false;
    }

    public function remoteAddress(): string
    {
        return 'fake:14580';
    }

    /**
     * The last thing written, with its line ending stripped.
     */
    public function lastWrite(): ?string
    {
        if ($this->written === []) {
            return null;
        }

        return rtrim($this->written[array_key_last($this->written)], "\r\n");
    }
}
