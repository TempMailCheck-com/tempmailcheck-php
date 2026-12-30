<?php

declare(strict_types=1);

namespace TempMailCheck\Tests\Laravel;

use PHPUnit\Framework\TestCase;
use TempMailCheck\Client;
use TempMailCheck\Laravel\EmailChecker;
use TempMailCheck\Laravel\Rules\NotDisposableExtension;
use TempMailCheck\Tests\Fakes\FakeCache;
use TempMailCheck\Tests\Fakes\FakeValidatorFactory;

/**
 * The 'not_disposable' string rule.
 */
final class NotDisposableExtensionTest extends TestCase
{
    /** @var FakeValidatorFactory */
    private $factory;

    /** @var int */
    private $resolved = 0;

    protected function setUp(): void
    {
        $this->factory = new FakeValidatorFactory();
        $this->resolved = 0;
        (new NotDisposableExtension(function (): EmailChecker {
            $this->resolved++;

            return new EmailChecker(new Client('test_key', ['base_url' => TMC_MOCK_URL]), new FakeCache());
        }))->register($this->factory);
    }

    public function testRegistersTheRuleAndItsReplacer(): void
    {
        self::assertArrayHasKey('not_disposable', $this->factory->extensions);
        self::assertArrayHasKey('not_disposable', $this->factory->replacers);
        self::assertSame(':reason', $this->factory->messages['not_disposable']);
        self::assertSame(0, $this->resolved, 'the checker is resolved lazily');
    }

    public function testLegitPasses(): void
    {
        self::assertNull($this->factory->validate(new \stdClass(), 'not_disposable', 'email', 'jane@gmail.com'));
    }

    public function testDisposableFailsWithTheApiReason(): void
    {
        self::assertSame(
            'mailinator.com is a disposable (temporary) email provider.',
            $this->factory->validate(new \stdClass(), 'not_disposable', 'email', 'jane@mailinator.com')
        );
    }

    public function testCustomMessageCanIncludeTheReason(): void
    {
        self::assertSame(
            'The email is not allowed. Not a valid email address format.',
            $this->factory->validate(new \stdClass(), 'not_disposable', 'email', 'jane@@example', 'The :attribute is not allowed. :reason')
        );
    }

    public function testReasonsAreKeptApartPerValidator(): void
    {
        $first = new \stdClass();
        $second = new \stdClass();
        $rule = $this->factory->extensions['not_disposable'];
        $replace = $this->factory->replacers['not_disposable'];

        self::assertFalse($rule('email', 'jane@mailinator.com', [], $first));
        self::assertFalse($rule('email', 'jane@nomx.example', [], $second));

        self::assertSame('nomx.example has no mail server, so it cannot receive email.', $replace(':reason', 'email', 'not_disposable', [], $second));
        self::assertSame('mailinator.com is a disposable (temporary) email provider.', $replace(':reason', 'email', 'not_disposable', [], $first));
    }

    public function testFailsOpenOnErrors(): void
    {
        $factory = new FakeValidatorFactory();
        (new NotDisposableExtension(function (): EmailChecker {
            return new EmailChecker(new Client('key_500', ['base_url' => TMC_MOCK_URL]));
        }))->register($factory);

        self::assertNull($factory->validate(new \stdClass(), 'not_disposable', 'email', 'jane@mailinator.com'));
    }
}
