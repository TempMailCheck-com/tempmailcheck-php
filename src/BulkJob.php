<?php

declare(strict_types=1);

namespace TempMailCheck;

/**
 * A bulk job, as returned by Client::bulk() and Client::bulkStatus().
 */
final class BulkJob extends ApiObject
{
    public const PENDING = 'pending';
    public const PROCESSING = 'processing';
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';

    /** @var CheckResult[]|null */
    private $results;

    /**
     * Pass this to Client::bulkStatus(). Looks like bulk_3f9c0d2e8a7b41c6a5e4d3c2b1a09f8e.
     */
    public function jobId(): string
    {
        return (string) $this->stringOrNull('job_id');
    }

    /**
     * pending, processing, completed or failed.
     */
    public function status(): string
    {
        return (string) $this->stringOrNull('job_status');
    }

    public function isCompleted(): bool
    {
        return $this->status() === self::COMPLETED;
    }

    public function isFailed(): bool
    {
        return $this->status() === self::FAILED;
    }

    /**
     * Number of addresses queued.
     */
    public function total(): int
    {
        return (int) $this->intOrNull('total');
    }

    /**
     * Number of addresses checked so far (0 in the response to bulk()).
     */
    public function processed(): int
    {
        return (int) $this->intOrNull('processed');
    }

    /**
     * Rough processing time. Only in the response to bulk().
     */
    public function estimatedSeconds(): ?int
    {
        return $this->intOrNull('estimated_seconds');
    }

    /**
     * One result per address once the job is completed, otherwise an empty array.
     * Bulk results include the syntax, disposable, MX, free provider and role checks plus the verdict.
     *
     * @return CheckResult[]
     */
    public function results(): array
    {
        if ($this->results === null) {
            $this->results = [];
            $items = $this->data['results'] ?? [];
            foreach (is_array($items) ? $items : [] as $item) {
                if (is_array($item)) {
                    $this->results[] = new CheckResult($item);
                }
            }
        }

        return $this->results;
    }
}
