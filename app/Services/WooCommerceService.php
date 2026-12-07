<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Http;

class WooCommerceService
{
    public function isConfigured(): bool
    {
        return !empty(config('services.woocommerce.url'))
            && !empty(config('services.woocommerce.consumer_key'))
            && !empty(config('services.woocommerce.consumer_secret'));
    }

    /**
     * Read-only lookup of WooCommerce orders by customer email/phone.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findOrdersByCustomer(?string $email, ?string $phone): array
    {
        if (!$this->isConfigured() || (empty($email) && empty($phone))) {
            return [];
        }

        $search = $email ?: preg_replace('/^\+91/', '', (string) $phone);

        try {
            $response = Http::timeout(6)
                ->withBasicAuth(
                    (string) config('services.woocommerce.consumer_key'),
                    (string) config('services.woocommerce.consumer_secret')
                )
                ->get(rtrim((string) config('services.woocommerce.url'), '/') . '/wp-json/wc/v3/orders', [
                    'search' => $search,
                    'per_page' => 5,
                ]);

            if (!$response->successful()) {
                return [];
            }

            $orders = $response->json();
            return is_array($orders) ? $orders : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Sync published products from WooCommerce REST API into cn_products.
     */
    public function syncProducts(): array
    {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'synced' => 0, 'error' => 'WooCommerce API credentials (.env) are not configured yet.'];
        }

        try {
            $response = Http::timeout(10)
                ->withBasicAuth(
                    (string) config('services.woocommerce.consumer_key'),
                    (string) config('services.woocommerce.consumer_secret')
                )
                ->get(rtrim((string) config('services.woocommerce.url'), '/') . '/wp-json/wc/v3/products', [
                    'status' => 'publish',
                    'per_page' => 100,
                ]);

            if (!$response->successful()) {
                return ['ok' => false, 'synced' => 0, 'error' => 'WooCommerce API returned HTTP ' . $response->status()];
            }

            $items = $response->json();
            $synced = 0;
            if (is_array($items)) {
                foreach ($items as $item) {
                    if (empty($item['id']) || empty($item['name'])) {
                        continue;
                    }
                    Product::query()->updateOrCreate(
                        ['wc_product_id' => (int) $item['id'], 'wc_variation_id' => 0],
                        [
                            'product_name' => substr((string) $item['name'], 0, 190),
                            'sku' => substr((string) ($item['sku'] ?? ''), 0, 100) ?: null,
                            'active' => true,
                            'synced_at' => now(),
                        ]
                    );
                    $synced++;
                }
            }

            return ['ok' => true, 'synced' => $synced];
        } catch (\Throwable $e) {
            return ['ok' => false, 'synced' => 0, 'error' => 'Unable to reach WooCommerce store.'];
        }
    }
}
