<?php

declare(strict_types=1);

namespace Aprs\Exception;

/**
 * Thrown when a packet (or part of one) cannot be decoded.
 *
 * The raw input is always preserved on the exception so callers can log,
 * re-queue or hand-inspect packets rather than silently dropping them.
 */
final class ParseException extends \RuntimeException implements AprsException
{
    /**
     * @param string $raw    the raw text that failed to parse
     * @param string $reason human-readable explanation
     */
    public function __construct(
        public readonly string $raw,
        public readonly string $reason,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(sprintf('%s (raw: "%s")', $reason, $raw), 0, $previous);
    }

    public static function malformed(string $raw, string $reason): self
    {
        return new self($raw, $reason);
    }
}
