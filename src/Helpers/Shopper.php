<?php

declare(strict_types=1);

namespace ProductVisualise\Helpers;

use GuzzleHttp\ClientInterface;
use ProductVisualise\Api\RenderSessionsApi;
use ProductVisualise\ApiException;
use ProductVisualise\Configuration;
use ProductVisualise\Model\ChangeOutcome;
use ProductVisualise\Model\ChangeRequest;
use ProductVisualise\Model\RenderSession;
use ProductVisualise\Model\SwapItem;
use ProductVisualise\Model\SwapRequest;
use ProductVisualise\ProductVisualise;

/**
 * Hand-written: shopper operations for a server that acts for a shopper (a chat
 * assistant, a headless storefront's backend). They take the store's publishable key, which the
 * API requires on them; a secret key is refused, so it never travels with shopper traffic.
 *
 *     $shopper = Shopper::withPublishableKey(getenv('PRODUCT_VISUALISE_PUBLISHABLE_KEY'));
 *     $session = $shopper->swapPieces($sessionId, [['slotId' => 'sofa', 'productId' => 'prod_…']]);
 */
final class Shopper
{
    private readonly RenderSessionsApi $sessions;

    public function __construct(Configuration $config, ?ClientInterface $client = null)
    {
        $this->sessions = new RenderSessionsApi($client, $config);
    }

    public static function withPublishableKey(
        string $publishableKey,
        string $baseUrl = ProductVisualise::DEFAULT_BASE_URL,
        ?ClientInterface $client = null,
    ): self {
        $key = trim($publishableKey);
        if (preg_match('/^pk_(test|live)_/', $key) !== 1) {
            throw new \InvalidArgumentException('productvisualise: a publishable key is required (pk_test_… or pk_live_…)');
        }
        $config = (new Configuration())
            ->setAccessToken($key)
            ->setHost(rtrim($baseUrl, '/'))
            ->setUserAgent(ProductVisualise::USER_AGENT);

        return new self($config, $client);
    }

    /**
     * Swaps 1 to 12 pieces of a ready session in one render (2.10.4): each slot once, one render
     * unit for the lot, and a failed render leaves every slot as it was. One piece is sent in the
     * single-slot shape servers before 2.10.4 understand. Answers the session while it renders.
     *
     * @param list<array{slotId: string, productId: string, variantId?: string}> $items
     */
    public function swapPieces(string $renderSessionId, array $items): RenderSession
    {
        if (count($items) < 1 || count($items) > 12) {
            throw new \InvalidArgumentException('productvisualise: swapPieces takes 1 to 12 items');
        }
        $slots = array_map(static fn (array $i) => (string) ($i['slotId'] ?? ''), $items);
        if (count(array_unique($slots)) !== count($slots)) {
            throw new \InvalidArgumentException('productvisualise: swapPieces takes each slot once');
        }
        $request = count($items) === 1
            ? new SwapRequest(self::item($items[0]))
            : new SwapRequest(['items' => array_map(static fn (array $i) => new SwapItem(self::item($i)), array_values($items))]);

        try {
            return $this->sessions->createSwap($renderSessionId, $request);
        } catch (ApiException $e) {
            throw ApiError::fromApiException($e);
        }
    }

    /**
     * Asks for a change in the shopper's words, 1 to 280 characters. A request outside furniture
     * and decor comes back as `outcome: refused` with suggestions, a 200, so it is returned.
     */
    public function requestChange(string $renderSessionId, string $text): ChangeOutcome
    {
        $trimmed = trim($text);
        if ($trimmed === '' || mb_strlen($trimmed) > 280) {
            throw new \InvalidArgumentException('productvisualise: a change request is 1 to 280 characters');
        }

        try {
            return $this->sessions->requestChange($renderSessionId, new ChangeRequest(['text' => $trimmed]));
        } catch (ApiException $e) {
            throw ApiError::fromApiException($e);
        }
    }

    /**
     * @param array{slotId?: string, productId?: string, variantId?: string} $item
     * @return array<string, string>
     */
    private static function item(array $item): array
    {
        return array_filter(
            ['slotId' => $item['slotId'] ?? null, 'productId' => $item['productId'] ?? null, 'variantId' => $item['variantId'] ?? null],
            static fn ($v) => $v !== null && $v !== '',
        );
    }
}
