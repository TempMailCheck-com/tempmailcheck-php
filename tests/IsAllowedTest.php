<?php

declare(strict_types=1);

namespace TempMailCheck\Tests;

use PHPUnit\Framework\TestCase;
use TempMailCheck\CheckResult;
use TempMailCheck\Client;
use TempMailCheck\Decision;
use TempMailCheck\Exception\InvalidKeyException;
use TempMailCheck\Exception\InvalidRequestException;
use TempMailCheck\Exception\LimitReachedException;
use TempMailCheck\Exception\NetworkException;
use TempMailCheck\Exception\RateLimitedException;
use TempMailCheck\Exception\ServerException;
use TempMailCheck\Exception\TimeoutException;

final class IsAllowedTest extends TestCase
{
    private function decide(string $email, string $key = 'test_key', array $options = []): Decision
    {
        return (new Client($key, $options + ['base_url' => TMC_MOCK_URL]))->isAllowed($email);
    }

    private function assertFailOpen(Decision $decision, string $exceptionClass): void
    {
        self::assertTrue($decision->allowed());
        self::assertNull($decision->reason());
        self::assertNull($decision->result());
        self::assertInstanceOf($exceptionClass, $decision->error());
    }

    public function testLegitIsAllowed(): void
    {
        $decision = $this->decide('jane@gmail.com');

        self::assertTrue($decision->allowed());
        self::assertNull($decision->error());
        self::assertInstanceOf(CheckResult::class, $decision->result());
        self::assertSame(CheckResult::LEGIT, $decision->result()->verdict());
        self::assertSame('gmail.com accepts email and is not a disposable provider.', $decision->reason());
    }

    public function testRiskyIsAllowed(): void
    {
        $decision = $this->decide('abc123@privaterelay.appleid.com');

        self::assertTrue($decision->allowed());
        self::assertSame(CheckResult::RISKY, $decision->result()->verdict());
        self::assertNull($decision->error());
    }

    public function testDisposableIsBlockedWithTheApiReason(): void
    {
        $decision = $this->decide('jane@mailinator.com');

        self::assertFalse($decision->allowed());
        self::assertSame('mailinator.com is a disposable (temporary) email provider.', $decision->reason());
        self::assertSame(CheckResult::DISPOSABLE, $decision->result()->verdict());
        self::assertNull($decision->error());
    }

    public function testUndeliverableIsBlocked(): void
    {
        $decision = $this->decide('jane@nomx.example');

        self::assertFalse($decision->allowed());
        self::assertSame(CheckResult::UNDELIVERABLE, $decision->result()->verdict());
    }

    public function testInvalid422IsBlocked(): void
    {
        $decision = $this->decide('jane@@example');

        self::assertFalse($decision->allowed());
        self::assertSame('Not a valid email address format.', $decision->reason());
        self::assertSame(CheckResult::INVALID, $decision->result()->verdict());
        self::assertNull($decision->error());
    }

    public function testTimeoutIsAllowed(): void
    {
        $this->assertFailOpen($this->decide('slow@example.com', 'test_key', ['timeout' => 0.5]), TimeoutException::class);
    }

    public function testNetworkErrorIsAllowed(): void
    {
        $this->assertFailOpen(
            (new Client('test_key', ['base_url' => TMC_DEAD_URL]))->isAllowed('jane@mailinator.com'),
            NetworkException::class
        );
    }

    public function testInvalidKeyIsAllowed(): void
    {
        $this->assertFailOpen($this->decide('jane@mailinator.com', 'wrong_key'), InvalidKeyException::class);
    }

    public function testMissingKeyIsAllowed(): void
    {
        $saved = getenv(Client::API_KEY_ENV);
        putenv(Client::API_KEY_ENV);
        try {
            $decision = (new Client(null, ['base_url' => TMC_MOCK_URL]))->isAllowed('jane@mailinator.com');
        } finally {
            if (is_string($saved)) {
                putenv(Client::API_KEY_ENV . '=' . $saved);
            }
        }

        $this->assertFailOpen($decision, InvalidKeyException::class);
    }

    public function testLimitReachedIsAllowed(): void
    {
        $this->assertFailOpen($this->decide('jane@mailinator.com', 'key_402'), LimitReachedException::class);
    }

    public function testRateLimitedIsAllowed(): void
    {
        $decision = $this->decide('jane@mailinator.com', 'key_429');

        $this->assertFailOpen($decision, RateLimitedException::class);
        self::assertSame(7, $decision->error()->getRetryAfter());
    }

    public function testServerErrorIsAllowed(): void
    {
        $this->assertFailOpen($this->decide('jane@mailinator.com', 'key_500'), ServerException::class);
        $this->assertFailOpen($this->decide('jane@mailinator.com', 'key_503_html'), ServerException::class);
    }

    public function testUnreadableResponseIsAllowed(): void
    {
        $this->assertFailOpen($this->decide('jane@mailinator.com', 'key_200_html'), ServerException::class);
    }

    public function testBadRequestIsAllowed(): void
    {
        $this->assertFailOpen($this->decide(''), InvalidRequestException::class);
    }

    public function testBlockedWithoutReasonUsesDefaultMessage(): void
    {
        $decision = Decision::fromResult(new CheckResult(['is_legit' => false, 'verdict' => 'disposable']));

        self::assertFalse($decision->allowed());
        self::assertSame(Decision::DEFAULT_REASON, $decision->reason());
    }
}
