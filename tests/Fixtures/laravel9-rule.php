<?php

/*
 * Child process for Laravel9RuleTest: loads NotDisposable in a world where only Laravel 9's Rule
 * contract exists, and prints what it did as JSON. Usage: php laravel9-rule.php <mock base URL>
 */

declare(strict_types=1);

namespace Illuminate\Contracts\Validation {
    if (!interface_exists(Rule::class, false)) {
        interface Rule
        {
            /**
             * @param string $attribute
             * @param mixed  $value
             * @return bool
             */
            public function passes($attribute, $value);

            /**
             * @return string|array
             */
            public function message();
        }
    }
}

namespace {
    use TempMailCheck\Client;
    use TempMailCheck\Laravel\EmailChecker;
    use TempMailCheck\Laravel\Rules\NotDisposable;

    // Hide ValidationRule even when a real Laravel 10+ is installed next to the package.
    $composer = require dirname(__DIR__, 2) . '/vendor/autoload.php';
    $composer->unregister();
    spl_autoload_register(static function (string $class) use ($composer): void {
        if ($class !== 'Illuminate\Contracts\Validation\ValidationRule') {
            $composer->loadClass($class);
        }
    });

    $baseUrl = $argv[1];
    $rule = new NotDisposable(new EmailChecker(new Client('test_key', ['base_url' => $baseUrl])));
    $failing = new NotDisposable(new EmailChecker(new Client('key_500', ['base_url' => $baseUrl])));

    $result = [
        'implements_rule' => $rule instanceof \Illuminate\Contracts\Validation\Rule,
        'implements_validation_rule' => interface_exists('Illuminate\Contracts\Validation\ValidationRule'),
        'legit_passes' => $rule->passes('email', 'jane@gmail.com'),
        'disposable_passes' => $rule->passes('email', 'jane@mailinator.com'),
        'disposable_message' => $rule->message(),
        'error_passes' => $failing->passes('email', 'jane@mailinator.com'),
    ];

    echo json_encode($result);
}
