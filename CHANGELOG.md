# productvisualise/productvisualise-php

## 0.2.0

The first public release, under the MIT licence.

- Needs PHP 8.2 or later: 8.1 is out of security support and has no fixed release for
  CVE-2026-109618 and CVE-2026-109619 (PHP2Shell). Run a fixed release: 8.2.35, 8.3.36, 8.4.27, 8.5.12 or later.

### Minor changes

- **Generated from contract 2.10.7** (was 2.9.4): new models `SwapItem`, `SlotPlacement`, `OmittedSlot`,
  `StylingAccents`, `CutoutQuality`, `RenderHealth`, `RenderFailureCount`, `OrderConversion`, `OrderPlatform`, `PlatformProductWebhook` and the `ShopifyCredentials`,
  `WooCommerceCredentials` and `ShopWiredCredentials` schemas, and the new fields and operations on existing ones.
- **Helpers** (`ProductVisualise\Helpers`): `Merchant` with `approveInferredValues`, `rejectInferredValues`,
  `connectShopify`, `connectWooCommerce`, `connectShopWired`, `syncCatalogueSource` and `downloadInvoice`; `Shopper`
  with `swapPieces` and `requestChange`; `ApiError`, which reads the API's envelope, the request ID and Retry-After.
- Generated files carry a shorter header without the contract's version or description, so later contract bumps
  rewrite only the files whose code changes.
- `User-Agent` is `productvisualise-php/0.2.0`.

## 0.1.0

- The first release: the generated client, `ProductVisualise::configuration()` and `Webhook` verification, from
  contract 2.9.2.
