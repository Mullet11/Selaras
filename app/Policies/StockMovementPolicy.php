<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\StockMovement;
use App\Models\User;

/** Audit log: hanya Owner yang boleh melihat, tidak ada yang boleh mengubah/menghapus. */
class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Owner);
    }

    public function view(User $user, StockMovement $movement): bool
    {
        return $user->hasRole(Role::Owner);
    }

    /** Baris audit hanya ditulis oleh StockService, tidak lewat form. */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StockMovement $movement): bool
    {
        return false;
    }

    public function delete(User $user, StockMovement $movement): bool
    {
        return false;
    }
}
