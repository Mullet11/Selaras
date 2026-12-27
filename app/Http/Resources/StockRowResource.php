<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris Jalur Sinkron: stok pusat + stok hasil baca dari toko.
 *
 * @mixin \App\Models\Product
 */
class StockRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'category' => $this->category,
            'image_url' => $this->imageUrl(),
            'min_stock' => $this->min_stock,
            'quantity' => $this->stock?->quantity ?? 0,
            'updated_at' => $this->stock?->updated_at?->toIso8601String(),
            'listings' => ListingResource::collection($this->listings)->resolve($request),
        ];
    }
}
