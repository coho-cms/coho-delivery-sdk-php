<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * The read of a singleton type: a type with one entry on a ref, which answers to a fixed
 * slug. Hydrated as `T`.
 *
 * @template T of Entry
 */
final class SingletonReader
{
    /**
     * @param class-string<T> $class
     */
    public function __construct(
        private readonly ContentClient $content,
        private readonly string $slug,
        private readonly string $class,
        private readonly string $entrySlug,
    )
    {
    }

    /**
     * Its entry, or null before the entry is first written on the ref.
     *
     * @return T|null
     */
    public function get(?int $depth = null, ?string $locale = null): ?Entry
    {
        // Read by its slug, as any other entry is: delivery has no route of its own for it.
        $entry = $this->content->bySlug($this->entrySlug, $depth, $locale);
        return $entry instanceof $this->class && $entry->type === $this->slug ? $entry : null;
    }
}
