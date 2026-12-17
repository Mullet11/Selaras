<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Order;
use App\Models\User;

/** Hak akses pesanan simulasi (tech.md §7). */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Order $order): bool
    {
        return true;
    }

    /** Semua peran boleh membuat simulasi pesanan. */
    public function create(User $user): bool
    {
        return true;
    }

    /** Status pesanan (harus "completed") dicek di OrderService, bukan di sini. */
    public function cancel(User $user, ?Order $order = null): bool
    {
        return $user->hasRole(Role::Owner, Role::AdminGudang);
    }

    public function return(User $user, ?Order $order = null): bool
    {
        return $user->hasRole(Role::Owner, Role::AdminGudang);
    }
}
