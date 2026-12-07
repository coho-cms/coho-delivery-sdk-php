<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * A page of hydrated entries. Loop over it as it is: `@foreach ($posts as $post)`.
 *
 * @template T of Entry
 * @implements \IteratorAggregate<int, T>
 */
final class Page implements \IteratorAggregate, \Countable
{
    /**
     * @param list<T> $items
     * @param bool $hasMore Whether entries follow this page: ask for them with `offset`.
     */
    public function __construct(
        public readonly array $items,
        public readonly bool $hasMore,
    )
    {
    }

    /**
     * @return \ArrayIterator<int, T>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }
}
