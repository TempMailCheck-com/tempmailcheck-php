<?php

declare(strict_types=1);

namespace TempMailCheck;

use TempMailCheck\Exception\TempMailCheckException;

/**
 * Whether to accept an address at signup, as returned by Client::isAllowed().
 *
 * - Blocked only when the API answered and is_legit is false (invalid, disposable or undeliverable).
 * - Allowed when the API answered is_legit true (legit or risky).
 * - Allowed when the API could not answer (timeout, network error, 401, 402, 429, 5xx). error() holds
 *   the exception so you can log it; a slow network or an exhausted quota never blocks a real user.
 */
final class Decision
{
    public const DEFAULT_REASON = 'Please use a permanent email address.';

    /** @var bool */
    private $allowed;

    /** @var string|null */
    private $reason;

    /** @var CheckResult|null */
    private $result;

    /** @var TempMailCheckException|null */
    private $error;

    public function __construct(
        bool $allowed,
        ?string $reason = null,
        ?CheckResult $result = null,
        ?TempMailCheckException $error = null
    ) {
        $this->allowed = $allowed;
        $this->reason = $reason;
        $this->result = $result;
        $this->error = $error;
    }

    /**
     * Decide from an API result: block only when is_legit is false.
     */
    public static function fromResult(CheckResult $result): self
    {
        if ($result->get('is_legit') === false) {
            $reason = $result->reason();

            return new self(false, $reason !== '' ? $reason : self::DEFAULT_REASON, $result);
        }

        return new self(true, $result->reason() !== '' ? $result->reason() : null, $result);
    }

    /**
     * Allow because the API could not answer.
     */
    public static function failOpen(TempMailCheckException $error): self
    {
        return new self(true, null, null, $error);
    }

    public function allowed(): bool
    {
        return $this->allowed;
    }

    /**
     * When blocked: the API's reason, written for end users (e.g. "mailinator.com is a disposable
     * (temporary) email provider."). When allowed after a check: the API's reason. Null after an error.
     */
    public function reason(): ?string
    {
        return $this->reason;
    }

    /**
     * The API result, or null when the check failed.
     */
    public function result(): ?CheckResult
    {
        return $this->result;
    }

    /**
     * Why the check was skipped (timeout, network error, 401, 402, 429, 5xx), or null.
     */
    public function error(): ?TempMailCheckException
    {
        return $this->error;
    }
}
