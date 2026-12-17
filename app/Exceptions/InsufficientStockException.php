<?php

namespace App\Exceptions;

/** Stok tidak cukup untuk pesanan atau pengurangan stok (anti-oversell). */
class InsufficientStockException extends OrderRejectedException
{
    public function __construct(
        public readonly string $productName,
        public readonly int $requested,
        public readonly int $available,
    ) {
        parent::__construct("Stok {$productName} tinggal {$available}, diminta {$requested}.");
    }
}
