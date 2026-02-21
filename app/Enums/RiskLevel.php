<?php

namespace App\Enums;

enum RiskLevel: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function requiredConfirmations(): int
    {
        return match ($this) {
            self::Low => 1,
            self::Medium => 3,
            self::High => 6,
            self::Critical => 12,
        };
    }

    public function holdDurationMinutes(): int
    {
        return match ($this) {
            self::Low => 0,
            self::Medium => 30,
            self::High => 120,
            self::Critical => 1440,
        };
    }
}
