<?php

declare(strict_types=1);

namespace TempMailCheck\Laravel\Rules;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\ValidationRule;
use TempMailCheck\Decision;
use TempMailCheck\Laravel\EmailChecker;

// Laravel 10+ has the ValidationRule interface; Laravel 9 only has Rule. Only one class is declared,
// and none outside Laravel, so class_exists() returns false there instead of a fatal error.

if (interface_exists(ValidationRule::class)) {
    /**
     * Fails when TempMailCheck says the address is not legit (invalid, disposable or undeliverable),
     * with the API's reason as the message. Passes when the API can't answer.
     *
     *     'email' => ['bail', 'required', 'email', new NotDisposable],
     */
    final class NotDisposable implements ValidationRule
    {
        /** @var EmailChecker|null */
        private $checker;

        /**
         * @param EmailChecker|null $checker Defaults to the one bound in the container.
         */
        public function __construct(?EmailChecker $checker = null)
        {
            $this->checker = $checker;
        }

        /**
         * @param mixed $value
         */
        public function validate(string $attribute, $value, Closure $fail): void
        {
            $checker = $this->checker ?? Container::getInstance()->make(EmailChecker::class);
            $reason = $checker->rejectionReason($value);

            if ($reason !== null) {
                $fail($reason);
            }
        }
    }
} elseif (interface_exists(Rule::class)) {
    /**
     * Laravel 9 version of the rule. Same behaviour.
     */
    final class NotDisposable implements Rule
    {
        /** @var EmailChecker|null */
        private $checker;

        /** @var string */
        private $message = Decision::DEFAULT_REASON;

        public function __construct(?EmailChecker $checker = null)
        {
            $this->checker = $checker;
        }

        /**
         * @param string $attribute
         * @param mixed  $value
         */
        public function passes($attribute, $value): bool
        {
            $checker = $this->checker ?? Container::getInstance()->make(EmailChecker::class);
            $reason = $checker->rejectionReason($value);
            if ($reason === null) {
                return true;
            }

            $this->message = $reason;

            return false;
        }

        public function message(): string
        {
            return $this->message;
        }
    }
}
