# productvisualise/productvisualise-php

The Product Visualise server library for PHP 8.2 and later. Use it from your own server to manage your catalogue and looks, read analytics, and check the webhooks Product Visualise sends you.

It uses your **secret key** (`sk_test_…` or `sk_live_…` from **Developers** in the dashboard). Keep it on your server and never put it in browser code.

## Install

```bash
composer require productvisualise/productvisualise-php
```

## Use it

```php
use ProductVisualise\Api\CatalogueApi;
use ProductVisualise\ApiException;
use ProductVisualise\ProductVisualise;

$config = ProductVisualise::configuration(getenv('PRODUCT_VISUALISE_SECRET_KEY'));
$catalogue = new CatalogueApi(null, $config);

try {
    foreach ($catalogue->listCatalogueProducts(readiness: 'ready')->getData() as $product) {
        echo $product->getSku(), PHP_EOL;
    }
} catch (ApiException $e) {
    $error = json_decode((string) $e->getResponseBody(), true)['error'] ?? [];
    error_log(($error['code'] ?? $e->getCode()) . ': ' . ($error['message'] ?? $e->getMessage()));
}
```

### Check a webhook

```php
use ProductVisualise\Model\WebhookOrderAttributedEvent;
use ProductVisualise\Webhook;
use ProductVisualise\WebhookSignatureException;

$raw = file_get_contents('php://input');
try {
    $event = Webhook::constructEvent($raw, $_SERVER['HTTP_PRODUCT_VISUALISE_SIGNATURE'] ?? null, getenv('PRODUCT_VISUALISE_WEBHOOK_SECRET'));
} catch (WebhookSignatureException $e) {
    http_response_code(400);
    exit;
}
if ($event instanceof WebhookOrderAttributedEvent) {
    error_log('order from a look ' . $event->getData()->getOrder()->getId());
}
http_response_code(204);
```

Pass the body exactly as it arrived: the signature covers the exact bytes.

## Learn more

- Server libraries: https://docs.productvisualise.com/server/sdks/
- Webhooks: https://docs.productvisualise.com/server/webhooks/
- API reference: https://docs.productvisualise.com/
