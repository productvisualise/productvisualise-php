<?php

declare(strict_types=1);

namespace ProductVisualise\Helpers;

use ProductVisualise\ApiException;

/**
 * Hand-written: what the helpers throw when the API refuses a call or cannot be reached.
 * It reads the API's error envelope (`{ error: { type, code, message, requestId } }`) out of the
 * generated ApiException, which stays reachable as getPrevious().
 */
final class ApiError extends \RuntimeException
{
    private const RETRYABLE = ['rate_limited', 'service_unavailable', 'network_error'];

    /**
     * @param int         $status            The HTTP status, or 0 when no answer arrived.
     * @param string      $type              The envelope's stable type, such as `validation_failed`.
     * @param string|null $errorCode         The envelope's code, such as `too_many_requests`.
     * @param string|null $requestId         X-Request-Id: quote it to support.
     * @param int|null    $retryAfterSeconds From Retry-After (429, 503).
     */
    public function __construct(
        public readonly int $status,
        public readonly string $type,
        public readonly ?string $errorCode,
        string $message,
        public readonly ?string $requestId,
        public readonly ?int $retryAfterSeconds,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf('productvisualise: %s (%s%s)', $message, $type, $errorCode !== null ? '/' . $errorCode : ''),
            $status,
            $previous,
        );
    }

    /** Whether the same call can work later: rate_limited, service_unavailable or network_error. */
    public function isRetryable(): bool
    {
        return in_array($this->type, self::RETRYABLE, true);
    }

    /** Reads the envelope, the request ID and Retry-After from a generated ApiException. */
    public static function fromApiException(ApiException $e): self
    {
        $status = (int) $e->getCode();
        $body = $e->getResponseBody();
        if ($body instanceof \stdClass) {
            $body = json_encode($body);
        }
        $decoded = is_string($body) ? json_decode($body, true) : null;
        $error = is_array($decoded) && is_array($decoded['error'] ?? null) ? $decoded['error'] : [];
        $headers = array_change_key_case($e->getResponseHeaders() ?? [], CASE_LOWER);
        $header = static fn (string $name): ?string => isset($headers[$name]) ? (string) (is_array($headers[$name]) ? ($headers[$name][0] ?? '') : $headers[$name]) : null;

        $type = is_string($error['type'] ?? null) ? $error['type'] : ($status === 0 ? 'network_error' : 'unknown_error');
        $message = is_string($error['message'] ?? null) ? $error['message'] : ($status === 0 ? $e->getMessage() : "The API answered {$status}");
        $requestId = is_string($error['requestId'] ?? null) ? $error['requestId'] : $header('x-request-id');
        $retryAfter = trim($header('retry-after') ?? '');

        return new self(
            $status,
            $type,
            is_string($error['code'] ?? null) ? $error['code'] : null,
            $message,
            $requestId !== '' ? $requestId : null,
            preg_match('/^\d{1,6}$/', $retryAfter) === 1 ? (int) $retryAfter : null,
            $e,
        );
    }
}
