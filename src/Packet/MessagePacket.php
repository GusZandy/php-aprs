<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Path;

/**
 * A message, acknowledgement, rejection or bulletin (`:`).
 *
 * Bulletins and announcements are messages addressed to `BLNn...` / `NWS-...`
 * style pseudo-callsigns; they are surfaced through {@see isBulletin()} rather
 * than as a separate packet class, since the wire format is identical.
 */
final class MessagePacket extends Packet
{
    /**
     * @param string      $addressee the raw 9-character addressee, right-trimmed
     * @param string      $text      message body (empty for ack/rej)
     * @param string|null $messageId message number, or the acked/rejected number
     */
    public function __construct(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        public readonly string $addressee,
        public readonly string $text = '',
        public readonly ?string $messageId = null,
        public readonly MessageKind $kind = MessageKind::Message,
    ) {
        parent::__construct($source, $destination, $path, $payload, $raw);
    }

    /**
     * The addressee as a {@see Callsign}, or null for bulletins and other
     * pseudo-addressees that do not identify a station.
     *
     * Bulletin addressees such as `BLN3WX` are syntactically valid callsigns,
     * so they are excluded explicitly — returning one would imply a station
     * that does not exist.
     */
    public function addresseeCallsign(): ?Callsign
    {
        if ($this->isBulletin()) {
            return null;
        }

        return Callsign::tryFromString($this->addressee);
    }

    /**
     * True for general bulletins (`BLN0`-`BLN9`) and group bulletins
     * (`BLN` + identifier + group name).
     */
    public function isBulletin(): bool
    {
        return (bool) preg_match('/^BLN[0-9A-Z]/', $this->addressee);
    }

    /**
     * The bulletin identifier character, e.g. `3` in `BLN3WX`, or null.
     */
    public function bulletinId(): ?string
    {
        return $this->isBulletin() ? $this->addressee[3] : null;
    }

    /**
     * The bulletin group name, e.g. `WX` in `BLN3WX`, or null when the
     * bulletin is not addressed to a group.
     */
    public function bulletinGroup(): ?string
    {
        if (!$this->isBulletin()) {
            return null;
        }

        $group = substr($this->addressee, 4);

        return $group === '' ? null : $group;
    }

    /**
     * True when the sender asked for an acknowledgement.
     */
    public function expectsAck(): bool
    {
        return $this->kind === MessageKind::Message
            && $this->messageId !== null
            && !$this->isBulletin();
    }
}
