<?php

declare(strict_types=1);

namespace TempMailCheck\Tests\Laravel;

use Illuminate\Contracts\Validation\ValidationRule;
use PHPUnit\Framework\TestCase;
use TempMailCheck\Client;
use TempMailCheck\Laravel\EmailChecker;
use TempMailCheck\Laravel\Rules\NotDisposable;
use TempMailCheck\Tests\Fakes\FakeCache;

/**
 * The rule object on Laravel 10+ (ValidationRule). Laravel 9 is covered by Laravel9RuleTest.
 */
final class NotDisposableTest extends TestCase
{
    /**
     * @param mixed $value
     * @return string[] The messages passed to $fail.
     */
    private function validate($value, string $key = 'test_key'): array
    {
        $checker = new EmailChecker(new Client($key, ['base_url' => TMC_MOCK_URL]), new FakeCache());
        $messages = [];
        (new NotDisposable($checker))->validate('email', $value, function ($message) use (&$messages) {
            $messages[] = $message;
        });

        return $messages;
    }

    public function testImplementsValidationRule(): void
    {
        self::assertInstanceOf(ValidationRule::class, new NotDisposable());
    }

    public function testLegitPasses(): void
    {
        self::assertSame([], $this->validate('jane@gmail.com'));
    }

    public function testDisposableFailsWithTheApiReason(): void
    {
        self::assertSame(['mailinator.com is a disposable (temporary) email provider.'], $this->validate('jane@mailinator.com'));
    }

    public function testUndeliverableFails(): void
    {
        self::assertSame(['nomx.example has no mail server, so it cannot receive email.'], $this->validate('jane@nomx.example'));
    }

    public function testInvalidFormatFails(): void
    {
        self::assertSame(['Not a valid email address format.'], $this->validate('jane@@example'));
    }

    public function testFailsOpenOnErrors(): void
    {
        foreach (['wrong_key', 'key_402', 'key_429', 'key_500'] as $key) {
            self::assertSame([], $this->validate('jane@mailinator.com', $key), $key);
        }
    }

    public function testEmptyValuePasses(): void
    {
        self::assertSame([], $this->validate(''));
        self::assertSame([], $this->validate(null));
    }
}
