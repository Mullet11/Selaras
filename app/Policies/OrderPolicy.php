<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/** Pesanan hanya dibaca. Pesanan dibuat dan dibatalkan di Shopify, lalu ditarik oleh sinkronisasi. */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Order $order): bool
    {
        return true;
    }
}
