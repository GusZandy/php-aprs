<?php

declare(strict_types=1);

namespace Aprs\Codec;

use Aprs\Exception\EncodeException;
use Aprs\Exception\ParseException;

/**
 * The base91 representation APRS uses for compressed positions, Mic-E
 * altitude and base91 telemetry.
 *
 * Each digit is one printable ASCII character from `!` (33) to `{` (123),
 * carrying a value of 0-90. Digits are most significant first, so `!!!!` is
 * zero and each position is worth 91 times the next.
 */
final class Base91
{
    /** Lowest character used as a digit — value 0. */
    public const FIRST = 33;

    /** Number of distinct digit values. */
    public const RADIX = 91;

    /**
     * Decode a base91 string to an integer.
     *
     * @throws ParseException if any character is outside the digit range
     */
    public static function decode(string $digits): int
    {
        if ($digits === '') {
            throw ParseException::malformed($digits, 'Base91 value is empty');
        }

        $value = 0;
        $length = strlen($digits);

        for ($i = 0; $i < $length; ++$i) {
            $digit = ord($digits[$i]) - self::FIRST;

            if ($digit < 0 || $digit >= self::RADIX) {
                throw ParseException::malformed(
                    $digits,
                    sprintf('"%s" is not a base91 digit (expected "!" through "{")', $digits[$i]),
                );
            }

            $value = $value * self::RADIX + $digit;
        }

        return $value;
    }

    /**
     * Encode an integer as exactly `$width` base91 digits.
     *
     * @throws EncodeException if the value does not fit, or is negative
     */
    public static function encode(int $value, int $width): string
    {
        if ($width < 1) {
            throw EncodeException::outOfRange('Base91 width', sprintf('%d must be at least 1', $width));
        }

        if ($value < 0) {
            throw EncodeException::outOfRange('Base91 value', sprintf('%d cannot be negative', $value));
        }

        $capacity = self::RADIX ** $width;

        if ($value >= $capacity) {
            throw EncodeException::outOfRange(
                'Base91 value',
                sprintf('%d does not fit in %d digits (maximum %d)', $value, $width, $capacity - 1),
            );
        }

        $out = '';

        for ($i = 0; $i < $width; ++$i) {
            $out = chr(self::FIRST + $value % self::RADIX) . $out;
            $value = intdiv($value, self::RADIX);
        }

        return $out;
    }

    /**
     * Whether every character of a string is a valid base91 digit.
     */
    public static function isValid(string $digits): bool
    {
        if ($digits === '') {
            return false;
        }

        $length = strlen($digits);

        for ($i = 0; $i < $length; ++$i) {
            $digit = ord($digits[$i]) - self::FIRST;

            if ($digit < 0 || $digit >= self::RADIX) {
                return false;
            }
        }

        return true;
    }
}
