<?php

declare(strict_types=1);

namespace Aprs\Client;

/**
 * How to back off after an APRS-IS connection drops.
 *
 * Delays grow geometrically up to a ceiling, with a little randomness added.
 * The jitter matters more than it looks: without it, every client that lost
 * the same server reconnects in lockstep and hammers the replacement.
 */
final class ReconnectPolicy
{
    /**
     * @param float $initialDelay seconds to wait before the first retry
     * @param float $multiplier   factor applied after each failed attempt
     * @param float $maxDelay     ceiling for the delay, in seconds
     * @param int   $maxAttempts  consecutive failures before giving up, or 0 for unlimited
     * @param float $jitter       fraction of the delay to randomise, 0.0-1.0
     */
    public function __construct(
        public readonly float $initialDelay = 1.0,
        public readonly float $multiplier = 2.0,
        public readonly float $maxDelay = 60.0,
        public readonly int $maxAttempts = 0,
        public readonly float $jitter = 0.2,
    ) {
        if ($initialDelay <= 0.0) {
            throw new \InvalidArgumentException('Initial delay must be greater than zero');
        }

        if ($multiplier < 1.0) {
            throw new \InvalidArgumentException('Multiplier must be at least 1.0');
        }

        if ($maxDelay < $initialDelay) {
            throw new \InvalidArgumentException('Maximum delay cannot be below the initial delay');
        }

        if ($maxAttempts < 0) {
            throw new \InvalidArgumentException('Maximum attempts cannot be negative');
        }

        if ($jitter < 0.0 || $jitter > 1.0) {
            throw new \InvalidArgumentException('Jitter must be between 0.0 and 1.0');
        }
    }

    /**
     * Never give up, retrying at most once a minute.
     */
    public static function persistent(): self
    {
        return new self();
    }

    /**
     * Give up after a fixed number of consecutive failures.
     */
    public static function upTo(int $attempts): self
    {
        return new self(maxAttempts: $attempts);
    }

    /**
     * The delay before attempt number `$attempt`, counting from 1.
     */
    public function delayFor(int $attempt): float
    {
        if ($attempt < 1) {
            $attempt = 1;
        }

        $delay = min($this->maxDelay, $this->initialDelay * $this->multiplier ** ($attempt - 1));

        if ($this->jitter > 0.0) {
            $spread = $delay * $this->jitter;
            // Randomise within +/- half the jitter band, keeping the mean.
            $delay += $spread * (mt_rand() / mt_getrandmax()) - $spread / 2;
        }

        return max(0.0, round($delay, 3));
    }

    /**
     * Whether another attempt is allowed after `$failures` consecutive failures.
     */
    public function shouldRetry(int $failures): bool
    {
        return $this->maxAttempts === 0 || $failures < $this->maxAttempts;
    }
}
