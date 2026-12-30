<?php

declare(strict_types=1);

namespace TempMailCheck\Tests\Laravel;

use PHPUnit\Framework\TestCase;

/**
 * On Laravel 9 there is no ValidationRule interface, so NotDisposable implements the older Rule
 * contract. The class can only be declared once per process, so this runs in a child process.
 */
final class Laravel9RuleTest extends TestCase
{
    public function testRuleImplementsTheLaravel9Contract(): void
    {
        $command = escapeshellarg(PHP_BINARY) . ' '
            . escapeshellarg(dirname(__DIR__) . '/Fixtures/laravel9-rule.php') . ' '
            . escapeshellarg(TMC_MOCK_URL) . ' 2>&1';
        exec($command, $output, $exitCode);
        $output = implode("\n", $output);

        self::assertSame(0, $exitCode, $output);
        self::assertSame([
            'implements_rule' => true,
            'implements_validation_rule' => false,
            'legit_passes' => true,
            'disposable_passes' => false,
            'disposable_message' => 'mailinator.com is a disposable (temporary) email provider.',
            'error_passes' => true,
        ], json_decode($output, true), $output);
    }
}
