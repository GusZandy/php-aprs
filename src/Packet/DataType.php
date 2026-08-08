<?php

declare(strict_types=1);

namespace Aprs\Packet;

/**
 * The APRS Data Type Identifier — the first byte of an information field,
 * which selects how the rest of the payload is decoded (APRS 101, chapter 5).
 */
enum DataType: string
{
    case PositionNoTimestamp = '!';
    case PeetBrosWeather1 = '#';
    case RawGps = '$';
    case AgreloDfJr = '%';
    case OldMicE = '\'';
    case Item = ')';
    case PeetBrosWeather2 = '*';
    case TestData = ',';
    case PositionWithTimestamp = '/';
    case Message = ':';
    case Object = ';';
    case StationCapabilities = '<';
    case PositionNoTimestampMessaging = '=';
    case Status = '>';
    case Query = '?';
    case PositionWithTimestampMessaging = '@';
    case Telemetry = 'T';
    case MaidenheadBeacon = '[';
    case WeatherNoPosition = '_';
    case CurrentMicE = '`';
    case UserDefined = '{';
    case ThirdPartyTraffic = '}';

    /**
     * Read the identifier from the first byte of a payload.
     */
    public static function fromPayload(string $payload): ?self
    {
        if ($payload === '') {
            return null;
        }

        return self::tryFrom($payload[0]);
    }

    /**
     * True for the four plain position report identifiers.
     */
    public function isPosition(): bool
    {
        return match ($this) {
            self::PositionNoTimestamp,
            self::PositionWithTimestamp,
            self::PositionNoTimestampMessaging,
            self::PositionWithTimestampMessaging => true,
            default => false,
        };
    }

    /**
     * True if the report carries a timestamp before the position.
     */
    public function hasTimestamp(): bool
    {
        return $this === self::PositionWithTimestamp
            || $this === self::PositionWithTimestampMessaging;
    }

    /**
     * True if the sending station indicates it supports messaging.
     */
    public function supportsMessaging(): bool
    {
        return $this === self::PositionNoTimestampMessaging
            || $this === self::PositionWithTimestampMessaging;
    }

    /**
     * True for the Mic-E identifiers.
     */
    public function isMicE(): bool
    {
        return $this === self::CurrentMicE || $this === self::OldMicE;
    }

    public function label(): string
    {
        return match ($this) {
            self::PositionNoTimestamp => 'Position report without timestamp',
            self::PositionWithTimestamp => 'Position report with timestamp',
            self::PositionNoTimestampMessaging => 'Position report without timestamp, messaging capable',
            self::PositionWithTimestampMessaging => 'Position report with timestamp, messaging capable',
            self::Message => 'Message',
            self::Object => 'Object',
            self::Item => 'Item',
            self::Status => 'Status report',
            self::Query => 'Query',
            self::Telemetry => 'Telemetry',
            self::WeatherNoPosition => 'Weather report',
            self::CurrentMicE => 'Mic-E (current)',
            self::OldMicE => 'Mic-E (old)',
            self::RawGps => 'Raw GPS / Ultimeter',
            self::AgreloDfJr => 'Agrelo DF Jr',
            self::PeetBrosWeather1, self::PeetBrosWeather2 => 'Peet Bros weather',
            self::StationCapabilities => 'Station capabilities',
            self::MaidenheadBeacon => 'Maidenhead grid locator beacon',
            self::TestData => 'Invalid or test data',
            self::UserDefined => 'User defined',
            self::ThirdPartyTraffic => 'Third-party traffic',
        };
    }
}
