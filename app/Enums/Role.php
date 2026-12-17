<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case AdminGudang = 'admin_gudang';
    case Staf = 'staf';

    /** Nama peran untuk ditampilkan di antarmuka. */
    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::AdminGudang => 'Admin Gudang',
            self::Staf => 'Staf',
        };
    }
}
