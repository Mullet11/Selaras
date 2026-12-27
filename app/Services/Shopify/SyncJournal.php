<?php

namespace App\Services\Shopify;

use App\Integrations\Shopify\ShopifyClient;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShopifySyncLog;
use App\Models\User;
use Illuminate\Support\Str;

/** Pencatat riwayat sinkron. Satu objek = satu putaran sinkron (run_id yang sama). */
class SyncJournal
{
    public readonly string $runId;

    public function __construct(private ShopifyClient $client, private ?User $actor = null)
    {
        $this->runId = (string) Str::uuid();
    }

    public function record(
        string $event,
        string $level,
        string $message,
        ?Product $product = null,
        ?Order $order = null,
        ?int $central = null,
        ?int $shopify = null,
    ): void {
        ShopifySyncLog::create([
            'run_id' => $this->runId,
            'event' => $event,
            'level' => $level,
            'message' => mb_substr($message, 0, 500),
            'product_id' => $product?->id,
            'order_id' => $order?->id,
            'user_id' => $this->actor?->id,
            'qty_central' => $central,
            'qty_shopify' => $shopify,
            'request_id' => $this->client->lastRequestId,
        ]);
    }
}
