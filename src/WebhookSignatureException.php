<?php

declare(strict_types=1);

namespace ProductVisualise;

/**
 * Hand-written: why a webhook delivery was refused. The message never contains the secret or the
 * expected signature. `reason` is one of missing, malformed, mismatch, too_old, not_json, unknown_type.
 */
final class WebhookSignatureException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
