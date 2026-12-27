<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/** Manajemen pengguna: khusus Owner (tech.md §7). */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Owner);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Owner);
    }

    /** Akun internal (sinkronisasi Shopify) tidak bisa diubah atau diaktifkan lewat aplikasi. */
    public function update(User $user, User $target): bool
    {
        return $user->hasRole(Role::Owner) && ! $target->is_system;
    }

    /** Owner tidak boleh mengubah perannya sendiri, agar sistem tidak kehilangan Owner. */
    public function changeRole(User $user, User $target): bool
    {
        return $user->hasRole(Role::Owner) && ! $user->is($target);
    }

    /** Owner tidak boleh menonaktifkan dirinya sendiri. */
    public function deactivate(User $user, User $target): bool
    {
        return $user->hasRole(Role::Owner) && ! $user->is($target);
    }

    /** Akun tidak dihapus, cukup dinonaktifkan (jejak audit tetap utuh). */
    public function delete(User $user, User $target): bool
    {
        return false;
    }
}
