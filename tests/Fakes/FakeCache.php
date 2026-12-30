<?php

declare(strict_types=1);

namespace TempMailCheck\Tests\Fakes;

/**
 * The two methods of Illuminate\Contracts\Cache\Repository that EmailChecker uses.
 */
final class FakeCache
{
    /** @var array<string, mixed> */
    public $items = [];

    /** @var array<string, int> TTL passed to put(), by key */
    public $ttls = [];

    /** @var bool */
    public $broken = false;

    /**
     * @param mixed $default
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        if ($this->broken) {
            throw new \RuntimeException('Cache store is down.');
        }

        return array_key_exists($key, $this->items) ? $this->items[$key] : $default;
    }

    /**
     * @param mixed $value
     */
    public function put(string $key, $value, int $ttl): bool
    {
        if ($this->broken) {
            throw new \RuntimeException('Cache store is down.');
        }
        $this->items[$key] = $value;
        $this->ttls[$key] = $ttl;

        return true;
    }
}
