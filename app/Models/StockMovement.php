<?php

namespace App\Models;

use App\Enums\MovementSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Audit log pergerakan stok (append-only).
 * Baris hanya boleh ditambah. Ubah/hapus ditolak di sini dan juga oleh trigger database.
 */
class StockMovement extends Model
{
    // Tabel ini hanya punya created_at
    const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'user_id',
        'order_id',
        'source',
        'qty_before',
        'qty_after',
        'delta',
        'reason',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'source' => MovementSource::class,
            'qty_before' => 'integer',
            'qty_after' => 'integer',
            'delta' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('stock_movements bersifat append-only'));
        static::deleting(fn () => throw new LogicException('stock_movements bersifat append-only'));
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
