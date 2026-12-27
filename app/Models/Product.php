<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    /** @use HasFactory<\Database\Factories\ProductFactory> */
    use HasFactory, SoftDeletes;

    /** Disk tempat foto produk disimpan (folder products/). */
    public const IMAGE_DISK = 'public';

    /**
     * Stok tidak ada di sini: stok hanya diubah lewat StockService.
     * image_path juga tidak: hanya diisi controller dari file yang sudah divalidasi.
     */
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
            'shopify_queued_at' => 'datetime',
        ];
    }

    /** URL publik foto produk, atau null bila belum ada foto. Path mentah tidak dikirim ke browser. */
    public static function imageUrlFor(?string $path): ?string
    {
        return $path ? Storage::disk(self::IMAGE_DISK)->url($path) : null;
    }

    public function imageUrl(): ?string
    {
        return self::imageUrlFor($this->image_path);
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
