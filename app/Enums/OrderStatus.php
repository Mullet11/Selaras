<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
            self::Returned => 'Diretur',
        };
    }
}
