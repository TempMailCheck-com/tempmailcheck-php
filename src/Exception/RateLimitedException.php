<?php

declare(strict_types=1);

namespace TempMailCheck\Exception;

/**
 * HTTP 429: too many requests per second for your plan.
 */
class RateLimitedException extends TempMailCheckException
{
    /** @var int|null */
    private $retryAfter;

    /**
     * @param array<string, mixed>|null $responseData
     */
    public function __construct(string $message, ?int $retryAfter = null, ?array $responseData = null)
    {
        parent::__construct($message, 429, $responseData);
        $this->retryAfter = $retryAfter;
    }

    /**
     * Seconds to wait before the next request, from the Retry-After header
     * (or the body's retry_after, rounded up). Null if the API didn't say.
     */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
