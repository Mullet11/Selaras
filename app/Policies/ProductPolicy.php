<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Product;
use App\Models\User;

/** Hak akses produk sesuai matriks tech.md §7. */
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // semua peran
    }

    public function view(User $user, Product $product): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Owner, Role::AdminGudang);
    }

    public function update(User $user, Product $product): bool
    {
        return $user->hasRole(Role::Owner, Role::AdminGudang);
    }

    /** Arsipkan (soft delete): khusus Owner. */
    public function delete(User $user, ?Product $product = null): bool
    {
        return $user->hasRole(Role::Owner);
    }

    public function restore(User $user, Product $product): bool
    {
        return $user->hasRole(Role::Owner);
    }

    /** Hapus permanen tidak diizinkan untuk siapa pun. */
    public function forceDelete(User $user, Product $product): bool
    {
        return false;
    }
}
