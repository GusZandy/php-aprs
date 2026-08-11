<?php

declare(strict_types=1);

namespace Aprs\Encoder;

use Aprs\Exception\EncodeException;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Builds message, acknowledgement and rejection payloads.
 *
 * ```php
 * $payload = MessageEncoder::message('YB0ABC-1', 'Meet at the repeater', '003');
 * // :YB0ABC-1 :Meet at the repeater{003
 *
 * $ack = MessageEncoder::ack('YB0ABC-1', '003');
 * // :YB0ABC-1 :ack003
 * ```
 *
 * Supplying a message number is what requests an acknowledgement: the
 * recipient replies with an `ack` carrying the same number. Omit it for
 * fire-and-forget messages, and always omit it for bulletins — nobody should
 * be acknowledging a broadcast.
 */
final class MessageEncoder
{
    /** The addressee field is fixed-width, space padded. */
    private const ADDRESSEE_LENGTH = 9;

    /** APRS 101 caps message text at 67 characters. */
    private const MAX_TEXT_LENGTH = 67;

    /** Message numbers are 1-5 alphanumeric characters. */
    private const MAX_MESSAGE_ID_LENGTH = 5;

    /**
     * These would break framing: `{` starts the message number, and `|` and
     * `~` are reserved for telemetry and future use inside message text.
     */
    private const FORBIDDEN_IN_TEXT = ['{', '|', '~'];

    /**
     * A message, optionally requesting an acknowledgement.
     *
     * @param string|null $messageId 1-5 alphanumeric characters; when given,
     *                               the recipient is expected to acknowledge
     */
    public static function message(Callsign|string $addressee, string $text, ?string $messageId = null): string
    {
        $payload = ':' . self::formatAddressee($addressee) . ':' . self::validateText($text);

        if ($messageId !== null) {
            $payload .= '{' . self::validateMessageId($messageId);
        }

        return $payload;
    }

    /**
     * Acknowledge a received message.
     */
    public static function ack(Callsign|string $addressee, string $messageId): string
    {
        return ':' . self::formatAddressee($addressee) . ':ack' . self::validateMessageId($messageId);
    }

    /**
     * Reject a received message — used when the message was addressed to you
     * but could not be accepted.
     */
    public static function reject(Callsign|string $addressee, string $messageId): string
    {
        return ':' . self::formatAddressee($addressee) . ':rej' . self::validateMessageId($messageId);
    }

    /**
     * A bulletin, broadcast to everyone rather than addressed to a station.
     *
     * @param int         $id    bulletin number 0-9
     * @param string|null $group optional group name, e.g. `WX`, making this a
     *                           group bulletin addressed to `BLN<id><group>`
     */
    public static function bulletin(int $id, string $text, ?string $group = null): string
    {
        if ($id < 0 || $id > 9) {
            throw EncodeException::outOfRange('Bulletin id', sprintf('%d is not within 0-9', $id));
        }

        $addressee = 'BLN' . $id;

        if ($group !== null) {
            $group = strtoupper($group);

            if (preg_match('/^[A-Z0-9]{1,5}$/', $group) !== 1) {
                throw EncodeException::outOfRange('Bulletin group', sprintf('"%s" must be 1-5 alphanumeric characters', $group));
            }

            $addressee .= $group;
        }

        return ':' . str_pad($addressee, self::ADDRESSEE_LENGTH) . ':' . self::validateText($text);
    }

    /**
     * Wrap any of the payloads above in a TNC2 envelope.
     */
    public static function toTnc2(
        Callsign|string $source,
        string $payload,
        Callsign|string $destination = PacketEncoder::DEFAULT_DESTINATION,
        Path|string|null $path = PacketEncoder::DEFAULT_PATH,
    ): string {
        return PacketEncoder::encode($source, $payload, $destination, $path);
    }

    private static function formatAddressee(Callsign|string $addressee): string
    {
        $text = strtoupper(trim($addressee instanceof Callsign ? $addressee->toString() : $addressee));

        if ($text === '') {
            throw EncodeException::empty('Addressee');
        }

        if (strlen($text) > self::ADDRESSEE_LENGTH) {
            throw EncodeException::tooLong('Addressee', strlen($text), self::ADDRESSEE_LENGTH);
        }

        if (preg_match('/^[A-Z0-9\-]+$/', $text) !== 1) {
            throw EncodeException::forbiddenCharacters('Addressee', 'anything other than A-Z, 0-9 and "-"');
        }

        return str_pad($text, self::ADDRESSEE_LENGTH);
    }

    private static function validateText(string $text): string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $text) === 1) {
            throw EncodeException::controlCharacters('Message text');
        }

        if (strlen($text) > self::MAX_TEXT_LENGTH) {
            throw EncodeException::tooLong('Message text', strlen($text), self::MAX_TEXT_LENGTH);
        }

        foreach (self::FORBIDDEN_IN_TEXT as $character) {
            if (str_contains($text, $character)) {
                throw EncodeException::forbiddenCharacters('Message text', implode(' ', self::FORBIDDEN_IN_TEXT));
            }
        }

        return $text;
    }

    private static function validateMessageId(string $messageId): string
    {
        if ($messageId === '') {
            throw EncodeException::empty('Message number');
        }

        if (strlen($messageId) > self::MAX_MESSAGE_ID_LENGTH) {
            throw EncodeException::tooLong('Message number', strlen($messageId), self::MAX_MESSAGE_ID_LENGTH);
        }

        if (preg_match('/^[A-Za-z0-9]+$/', $messageId) !== 1) {
            throw EncodeException::forbiddenCharacters('Message number', 'anything other than letters and digits');
        }

        return $messageId;
    }
}
