<?php

declare(strict_types=1);

namespace TempMailCheck\Tests\Fakes;

/**
 * Records extend() and replacer() calls, like Illuminate\Validation\Factory.
 */
final class FakeValidatorFactory
{
    /** @var array<string, callable> */
    public $extensions = [];

    /** @var array<string, string|null> */
    public $messages = [];

    /** @var array<string, callable> */
    public $replacers = [];

    public function extend(string $rule, callable $extension, ?string $message = null): void
    {
        $this->extensions[$rule] = $extension;
        $this->messages[$rule] = $message;
    }

    public function replacer(string $rule, callable $replacer): void
    {
        $this->replacers[$rule] = $replacer;
    }

    /**
     * Run a rule the way Illuminate\Validation\Validator does: call the extension, and when it fails,
     * build the message and pass it through the replacer.
     *
     * @param mixed $value
     * @return string|null The error message, or null when the value passes.
     */
    public function validate(object $validator, string $rule, string $attribute, $value, ?string $message = null): ?string
    {
        if (($this->extensions[$rule])($attribute, $value, [], $validator)) {
            return null;
        }
        $message = str_replace(':attribute', $attribute, $message ?? (string) $this->messages[$rule]);

        return ($this->replacers[$rule])($message, $attribute, $rule, [], $validator);
    }
}
