<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Data produk yang boleh dikirim ke browser. Field ditulis eksplisit (tech.md §8 S14).
 *
 * @mixin \App\Models\Product
 */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'category' => $this->category,
            'price' => $this->price,
            'min_stock' => $this->min_stock,
            'image_url' => $this->imageUrl(),
            'quantity' => $this->whenLoaded('stock', fn () => $this->stock?->quantity),
            'linked_marketplace_ids' => $this->whenLoaded('listings', fn () => $this->listings->pluck('marketplace_id')->values()),
        ];
    }
}
