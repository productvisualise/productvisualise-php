<?php

declare(strict_types=1);

namespace ProductVisualise;

use ProductVisualise\Model\ModelInterface;
use ProductVisualise\Model\WebhookBasketAddedEvent;
use ProductVisualise\Model\WebhookLookCreatedEvent;
use ProductVisualise\Model\WebhookOrderAttributedEvent;
use ProductVisualise\Model\WebhookTestPingEvent;

/**
 * Hand-written: checks a webhook delivery's `Product-Visualise-Signature` and reads its event.
 *
 *     $event = Webhook::constructEvent(file_get_contents('php://input'),
 *         $_SERVER['HTTP_PRODUCT_VISUALISE_SIGNATURE'] ?? null, getenv('PRODUCT_VISUALISE_WEBHOOK_SECRET'));
 *
 * The signature is `t=<Unix seconds>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">`, keyed with the endpoint's
 * signing secret (`whsec_…`). Pass the body exactly as it arrived: the HMAC covers the bytes.
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'Product-Visualise-Signature';

    /** How old an event may be, in seconds, before it is refused: five minutes, as the contract says. */
    public const DEFAULT_TOLERANCE = 300;

    /** Each event's model, by its `type`. */
    public const MODELS = [
        'look.created' => WebhookLookCreatedEvent::class,
        'basket.added' => WebhookBasketAddedEvent::class,
        'order.attributed' => WebhookOrderAttributedEvent::class,
        'test.ping' => WebhookTestPingEvent::class,
    ];

    /**
     * Verifies the signature and answers the event as an array, as decoded JSON.
     *
     * @return array<string, mixed>
     * @throws WebhookSignatureException when the header is missing or malformed, the signature does not
     *         match, or the event is more than `$toleranceSeconds` from now
     */
    public static function verify(
        string $rawBody,
        ?string $signatureHeader,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): array {
        if ($secret === '') {
            throw new \InvalidArgumentException("productvisualise: the endpoint's signing secret is required");
        }
        if ($signatureHeader === null || $signatureHeader === '') {
            throw new WebhookSignatureException('missing', 'No ' . self::SIGNATURE_HEADER . ' header');
        }
        if (preg_match('/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', trim($signatureHeader), $m) !== 1) {
            throw new WebhookSignatureException('malformed', self::SIGNATURE_HEADER . ' is not t=…,v1=…');
        }
        [, $t, $v1] = $m;
        if (!hash_equals(hash_hmac('sha256', $t . '.' . $rawBody, $secret), $v1)) {
            throw new WebhookSignatureException('mismatch', 'The signature does not match this body and secret');
        }
        if (abs(($now ?? time()) - (int) $t) > $toleranceSeconds) {
            throw new WebhookSignatureException('too_old', "The event was signed more than {$toleranceSeconds} seconds from now");
        }
        try {
            $event = json_decode($rawBody, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new WebhookSignatureException('not_json', 'The signed body is not JSON');
        }
        if (!is_array($event)) {
            throw new WebhookSignatureException('not_json', 'The signed body is not a JSON object');
        }

        return $event;
    }

    /**
     * Verifies the signature and answers the event as its generated model: WebhookLookCreatedEvent,
     * WebhookBasketAddedEvent, WebhookOrderAttributedEvent or WebhookTestPingEvent.
     *
     * @throws WebhookSignatureException as verify(), or `unknown_type` for an event this SDK does not know yet
     */
    public static function constructEvent(
        string $rawBody,
        ?string $signatureHeader,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): ModelInterface {
        $event = self::verify($rawBody, $signatureHeader, $secret, $toleranceSeconds, $now);
        $type = is_string($event['type'] ?? null) ? $event['type'] : '';
        $model = self::MODELS[$type] ?? null;
        if ($model === null) {
            throw new WebhookSignatureException('unknown_type', "No model for event type '{$type}'; read verify()'s array instead");
        }

        return ObjectSerializer::deserialize(json_decode($rawBody), $model);
    }

    /** Signs a body as the API does, for testing a receiver. */
    public static function sign(string $rawBody, string $secret, ?int $at = null): string
    {
        $t = (string) ($at ?? time());

        return 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $rawBody, $secret);
    }
}
