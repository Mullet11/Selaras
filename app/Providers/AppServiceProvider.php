<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Policy per model ditemukan otomatis (App\Policies\<Model>Policy).
        // Gate di bawah untuk fitur yang tidak terikat satu model (tech.md §7).
        Gate::define('manage-integration', fn (User $user) => $user->hasRole(Role::Owner));
        Gate::define('sync-integration', fn (User $user) => $user->hasRole(Role::Owner, Role::AdminGudang));
        Gate::define('view-reports', fn (User $user) => $user->hasRole(Role::Owner, Role::AdminGudang));
    }
}
