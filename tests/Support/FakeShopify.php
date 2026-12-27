<?php

namespace Tests\Support;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Tiruan Shopify untuk test otomatis: menyimpan stok dan pesanan sendiri, dan memotong stoknya sendiri
 * saat ada pesanan, seperti toko asli. Bukti dengan toko asli dilakukan terpisah (bukan dari test ini).
 */
class FakeShopify
{
    public const VARIANT = 'gid://shopify/ProductVariant/1';

    public const SECRET = 'rahasia-uji';

    public int $available = 10;

    /** @var list<array{from: int, to: int}> */
    public array $writes = [];

    public int $pageSize = 50;

    public ?int $failOnPage = null;

    public bool $rejectWrites = false;

    public bool $ignoreWrites = false;

    public int $tokensIssued = 0;

    /** @var list<string> */
    public array $scopes = ['read_products', 'write_products', 'read_inventory', 'write_inventory', 'read_locations', 'read_orders'];

    /** Produk yang dibuat SELARAS, per handle. @var array<string, array> */
    public array $created = [];

    /** @var array{title: string, category: string, sku: string, price: string} */
    public array $seedProduct = ['title' => 'Green sage Pashmina', 'category' => '', 'sku' => 'KRN-PAS-01', 'price' => '45000.00'];

    /** @var list<string> SKU yang ditolak Shopify saat dibuat */
    public array $rejectSkus = [];

    private bool $tokenValid = false;

    /** @var array<string, array> */
    private array $orders = [];

    /** @var array<string, bool> */
    private array $usedKeys = [];

    public static function start(): self
    {
        config(['services.shopify' => [
            'domain' => 'toko-uji.myshopify.com', 'client_id' => 'klien-uji', 'client_secret' => self::SECRET, 'api_version' => '2026-10',
        ]]);

        $fake = new self;
        Http::preventStrayRequests();
        Http::fake(['toko-uji.myshopify.com/*' => fn (Request $r) => $fake->respond($r)]);

        return $fake;
    }

    public function placeOrder(string $name, int $qty, bool $visible = true, ?CarbonInterface $createdAt = null): void
    {
        $this->available -= $qty;
        $this->orders[$name] = [
            'id' => 'gid://shopify/Order/'.ltrim($name, '#'), 'name' => $name,
            'createdAt' => ($createdAt ?? now())->toIso8601String(), 'updatedAt' => now()->toIso8601String(), 'cancelledAt' => null,
            'displayFinancialStatus' => 'PAID', 'displayFulfillmentStatus' => 'UNFULFILLED',
            'lineItems' => ['pageInfo' => ['hasNextPage' => false], 'nodes' => [[
                'id' => 'gid://shopify/LineItem/1', 'sku' => 'KRN-PAS-01', 'name' => 'Pashmina', 'quantity' => $qty, 'currentQuantity' => $qty,
                'variant' => ['id' => self::VARIANT], 'originalUnitPriceSet' => ['shopMoney' => ['amount' => '45000.0']],
            ]]],
            '_visible' => $visible,
        ];
    }

    public function showOrders(): void
    {
        foreach ($this->orders as &$order) {
            $order['_visible'] = true;
        }
    }

    public function cancelOrder(string $name): void
    {
        $line = &$this->orders[$name]['lineItems']['nodes'][0];
        $this->available += $line['currentQuantity'];
        $line['currentQuantity'] = 0;
        $this->orders[$name]['cancelledAt'] = $this->orders[$name]['updatedAt'] = now()->toIso8601String();
    }

    public function changeOrder(string $name, ?int $currentQuantity = null): void
    {
        $this->orders[$name]['updatedAt'] = now()->toIso8601String();
        if ($currentQuantity !== null) {
            $this->orders[$name]['lineItems']['nodes'][0]['currentQuantity'] = $currentQuantity;
        }
    }

    public function revokeToken(): void
    {
        $this->tokenValid = false;
    }

    private function respond(Request $request)
    {
        if (str_ends_with($request->url(), '/admin/oauth/access_token')) {
            $this->tokenValid = true;
            $this->tokensIssued++;

            return Http::response(['access_token' => 'token-uji', 'scope' => '', 'expires_in' => 86399]);
        }
        if (! $this->tokenValid) {
            return Http::response(['errors' => 'invalid token'], 401);
        }

        $query = $request['query'];
        $vars = (array) $request['variables'];

        return match (true) {
            str_contains($query, 'inventorySetQuantities') => $this->write($vars),
            str_contains($query, 'productSet(') => $this->createProduct($vars),
            str_contains($query, 'productUpdate(') => $this->updateProduct($vars),
            str_contains($query, 'productVariants(first:') => $this->data(['productVariants' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => array_map(fn ($p) => [
                'id' => "gid://shopify/ProductVariant/{$p['n']}", 'sku' => $p['sku'], 'title' => 'Default Title', 'price' => $p['price'],
                'product' => ['id' => "gid://shopify/Product/{$p['n']}", 'title' => $p['title'], 'status' => 'ACTIVE', 'productType' => $p['category']],
                'inventoryItem' => ['id' => "gid://shopify/InventoryItem/{$p['n']}", 'tracked' => true, 'inventoryLevel' => ['quantities' => [['quantity' => $p['qty']]]]],
            ], [[...$this->seedProduct, 'n' => 1, 'qty' => $this->available], ...array_values($this->created)])]]),
            str_contains($query, '... on InventoryItem') => $this->data(['nodes' => array_map(fn ($id) => ['id' => $id, 'inventoryLevel' => $this->level($id)], (array) $vars['ids'])]),
            str_contains($query, 'nodes(ids:') => $this->data(['nodes' => array_values(array_map(
                [$this, 'clean'], array_filter($this->orders, fn ($o) => in_array($o['id'], (array) $vars['ids'], true)),
            ))]),
            str_contains($query, 'orders(first:') => $this->orderPage($vars),
            str_contains($query, 'inventoryItem(id:') => $this->data(['inventoryItem' => ['inventoryLevel' => $this->level($vars['item'])]]),
            default => $this->data([
                'shop' => ['name' => 'Toko Uji', 'myshopifyDomain' => 'toko-uji.myshopify.com', 'currencyCode' => 'IDR'],
                'locations' => ['nodes' => [['id' => 'gid://shopify/Location/1', 'name' => 'Gudang', 'isActive' => true]]],
                'currentAppInstallation' => ['accessScopes' => array_map(fn ($h) => ['handle' => $h], $this->scopes)],
            ]),
        };
    }

    private function orderPage(array $vars)
    {
        $page = (int) ($vars['after'] ?? 0) + 1;
        if ($this->failOnPage === $page) {
            return Http::response('gangguan', 503);
        }

        preg_match("/updated_at:>='([^']+)'/", $vars['filter'], $m);
        $orders = array_values(array_filter($this->orders, fn ($o) => $o['_visible'] && now()->parse($o['updatedAt'])->gte(now()->parse($m[1]))));
        $slice = array_slice($orders, ($page - 1) * $this->pageSize, $this->pageSize);

        return $this->data(['orders' => [
            'nodes' => array_map([$this, 'clean'], $slice),
            'pageInfo' => ['hasNextPage' => $page * $this->pageSize < count($orders), 'endCursor' => (string) $page],
        ]]);
    }

    private function createProduct(array $vars)
    {
        $input = $vars['input'];
        $variant = $input['variants'][0];
        if (in_array($variant['sku'], $this->rejectSkus, true)) {
            return $this->data(['productSet' => ['product' => null, 'userErrors' => [['field' => null, 'message' => 'Ditolak uji']]]]);
        }

        $n = $this->created[$vars['handle']]['n'] ?? count($this->created) + 2;
        $this->created[$vars['handle']] = [
            'n' => $n, 'title' => $input['title'], 'category' => $input['productType'], 'sku' => $variant['sku'],
            'price' => $variant['price'], 'qty' => $variant['inventoryQuantities'][0]['quantity'],
        ];

        return $this->data(['productSet' => ['userErrors' => [], 'product' => ['id' => "gid://shopify/Product/{$n}", 'variants' => ['nodes' => [[
            'id' => "gid://shopify/ProductVariant/{$n}", 'inventoryQuantity' => $this->created[$vars['handle']]['qty'],
            'inventoryItem' => ['id' => "gid://shopify/InventoryItem/{$n}"],
        ]]]]]]);
    }

    private function updateProduct(array $vars)
    {
        if (! in_array('write_products', $this->scopes, true)) {
            return Http::response(['errors' => [['message' => 'Access denied for productUpdate field.']]]);
        }
        $new = [
            'title' => $vars['product']['title'], 'category' => $vars['product']['productType'],
            'sku' => $vars['variants'][0]['inventoryItem']['sku'], 'price' => $vars['variants'][0]['price'],
        ];
        $n = (int) basename($vars['id']);
        if ($n === 1) {
            $this->seedProduct = $new;
        } else {
            $key = array_search($n, array_column($this->created, 'n', null), true);
            $handle = array_keys($this->created)[$key];
            $this->created[$handle] = [...$this->created[$handle], ...$new];
        }

        return $this->data([
            'productUpdate' => ['product' => ['title' => $new['title'], 'productType' => $new['category']], 'userErrors' => []],
            'productVariantsBulkUpdate' => ['productVariants' => [['sku' => $new['sku'], 'price' => $new['price'].'.00']], 'userErrors' => []],
        ]);
    }

    private function write(array $vars)
    {
        $q = $vars['input']['quantities'][0];
        $current = &$this->quantityOf($q['inventoryItemId']);
        $error = match (true) {
            $this->rejectWrites => 'Not allowed',
            $q['changeFromQuantity'] !== $current => 'The changeFromQuantity argument no longer matches the persisted quantity.',
            default => null,
        };

        if (! $error && ! $this->ignoreWrites && ! isset($this->usedKeys[$vars['key']])) {
            $this->usedKeys[$vars['key']] = true;
            $this->writes[] = ['from' => $q['changeFromQuantity'], 'to' => $q['quantity']];
            $current = $q['quantity'];
        }

        return $this->data(['inventorySetQuantities' => ['userErrors' => $error ? [['code' => 'X', 'field' => null, 'message' => $error]] : []]]);
    }

    /** Stok satu barang: barang 1 adalah produk uji bawaan, sisanya produk yang dibuat SELARAS. */
    private function &quantityOf(string $itemId): int
    {
        $n = (int) basename($itemId);
        foreach ($this->created as &$product) {
            if ($product['n'] === $n) {
                return $product['qty'];
            }
        }

        return $this->available;
    }

    private function level(string $itemId): array
    {
        return ['quantities' => [['quantity' => $this->quantityOf($itemId)]]];
    }

    private function clean(array $order): array
    {
        unset($order['_visible']);

        return $order;
    }

    private function data(array $data)
    {
        return Http::response(['data' => $data], 200, ['X-Request-ID' => 'req-uji', 'Date' => now()->utc()->format('D, d M Y H:i:s').' GMT']);
    }
}
