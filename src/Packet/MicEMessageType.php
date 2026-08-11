<?php

declare(strict_types=1);

namespace Aprs\Packet;

/**
 * The Mic-E message type, carried as three bits spread across the first three
 * characters of the destination address.
 *
 * There are two parallel sets — standard and custom — selected by which
 * character range encodes the bits. All-zero bits mean Emergency in both sets.
 */
enum MicEMessageType: string
{
    case OffDuty = 'M0';
    case EnRoute = 'M1';
    case InService = 'M2';
    case Returning = 'M3';
    case Committed = 'M4';
    case Special = 'M5';
    case Priority = 'M6';
    case Emergency = 'Emergency';
    case Custom0 = 'C0';
    case Custom1 = 'C1';
    case Custom2 = 'C2';
    case Custom3 = 'C3';
    case Custom4 = 'C4';
    case Custom5 = 'C5';
    case Custom6 = 'C6';

    /**
     * @param string $bits   three characters, each '0' or '1'
     * @param bool   $custom whether the bits came from the custom character range
     */
    public static function fromBits(string $bits, bool $custom): self
    {
        // All bits clear means emergency in both sets.
        if ($bits === '000') {
            return self::Emergency;
        }

        if ($custom) {
            return match ($bits) {
                '111' => self::Custom0,
                '110' => self::Custom1,
                '101' => self::Custom2,
                '100' => self::Custom3,
                '011' => self::Custom4,
                '010' => self::Custom5,
                '001' => self::Custom6,
                default => self::Emergency,
            };
        }

        return match ($bits) {
            '111' => self::OffDuty,
            '110' => self::EnRoute,
            '101' => self::InService,
            '100' => self::Returning,
            '011' => self::Committed,
            '010' => self::Special,
            '001' => self::Priority,
            default => self::Emergency,
        };
    }

    /**
     * The three message bits for this type.
     */
    public function bits(): string
    {
        return match ($this) {
            self::OffDuty, self::Custom0 => '111',
            self::EnRoute, self::Custom1 => '110',
            self::InService, self::Custom2 => '101',
            self::Returning, self::Custom3 => '100',
            self::Committed, self::Custom4 => '011',
            self::Special, self::Custom5 => '010',
            self::Priority, self::Custom6 => '001',
            self::Emergency => '000',
        };
    }

    public function isCustom(): bool
    {
        return match ($this) {
            self::Custom0, self::Custom1, self::Custom2, self::Custom3,
            self::Custom4, self::Custom5, self::Custom6 => true,
            default => false,
        };
    }

    public function isEmergency(): bool
    {
        return $this === self::Emergency;
    }

    public function label(): string
    {
        return match ($this) {
            self::OffDuty => 'Off Duty',
            self::EnRoute => 'En Route',
            self::InService => 'In Service',
            self::Returning => 'Returning',
            self::Committed => 'Committed',
            self::Special => 'Special',
            self::Priority => 'Priority',
            self::Emergency => 'EMERGENCY',
            self::Custom0 => 'Custom 0',
            self::Custom1 => 'Custom 1',
            self::Custom2 => 'Custom 2',
            self::Custom3 => 'Custom 3',
            self::Custom4 => 'Custom 4',
            self::Custom5 => 'Custom 5',
            self::Custom6 => 'Custom 6',
        };
    }
}
