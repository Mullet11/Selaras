<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Stok satu produk menurut hasil baca terakhir dari toko.
 *
 * @mixin \App\Models\MarketplaceListing
 */
class ListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'marketplace_id' => $this->marketplace_id,
            'synced_qty' => $this->synced_qty,
            'sync_status' => $this->sync_status,
            'synced_at' => $this->synced_at?->toIso8601String(),
        ];
    }
}
