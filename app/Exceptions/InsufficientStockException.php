<?php

namespace App\Exceptions;

use RuntimeException;

/** Stok tidak cukup untuk pesanan atau pengurangan stok (anti-oversell). Pesannya aman ditampilkan ke pengguna. */
class InsufficientStockException extends RuntimeException
{
    public function __construct(
        public readonly string $productName,
        public readonly int $requested,
        public readonly int $available,
    ) {
        parent::__construct("Stok {$productName} tinggal {$available}, diminta {$requested}.");
    }
}
