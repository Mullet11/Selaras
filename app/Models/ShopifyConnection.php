<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Toko Shopify yang terhubung. Kredensial tetap di .env, tidak di tabel ini. */
class ShopifyConnection extends Model
{
    /** Pemantau dianggap mati bila tidak ada detak selama ini (detik). */
    public const MONITOR_TIMEOUT = 45;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cursor_until' => 'datetime',
            'last_run_at' => 'datetime',
            'last_success_at' => 'datetime',
            'monitor_seen_at' => 'datetime',
        ];
    }

    public static function current(): ?self
    {
        return self::where('shop_domain', strtolower(trim((string) config('services.shopify.domain'))))->first();
    }

    public function monitorIsAlive(): bool
    {
        return $this->monitor_seen_at !== null && $this->monitor_seen_at->gt(now()->subSeconds(self::MONITOR_TIMEOUT));
    }

    /** @return BelongsTo<Marketplace, $this> */
    public function marketplace(): BelongsTo
    {
        return $this->belongsTo(Marketplace::class);
    }
}
