<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Pesanan simulasi ditolak karena aturan bisnis (bukan error server).
 * Pesannya aman ditampilkan ke pengguna.
 */
class OrderRejectedException extends RuntimeException
{
}
