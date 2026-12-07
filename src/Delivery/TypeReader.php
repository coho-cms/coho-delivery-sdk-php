<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Reads of one content type, as `T`.
 *
 * @template T of Entry
 */
final class TypeReader
{
    /**
     * @param class-string<T> $class
     * @param list<string> $family The types an entry read here can be.
     */
    public function __construct(
        private readonly ContentClient $content,
        private readonly string $slug,
        private readonly string $class,
        private readonly array $family,
    )
    {
    }

    /**
     * The entry with this slug, or null if there is none or it is of another type.
     *
     * @return T|null
     */
    public function bySlug(string $slug, ?int $depth = null, ?string $locale = null): ?Entry
    {
        return $this->mine($this->content->bySlug($slug, $depth, $locale));
    }

    /**
     * The entry with this id, or null if there is none or it is of another type.
     *
     * @return T|null
     */
    public function byId(string $id, ?int $depth = null, ?string $locale = null): ?Entry
    {
        return $this->mine($this->content->byId($id, $depth, $locale));
    }

    /**
     * A page of the type's entries, its descendants' included.
     *
     * @param string|null $order A sortable field of the type, prefixed `-` for descending.
     * @param int|null $limit How many entries, 100 at most. The server's default when none is given.
     * @param int|null $depth How many links deep to follow: 1 brings each entry's references with it.
     * @return Page<T>
     */
    public function list(
        ?string $order = null,
        ?int $limit = null,
        ?int $offset = null,
        ?int $depth = null,
        ?string $locale = null,
    ): Page
    {
        $config = $this->content->config;
        $page = $this->content->delivery->entries($config->ref, $this->slug, $order, $limit, $offset, $depth, $locale ?? $config->locale);
        $items = [];
        foreach ($this->content->hydrate($page) as $entry)
        {
            $mine = $this->mine($entry);
            if ($mine !== null)
            {
                $items[] = $mine;
            }
        }
        return new Page($items, ($page['hasMore'] ?? false) === true);
    }

    /**
     * A slug is unique per ref, not per type, so a typed read checks what it found.
     *
     * @return T|null
     */
    private function mine(?Entry $entry): ?Entry
    {
        return $entry instanceof $this->class && in_array($entry->type, $this->family, true) ? $entry : null;
    }
}
