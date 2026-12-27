<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pasangan satu produk SELARAS dengan satu varian di Shopify. synced_qty = angka terakhir yang dibaca dari Shopify. */
class MarketplaceListing extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'marketplace_id',
        'synced_qty',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'synced_qty' => 'integer',
            'synced_at' => 'datetime',
            'confirmed_qty' => 'integer',
            'confirmed_movement_id' => 'integer',
            'confirmed_at' => 'datetime',
            'mismatch_since' => 'datetime',
            'linked_at' => 'datetime',
            'details_pending' => 'boolean',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Marketplace, $this> */
    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }
}
