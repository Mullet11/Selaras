<?php

namespace App\Enums;

/** Asal sebuah pergerakan stok di audit log. */
enum MovementSource: string
{
    case Initial = 'initial';
    case Restock = 'restock';
    case Adjustment = 'adjustment';
    case Order = 'order';
    case Cancel = 'cancel';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Stok awal',
            self::Restock => 'Restok',
            self::Adjustment => 'Penyesuaian',
            self::Order => 'Pesanan',
            self::Cancel => 'Batal pesanan',
            self::Return => 'Retur',
        };
    }
}
