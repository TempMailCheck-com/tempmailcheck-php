<?php

declare(strict_types=1);

namespace TempMailCheck;

/**
 * The answer for one email address or domain.
 *
 * Block a signup when isLegit() is false and show reason() to the user. Methods for Pro and Premium
 * fields return null when your plan doesn't include them. Field reference: https://tempmailcheck.com/docs
 */
final class CheckResult extends ApiObject
{
    /** Passed every check. */
    public const LEGIT = 'legit';
    /** Real, but worth a second look: privacy relay, likely typo, new domain, random-looking or role address. */
    public const RISKY = 'risky';
    /** A disposable provider, or on your custom blocklist. */
    public const DISPOSABLE = 'disposable';
    /** The domain has no mail server. */
    public const UNDELIVERABLE = 'undeliverable';
    /** Not a valid email address (or domain) format. */
    public const INVALID = 'invalid';

    public const FLAG_INVALID_SYNTAX = 'invalid_syntax';
    public const FLAG_DISPOSABLE_DOMAIN = 'disposable_domain';
    /** Not on the lists yet, but its mail goes to a known disposable service's servers. */
    public const FLAG_DISPOSABLE_MAIL_SERVER = 'disposable_mail_server';
    public const FLAG_PRIVACY_RELAY = 'privacy_relay';
    public const FLAG_RANDOM_ADDRESS = 'random_address';
    public const FLAG_NO_MX_RECORDS = 'no_mx_records';
    public const FLAG_DOMAIN_TYPO = 'domain_typo';
    public const FLAG_DOMAIN_VERY_NEW = 'domain_very_new';
    public const FLAG_DOMAIN_NEW = 'domain_new';
    public const FLAG_ROLE_ACCOUNT = 'role_account';
    public const FLAG_FREE_PROVIDER = 'free_provider';
    /** DNS didn't answer in time, so has_mx was assumed true. */
    public const FLAG_MX_UNCONFIRMED = 'mx_unconfirmed';

    /**
     * False when the address is invalid, disposable or undeliverable.
     */
    public function isLegit(): bool
    {
        return $this->boolOrNull('is_legit') === true;
    }

    /**
     * One of the class constants: legit, risky, disposable, undeliverable or invalid.
     */
    public function verdict(): string
    {
        return (string) $this->stringOrNull('verdict');
    }

    /**
     * One sentence explaining the verdict. Safe to show to end users.
     */
    public function reason(): string
    {
        return (string) $this->stringOrNull('reason');
    }

    /**
     * Machine-readable findings, e.g. ['disposable_domain']. See the FLAG_* constants.
     *
     * @return string[]
     */
    public function flags(): array
    {
        $flags = $this->data['flags'] ?? [];

        return is_array($flags) ? array_values(array_filter($flags, 'is_string')) : [];
    }

    public function hasFlag(string $flag): bool
    {
        return in_array($flag, $this->flags(), true);
    }

    /**
     * The address you sent, lowercased. Null for domain checks.
     */
    public function email(): ?string
    {
        return $this->stringOrNull('email');
    }

    public function domain(): ?string
    {
        return $this->stringOrNull('domain');
    }

    public function isValidSyntax(): bool
    {
        $valid = $this->boolOrNull('valid_syntax');

        return $valid ?? $this->verdict() !== self::INVALID;
    }

    /**
     * On the disposable list, using a disposable service's mail servers, or on your custom blocklist.
     */
    public function isDisposable(): bool
    {
        return $this->boolOrNull('disposable') === true;
    }

    /**
     * Gmail, Yahoo, Outlook and other free providers. Informational: not a reason to block.
     */
    public function isFreeProvider(): bool
    {
        return $this->boolOrNull('free_provider') === true;
    }

    /**
     * A forwarding alias from a privacy service such as Apple Hide My Email or Firefox Relay.
     * It reaches a real inbox, so it is not disposable; the verdict is risky.
     */
    public function isPrivacyRelay(): bool
    {
        return $this->boolOrNull('privacy_relay') === true;
    }

    /**
     * The privacy relay service's name, e.g. "Apple Hide My Email", or null.
     */
    public function relayService(): ?string
    {
        return $this->stringOrNull('relay_service');
    }

    public function hasMx(): bool
    {
        return $this->boolOrNull('has_mx') === true;
    }

    /**
     * 0.00 (bad) to 1.00 (good).
     */
    public function score(): ?float
    {
        return $this->floatOrNull('score');
    }

    /**
     * Checks left today or this month, whichever is lower.
     */
    public function creditsRemaining(): ?int
    {
        return $this->intOrNull('credits_remaining');
    }

    /** Pro: canonical form, with Gmail dots and +tags removed. */
    public function normalizedEmail(): ?string
    {
        return $this->stringOrNull('normalized_email');
    }

    /**
     * Pro: the domain's mail servers.
     *
     * @return array<int, mixed>|null
     */
    public function mxRecords(): ?array
    {
        $records = $this->data['mx_records'] ?? null;

        return is_array($records) ? $records : null;
    }

    /** Pro: the detected mail provider, e.g. google, microsoft, zoho. */
    public function mxProvider(): ?string
    {
        return $this->stringOrNull('mx_provider');
    }

    /** Pro: professional, personal or unknown. */
    public function mxProviderGrade(): ?string
    {
        return $this->stringOrNull('mx_provider_grade');
    }

    /** Pro: a shared inbox such as info@ or support@. */
    public function isRoleAccount(): ?bool
    {
        return $this->boolOrNull('role_account');
    }

    /** Pro: the part before the @ looks machine-generated. Never set for privacy relay aliases. */
    public function isRandomAddress(): ?bool
    {
        return $this->boolOrNull('random_address');
    }

    /** Pro: days since the domain was registered. Null if WHOIS has no date. */
    public function domainAgeDays(): ?int
    {
        return $this->intOrNull('domain_age_days');
    }

    /** Pro: a suggested fix for a likely typo, e.g. jane@gmail.com for jane@gmial.com. */
    public function didYouMean(): ?string
    {
        return $this->stringOrNull('did_you_mean');
    }

    /** Premium: 0.00 (bad) to 1.00 (good). */
    public function riskScore(): ?float
    {
        return $this->floatOrNull('risk_score');
    }

    /** Premium: low, medium or high. */
    public function riskLevel(): ?string
    {
        return $this->stringOrNull('risk_level');
    }
}
