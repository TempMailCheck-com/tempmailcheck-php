<?php

declare(strict_types=1);

namespace TempMailCheck\Tests;

use PHPUnit\Framework\TestCase;
use TempMailCheck\Account;
use TempMailCheck\BulkJob;
use TempMailCheck\CheckResult;
use TempMailCheck\Client;
use TempMailCheck\Exception\InvalidKeyException;
use TempMailCheck\Exception\InvalidRequestException;
use TempMailCheck\Exception\LimitReachedException;
use TempMailCheck\Exception\NetworkException;
use TempMailCheck\Exception\RateLimitedException;
use TempMailCheck\Exception\ServerException;
use TempMailCheck\Exception\TempMailCheckException;
use TempMailCheck\Exception\TimeoutException;

final class ClientTest extends TestCase
{
    /** @var array<string, mixed> */
    private $savedEnv = [];

    protected function setUp(): void
    {
        $this->savedEnv = [
            'getenv' => getenv(Client::API_KEY_ENV),
            '_ENV' => $_ENV[Client::API_KEY_ENV] ?? null,
            '_SERVER' => $_SERVER[Client::API_KEY_ENV] ?? null,
        ];
        $this->clearEnvKey();
    }

    protected function tearDown(): void
    {
        $this->clearEnvKey();
        if (is_string($this->savedEnv['getenv'])) {
            putenv(Client::API_KEY_ENV . '=' . $this->savedEnv['getenv']);
        }
        if ($this->savedEnv['_ENV'] !== null) {
            $_ENV[Client::API_KEY_ENV] = $this->savedEnv['_ENV'];
        }
        if ($this->savedEnv['_SERVER'] !== null) {
            $_SERVER[Client::API_KEY_ENV] = $this->savedEnv['_SERVER'];
        }
    }

    private function clearEnvKey(): void
    {
        putenv(Client::API_KEY_ENV);
        unset($_ENV[Client::API_KEY_ENV], $_SERVER[Client::API_KEY_ENV]);
    }

    private function client(string $key = 'test_key', array $options = []): Client
    {
        return new Client($key, $options + ['base_url' => TMC_MOCK_URL]);
    }

    private function catchError(callable $call): TempMailCheckException
    {
        try {
            $call();
        } catch (TempMailCheckException $e) {
            return $e;
        }
        self::fail('Expected a TempMailCheckException.');
    }

    public function testLegitEmail(): void
    {
        $result = $this->client()->check('Jane@Gmail.com');

        self::assertInstanceOf(CheckResult::class, $result);
        self::assertTrue($result->isLegit());
        self::assertSame(CheckResult::LEGIT, $result->verdict());
        self::assertSame('gmail.com accepts email and is not a disposable provider.', $result->reason());
        self::assertSame('jane@gmail.com', $result->email());
        self::assertSame('gmail.com', $result->domain());
        self::assertTrue($result->isValidSyntax());
        self::assertFalse($result->isDisposable());
        self::assertTrue($result->isFreeProvider());
        self::assertFalse($result->isPrivacyRelay());
        self::assertNull($result->relayService());
        self::assertTrue($result->hasMx());
        self::assertSame(['free_provider'], $result->flags());
        self::assertTrue($result->hasFlag(CheckResult::FLAG_FREE_PROVIDER));
        self::assertSame(0.9, $result->score());
        self::assertSame(950, $result->creditsRemaining());
        // Pro and Premium fields are null on the Free plan.
        self::assertNull($result->didYouMean());
        self::assertNull($result->isRandomAddress());
        self::assertNull($result->isRoleAccount());
        self::assertNull($result->riskLevel());
    }

    public function testRequestHeadersAndQuery(): void
    {
        $received = $this->client()->check('jane+tag@example.com')->get('_received');

        self::assertSame('test_key', $received['api_key']);
        self::assertSame('application/json', $received['accept']);
        self::assertSame('tempmailcheck-php/' . Client::VERSION . ' PHP/' . PHP_VERSION, $received['user_agent']);
        self::assertSame('email=jane%2Btag%40example.com', $received['query']);
    }

    public function testDisposableEmail(): void
    {
        $result = $this->client()->check('jane@mailinator.com');

        self::assertFalse($result->isLegit());
        self::assertSame(CheckResult::DISPOSABLE, $result->verdict());
        self::assertSame('mailinator.com is a disposable (temporary) email provider.', $result->reason());
        self::assertTrue($result->isDisposable());
        self::assertSame([CheckResult::FLAG_DISPOSABLE_DOMAIN], $result->flags());
    }

    public function testUndeliverableEmail(): void
    {
        $result = $this->client()->check('jane@nomx.example');

        self::assertFalse($result->isLegit());
        self::assertSame(CheckResult::UNDELIVERABLE, $result->verdict());
        self::assertFalse($result->hasMx());
    }

    public function testPrivacyRelayIsRiskyButLegit(): void
    {
        $result = $this->client()->check('abc123@privaterelay.appleid.com');

        self::assertTrue($result->isLegit());
        self::assertSame(CheckResult::RISKY, $result->verdict());
        self::assertTrue($result->isPrivacyRelay());
        self::assertSame('Apple Hide My Email', $result->relayService());
        self::assertTrue($result->hasFlag(CheckResult::FLAG_PRIVACY_RELAY));
    }

    public function testInvalidEmail422IsAResultNotAnException(): void
    {
        $result = $this->client()->check('jane@@example');

        self::assertFalse($result->isLegit());
        self::assertSame(CheckResult::INVALID, $result->verdict());
        self::assertSame('Not a valid email address format.', $result->reason());
        self::assertFalse($result->isValidSyntax());
        self::assertSame([CheckResult::FLAG_INVALID_SYNTAX], $result->flags());
        self::assertSame(422, $result->get('status'));
        self::assertSame('Invalid email format.', $result->get('error'));
    }

    public function testTooLongEmail422WithoutVerdictIsFilledIn(): void
    {
        $email = str_repeat('a', 250) . '@example.com';
        $result = $this->client()->check($email);

        self::assertFalse($result->isLegit());
        self::assertSame(CheckResult::INVALID, $result->verdict());
        self::assertSame('Email address too long.', $result->reason());
        self::assertSame($email, $result->email());
        self::assertSame([CheckResult::FLAG_INVALID_SYNTAX], $result->flags());
    }

    public function testDomain(): void
    {
        $result = $this->client()->checkDomain('mailinator.com');

        self::assertFalse($result->isLegit());
        self::assertSame(CheckResult::DISPOSABLE, $result->verdict());
        self::assertSame('mailinator.com', $result->domain());
        self::assertNull($result->email());
        self::assertSame(949, $result->creditsRemaining());

        $legit = $this->client()->checkDomain('example.com');
        self::assertTrue($legit->isLegit());
        self::assertSame('example.com accepts email and is not a disposable provider.', $legit->reason());
    }

    public function testInvalidDomain422IsAResult(): void
    {
        $result = $this->client()->checkDomain('not a domain');

        self::assertFalse($result->isLegit());
        self::assertSame(CheckResult::INVALID, $result->verdict());
        self::assertSame('Invalid domain format.', $result->reason());
        self::assertSame('not a domain', $result->domain());
    }

    public function testBulk(): void
    {
        $job = $this->client('pro_key')->bulk(['jane@gmail.com', 'test@mailinator.com', 'jane@@example']);

        self::assertInstanceOf(BulkJob::class, $job);
        self::assertSame('bulk_' . str_repeat('a', 32), $job->jobId());
        self::assertSame(BulkJob::PENDING, $job->status());
        self::assertSame(3, $job->total());
        self::assertSame(0, $job->processed());
        self::assertSame(1, $job->estimatedSeconds());
        self::assertSame([], $job->results());
        self::assertFalse($job->isCompleted());

        $received = $job->get('_received');
        self::assertSame('application/json', $received['content_type']);
        self::assertSame(['emails' => ['jane@gmail.com', 'test@mailinator.com', 'jane@@example']], $received['body']);
    }

    public function testBulkSendsAListEvenForAKeyedArray(): void
    {
        $job = $this->client('pro_key')->bulk([5 => 'a@example.com', 9 => 'b@example.com']);

        self::assertSame(['emails' => ['a@example.com', 'b@example.com']], $job->get('_received')['body']);
    }

    public function testBulkOnFreePlanIs402(): void
    {
        $error = $this->catchError(function () {
            $this->client('test_key')->bulk(['jane@gmail.com']);
        });

        self::assertInstanceOf(LimitReachedException::class, $error);
        self::assertSame('Bulk endpoint requires Pro or Premium plan.', $error->getMessage());
    }

    public function testBulkRejectsNonStrings(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client('pro_key')->bulk(['jane@gmail.com', 42]);
    }

    public function testBulkStatusCompleted(): void
    {
        $job = $this->client('pro_key')->bulkStatus('bulk_' . str_repeat('a', 32));

        self::assertTrue($job->isCompleted());
        self::assertFalse($job->isFailed());
        self::assertSame(3, $job->processed());
        self::assertNull($job->estimatedSeconds());

        $results = $job->results();
        self::assertCount(3, $results);
        self::assertContainsOnlyInstancesOf(CheckResult::class, $results);
        self::assertSame('jane@gmail.com', $results[0]->email());
        self::assertTrue($results[0]->isLegit());
        self::assertFalse($results[0]->isRoleAccount());
        self::assertSame(CheckResult::DISPOSABLE, $results[1]->verdict());
        self::assertSame(CheckResult::INVALID, $results[2]->verdict());
        self::assertFalse($results[2]->isDisposable()); // null in the API for invalid addresses
        self::assertFalse($results[2]->isValidSyntax());
    }

    public function testBulkStatusProcessing(): void
    {
        $job = $this->client('pro_key')->bulkStatus('bulk_' . str_repeat('b', 32));

        self::assertSame(BulkJob::PROCESSING, $job->status());
        self::assertSame(1, $job->processed());
        self::assertSame([], $job->results());
    }

    public function testBulkStatusUnknownJobIs404(): void
    {
        $error = $this->catchError(function () {
            $this->client('pro_key')->bulkStatus('bulk_' . str_repeat('c', 32));
        });

        self::assertInstanceOf(InvalidRequestException::class, $error);
        self::assertSame(404, $error->getStatusCode());
        self::assertSame('Job not found.', $error->getMessage());
    }

    public function testAccount(): void
    {
        $account = $this->client()->account();

        self::assertInstanceOf(Account::class, $account);
        self::assertSame('free', $account->plan());
        self::assertSame(50, $account->requestsToday());
        self::assertSame(350, $account->requestsMonth());
        self::assertSame(100, $account->dailyLimit());
        self::assertSame(1000, $account->monthlyLimit());
        self::assertSame(1, $account->rateLimitPerSecond());
        self::assertSame(50, $account->creditsRemaining());
        self::assertSame(200, $account->toArray()['status']);
    }

    public function testKeyFromEnvironmentVariable(): void
    {
        putenv(Client::API_KEY_ENV . '=test_key');
        $result = (new Client(null, ['base_url' => TMC_MOCK_URL]))->check('jane@gmail.com');

        self::assertSame('test_key', $result->get('_received')['api_key']);
    }

    public function testKeyFromEnvSuperglobal(): void
    {
        $_ENV[Client::API_KEY_ENV] = ' test_key ';
        $result = (new Client('', ['base_url' => TMC_MOCK_URL]))->check('jane@gmail.com');

        self::assertSame('test_key', $result->get('_received')['api_key']);
    }

    public function testExplicitKeyWinsOverEnvironment(): void
    {
        putenv(Client::API_KEY_ENV . '=key_from_env');
        $result = (new Client('test_key', ['base_url' => TMC_MOCK_URL]))->check('jane@gmail.com');

        self::assertSame('test_key', $result->get('_received')['api_key']);
    }

    public function testMissingKeyThrowsWithoutARequest(): void
    {
        $error = $this->catchError(function () {
            (new Client(null, ['base_url' => TMC_DEAD_URL]))->check('jane@gmail.com');
        });

        self::assertInstanceOf(InvalidKeyException::class, $error);
        self::assertNull($error->getStatusCode());
        self::assertStringContainsString(Client::API_KEY_ENV, $error->getMessage());
    }

    public function testInvalidKeyIs401(): void
    {
        $error = $this->catchError(function () {
            $this->client('wrong_key')->check('jane@gmail.com');
        });

        self::assertInstanceOf(InvalidKeyException::class, $error);
        self::assertSame(401, $error->getStatusCode());
        self::assertSame(401, $error->getCode());
        self::assertSame('Invalid API key.', $error->getMessage());
        self::assertSame(['status' => 401, 'error' => 'Invalid API key.'], $error->getResponseData());
    }

    public function testLimitReachedIs402(): void
    {
        $error = $this->catchError(function () {
            $this->client('key_402')->check('jane@gmail.com');
        });

        self::assertInstanceOf(LimitReachedException::class, $error);
        self::assertSame(402, $error->getStatusCode());
        self::assertSame('Daily limit reached. Upgrade your plan.', $error->getMessage());
        self::assertSame(100, $error->getResponseData()['daily_limit']);
    }

    public function testRateLimitedIs429WithRetryAfterHeader(): void
    {
        $error = $this->catchError(function () {
            $this->client('key_429')->check('jane@gmail.com');
        });

        self::assertInstanceOf(RateLimitedException::class, $error);
        self::assertSame(429, $error->getStatusCode());
        self::assertSame(7, $error->getRetryAfter()); // the header wins over the body's 6.2
    }

    public function testRateLimitedFallsBackToBodyRetryAfter(): void
    {
        $error = $this->catchError(function () {
            $this->client('key_429_body')->check('jane@gmail.com');
        });

        self::assertInstanceOf(RateLimitedException::class, $error);
        self::assertSame(3, $error->getRetryAfter()); // 2.5 rounded up
    }

    public function testServerErrorIs500(): void
    {
        $error = $this->catchError(function () {
            $this->client('key_500')->check('jane@gmail.com');
        });

        self::assertInstanceOf(ServerException::class, $error);
        self::assertSame(500, $error->getStatusCode());
        self::assertSame('Internal server error.', $error->getMessage());
    }

    public function testServerErrorWithHtmlBody(): void
    {
        $error = $this->catchError(function () {
            $this->client('key_503_html')->check('jane@gmail.com');
        });

        self::assertInstanceOf(ServerException::class, $error);
        self::assertSame(503, $error->getStatusCode());
        self::assertSame('TempMailCheck server error (HTTP 503).', $error->getMessage());
        self::assertNull($error->getResponseData());
    }

    public function testNonJson200IsAServerException(): void
    {
        $error = $this->catchError(function () {
            $this->client('key_200_html')->check('jane@gmail.com');
        });

        self::assertInstanceOf(ServerException::class, $error);
        self::assertSame(200, $error->getStatusCode());
    }

    public function test200WithoutVerdictIsAServerException(): void
    {
        $error = $this->catchError(function () {
            $this->client('key_200_no_verdict')->check('jane@gmail.com');
        });

        self::assertInstanceOf(ServerException::class, $error);
    }

    public function testMissingEmailIs400(): void
    {
        $error = $this->catchError(function () {
            $this->client()->check('');
        });

        self::assertInstanceOf(InvalidRequestException::class, $error);
        self::assertSame(400, $error->getStatusCode());
    }

    public function testTimeout(): void
    {
        $started = microtime(true);
        $error = $this->catchError(function () {
            $this->client('test_key', ['timeout' => 0.5])->check('slow@example.com');
        });
        $elapsed = microtime(true) - $started;

        self::assertInstanceOf(TimeoutException::class, $error);
        self::assertNull($error->getStatusCode());
        self::assertStringContainsString('0.5 seconds', $error->getMessage());
        self::assertLessThan(2.0, $elapsed);
    }

    public function testDefaultTimeoutIsThreeSeconds(): void
    {
        $started = microtime(true);
        $error = $this->catchError(function () {
            $this->client()->check('slow@example.com');
        });
        $elapsed = microtime(true) - $started;

        self::assertInstanceOf(TimeoutException::class, $error);
        self::assertGreaterThanOrEqual(2.9, $elapsed);
        self::assertLessThan(4.5, $elapsed);
    }

    public function testNetworkError(): void
    {
        $error = $this->catchError(function () {
            (new Client('test_key', ['base_url' => TMC_DEAD_URL]))->check('jane@gmail.com');
        });

        self::assertInstanceOf(NetworkException::class, $error);
        self::assertNull($error->getStatusCode());
        self::assertStringContainsString('Could not reach TempMailCheck', $error->getMessage());
    }

    public function testBaseUrlTrailingSlashIsIgnored(): void
    {
        $result = (new Client('test_key', ['base_url' => TMC_MOCK_URL . '/']))->check('jane@gmail.com');

        self::assertTrue($result->isLegit());
    }

    public function testUnknownOptionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('timout');
        new Client('test_key', ['timout' => 5]);
    }

    public function testInvalidTimeoutIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Client('test_key', ['timeout' => 0]);
    }

    public function testResultIsReadOnlyAndSerializable(): void
    {
        $result = $this->client()->check('jane@mailinator.com');
        $array = $result->toArray();
        $array['is_legit'] = true;

        self::assertFalse($result->isLegit());
        self::assertFalse($result->get('is_legit'));
        self::assertSame('fallback', $result->get('nope', 'fallback'));
        self::assertTrue($result->has('reason'));
        self::assertSame(json_encode($result->toArray()), json_encode($result));
    }
}
