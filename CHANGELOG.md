# Changelog

All notable changes to this package are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses
[Semantic Versioning](https://semver.org/).

## [1.0.1] - 2026-12-30

### Fixed
- The Laravel classes (rule, service provider, facade) declare nothing when Laravel isn't installed, so `class_exists()` and class-scanning tools no longer hit a fatal error in plain PHP projects.

## [1.0.0] - 2026-12-30

First release.

- `TempMailCheck\Client` for every endpoint: `check()`, `checkDomain()`, `bulk()`, `bulkStatus()` and `account()`.
  PHP 7.4+ with ext-curl and ext-json, no other dependencies.
- The API key comes from the constructor or the `TEMPMAILCHECK_API_KEY` environment variable. Options:
  `base_url` and `timeout` (3 seconds by default).
- Immutable results: `CheckResult`, `BulkJob` and `Account`, each with `toArray()`.
- `Client::isAllowed()` returns a `Decision`. It blocks only when `is_legit` is false and allows the address
  when the API can't answer (timeout, network error, 401, 402, 429, 5xx).
- Exceptions: `TempMailCheckException`, with `InvalidKeyException`, `LimitReachedException`,
  `RateLimitedException` (with `getRetryAfter()`), `TimeoutException`, `NetworkException`, `ServerException`
  and `InvalidRequestException`. An invalid address (HTTP 422) is a result, not an exception.
- Laravel 9 to 13: auto-discovered service provider, `TempMailCheck` facade, publishable
  `config/tempmailcheck.php`, and the `NotDisposable` / `not_disposable` validation rule with per-address
  caching.

[1.0.1]: https://github.com/TempMailCheck-com/tempmailcheck-php/releases/tag/v1.0.1
[1.0.0]: https://github.com/TempMailCheck-com/tempmailcheck-php/releases/tag/v1.0.0
