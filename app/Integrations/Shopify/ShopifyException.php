<?php

namespace App\Integrations\Shopify;

use RuntimeException;

/** Kegagalan bicara dengan Shopify. Pesannya aman ditampilkan: tanpa token atau isi permintaan. */
class ShopifyException extends RuntimeException
{
}
