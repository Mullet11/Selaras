<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/** Hak akses stok pusat (tech.md §7). Dicek dengan Stock::class. */
class StockPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // semua peran boleh melihat stok
    }

    public function restock(User $user): bool
    {
        return $user->hasRole(Role::Owner, Role::AdminGudang);
    }

    /** Penyesuaian stok (wajib dengan alasan). */
    public function adjust(User $user): bool
    {
        return $user->hasRole(Role::Owner, Role::AdminGudang);
    }
}
