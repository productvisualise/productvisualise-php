<?php

declare(strict_types=1);

namespace ProductVisualise\Helpers;

use GuzzleHttp\ClientInterface;
use ProductVisualise\Api\BillingApi;
use ProductVisualise\Api\CatalogueApi;
use ProductVisualise\ApiException;
use ProductVisualise\Configuration;
use ProductVisualise\Model\CatalogueSource;
use ProductVisualise\Model\CreateCatalogueSourceRequest;
use ProductVisualise\Model\ImportRun;
use ProductVisualise\Model\InferredValueFilter;
use ProductVisualise\Model\InferredValuesApproval;
use ProductVisualise\Model\InferredValuesRejection;
use ProductVisualise\Model\ShopifyCredentials;
use ProductVisualise\Model\ShopWiredCredentials;
use ProductVisualise\Model\SourceKind;
use ProductVisualise\Model\WooCommerceCredentials;
use ProductVisualise\ProductVisualise;

/**
 * Hand-written: the merchant operations added since contract 2.8, in one call each,
 * with a secret or restricted key. Each answers the generated model and throws ApiError (the
 * envelope, the request ID, Retry-After) when the API refuses or cannot be reached.
 *
 *     $pv = Merchant::withSecretKey(getenv('PRODUCT_VISUALISE_SECRET_KEY'));
 *     $approval = $pv->approveInferredValues('dimensions', 70);
 */
final class Merchant
{
    private readonly CatalogueApi $catalogue;
    private readonly BillingApi $billing;

    public function __construct(Configuration $config, ?ClientInterface $client = null)
    {
        $this->catalogue = new CatalogueApi($client, $config);
        $this->billing = new BillingApi($client, $config);
    }

    public static function withSecretKey(
        string $secretKey,
        string $baseUrl = ProductVisualise::DEFAULT_BASE_URL,
        ?ClientInterface $client = null,
    ): self {
        return new self(ProductVisualise::configuration($secretKey, $baseUrl), $client);
    }

    /**
     * Approves every pending inferred `$field` (`dimensions` or `colour_family`) at or above
     * `$minConfidencePercent`, on `$productIds` or the whole environment, in one transaction
     * (2.9.5). Idempotent: again, it approves nothing and counts the products as not pending.
     *
     * @param list<string>|null $productIds Up to 5,000 `prod_` IDs; every product when null.
     */
    public function approveInferredValues(string $field, int $minConfidencePercent, ?array $productIds = null): InferredValuesApproval
    {
        $filter = self::filter($field, $minConfidencePercent, $productIds);

        return $this->call(fn () => $this->catalogue->approveInferredValues($filter));
    }

    /**
     * Rejects every pending inferred value the filter selects (2.9.5).
     *
     * @param list<string>|null $productIds
     */
    public function rejectInferredValues(string $field, int $minConfidencePercent, ?array $productIds = null): InferredValuesRejection
    {
        $filter = self::filter($field, $minConfidencePercent, $productIds);

        return $this->call(fn () => $this->catalogue->rejectInferredValues($filter));
    }

    /** Connects a Shopify store (2.9.4): its `*.myshopify.com` domain and an Admin API access token. */
    public function connectShopify(string $shopDomain, string $accessToken, ?string $name = null, ?string $webhookSecret = null): CatalogueSource
    {
        self::required(['shopDomain' => $shopDomain, 'accessToken' => $accessToken], 'shopify');
        $credentials = new ShopifyCredentials(array_filter(
            ['shopDomain' => $shopDomain, 'accessToken' => $accessToken, 'webhookSecret' => $webhookSecret],
            static fn ($v) => $v !== null,
        ));

        return $this->connect('shopify', $credentials, $name);
    }

    /** Connects a WooCommerce store (2.9.4): its site URL and a REST API key pair. */
    public function connectWooCommerce(string $siteUrl, string $consumerKey, string $consumerSecret, ?string $name = null): CatalogueSource
    {
        self::required(['siteUrl' => $siteUrl, 'consumerKey' => $consumerKey, 'consumerSecret' => $consumerSecret], 'woocommerce');
        $credentials = new WooCommerceCredentials(['siteUrl' => $siteUrl, 'consumerKey' => $consumerKey, 'consumerSecret' => $consumerSecret]);

        return $this->connect('woocommerce', $credentials, $name);
    }

    /** Connects a ShopWired store (2.8): its API key and secret. */
    public function connectShopWired(string $apiKey, string $apiSecret, ?string $name = null, ?string $webhookSecret = null): CatalogueSource
    {
        self::required(['apiKey' => $apiKey, 'apiSecret' => $apiSecret], 'shopwired');
        $credentials = new ShopWiredCredentials(array_filter(
            ['apiKey' => $apiKey, 'apiSecret' => $apiSecret, 'webhookSecret' => $webhookSecret],
            static fn ($v) => $v !== null,
        ));

        return $this->connect('shopwired', $credentials, $name);
    }

    /** Starts an import run from a connected store (2.8). */
    public function syncCatalogueSource(string $sourceId): ImportRun
    {
        return $this->call(fn () => $this->catalogue->syncCatalogueSource($sourceId));
    }

    /**
     * Downloads one of the workspace's invoices (2.9.2): `pdf` (the default) or `csv`, the ledger of
     * the renders it charges. A stranger's invoice is a 404, like an unknown one.
     */
    public function downloadInvoice(string $invoiceId, string $format = 'pdf'): InvoiceFile
    {
        if (!in_array($format, ['pdf', 'csv'], true)) {
            throw new \InvalidArgumentException('productvisualise: an invoice downloads as pdf or csv');
        }
        try {
            [$file, , $headers] = $this->billing->downloadInvoiceWithHttpInfo($invoiceId, null, $format);
        } catch (ApiException $e) {
            throw ApiError::fromApiException($e);
        }
        $bytes = '';
        if ($file instanceof \SplFileObject) {
            $path = $file->getRealPath();
            $bytes = $path === false ? '' : (string) file_get_contents($path);
            // The generator buffers the body in a temporary file; it is ours to remove.
            if ($path !== false) {
                @unlink($path);
            }
        } elseif (is_string($file)) {
            $bytes = $file;
        }
        $headers = array_change_key_case($headers, CASE_LOWER);
        $type = trim(explode(';', (string) ($headers['content-type'][0] ?? ''))[0]);
        $disposition = (string) ($headers['content-disposition'][0] ?? '');
        $filename = preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $m) === 1 ? rawurldecode($m[1]) : null;

        return new InvoiceFile($type, $filename, $bytes);
    }

    private function connect(string $kind, object $credentials, ?string $name): CatalogueSource
    {
        $request = new CreateCatalogueSourceRequest(array_filter(
            ['kind' => SourceKind::from($kind), 'name' => $name, 'credentials' => $credentials],
            static fn ($v) => $v !== null,
        ));

        return $this->call(fn () => $this->catalogue->createCatalogueSource($request));
    }

    /** @param list<string>|null $productIds */
    private static function filter(string $field, int $minConfidencePercent, ?array $productIds): InferredValueFilter
    {
        if (!in_array($field, ['dimensions', 'colour_family'], true)) {
            throw new \InvalidArgumentException('productvisualise: field is dimensions or colour_family');
        }
        if ($minConfidencePercent < 0 || $minConfidencePercent > 100) {
            throw new \InvalidArgumentException('productvisualise: minConfidencePercent is 0 to 100');
        }
        if ($productIds !== null && (count($productIds) < 1 || count($productIds) > 5000)) {
            throw new \InvalidArgumentException('productvisualise: productIds holds 1 to 5,000 IDs, or is null for every product');
        }
        $data = ['field' => $field, 'minConfidencePercent' => $minConfidencePercent];
        if ($productIds !== null) {
            $data['productIds'] = array_values($productIds);
        }

        return new InferredValueFilter($data);
    }

    /** @param array<string, string> $fields */
    private static function required(array $fields, string $platform): void
    {
        $missing = array_keys(array_filter($fields, static fn (string $v) => trim($v) === ''));
        if ($missing !== []) {
            throw new \InvalidArgumentException("productvisualise: {$platform} credentials need " . implode(', ', $missing));
        }
    }

    /**
     * @template T
     * @param callable(): T $call
     * @return T
     */
    private function call(callable $call): mixed
    {
        try {
            return $call();
        } catch (ApiException $e) {
            throw ApiError::fromApiException($e);
        }
    }
}
