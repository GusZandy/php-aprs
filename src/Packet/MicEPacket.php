<?php

declare(strict_types=1);

namespace Aprs\Packet;

use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;
use Aprs\Value\Path;

/**
 * A Mic-E position report (`` ` `` or `'`).
 *
 * Mic-E is a position report in disguise, so this extends
 * {@see PositionPacket} and everything there works unchanged. What it adds is
 * the message type, which Mic-E carries and other position formats do not.
 *
 * Note that the destination callsign of a Mic-E packet is not a real
 * destination: it is where the latitude and the flag bits live. Read it
 * through {@see $coordinate} rather than trying to interpret the callsign.
 */
final class MicEPacket extends PositionPacket
{
    public function __construct(
        Callsign $source,
        Callsign $destination,
        Path $path,
        string $payload,
        string $raw,
        Coordinate $coordinate,
        string $symbolTable,
        string $symbolCode,
        string $comment,
        public readonly MicEMessageType $messageType,
        public readonly string $messageBits,
        public readonly bool $gpsDataValid,
        ?int $course = null,
        ?float $speed = null,
        ?int $altitudeFeet = null,
        public readonly ?string $radioModel = null,
    ) {
        parent::__construct(
            source: $source,
            destination: $destination,
            path: $path,
            payload: $payload,
            raw: $raw,
            coordinate: $coordinate,
            symbolTable: $symbolTable,
            symbolCode: $symbolCode,
            comment: $comment,
            timestamp: null,
            // Mic-E has no messaging-capable flag of its own; the `` ` ``
            // type byte marks a message-capable radio in modern practice.
            messagingCapable: $gpsDataValid,
            course: $course,
            speed: $speed,
            altitudeFeet: $altitudeFeet,
        );
    }

    /**
     * True when the station is signalling an emergency. Worth checking
     * explicitly: this is the one APRS message type that should never be
     * quietly logged and forgotten.
     */
    public function isEmergency(): bool
    {
        return $this->messageType->isEmergency();
    }
}
