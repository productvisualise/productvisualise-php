<?php

declare(strict_types=1);

namespace ProductVisualise;

/**
 * Hand-written, not generated: the one place a secret key becomes a Configuration.
 *
 *     $config = ProductVisualise::configuration(getenv('PRODUCT_VISUALISE_SECRET_KEY'));
 *     $products = (new Api\CatalogueApi(null, $config))->listCatalogueProducts(readiness: 'ready');
 */
final class ProductVisualise
{
    /** The production API; pass the local Go API (`http://localhost:8080/v1`) as `$baseUrl` in development. */
    public const DEFAULT_BASE_URL = 'https://api.productvisualise.com/v1';

    public const USER_AGENT = 'productvisualise-php/0.2.0';

    /**
     * A Configuration that authenticates every call with a secret key (`sk_test_…`, `sk_live_…`) or a
     * restricted key (`rk_…`). Never use a publishable key here, and never send a secret key to a browser.
     */
    public static function configuration(string $secretKey, string $baseUrl = self::DEFAULT_BASE_URL): Configuration
    {
        $key = trim($secretKey);
        if ($key === '') {
            throw new \InvalidArgumentException('productvisualise: a secret key is required (sk_test_…, sk_live_… or rk_…)');
        }
        if (str_starts_with($key, 'pk_')) {
            throw new \InvalidArgumentException('productvisualise: this is a publishable key; the server SDK takes a secret or restricted key');
        }

        return (new Configuration())
            ->setAccessToken($key)
            ->setHost(rtrim($baseUrl, '/'))
            ->setUserAgent(self::USER_AGENT);
    }
}
