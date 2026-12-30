<?php

declare(strict_types=1);

namespace TempMailCheck\Laravel\Rules;

use TempMailCheck\Decision;
use TempMailCheck\Laravel\EmailChecker;

/**
 * Registers the 'not_disposable' string rule with Laravel's validator.
 *
 * The message is ':reason', replaced with the API's reason. Override it in lang/en/validation.php,
 * e.g. 'not_disposable' => 'Please use a permanent email address. :reason'.
 */
final class NotDisposableExtension
{
    public const RULE = 'not_disposable';
    public const MESSAGE = ':reason';

    /** @var callable(): EmailChecker */
    private $checker;

    /**
     * Reasons waiting for the message replacer, by validator. Laravel calls the replacer right after
     * the rule fails, so each entry lives only for that moment.
     *
     * @var array<int, string>
     */
    private $pending = [];

    /**
     * @param callable(): EmailChecker $checker Resolves the checker on first use.
     */
    public function __construct(callable $checker)
    {
        $this->checker = $checker;
    }

    /**
     * @param \Illuminate\Contracts\Validation\Factory $factory
     */
    public function register($factory): void
    {
        $factory->extend(self::RULE, function ($attribute, $value, $parameters = [], $validator = null): bool {
            return $this->passes($value, $validator);
        }, self::MESSAGE);

        $factory->replacer(self::RULE, function ($message, $attribute, $rule, $parameters, $validator = null): string {
            return $this->replace((string) $message, $validator);
        });
    }

    /**
     * @param mixed       $value
     * @param object|null $validator
     */
    public function passes($value, $validator): bool
    {
        $checker = ($this->checker)();
        $reason = $checker->rejectionReason($value);
        if ($reason === null) {
            return true;
        }

        $this->pending[self::key($validator)] = $reason;

        return false;
    }

    /**
     * @param object|null $validator
     */
    public function replace(string $message, $validator): string
    {
        $key = self::key($validator);
        $reason = $this->pending[$key] ?? Decision::DEFAULT_REASON;
        unset($this->pending[$key]);

        return str_replace(self::MESSAGE, $reason, $message);
    }

    /**
     * @param object|null $validator
     */
    private static function key($validator): int
    {
        return is_object($validator) ? spl_object_id($validator) : 0;
    }
}
