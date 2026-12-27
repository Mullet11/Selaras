<?php

namespace App\Integrations\Shopify;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Pintu tunggal ke Shopify Admin GraphQL API.
 *
 * Token didapat dengan client credentials grant (aplikasi dan toko berada di organisasi yang sama),
 * berlaku 24 jam, dan disimpan terenkripsi di cache.
 * https://shopify.dev/docs/apps/build/authentication-authorization/client-credentials-grant
 */
class ShopifyClient
{
    private const TOKEN_KEY = 'shopify.access_token';

    private const MAX_ATTEMPTS = 3;

    /** x-request-id dari jawaban terakhir, untuk dicatat di riwayat sinkron. */
    public ?string $lastRequestId = null;

    /** Jam server Shopify dari jawaban terakhir, agar tidak bergantung pada ketepatan jam laptop. */
    private ?Carbon $lastServerTime = null;

    public function isConfigured(): bool
    {
        return filled(config('services.shopify.domain'))
            && filled(config('services.shopify.client_id'))
            && filled(config('services.shopify.client_secret'));
    }

    public function domain(): string
    {
        $domain = strtolower(trim((string) config('services.shopify.domain')));

        if (! preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $domain)) {
            throw new ShopifyException('SHOPIFY_SHOP_DOMAIN di .env harus berbentuk nama-toko.myshopify.com.');
        }

        return $domain;
    }

    public function serverTime(): Carbon
    {
        return ($this->lastServerTime ?? now())->copy();
    }

    /**
     * Jalankan satu operasi GraphQL dan kembalikan bagian `data`.
     * Aman diulang: query hanya membaca, dan setiap mutation di aplikasi ini berakhir sama bila terkirim dua kali
     * (stok memakai kunci @idempotent, produk dikenali lewat handle atau ID-nya).
     */
    public function graphql(string $query, array $variables = []): array
    {
        $url = 'https://'.$this->domain().'/admin/api/'.config('services.shopify.api_version').'/graphql.json';
        $renewed = false;

        for ($attempt = 1; ; $attempt++) {
            $response = $this->send(fn () => $this->http()
                ->withHeaders(['X-Shopify-Access-Token' => $this->token()])
                ->asJson()
                ->post($url, ['query' => $query, 'variables' => (object) $variables]));

            // Token dicabut atau kedaluwarsa lebih awal: minta token baru satu kali
            if ($response->status() === 401 && ! $renewed) {
                Cache::forget(self::TOKEN_KEY);
                $renewed = true;

                continue;
            }

            if ($response->failed()) {
                throw new ShopifyException("Shopify menjawab dengan kode {$response->status()}.");
            }

            $errors = $response->json('errors');
            if (empty($errors)) {
                return $response->json('data') ?? throw new ShopifyException('Jawaban Shopify kosong.');
            }

            if (data_get($errors, '0.extensions.code') === 'THROTTLED' && $attempt < self::MAX_ATTEMPTS) {
                Sleep::for($attempt * 2)->seconds();

                continue;
            }

            throw new ShopifyException('Shopify menolak permintaan: '.mb_substr((string) (data_get($errors, '0.message') ?? 'tanpa keterangan'), 0, 200));
        }
    }

    /** Paksa token baru, mis. setelah izin aplikasi berubah. */
    public function forgetToken(): void
    {
        Cache::forget(self::TOKEN_KEY);
    }

    private function token(): string
    {
        if ($cached = Cache::get(self::TOKEN_KEY)) {
            return Crypt::decryptString($cached);
        }

        if (! $this->isConfigured()) {
            throw new ShopifyException('Kredensial Shopify di file .env belum lengkap.');
        }

        $response = $this->send(fn () => $this->http()->asForm()->post('https://'.$this->domain().'/admin/oauth/access_token', [
            'grant_type' => 'client_credentials',
            'client_id' => config('services.shopify.client_id'),
            'client_secret' => config('services.shopify.client_secret'),
        ]));

        $token = $response->json('access_token');
        if ($response->failed() || ! is_string($token)) {
            throw new ShopifyException("Shopify menolak kredensial aplikasi (kode {$response->status()}). Periksa .env dan pastikan aplikasi terpasang di toko.");
        }

        Cache::put(self::TOKEN_KEY, Crypt::encryptString($token), max(60, (int) $response->json('expires_in', 3600) - 300));

        return $token;
    }

    /** Kirim dengan percobaan ulang untuk jaringan putus, 429, dan 5xx. */
    private function send(callable $request): Response
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                /** @var Response $response */
                $response = $request();
            } catch (ConnectionException) {
                if ($attempt < self::MAX_ATTEMPTS) {
                    Sleep::for($attempt)->seconds();

                    continue;
                }

                throw new ShopifyException('Tidak bisa menghubungi Shopify. Periksa koneksi internet.');
            }

            if (($response->status() === 429 || $response->serverError()) && $attempt < self::MAX_ATTEMPTS) {
                Sleep::for(min(10, max($attempt, (int) $response->header('Retry-After'))))->seconds();

                continue;
            }

            $this->lastRequestId = $response->header('X-Request-ID') ?: null;
            $this->lastServerTime = $response->header('Date')
                ? Carbon::parse($response->header('Date'))->setTimezone(config('app.timezone'))
                : null;

            return $response;
        }
    }

    private function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(15);
    }
}
