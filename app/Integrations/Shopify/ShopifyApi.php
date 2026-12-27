<?php

namespace App\Integrations\Shopify;

use Illuminate\Support\Carbon;

/** Operasi Shopify yang dipakai SELARAS. Mengembalikan array sederhana, tanpa data pembeli. */
class ShopifyApi
{
    private const PAGE_SIZE = 50;

    private const MAX_PAGES = 20;

    /** Sengaja tidak meminta nama, email, telepon, atau alamat pembeli. */
    private const ORDER_FIELDS = <<<'GQL'
        id name createdAt updatedAt cancelledAt displayFinancialStatus displayFulfillmentStatus
        lineItems(first: 100) {
            nodes { id sku name quantity currentQuantity variant { id } originalUnitPriceSet { shopMoney { amount } } }
            pageInfo { hasNextPage }
        }
    GQL;

    public function __construct(public readonly ShopifyClient $client)
    {
    }

    /** @return array{name: string, domain: string, currency: string, locations: list<array{id: string, name: string}>, scopes: list<string>} */
    public function shop(): array
    {
        $data = $this->client->graphql(<<<'GQL'
            query {
                shop { name myshopifyDomain currencyCode }
                locations(first: 10) { nodes { id name isActive } }
                currentAppInstallation { accessScopes { handle } }
            }
        GQL);

        return [
            'name' => $data['shop']['name'],
            'domain' => $data['shop']['myshopifyDomain'],
            'currency' => $data['shop']['currencyCode'],
            'locations' => array_values(array_map(
                fn ($l) => ['id' => $l['id'], 'name' => $l['name']],
                array_filter($data['locations']['nodes'], fn ($l) => $l['isActive']),
            )),
            'scopes' => array_column($data['currentAppInstallation']['accessScopes'], 'handle'),
        ];
    }

    /**
     * Varian produk di Shopify beserta stok "tersedia" di satu lokasi.
     *
     * @return list<array{variant_id: string, product_id: string, inventory_item_id: string, sku: string, title: string, category: string, price: int, tracked: bool, active: bool, available: int|null}>
     */
    public function variants(string $locationId): array
    {
        $variants = [];
        $after = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $data = $this->client->graphql(<<<'GQL'
                query ($after: String, $location: ID!) {
                    productVariants(first: 50, after: $after) {
                        nodes {
                            id sku title price
                            product { id title status productType }
                            inventoryItem { id tracked inventoryLevel(locationId: $location) { quantities(names: ["available"]) { quantity } } }
                        }
                        pageInfo { hasNextPage endCursor }
                    }
                }
            GQL, ['after' => $after, 'location' => $locationId])['productVariants'];

            foreach ($data['nodes'] as $v) {
                $title = $v['product']['title'].($v['title'] === 'Default Title' ? '' : ' '.$v['title']);
                $variants[] = [
                    'variant_id' => $v['id'],
                    'product_id' => $v['product']['id'],
                    'inventory_item_id' => $v['inventoryItem']['id'],
                    'sku' => strtoupper(trim((string) $v['sku'])),
                    'title' => $title,
                    'category' => trim((string) $v['product']['productType']),
                    'price' => (int) round((float) $v['price']),
                    'tracked' => (bool) $v['inventoryItem']['tracked'],
                    'active' => $v['product']['status'] === 'ACTIVE',
                    'available' => data_get($v, 'inventoryItem.inventoryLevel.quantities.0.quantity'),
                ];
            }

            if (! $data['pageInfo']['hasNextPage']) {
                return $variants;
            }
            $after = $data['pageInfo']['endCursor'];
        }

        throw new ShopifyException('Produk di Shopify terlalu banyak untuk dibaca sekaligus.');
    }

    /**
     * Semua pesanan yang berubah sejak waktu tertentu, urut dari yang paling lama berubah.
     *
     * @return list<array<string, mixed>>
     */
    public function ordersUpdatedSince(Carbon $since): array
    {
        $orders = [];
        $after = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $data = $this->client->graphql(
                'query ($after: String, $filter: String!) { orders(first: '.self::PAGE_SIZE.', after: $after, query: $filter, sortKey: UPDATED_AT) { nodes { '.self::ORDER_FIELDS.' } pageInfo { hasNextPage endCursor } } }',
                ['after' => $after, 'filter' => "updated_at:>='".$since->copy()->utc()->format('Y-m-d\TH:i:s\Z')."'"],
            )['orders'];

            array_push($orders, ...array_map([$this, 'normalizeOrder'], $data['nodes']));

            if (! $data['pageInfo']['hasNextPage']) {
                return $orders;
            }
            $after = $data['pageInfo']['endCursor'];
        }

        throw new ShopifyException('Terlalu banyak pesanan berubah sekaligus. Penanda waktu tidak dimajukan.');
    }

    /**
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    public function ordersByIds(array $ids): array
    {
        $orders = [];
        foreach (array_chunk($ids, self::PAGE_SIZE) as $chunk) {
            $data = $this->client->graphql(
                'query ($ids: [ID!]!) { nodes(ids: $ids) { ... on Order { '.self::ORDER_FIELDS.' } } }',
                ['ids' => $chunk],
            );
            array_push($orders, ...array_map([$this, 'normalizeOrder'], array_values(array_filter($data['nodes']))));
        }

        return $orders;
    }

    /** Stok "tersedia" satu barang di satu lokasi, langsung dari Shopify. */
    public function available(string $inventoryItemId, string $locationId): int
    {
        $data = $this->client->graphql(<<<'GQL'
            query ($item: ID!, $location: ID!) {
                inventoryItem(id: $item) { inventoryLevel(locationId: $location) { quantities(names: ["available"]) { quantity } } }
            }
        GQL, ['item' => $inventoryItemId, 'location' => $locationId]);

        $quantity = data_get($data, 'inventoryItem.inventoryLevel.quantities.0.quantity');

        return is_int($quantity) ? $quantity : throw new ShopifyException('Barang atau lokasi stok tidak ditemukan lagi di Shopify.');
    }

    /**
     * Stok "tersedia" banyak barang sekaligus. Barang yang tidak ditemukan tidak ada di hasilnya.
     *
     * @param  list<string>  $inventoryItemIds
     * @return array<string, int>
     */
    public function availableMany(array $inventoryItemIds, string $locationId): array
    {
        $result = [];
        foreach (array_chunk($inventoryItemIds, self::PAGE_SIZE) as $chunk) {
            $data = $this->client->graphql(<<<'GQL'
                query ($ids: [ID!]!, $location: ID!) {
                    nodes(ids: $ids) { ... on InventoryItem { id inventoryLevel(locationId: $location) { quantities(names: ["available"]) { quantity } } } }
                }
            GQL, ['ids' => $chunk, 'location' => $locationId]);

            foreach (array_filter($data['nodes']) as $item) {
                $quantity = data_get($item, 'inventoryLevel.quantities.0.quantity');
                if (is_int($quantity)) {
                    $result[$item['id']] = $quantity;
                }
            }
        }

        return $result;
    }

    /**
     * Buat produk satu varian. Handle tetap per SKU, jadi permintaan yang terkirim dua kali
     * (jaringan putus) memperbarui produk yang sama, bukan membuat kembarannya.
     *
     * @param  array{sku: string, title: string, category: string, price: int}  $details
     * @return array{product_id: string, variant_id: string, inventory_item_id: string, available: int}
     */
    public function createProduct(array $details, int $quantity, string $locationId): array
    {
        $handle = 'selaras-'.strtolower($details['sku']);
        $data = $this->client->graphql(<<<'GQL'
            mutation ($handle: String!, $input: ProductSetInput!) {
                productSet(synchronous: true, identifier: { handle: $handle }, input: $input) {
                    product { id variants(first: 1) { nodes { id inventoryQuantity inventoryItem { id } } } }
                    userErrors { field message }
                }
            }
        GQL, [
            'handle' => $handle,
            'input' => [
                'handle' => $handle,
                'title' => $details['title'],
                'productType' => $details['category'],
                'status' => 'ACTIVE',
                'productOptions' => [['name' => 'Title', 'position' => 1, 'values' => [['name' => 'Default Title']]]],
                'variants' => [[
                    'optionValues' => [['optionName' => 'Title', 'name' => 'Default Title']],
                    'sku' => $details['sku'],
                    'price' => (string) $details['price'],
                    'inventoryPolicy' => 'DENY',
                    'inventoryItem' => ['tracked' => true, 'requiresShipping' => true],
                    'inventoryQuantities' => [['locationId' => $locationId, 'name' => 'available', 'quantity' => $quantity]],
                ]],
            ],
        ]);
        $this->rejectUserErrors($data, 'productSet', 'produk');

        $variant = data_get($data, 'productSet.product.variants.nodes.0') ?? throw new ShopifyException('Shopify tidak mengembalikan produk yang dibuat.');

        return [
            'product_id' => $data['productSet']['product']['id'],
            'variant_id' => $variant['id'],
            'inventory_item_id' => $variant['inventoryItem']['id'],
            'available' => (int) $variant['inventoryQuantity'],
        ];
    }

    /**
     * Ubah data produk, lalu kembalikan data yang tersimpan di Shopify untuk dibandingkan.
     *
     * @param  array{sku: string, title: string, category: string, price: int}  $details
     * @return array{sku: string, title: string, category: string, price: int}
     */
    public function updateProduct(string $productId, string $variantId, array $details): array
    {
        $data = $this->client->graphql(<<<'GQL'
            mutation ($product: ProductUpdateInput!, $id: ID!, $variants: [ProductVariantsBulkInput!]!) {
                productUpdate(product: $product) { product { title productType } userErrors { field message } }
                productVariantsBulkUpdate(productId: $id, variants: $variants) { productVariants { sku price } userErrors { field message } }
            }
        GQL, [
            'id' => $productId,
            'product' => ['id' => $productId, 'title' => $details['title'], 'productType' => $details['category']],
            'variants' => [['id' => $variantId, 'price' => (string) $details['price'], 'inventoryItem' => ['sku' => $details['sku']]]],
        ]);
        $this->rejectUserErrors($data, 'productUpdate', 'data produk');
        $this->rejectUserErrors($data, 'productVariantsBulkUpdate', 'harga atau SKU');

        return [
            'sku' => (string) data_get($data, 'productVariantsBulkUpdate.productVariants.0.sku'),
            'title' => (string) data_get($data, 'productUpdate.product.title'),
            'category' => (string) data_get($data, 'productUpdate.product.productType'),
            'price' => (int) round((float) data_get($data, 'productVariantsBulkUpdate.productVariants.0.price')),
        ];
    }

    /**
     * Tetapkan stok "tersedia". Shopify hanya menerimanya bila stok di sana masih persis $from
     * (compare-and-swap), jadi perubahan yang belum kita ketahui tidak pernah tertimpa.
     */
    public function setAvailable(string $inventoryItemId, string $locationId, int $from, int $to, string $idempotencyKey, string $reference): void
    {
        $data = $this->client->graphql(<<<'GQL'
            mutation ($input: InventorySetQuantitiesInput!, $key: String!) {
                inventorySetQuantities(input: $input) @idempotent(key: $key) {
                    userErrors { code field message }
                }
            }
        GQL, [
            'key' => $idempotencyKey,
            'input' => [
                'name' => 'available',
                'reason' => 'correction',
                'referenceDocumentUri' => $reference,
                'quantities' => [[
                    'inventoryItemId' => $inventoryItemId,
                    'locationId' => $locationId,
                    'quantity' => $to,
                    'changeFromQuantity' => $from,
                ]],
            ],
        ]);

        $this->rejectUserErrors($data, 'inventorySetQuantities', 'perubahan stok');
    }

    /** HTTP 200 pun bisa berisi penolakan, jadi userErrors wajib diperiksa pada setiap mutation. */
    private function rejectUserErrors(array $data, string $mutation, string $what): void
    {
        if ($error = data_get($data, "{$mutation}.userErrors.0")) {
            throw new ShopifyException("Shopify menolak {$what}: ".mb_substr((string) $error['message'], 0, 200));
        }
    }

    private function normalizeOrder(array $o): array
    {
        return [
            'id' => $o['id'],
            'name' => $o['name'],
            'created_at' => $this->time($o['createdAt']),
            'updated_at' => $this->time($o['updatedAt']),
            'cancelled_at' => $o['cancelledAt'] ? $this->time($o['cancelledAt']) : null,
            'financial_status' => $o['displayFinancialStatus'],
            'fulfillment_status' => $o['displayFulfillmentStatus'],
            'complete' => ! $o['lineItems']['pageInfo']['hasNextPage'],
            'lines' => array_map(fn ($l) => [
                'variant_id' => $l['variant']['id'] ?? null,
                'sku' => (string) $l['sku'],
                'name' => (string) $l['name'],
                'quantity' => (int) $l['quantity'],
                'current_quantity' => (int) $l['currentQuantity'],
                'unit_price' => (int) round((float) $l['originalUnitPriceSet']['shopMoney']['amount']),
            ], $o['lineItems']['nodes']),
        ];
    }

    private function time(string $iso): Carbon
    {
        return Carbon::parse($iso)->setTimezone(config('app.timezone'));
    }
}
