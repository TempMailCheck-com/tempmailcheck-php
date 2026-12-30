<?php

declare(strict_types=1);

namespace TempMailCheck\Tests\Laravel;

use PHPUnit\Framework\TestCase;
use TempMailCheck\Client;
use TempMailCheck\Laravel\EmailChecker;
use TempMailCheck\Tests\Fakes\FakeCache;
use TempMailCheck\Tests\Fakes\FakeLogger;

final class EmailCheckerTest extends TestCase
{
    /** @var FakeCache */
    private $cache;

    /** @var FakeLogger */
    private $logger;

    protected function setUp(): void
    {
        $this->cache = new FakeCache();
        $this->logger = new FakeLogger();
    }

    private function checker(string $key = 'test_key', string $baseUrl = TMC_MOCK_URL, int $ttl = 600): EmailChecker
    {
        return new EmailChecker(new Client($key, ['base_url' => $baseUrl]), $this->cache, $ttl, $this->logger);
    }

    public function testLegitPasses(): void
    {
        self::assertNull($this->checker()->rejectionReason('jane@gmail.com'));
        self::assertSame([], $this->logger->warnings);
    }

    public function testRiskyPasses(): void
    {
        self::assertNull($this->checker()->rejectionReason('abc@privaterelay.appleid.com'));
    }

    public function testDisposableFailsWithTheApiReason(): void
    {
        self::assertSame(
            'mailinator.com is a disposable (temporary) email provider.',
            $this->checker()->rejectionReason('jane@mailinator.com')
        );
    }

    public function testInvalidFormatFails(): void
    {
        self::assertSame('Not a valid email address format.', $this->checker()->rejectionReason('jane@@example'));
    }

    public function testAnswersAreCachedPerAddress(): void
    {
        $this->checker()->rejectionReason(' Jane@Mailinator.com ');

        $key = EmailChecker::CACHE_PREFIX . sha1('jane@mailinator.com');
        self::assertSame(
            ['allowed' => false, 'reason' => 'mailinator.com is a disposable (temporary) email provider.'],
            $this->cache->items[$key]
        );
        self::assertSame(600, $this->cache->ttls[$key]);

        // A checker that can't reach the API still answers from the cache, without logging an error.
        $offline = $this->checker('test_key', TMC_DEAD_URL);
        self::assertSame('mailinator.com is a disposable (temporary) email provider.', $offline->rejectionReason('jane@mailinator.com'));
        self::assertSame([], $this->logger->warnings);
    }

    public function testLegitAnswersAreCachedToo(): void
    {
        $this->checker()->rejectionReason('jane@gmail.com');

        self::assertSame(['allowed' => true, 'reason' => 'gmail.com accepts email and is not a disposable provider.'],
            $this->cache->items[EmailChecker::CACHE_PREFIX . sha1('jane@gmail.com')]);
    }

    public function testErrorsFailOpenAreLoggedAndNotCached(): void
    {
        foreach (['key_402', 'key_429', 'key_500', 'wrong_key'] as $key) {
            self::assertNull($this->checker($key)->rejectionReason('jane@mailinator.com'), $key);
        }
        self::assertNull($this->checker('test_key', TMC_DEAD_URL)->rejectionReason('jane@mailinator.com'));

        self::assertSame([], $this->cache->items);
        self::assertCount(5, $this->logger->warnings);
        self::assertStringStartsWith('TempMailCheck check skipped, address allowed: Daily limit reached', $this->logger->warnings[0]['message']);
        self::assertSame(402, $this->logger->warnings[0]['context']['status']);
    }

    public function testTimeoutFailsOpen(): void
    {
        $checker = new EmailChecker(
            new Client('test_key', ['base_url' => TMC_MOCK_URL, 'timeout' => 0.5]),
            $this->cache,
            600,
            $this->logger
        );

        self::assertNull($checker->rejectionReason('slow@example.com'));
        self::assertCount(1, $this->logger->warnings);
        self::assertSame([], $this->cache->items);
    }

    public function testEmptyAndNonStringValuesAreLeftToOtherRules(): void
    {
        $offline = $this->checker('test_key', TMC_DEAD_URL);

        foreach (['', '   ', null, 42, ['a@b.c'], true] as $value) {
            self::assertNull($offline->rejectionReason($value));
        }
        self::assertSame([], $this->logger->warnings, 'no request was made');
    }

    public function testZeroTtlDisablesCaching(): void
    {
        self::assertNotNull($this->checker('test_key', TMC_MOCK_URL, 0)->rejectionReason('jane@mailinator.com'));
        self::assertSame([], $this->cache->items);
    }

    public function testWorksWithoutCacheOrLogger(): void
    {
        $checker = new EmailChecker(new Client('key_500', ['base_url' => TMC_MOCK_URL]));

        self::assertNull($checker->rejectionReason('jane@mailinator.com'));
    }

    public function testBrokenCacheDoesNotBreakValidation(): void
    {
        $this->cache->broken = true;

        self::assertSame(
            'mailinator.com is a disposable (temporary) email provider.',
            $this->checker()->rejectionReason('jane@mailinator.com')
        );
    }

    public function testMalformedCacheEntryIsIgnored(): void
    {
        $this->cache->items[EmailChecker::CACHE_PREFIX . sha1('jane@gmail.com')] = 'garbage';

        self::assertNull($this->checker()->rejectionReason('jane@gmail.com'));
        self::assertTrue($this->cache->items[EmailChecker::CACHE_PREFIX . sha1('jane@gmail.com')]['allowed']);
    }
}
