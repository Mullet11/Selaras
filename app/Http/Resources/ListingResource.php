<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Stok satu produk di satu toko simulasi.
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
            'is_listed' => $this->is_listed,
            'synced_at' => $this->synced_at?->toIso8601String(),
        ];
    }
}
