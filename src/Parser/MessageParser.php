<?php

declare(strict_types=1);

namespace Aprs\Parser;

use Aprs\Exception\ParseException;
use Aprs\Packet\DataType;
use Aprs\Packet\MessageKind;
use Aprs\Packet\MessagePacket;
use Aprs\Packet\Packet;
use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * Decodes message payloads (`:`), including acknowledgements, rejections and
 * bulletins.
 *
 * Layout: `:` + 9-character space-padded addressee + `:` + text, with an
 * optional trailing `{` message number. Acknowledgements and rejections use
 * the reserved bodies `ackNNNNN` and `rejNNNNN`.
 */
final class MessageParser implements PayloadParser
{
    private const ADDRESSEE_LENGTH = 9;

    public function supports(DataType $type): bool
    {
        return $type === DataType::Message;
    }

    public function parse(
        DataType $type,
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
    ): Packet {
        // 1 identifier + 9 addressee + 1 separator
        if (strlen($payload) < self::ADDRESSEE_LENGTH + 2) {
            throw ParseException::malformed($raw, 'Message is too short to contain an addressee');
        }

        if ($payload[self::ADDRESSEE_LENGTH + 1] !== ':') {
            throw ParseException::malformed($raw, 'Message addressee must be 9 characters followed by ":"');
        }

        $addressee = rtrim(substr($payload, 1, self::ADDRESSEE_LENGTH));

        if ($addressee === '') {
            throw ParseException::malformed($raw, 'Message addressee is empty');
        }

        $body = substr($payload, self::ADDRESSEE_LENGTH + 2);

        if (preg_match('/^(ack|rej)([A-Za-z0-9}]{1,5})\s*$/', $body, $m) === 1) {
            return new MessagePacket(
                source: $source,
                destination: $destination,
                path: $path,
                payload: $payload,
                raw: $raw,
                addressee: $addressee,
                text: '',
                messageId: $m[2],
                kind: $m[1] === 'ack' ? MessageKind::Ack : MessageKind::Reject,
            );
        }

        [$text, $messageId] = $this->splitMessageId($body);

        return new MessagePacket(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            addressee: $addressee,
            text: $text,
            messageId: $messageId,
            kind: MessageKind::Message,
        );
    }

    /**
     * Separate the body from a trailing `{` message number.
     *
     * @return array{0: string, 1: string|null}
     */
    private function splitMessageId(string $body): array
    {
        $brace = strrpos($body, '{');

        if ($brace === false) {
            return [$body, null];
        }

        $candidate = substr($body, $brace + 1);

        // A message number is 1-5 characters. Anything longer means the `{`
        // was part of the message text.
        if ($candidate === '' || strlen($candidate) > 5) {
            return [$body, null];
        }

        return [substr($body, 0, $brace), $candidate];
    }
}
