<?php

namespace App\Enums;

enum TaskPriority: string
{
    case None = 'none';
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Keine',
            self::Low => 'Niedrig',
            self::Medium => 'Mittel',
            self::High => 'Hoch',
            self::Urgent => 'Dringend',
        };
    }

    /**
     * Sort weight: urgent first, no priority last.
     */
    public function weight(): int
    {
        return match ($this) {
            self::Urgent => 0,
            self::High => 1,
            self::Medium => 2,
            self::Low => 3,
            self::None => 4,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
