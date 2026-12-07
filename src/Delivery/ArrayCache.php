<?php

declare(strict_types=1);

namespace Coho\Delivery;

use Psr\SimpleCache\CacheInterface;

/**
 * The cache a client keeps when it is given none: in this process's memory, bounded, least
 * recently used out first.
 *
 * It lasts as long as the process does. Under PHP-FPM that is one request, so it only saves
 * a page from asking the same question twice; under a worker that stays up, such as Octane
 * or a queue, it is a real cache. For one that outlives a request either way, pass the
 * client a PSR-16 cache instead, such as Laravel's.
 */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, array{mixed, float|null}> Each value with when it expires, oldest use first. */
    private array $entries = [];

    public function __construct(private readonly int $maxEntries = 1000)
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (!isset($this->entries[$key]))
        {
            return $default;
        }
        [$value, $expires] = $this->entries[$key];
        unset($this->entries[$key]);
        if ($expires !== null && $expires <= microtime(true))
        {
            return $default;
        }
        // Moved to the end: the most recently used.
        $this->entries[$key] = [$value, $expires];
        return $value;
    }

    public function set(string $key, mixed $value, null|int|\DateInterval $ttl = null): bool
    {
        if ($ttl instanceof \DateInterval)
        {
            $ttl = (new \DateTimeImmutable('@0'))->add($ttl)->getTimestamp();
        }
        unset($this->entries[$key]);
        if ($ttl !== null && $ttl <= 0)
        {
            return true;
        }
        $this->entries[$key] = [$value, $ttl === null ? null : microtime(true) + $ttl];
        while (count($this->entries) > $this->maxEntries)
        {
            unset($this->entries[array_key_first($this->entries)]);
        }
        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->entries[$key]);
        return true;
    }

    public function clear(): bool
    {
        $this->entries = [];
        return true;
    }

    /**
     * @param iterable<string> $keys
     * @return iterable<string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $found = [];
        foreach ($keys as $key)
        {
            $found[$key] = $this->get($key, $default);
        }
        return $found;
    }

    /**
     * @param iterable<string, mixed> $values
     */
    public function setMultiple(iterable $values, null|int|\DateInterval $ttl = null): bool
    {
        foreach ($values as $key => $value)
        {
            $this->set((string) $key, $value, $ttl);
        }
        return true;
    }

    /**
     * @param iterable<string> $keys
     */
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key)
        {
            $this->delete($key);
        }
        return true;
    }

    public function has(string $key): bool
    {
        return $this->get($key, $this) !== $this;
    }
}
