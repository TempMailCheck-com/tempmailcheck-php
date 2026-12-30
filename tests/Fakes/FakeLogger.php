<?php

declare(strict_types=1);

namespace TempMailCheck\Tests\Fakes;

/**
 * Records warning() calls, like a PSR-3 logger.
 */
final class FakeLogger
{
    /** @var array<int, array{message: string, context: array<string, mixed>}> */
    public $warnings = [];

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->warnings[] = ['message' => $message, 'context' => $context];
    }
}
