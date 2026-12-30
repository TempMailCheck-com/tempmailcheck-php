<?php

declare(strict_types=1);

namespace TempMailCheck;

use TempMailCheck\Exception\InvalidKeyException;
use TempMailCheck\Exception\InvalidRequestException;
use TempMailCheck\Exception\LimitReachedException;
use TempMailCheck\Exception\NetworkException;
use TempMailCheck\Exception\RateLimitedException;
use TempMailCheck\Exception\ServerException;
use TempMailCheck\Exception\TempMailCheckException;
use TempMailCheck\Exception\TimeoutException;

/**
 * Client for the TempMailCheck API. Docs: https://tempmailcheck.com/docs
 *
 *     $tmc = new \TempMailCheck\Client();            // key from TEMPMAILCHECK_API_KEY
 *     $decision = $tmc->isAllowed($email);           // never throws, fails open
 *     if (!$decision->allowed()) { echo $decision->reason(); }
 *
 * Call it from your server only: never ship the API key to a browser or mobile app.
 */
class Client
{
    public const VERSION = '1.0.1';
    public const DEFAULT_BASE_URL = 'https://api.tempmailcheck.com/v1';
    public const DEFAULT_TIMEOUT = 3.0;
    public const API_KEY_ENV = 'TEMPMAILCHECK_API_KEY';

    /** @var string */
    private $apiKey;

    /** @var string */
    private $baseUrl;

    /** @var float */
    private $timeout;

    /**
     * @param string|null $apiKey Your API key. When null or empty, the TEMPMAILCHECK_API_KEY
     *                            environment variable is used.
     * @param array{base_url?: string, timeout?: int|float} $options
     *        base_url: defaults to https://api.tempmailcheck.com/v1.
     *        timeout:  seconds for the whole request, fractions allowed. Defaults to 3.
     *
     * @throws \InvalidArgumentException For an unknown option or an invalid option value.
     */
    public function __construct(?string $apiKey = null, array $options = [])
    {
        $unknown = array_diff(array_map('strval', array_keys($options)), ['base_url', 'timeout']);
        if ($unknown !== []) {
            throw new \InvalidArgumentException(
                'Unknown option(s): ' . implode(', ', $unknown) . '. Supported options: base_url, timeout.'
            );
        }

        $baseUrl = $options['base_url'] ?? self::DEFAULT_BASE_URL;
        if (!is_string($baseUrl) || trim($baseUrl) === '') {
            throw new \InvalidArgumentException('The base_url option must be a non-empty URL.');
        }

        $timeout = $options['timeout'] ?? self::DEFAULT_TIMEOUT;
        if (!is_numeric($timeout) || (float) $timeout <= 0) {
            throw new \InvalidArgumentException('The timeout option must be a number of seconds above 0.');
        }

        $this->apiKey = $apiKey !== null && trim($apiKey) !== '' ? trim($apiKey) : self::keyFromEnvironment();
        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->timeout = (float) $timeout;
    }

    /**
     * Check one email address.
     *
     * An invalid format (HTTP 422) is a normal result with verdict "invalid" and is_legit false.
     *
     * @throws TempMailCheckException On a timeout, network error, 400, 401, 402, 429 or 5xx.
     */
    public function check(string $email): CheckResult
    {
        [$status, $data] = $this->request('GET', '/check', ['email' => $email], null, true);

        return $this->checkResult($status, $data, [
            'email' => strtolower(trim($email)),
            'valid_syntax' => false,
            'reason' => 'Not a valid email address format.',
        ]);
    }

    /**
     * Check a domain without a mailbox.
     *
     * An invalid domain format (HTTP 422) is a normal result with verdict "invalid" and is_legit false.
     *
     * @throws TempMailCheckException On a timeout, network error, 400, 401, 402, 429 or 5xx.
     */
    public function checkDomain(string $domain): CheckResult
    {
        [$status, $data] = $this->request('GET', '/domain', ['domain' => $domain], null, true);

        return $this->checkResult($status, $data, [
            'domain' => strtolower(trim($domain)),
            'reason' => 'Not a valid domain format.',
        ]);
    }

    /**
     * Decide whether to accept an address at signup. Never throws.
     *
     * Blocks only when the API says is_legit is false (invalid, disposable or undeliverable). Allows it,
     * with the exception in Decision::error(), when the API can't answer: timeout, network error,
     * 401, 402, 429, 5xx or any other error.
     */
    public function isAllowed(string $email): Decision
    {
        try {
            $result = $this->check($email);
        } catch (TempMailCheckException $e) {
            return Decision::failOpen($e);
        }

        return Decision::fromResult($result);
    }

    /**
     * Queue a bulk job (Pro and Premium): up to 500 (Pro) or 1,000 (Premium) addresses, one check each.
     * Poll it with bulkStatus(); jobs are picked up within about a minute.
     *
     * @param string[] $emails
     *
     * @throws \InvalidArgumentException When an entry is not a string.
     * @throws TempMailCheckException    402 on the Free plan or without enough credits, 400 for a bad batch.
     */
    public function bulk(array $emails): BulkJob
    {
        foreach ($emails as $email) {
            if (!is_string($email)) {
                throw new \InvalidArgumentException('bulk() takes a list of email addresses as strings.');
            }
        }

        [$status, $data] = $this->request('POST', '/bulk', [], ['emails' => array_values($emails)]);
        if (!is_string($data['job_id'] ?? null)) {
            throw new ServerException('Unexpected response from TempMailCheck: no job_id.', $status, $data);
        }

        return new BulkJob($data);
    }

    /**
     * Fetch a bulk job. results() is filled once isCompleted() is true. Results are kept for 30 days.
     *
     * @throws TempMailCheckException InvalidRequestException (404) when the job doesn't exist.
     */
    public function bulkStatus(string $jobId): BulkJob
    {
        if (trim($jobId) === '') {
            throw new \InvalidArgumentException('bulkStatus() needs the job_id returned by bulk().');
        }

        [$status, $data] = $this->request('GET', '/bulk/' . rawurlencode(trim($jobId)));
        if (!is_string($data['job_status'] ?? null)) {
            throw new ServerException('Unexpected response from TempMailCheck: no job_status.', $status, $data);
        }

        return new BulkJob($data);
    }

    /**
     * Your plan, usage and limits. Doesn't use a check.
     *
     * @throws TempMailCheckException
     */
    public function account(): Account
    {
        [, $data] = $this->request('GET', '/account');

        return new Account($data);
    }

    private static function keyFromEnvironment(): string
    {
        $candidates = [getenv(self::API_KEY_ENV), $_ENV[self::API_KEY_ENV] ?? null, $_SERVER[self::API_KEY_ENV] ?? null];
        foreach ($candidates as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    /**
     * Turn a 200 or 422 response from /check or /domain into a result.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $invalidDefaults Filled in for a 422 that lacks them.
     */
    private function checkResult(int $status, array $data, array $invalidDefaults): CheckResult
    {
        if ($status === 422) {
            // "Invalid email format." includes the verdict; "Email address too long." and
            // "Invalid domain format." only have an error message.
            $error = $data['error'] ?? null;
            if (is_string($error) && $error !== '') {
                $invalidDefaults['reason'] = $error;
            }
            $data += [
                'is_legit' => false,
                'verdict' => CheckResult::INVALID,
                'flags' => [CheckResult::FLAG_INVALID_SYNTAX],
            ] + $invalidDefaults;
        }

        if (!is_bool($data['is_legit'] ?? null) || !is_string($data['verdict'] ?? null)) {
            throw new ServerException('Unexpected response from TempMailCheck: no is_legit or verdict.', $status, $data);
        }

        return new CheckResult($data);
    }

    /**
     * Send a request and return [HTTP status, decoded JSON body] for a 2xx response
     * (or a 422 when $invalidIsResult is true). Anything else throws.
     *
     * @param array<string, string>     $query
     * @param array<string, mixed>|null $body JSON body for POST requests.
     *
     * @return array{0: int, 1: array<string, mixed>}
     *
     * @throws TempMailCheckException
     */
    private function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        bool $invalidIsResult = false
    ): array {
        if ($this->apiKey === '') {
            throw new InvalidKeyException(
                'No TempMailCheck API key. Pass it to new Client() or set the ' . self::API_KEY_ENV
                . ' environment variable. Get a key at https://tempmailcheck.com/dashboard/login'
            );
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $this->apiKey) === 1) {
            throw new InvalidKeyException('The TempMailCheck API key contains invalid characters.');
        }

        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $headers = [
            'X-API-Key: ' . $this->apiKey,
            'Accept: application/json',
            'User-Agent: tempmailcheck-php/' . self::VERSION . ' PHP/' . PHP_VERSION,
        ];
        $timeoutMs = (int) ceil($this->timeout * 1000);
        $responseHeaders = [];
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_NOSIGNAL => true, // needed for timeouts under one second
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                if (strncmp($line, 'HTTP/', 5) === 0) {
                    $responseHeaders = []; // a new response, e.g. after "100 Continue"
                } elseif (strpos($line, ':') !== false) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = (string) json_encode(
                $body ?? [],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            );
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'Expect:';
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        $handle = curl_init();
        if ($handle === false) {
            throw new NetworkException('Could not start a cURL session.');
        }
        curl_setopt_array($handle, $options);
        $raw = curl_exec($handle);

        if (!is_string($raw)) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            if ($errno === CURLE_OPERATION_TIMEDOUT) {
                throw new TimeoutException(sprintf(
                    'TempMailCheck did not answer within %s seconds (cURL error %d: %s).',
                    rtrim(rtrim(number_format($this->timeout, 3, '.', ''), '0'), '.'),
                    $errno,
                    $error
                ));
            }

            throw new NetworkException(sprintf('Could not reach TempMailCheck (cURL error %d: %s).', $errno, $error));
        }

        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $data = json_decode($raw, true);
        $data = is_array($data) ? $data : null;

        if (($status >= 200 && $status < 300) || ($status === 422 && $invalidIsResult)) {
            if ($data === null) {
                throw new ServerException("Unexpected response from TempMailCheck (HTTP {$status}, not JSON).", $status);
            }

            return [$status, $data];
        }

        throw self::errorFor($status, $data, $responseHeaders);
    }

    /**
     * @param array<string, mixed>|null $data
     * @param array<string, string>     $headers Lowercased response header names.
     */
    private static function errorFor(int $status, ?array $data, array $headers): TempMailCheckException
    {
        $apiError = $data['error'] ?? null;
        $message = static function (string $fallback) use ($apiError): string {
            return is_string($apiError) && $apiError !== '' ? $apiError : $fallback;
        };

        if ($status === 401) {
            return new InvalidKeyException($message('Missing or invalid API key.'), $status, $data);
        }
        if ($status === 402) {
            return new LimitReachedException($message('Limit reached, or the endpoint needs a higher plan.'), $status, $data);
        }
        if ($status === 429) {
            return new RateLimitedException(
                $message('Too many requests.'),
                self::retryAfter($headers['retry-after'] ?? null, $data['retry_after'] ?? null),
                $data
            );
        }
        if ($status >= 500) {
            return new ServerException($message("TempMailCheck server error (HTTP {$status})."), $status, $data);
        }
        if ($status >= 400) {
            return new InvalidRequestException($message("Request rejected (HTTP {$status})."), $status, $data);
        }

        return new ServerException("Unexpected HTTP status {$status} from TempMailCheck.", $status, $data);
    }

    /**
     * Seconds to wait, from the Retry-After header (seconds or an HTTP date) or the body's retry_after.
     *
     * @param mixed $header
     * @param mixed $body
     */
    private static function retryAfter($header, $body): ?int
    {
        if (is_string($header) && $header !== '') {
            if (ctype_digit($header)) {
                return (int) $header;
            }
            $time = strtotime($header);
            if ($time !== false) {
                return max(0, $time - time());
            }
        }
        if (is_numeric($body)) {
            return max(0, (int) ceil((float) $body));
        }

        return null;
    }
}
