<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Kolom yang boleh diisi massal.
     * `role` dan `is_active` sengaja TIDAK ada di sini (cegah mass assignment, tech.md §8 S10);
     * keduanya hanya diubah oleh Owner lewat kode khusus.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $attributes = [
        'role' => 'staf',
        'is_active' => true,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    /** Akun internal pencatat pesanan dari Shopify. Nonaktif dan kata sandinya acak, jadi tidak bisa login. */
    public static function shopifySync(): self
    {
        return self::where('is_system', true)->first() ?? tap(new self, function (self $user) {
            $user->forceFill([
                'name' => 'Sinkronisasi Shopify',
                'email' => 'shopify-sync@selaras.internal',
                'password' => Str::random(64),
                'role' => Role::Staf,
                'is_active' => false,
                'is_system' => true,
            ])->save();
        });
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** @return HasMany<StockMovement, $this> */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Pesanan yang dicatat atas nama pengguna ini (akun Sinkronisasi Shopify).
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'created_by');
    }
}
