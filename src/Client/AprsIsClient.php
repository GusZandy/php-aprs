<?php

declare(strict_types=1);

namespace Aprs\Client;

use Aprs\Exception\ConnectionException;
use Aprs\Exception\ParseException;
use Aprs\Packet\Packet;
use Aprs\Parser\PacketParser;

/**
 * Connects to an APRS-IS server, logs in, and streams decoded packets.
 *
 * ```php
 * $client = new AprsIsClient(ClientOptions::readOnly('YC2UTC', Filter::create()->range(-7.8, 110.37, 100)));
 * $client->connect();
 * $client->run(function (Packet $packet): void {
 *     echo $packet->source, ' ', $packet->payload, PHP_EOL;
 * });
 * ```
 *
 * Malformed packets never abort the loop: they are routed to the optional
 * `$onMalformed` callback with the raw line intact. Lines beginning with `#`
 * are server comments (banners, keepalives) rather than packets, and go to the
 * handler registered with {@see onServerMessage()}.
 *
 * Automatic reconnection is deliberately not built in yet — {@see run()}
 * propagates a {@see ConnectionException} so the caller stays in control of
 * retry policy.
 */
final class AprsIsClient
{
    private Connection $connection;

    private PacketParser $parser;

    private bool $loggedIn = false;

    private bool $verified = false;

    private ?string $serverSoftware = null;

    private bool $running = false;

    /** @var (callable(string): void)|null */
    private $serverMessageHandler = null;

    /** @var (callable(float): void)|null */
    private $sleeper = null;

    public function __construct(
        private readonly ClientOptions $options,
        ?Connection $connection = null,
        ?PacketParser $parser = null,
    ) {
        $this->connection = $connection ?? new StreamConnection(
            $options->host,
            $options->port,
            $options->connectTimeout,
            $options->readTimeout,
        );

        $this->parser = $parser ?? new PacketParser();
    }

    /**
     * Register a handler for server comment lines (those starting with `#`),
     * such as the software banner and the periodic keepalives.
     *
     * @param callable(string): void $handler
     */
    public function onServerMessage(callable $handler): self
    {
        $this->serverMessageHandler = $handler;

        return $this;
    }

    /**
     * Open the connection and complete the login handshake.
     *
     * @throws ConnectionException if the connection or the login fails
     */
    public function connect(): void
    {
        $this->connection->connect();
        $this->connection->write($this->options->loginLine() . "\r\n");
        $this->awaitLoginResponse();
    }

    /**
     * Whether the server confirmed the callsign/passcode pair. A read-only
     * login reports false, which is expected and not an error.
     */
    public function isVerified(): bool
    {
        return $this->verified;
    }

    /**
     * The server software string from the login response, e.g. `T2SYDNEY`.
     */
    public function serverSoftware(): ?string
    {
        return $this->serverSoftware;
    }

    public function isConnected(): bool
    {
        return $this->connection->isConnected();
    }

    /**
     * Read and decode the next packet.
     *
     * Returns null when the read timed out with no traffic, which on a
     * narrowly filtered feed is entirely normal.
     *
     * @throws ConnectionException if the peer disconnects
     * @throws ParseException      if a line is not a well-formed packet
     */
    public function readPacket(): ?Packet
    {
        $line = $this->readLine();

        return $line === null ? null : $this->parser->parse($line);
    }

    /**
     * Read the next non-comment line verbatim, dispatching server comments to
     * the registered handler along the way.
     *
     * Returns null on a read timeout.
     *
     * @phpstan-impure consumes from the socket, so two identical calls return
     *                 different results and callbacks may change client state
     */
    public function readLine(): ?string
    {
        while (true) {
            $line = $this->connection->readLine();

            if ($line === null) {
                return null;
            }

            if ($line === '') {
                continue;
            }

            if ($line[0] === '#') {
                $this->dispatchServerMessage($line);
                continue;
            }

            return $line;
        }
    }

    /**
     * Loop, handing each decoded packet to `$onPacket`, until {@see stop()} is
     * called or the connection drops.
     *
     * @param callable(Packet): void                         $onPacket
     * @param (callable(ParseException, string): void)|null   $onMalformed receives the
     *        exception and the raw line; when omitted, malformed packets are skipped
     * @param (callable(): void)|null                        $onIdle called each time a read
     *        times out with no traffic — useful for keepalives or stop checks
     *
     * @throws ConnectionException if the connection drops
     */
    public function run(callable $onPacket, ?callable $onMalformed = null, ?callable $onIdle = null): void
    {
        $this->running = true;

        while ($this->running) {
            $line = $this->readLine();

            if ($line === null) {
                if ($onIdle !== null) {
                    $onIdle();
                }

                continue;
            }

            try {
                $packet = $this->parser->parse($line);
            } catch (ParseException $e) {
                if ($onMalformed !== null) {
                    $onMalformed($e, $line);
                }

                continue;
            }

            $onPacket($packet);
        }
    }

    /**
     * Ask {@see run()} to return after the packet currently being handled.
     */
    public function stop(): void
    {
        $this->running = false;
    }

    /**
     * Like {@see run()}, but reconnects with backoff when the link drops.
     *
     * A successful reconnection resets the backoff, so a link that fails once
     * an hour retries quickly each time rather than creeping towards the
     * ceiling. {@see stop()} still ends the loop, and the final
     * {@see ConnectionException} is rethrown if the policy runs out of
     * attempts.
     *
     * @param callable(Packet): void                          $onPacket
     * @param (callable(ConnectionException, int): void)|null  $onDisconnect receives the
     *        error and the number of consecutive failures so far
     * @param (callable(ParseException, string): void)|null    $onMalformed
     * @param (callable(): void)|null                         $onIdle
     */
    public function runForever(
        callable $onPacket,
        ?ReconnectPolicy $policy = null,
        ?callable $onDisconnect = null,
        ?callable $onMalformed = null,
        ?callable $onIdle = null,
    ): void {
        $policy ??= ReconnectPolicy::persistent();
        $failures = 0;

        $this->running = true;

        while ($this->running) {
            try {
                if (!$this->isConnected() || !$this->loggedIn) {
                    $this->connect();
                }

                // Reaching a live connection clears the backoff.
                $failures = 0;

                $this->run($onPacket, $onMalformed, $onIdle);
            } catch (ConnectionException $e) {
                if (!$this->running) {
                    return;
                }

                ++$failures;
                $this->closeQuietly();

                if ($onDisconnect !== null) {
                    $onDisconnect($e, $failures);
                }

                if (!$policy->shouldRetry($failures)) {
                    throw $e;
                }

                $this->sleep($policy->delayFor($failures));
            }
        }
    }

    /**
     * Replace the sleep used by {@see runForever()}. Tests inject a no-op so
     * they do not actually wait.
     *
     * @param callable(float): void $sleeper
     */
    public function setSleeper(callable $sleeper): self
    {
        $this->sleeper = $sleeper;

        return $this;
    }

    private function sleep(float $seconds): void
    {
        if ($this->sleeper !== null) {
            ($this->sleeper)($seconds);

            return;
        }

        usleep((int) round($seconds * 1_000_000));
    }

    private function closeQuietly(): void
    {
        $wasRunning = $this->running;

        try {
            $this->connection->close();
        } catch (\Throwable) {
            // Already broken; nothing useful to do.
        }

        $this->loggedIn = false;
        $this->verified = false;
        $this->running = $wasRunning;
    }

    /**
     * Send a packet to APRS-IS.
     *
     * @throws ConnectionException if the client logged in read-only
     */
    public function send(Packet|string $packet): void
    {
        if ($this->options->isReadOnly()) {
            throw ConnectionException::readOnly();
        }

        $text = $packet instanceof Packet ? $packet->toTnc2() : rtrim($packet, "\r\n");

        if (trim($text) === '') {
            throw new \InvalidArgumentException('Refusing to send an empty packet');
        }

        $this->connection->write($text . "\r\n");
    }

    public function close(): void
    {
        $this->running = false;
        $this->loggedIn = false;
        $this->verified = false;
        $this->connection->close();
    }

    /**
     * Read server comments until the `# logresp` line arrives.
     */
    private function awaitLoginResponse(): void
    {
        while (true) {
            $line = $this->connection->readLine();

            if ($line === null) {
                throw ConnectionException::loginTimedOut();
            }

            if ($line === '') {
                continue;
            }

            if ($line[0] !== '#') {
                // Traffic before the login response: unusual, but the server
                // clearly accepted us, so treat the handshake as done.
                $this->loggedIn = true;

                return;
            }

            $this->dispatchServerMessage($line);

            if (stripos($line, 'logresp') === false) {
                continue;
            }

            $this->loggedIn = true;
            $this->verified = preg_match('/\bverified\b/i', $line) === 1
                && preg_match('/\bunverified\b/i', $line) !== 1;

            if (preg_match('/\bserver\s+(\S+)/i', $line, $m) === 1) {
                $this->serverSoftware = rtrim($m[1], ',');
            }

            if (!$this->verified && !$this->options->isReadOnly()) {
                throw ConnectionException::loginRejected($line);
            }

            return;
        }
    }

    private function dispatchServerMessage(string $line): void
    {
        if ($this->serverMessageHandler !== null) {
            ($this->serverMessageHandler)($line);
        }
    }

    public function isLoggedIn(): bool
    {
        return $this->loggedIn;
    }
}
