<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kanal penjualan yang terhubung. Saat ini hanya Shopify; barisnya dibuat ShopifyConnector saat toko dihubungkan. */
class Marketplace extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'code',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<MarketplaceListing, $this> */
    public function listings(): HasMany
    {
        return $this->hasMany(MarketplaceListing::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
