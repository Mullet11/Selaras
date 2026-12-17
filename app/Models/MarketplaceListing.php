<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Salinan stok pusat di satu toko simulasi. */
class MarketplaceListing extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'marketplace_id',
        'synced_qty',
        'is_listed',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'synced_qty' => 'integer',
            'is_listed' => 'boolean',
            'synced_at' => 'datetime',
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
