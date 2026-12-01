<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Contracts\Cache\CacheInterface;

class InMemoryCache implements CacheInterface
{
    /** @var array<string, mixed> */
    private array $items = [];

    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        if (!array_key_exists($key, $this->items)) {
            $this->items[$key] = $callback(new class implements \Symfony\Contracts\Cache\ItemInterface {
                public function getKey(): string
                {
                    return '';
                }

                public function get(): mixed
                {
                    return null;
                }

                public function isHit(): bool
                {
                    return false;
                }

                public function set(mixed $value = null): static
                {
                    return $this;
                }

                public function expiresAt(?\DateTimeInterface $expiration): static
                {
                    return $this;
                }

                public function expiresAfter(int|\DateInterval|null $time): static
                {
                    return $this;
                }

                public function tag($tags): static
                {
                    return $this;
                }

                public function getMetadata(): array
                {
                    return [];
                }
            }, false);
        }

        return $this->items[$key];
    }

    public function delete(string $key): bool
    {
        unset($this->items[$key]);

        return true;
    }

    public function has(string $key): bool
    {
        return isset($this->items[$key]);
    }
}
