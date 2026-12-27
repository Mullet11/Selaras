<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NeedsReview = 'needs_review';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Aktif',
            self::Cancelled => 'Dibatalkan',
            self::NeedsReview => 'Perlu ditinjau',
        };
    }
}
