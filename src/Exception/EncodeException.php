<?php

declare(strict_types=1);

namespace Aprs\Exception;

/**
 * Thrown when structured data cannot be turned into a valid APRS packet.
 *
 * Encoding fails loudly rather than emitting a malformed packet, because a
 * bad packet transmitted on air is worse than no packet at all — it wastes
 * channel time and may be re-digipeated across a wide area before anyone
 * notices.
 */
final class EncodeException extends \InvalidArgumentException implements AprsException
{
    public static function invalidSymbol(string $table, string $code): self
    {
        return new self(sprintf(
            'Invalid symbol "%s%s": the table must be "/", "\\" or an overlay character 0-9 A-Z, '
            . 'and the code must be a printable ASCII character',
            $table,
            $code,
        ));
    }

    public static function controlCharacters(string $field): self
    {
        return new self(sprintf('%s cannot contain carriage returns, line feeds or other control characters', $field));
    }

    public static function outOfRange(string $field, string $detail): self
    {
        return new self(sprintf('%s is out of range: %s', $field, $detail));
    }

    public static function tooLong(string $field, int $length, int $maximum): self
    {
        return new self(sprintf('%s is %d characters, which exceeds the %d character limit', $field, $length, $maximum));
    }

    public static function forbiddenCharacters(string $field, string $characters): self
    {
        return new self(sprintf('%s cannot contain any of these characters: %s', $field, $characters));
    }

    public static function empty(string $field): self
    {
        return new self(sprintf('%s cannot be empty', $field));
    }
}
