<?php

declare(strict_types=1);

namespace TempMailCheck\Exception;

/**
 * Base class for every error the client throws. Catch this to handle them all.
 *
 * getCode() and getStatusCode() return the HTTP status, or 0 / null when no response came back.
 */
class TempMailCheckException extends \RuntimeException
{
    /** @var int|null */
    private $statusCode;

    /** @var array<string, mixed>|null */
    private $responseData;

    /**
     * @param array<string, mixed>|null $responseData The decoded JSON body, if there was one.
     */
    public function __construct(
        string $message,
        ?int $statusCode = null,
        ?array $responseData = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
        $this->statusCode = $statusCode;
        $this->responseData = $responseData;
    }

    /**
     * The HTTP status, or null for timeouts, network errors and a missing API key.
     */
    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    /**
     * The decoded JSON error body, e.g. ['status' => 402, 'error' => 'Daily limit reached. ...'].
     *
     * @return array<string, mixed>|null
     */
    public function getResponseData(): ?array
    {
        return $this->responseData;
    }
}
