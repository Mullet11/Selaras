<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stok pusat satu produk.
 * Aturan: kolom `quantity` hanya boleh diubah oleh StockService (tech.md §3.1).
 */
class Stock extends Model
{
    protected $table = 'stock';

    // Tabel ini hanya punya updated_at
    const CREATED_AT = null;

    protected $fillable = [
        'product_id',
        'quantity',
    ];

    protected $attributes = [
        'version' => 0,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
