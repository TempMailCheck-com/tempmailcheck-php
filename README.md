# TempMailCheck PHP client

The official PHP client for [TempMailCheck](https://tempmailcheck.com), an API that detects disposable,
temporary and undeliverable email addresses. Use it to stop throwaway signups. It includes a Laravel
validation rule.

- PHP 7.4 or later, with the `curl` and `json` extensions. No other dependencies.
- Laravel 9 to 13 support is built in and optional.
- API reference: https://tempmailcheck.com/docs
- Get a free API key: https://tempmailcheck.com/dashboard/login

## Install

```bash
composer require tempmailcheck/tempmailcheck
```

Put your key in the `TEMPMAILCHECK_API_KEY` environment variable. Call the API from your server only:
anyone who can see the key in browser or app code can use up your quota.

## Quick start

```php
require __DIR__ . '/vendor/autoload.php';

$tmc = new TempMailCheck\Client(); // uses TEMPMAILCHECK_API_KEY

$result = $tmc->check('jane@mailinator.com');

$result->isLegit();  // false
$result->verdict();  // "disposable"
$result->reason();   // "mailinator.com is a disposable (temporary) email provider."
$result->flags();    // ["disposable_domain"]
```

You can also pass the key and options yourself:

```php
$tmc = new TempMailCheck\Client('your-api-key', [
    'timeout' => 3,                                   // seconds, the default
    'base_url' => 'https://api.tempmailcheck.com/v1', // the default
]);
```

`check()` returns a `CheckResult`. It can't be changed after it's created, and `toArray()` returns the raw
response. Its methods:

| Method | Field | Notes |
| --- | --- | --- |
| `isLegit()` | `is_legit` | `false` for invalid, disposable and undeliverable addresses |
| `verdict()` | `verdict` | `legit`, `risky`, `disposable`, `undeliverable` or `invalid` (constants on `CheckResult`) |
| `reason()` | `reason` | One sentence, safe to show to users |
| `flags()`, `hasFlag($flag)` | `flags` | e.g. `disposable_domain`, `disposable_mail_server`, `privacy_relay`, `mx_unconfirmed` (`FLAG_*` constants) |
| `email()`, `domain()` | `email`, `domain` | Lowercased |
| `isValidSyntax()`, `isDisposable()`, `isFreeProvider()`, `hasMx()` | same names | |
| `isPrivacyRelay()`, `relayService()` | `privacy_relay`, `relay_service` | Apple Hide My Email, Firefox Relay and similar |
| `score()`, `creditsRemaining()` | `score`, `credits_remaining` | |
| `didYouMean()`, `isRandomAddress()`, `isRoleAccount()`, `domainAgeDays()`, `normalizedEmail()`, `mxRecords()`, `mxProvider()`, `mxProviderGrade()` | Pro fields | `null` on the Free plan |
| `riskScore()`, `riskLevel()` | Premium fields | `null` below Premium |
| `get('field')` | any field | Also works for fields added after this release |

### Other endpoints

```php
$tmc->checkDomain('example.com');          // CheckResult, without a mailbox

$job = $tmc->bulk(['a@example.com', 'b@mailinator.com']); // Pro and Premium
$job = $tmc->bulkStatus($job->jobId());    // poll; jobs start within about a minute
if ($job->isCompleted()) {
    foreach ($job->results() as $result) { // CheckResult objects
        echo $result->email(), ': ', $result->verdict(), "\n";
    }
}

$account = $tmc->account();                // doesn't use a check
$account->plan();                          // "free"
$account->creditsRemaining();              // 950
```

## The fail-open helper

`isAllowed()` wraps `check()` for signup forms. It never throws:

```php
$decision = $tmc->isAllowed($email);

if (!$decision->allowed()) {
    echo $decision->reason(); // "mailinator.com is a disposable (temporary) email provider."
}
```

- It blocks only when the API answers with `is_legit: false` (`invalid`, `disposable` or `undeliverable`).
- It allows `legit` and `risky` addresses.
- It allows the address when the API can't answer: a timeout, a network error, 401, 402, 429 or 5xx. A slow
  network or a used-up quota never blocks a real user. `$decision->error()` holds the exception so you can
  log it.

A `Decision` has `allowed()`, `reason()`, `result()` (the `CheckResult`, or `null` after an error) and `error()`.

## Plain PHP signup example

```php
<?php

require __DIR__ . '/vendor/autoload.php';

$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
$error = null;

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $error = 'Please enter a valid email address.';
} else {
    $decision = (new TempMailCheck\Client())->isAllowed($email);

    if (!$decision->allowed()) {
        $error = $decision->reason();
    } elseif ($decision->error() !== null) {
        error_log('TempMailCheck check skipped: ' . $decision->error()->getMessage());
    }
}

if ($error === null) {
    // Create the account here.
} else {
    // Show the error next to the email field.
    echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8');
}
```

## Laravel

The service provider and the `TempMailCheck` facade register themselves through package auto-discovery.
Add your key to `.env`:

```dotenv
TEMPMAILCHECK_API_KEY=your-api-key
```

### Config

The defaults work without a config file. To change them, publish `config/tempmailcheck.php`:

```bash
php artisan vendor:publish --tag=tempmailcheck-config
```

| Key | `.env` variable | Default | Meaning |
| --- | --- | --- | --- |
| `key` | `TEMPMAILCHECK_API_KEY` | none | Your API key |
| `timeout` | `TEMPMAILCHECK_TIMEOUT` | `3` | Seconds before the check is skipped and the address allowed |
| `cache_ttl` | `TEMPMAILCHECK_CACHE_TTL` | `600` | Seconds to cache each address's answer for the rule (`0` turns caching off) |
| `base_url` | `TEMPMAILCHECK_BASE_URL` | `https://api.tempmailcheck.com/v1` | Change only for testing |

If `key` is empty, the package also reads `services.tempmailcheck.key`, where our older guides put it.

### Validation rule

Use the rule object or the `not_disposable` string rule:

```php
use TempMailCheck\Laravel\Rules\NotDisposable;

$request->validate([
    'email' => ['bail', 'required', 'email', 'max:254', new NotDisposable],
]);

// or
$request->validate([
    'email' => 'bail|required|email|max:254|not_disposable',
]);
```

- It fails when `is_legit` is false, and the message is the API's `reason`.
- It passes when the API can't answer, and logs a warning.
- It caches each address's answer in your default cache store for `cache_ttl` seconds. Errors are never
  cached.
- Empty values pass, so pair it with `required`. `bail` makes sure the API is only called for addresses that
  already passed the `email` rule.

The string rule's message is `:reason`. To use your own wording, add a `not_disposable` line to
`lang/en/validation.php`, or to a form request's `messages()`, and keep `:reason` wherever you want the
API's explanation:

```php
'not_disposable' => 'Please use a permanent email address. :reason',
```

### Facade

```php
use TempMailCheck\Laravel\Facades\TempMailCheck;

$decision = TempMailCheck::isAllowed($request->input('email'));
$result = TempMailCheck::check('jane@example.com');
$account = TempMailCheck::account();
```

You can also inject `TempMailCheck\Client`. The container binds it as a singleton built from the config.

## Symfony

There is no Symfony bundle. A custom constraint takes a few lines. Register the client as a service:

```yaml
# config/services.yaml
services:
    TempMailCheck\Client:
        arguments: ['%env(TEMPMAILCHECK_API_KEY)%']
```

```php
// src/Validator/NotDisposableEmail.php
namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute]
class NotDisposableEmail extends Constraint
{
    public string $message = '{{ reason }}';
}
```

```php
// src/Validator/NotDisposableEmailValidator.php
namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use TempMailCheck\Client;

class NotDisposableEmailValidator extends ConstraintValidator
{
    public function __construct(private Client $tempMailCheck)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!is_string($value) || $value === '') {
            return; // NotBlank and Email handle these
        }

        $decision = $this->tempMailCheck->isAllowed($value);
        if (!$decision->allowed()) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ reason }}', $decision->reason())
                ->addViolation();
        }
    }
}
```

Use `Sequentially`, so the API is only called for addresses with a valid format:

```php
use App\Validator\NotDisposableEmail;
use Symfony\Component\Validator\Constraints as Assert;

#[Assert\Sequentially([new Assert\NotBlank(), new Assert\Email(), new NotDisposableEmail()])]
public string $email = '';
```

## Errors

`check()`, `checkDomain()`, `bulk()`, `bulkStatus()` and `account()` throw exceptions from the
`TempMailCheck\Exception` namespace. They all extend `TempMailCheckException`, which has `getStatusCode()`
and `getResponseData()` (the decoded error body).

| Situation | Exception | `isAllowed()` and the Laravel rule |
| --- | --- | --- |
| 422 invalid format | None: a `CheckResult` with verdict `invalid` | Block |
| 401 missing or wrong key, or no key configured | `InvalidKeyException` | Allow |
| 402 daily or monthly limit, or plan too low for bulk | `LimitReachedException` | Allow |
| 429 too many requests | `RateLimitedException`, with `getRetryAfter()` in seconds | Allow |
| 5xx, or a response that isn't valid API JSON | `ServerException` | Allow |
| No answer within `timeout` | `TimeoutException` | Allow |
| DNS, connection or TLS failure | `NetworkException` | Allow |
| 400 bad request, 404 unknown bulk job | `InvalidRequestException` | Allow |

```php
use TempMailCheck\Exception\RateLimitedException;
use TempMailCheck\Exception\TempMailCheckException;

try {
    $result = $tmc->check($email);
} catch (RateLimitedException $e) {
    sleep($e->getRetryAfter() ?? 1);
} catch (TempMailCheckException $e) {
    error_log($e->getMessage());
}
```

The client doesn't retry on its own.

## What to block and what to allow

| Verdict | `is_legit` | Suggested action |
| --- | --- | --- |
| `legit` | `true` | Allow |
| `risky` | `true` | Allow. Privacy relay addresses reach a real inbox. On Pro, show `didYouMean()` when it's set (`jane@gmial.com` → `jane@gmail.com`) |
| `disposable` | `false` | Block and show `reason()` |
| `undeliverable` | `false` | Block: the domain has no mail server |
| `invalid` | `false` | Block: not a valid address |
| API error | n/a | Allow and log it |

Block on `is_legit`, not on single flags. A free provider such as Gmail is not a reason to block. Check
once at signup and store the result rather than checking the same address again.

```php
$decision = $tmc->isAllowed($email);
$suggestion = $decision->result() !== null ? $decision->result()->didYouMean() : null;

if ($decision->allowed() && $suggestion !== null) {
    $hint = 'Did you mean ' . htmlspecialchars($suggestion, ENT_QUOTES, 'UTF-8') . '?';
}
```

## Development

```bash
composer install
composer test
```

The tests start a local mock of the API with PHP's built-in server, so they need neither a key nor
network access.

## Support

- Docs: https://tempmailcheck.com/docs
- Dashboard and API key: https://tempmailcheck.com/dashboard/login
- Issues: https://github.com/TempMailCheck-com/tempmailcheck-php/issues
- Email: support@tempmailcheck.com

## License

MIT. See [LICENSE](LICENSE).
