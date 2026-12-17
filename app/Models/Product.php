<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory, SoftDeletes;

    /** Stok tidak ada di sini: stok hanya diubah lewat StockService. */
    protected $fillable = [
        'sku',
        'name',
        'category',
        'price',
        'min_stock',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'min_stock' => 'integer',
        ];
    }

    /** @return HasOne<Stock, $this> */
    public function stock(): HasOne
    {
        return $this->hasOne(Stock::class);
    }

    /** @return HasMany<MarketplaceListing, $this> */
    public function listings(): HasMany
    {
        return $this->hasMany(MarketplaceListing::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
