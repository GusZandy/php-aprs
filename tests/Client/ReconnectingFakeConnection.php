<?php

declare(strict_types=1);

namespace Aprs\Tests\Client;

use Aprs\Client\Connection;
use Aprs\Exception\ConnectionException;

/**
 * A {@see Connection} double that hands out a fresh scripted session on every
 * connect, so reconnection behaviour can be tested.
 *
 * Running out of lines within a session simulates the peer hanging up; running
 * out of sessions means any further connect attempt fails outright.
 */
final class ReconnectingFakeConnection implements Connection
{
    /** @var list<list<string|null>> */
    private array $sessions;

    /** @var list<string|null> */
    private array $inbox = [];

    /** @var list<string> */
    public array $written = [];

    public int $connectCalls = 0;

    public int $closeCalls = 0;

    private bool $connected = false;

    /**
     * @param list<list<string|null>> $sessions one scripted inbox per connect
     */
    public function __construct(array $sessions)
    {
        $this->sessions = $sessions;
    }

    public function connect(): void
    {
        ++$this->connectCalls;

        if ($this->sessions === []) {
            throw ConnectionException::cannotConnect($this->remoteAddress(), 'no sessions left in the test double');
        }

        $this->inbox = array_shift($this->sessions);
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
        $this->inbox = [];
    }

    public function remoteAddress(): string
    {
        return 'fake:14580';
    }
}
