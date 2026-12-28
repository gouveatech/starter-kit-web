<?php

declare(strict_types=1);

namespace Tests;

use GouveaTech\Session\Contract\SessionManagerInterface;

/** A session in memory, for unit tests. */
final class ArraySession implements SessionManagerInterface
{
    /** @var array<string, mixed> */
    public array $values = [];

    public int $regenerated = 0;

    public function start(?string $requestedSessionId = null): void
    {
    }

    public function isStarted(): bool
    {
        return true;
    }

    public function isInvalidated(): bool
    {
        return false;
    }

    public function id(): string
    {
        return 'synthetic-' . $this->regenerated;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->values[$key]);
    }

    public function regenerate(): void
    {
        $this->regenerated++;
    }

    public function invalidate(): void
    {
        $this->values = [];
    }

    public function abort(): void
    {
    }

    public function close(): void
    {
    }
}
