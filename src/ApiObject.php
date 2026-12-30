<?php

declare(strict_types=1);

namespace TempMailCheck;

/**
 * Read-only wrapper around a decoded API response.
 *
 * Typed methods cover the documented fields. get() reads any field, including ones added to the API
 * after this version of the client.
 */
abstract class ApiObject implements \JsonSerializable
{
    /** @var array<string, mixed> */
    protected $data;

    /**
     * @param array<string, mixed> $data The decoded JSON response.
     */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * A field from the response, or $default when it is missing.
     *
     * @param mixed $default
     * @return mixed
     */
    public function get(string $field, $default = null)
    {
        return array_key_exists($field, $this->data) ? $this->data[$field] : $default;
    }

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->data);
    }

    /**
     * The response exactly as the API sent it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->data;
    }

    protected function stringOrNull(string $field): ?string
    {
        $value = $this->data[$field] ?? null;

        return is_string($value) ? $value : null;
    }

    protected function boolOrNull(string $field): ?bool
    {
        $value = $this->data[$field] ?? null;

        return is_bool($value) ? $value : null;
    }

    protected function intOrNull(string $field): ?int
    {
        $value = $this->data[$field] ?? null;

        return is_int($value) || (is_float($value) && floor($value) === $value) ? (int) $value : null;
    }

    protected function floatOrNull(string $field): ?float
    {
        $value = $this->data[$field] ?? null;

        return is_int($value) || is_float($value) ? (float) $value : null;
    }
}
