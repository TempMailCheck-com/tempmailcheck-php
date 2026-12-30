<?php

/*
 * Minimal stand-in for the one Laravel contract the rule tests need, declared only when Laravel
 * isn't installed. Its signature matches Illuminate\Contracts\Validation\ValidationRule (Laravel 10+);
 * `mixed $value` is left untyped so this file also parses on PHP 7.4.
 */

namespace Illuminate\Contracts\Validation;

if (!interface_exists(ValidationRule::class)) {
    interface ValidationRule
    {
        /**
         * @param mixed $value
         */
        public function validate(string $attribute, $value, \Closure $fail): void;
    }
}
