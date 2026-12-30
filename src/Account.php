<?php

declare(strict_types=1);

namespace TempMailCheck;

/**
 * Your plan and usage, as returned by Client::account(). Fetching it doesn't use a check.
 */
final class Account extends ApiObject
{
    /**
     * free, pro or premium.
     */
    public function plan(): string
    {
        return (string) $this->stringOrNull('plan');
    }

    public function requestsToday(): int
    {
        return (int) $this->intOrNull('requests_today');
    }

    public function requestsMonth(): int
    {
        return (int) $this->intOrNull('requests_month');
    }

    public function dailyLimit(): int
    {
        return (int) $this->intOrNull('daily_limit');
    }

    public function monthlyLimit(): int
    {
        return (int) $this->intOrNull('monthly_limit');
    }

    public function rateLimitPerSecond(): int
    {
        return (int) $this->intOrNull('rate_limit_per_second');
    }

    /**
     * Checks left today or this month, whichever is lower.
     */
    public function creditsRemaining(): int
    {
        return (int) $this->intOrNull('credits_remaining');
    }
}
