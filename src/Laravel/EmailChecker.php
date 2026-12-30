<?php

declare(strict_types=1);

namespace TempMailCheck\Laravel;

use TempMailCheck\Client;
use TempMailCheck\Exception\TempMailCheckException;

/**
 * The check behind the not_disposable rule: one API call per address, cached, failing open.
 *
 * The constructor is duck-typed so it works with any Laravel version (and with fakes in tests).
 */
final class EmailChecker
{
    public const CACHE_PREFIX = 'tempmailcheck:';

    /** @var Client */
    private $client;

    /** @var \Illuminate\Contracts\Cache\Repository|null */
    private $cache;

    /** @var int */
    private $ttl;

    /** @var \Psr\Log\LoggerInterface|null */
    private $logger;

    /**
     * @param \Illuminate\Contracts\Cache\Repository|null $cache  Null disables caching.
     * @param int                                         $ttl    Seconds to cache an answer; 0 disables caching.
     * @param \Psr\Log\LoggerInterface|null               $logger Gets a warning when a check is skipped.
     */
    public function __construct(Client $client, $cache = null, int $ttl = 600, $logger = null)
    {
        $this->client = $client;
        $this->cache = $ttl > 0 ? $cache : null;
        $this->ttl = $ttl;
        $this->logger = $logger;
    }

    /**
     * The message to fail validation with, or null to let the value through.
     *
     * Values that aren't non-empty strings pass: the required and email rules deal with them.
     * Errors (timeout, network, 401, 402, 429, 5xx) pass, are logged, and are not cached.
     *
     * @param mixed $value
     */
    public function rejectionReason($value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $email = trim($value);
        $key = self::CACHE_PREFIX . sha1(strtolower($email));

        $cached = $this->cacheGet($key);
        if ($cached !== null) {
            return $cached['allowed'] ? null : $cached['reason'];
        }

        $decision = $this->client->isAllowed($email);
        $error = $decision->error();
        if ($error !== null) {
            $this->warn($error);

            return null;
        }

        $entry = ['allowed' => $decision->allowed(), 'reason' => (string) $decision->reason()];
        $this->cachePut($key, $entry);

        return $entry['allowed'] ? null : $entry['reason'];
    }

    /**
     * @return array{allowed: bool, reason: string}|null
     */
    private function cacheGet(string $key): ?array
    {
        if ($this->cache === null) {
            return null;
        }

        try {
            $value = $this->cache->get($key);
        } catch (\Throwable $e) {
            return null; // a broken cache must not break signups
        }

        if (is_array($value) && is_bool($value['allowed'] ?? null) && is_string($value['reason'] ?? null)) {
            return ['allowed' => $value['allowed'], 'reason' => $value['reason']];
        }

        return null;
    }

    /**
     * @param array{allowed: bool, reason: string} $entry
     */
    private function cachePut(string $key, array $entry): void
    {
        if ($this->cache === null) {
            return;
        }

        try {
            $this->cache->put($key, $entry, $this->ttl);
        } catch (\Throwable $e) {
            // Not cached; the next request checks again.
        }
    }

    private function warn(TempMailCheckException $error): void
    {
        if ($this->logger === null) {
            return;
        }

        try {
            $this->logger->warning('TempMailCheck check skipped, address allowed: ' . $error->getMessage(), [
                'exception' => get_class($error),
                'status' => $error->getStatusCode(),
            ]);
        } catch (\Throwable $e) {
            // Logging is best effort.
        }
    }
}
