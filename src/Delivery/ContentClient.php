<?php

declare(strict_types=1);

namespace Coho\Delivery;

use Psr\Http\Client\ClientInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Hydrated reads on one ref: what generated code builds its typed client from, so that the
 * logic lives in this package and reaches every project with an update.
 */
final class ContentClient
{
    /** The untyped client underneath, for anything the hydrated reads do not cover. */
    public readonly DeliveryClient $delivery;

    /** @var array<string, true> */
    private array $reported = [];

    /** @var \Closure(Issue): void */
    private readonly \Closure $onIssue;

    /**
     * @param array<string, TypeShape> $shape Type shapes, by slug. Generated code passes its own.
     * @param ClientInterface|null $http Any PSR-18 client. Guzzle when none is given.
     * @param CacheInterface|false|null $cache Any PSR-16 cache, such as Laravel's. Null keeps
     *     answers in this process's memory; false keeps none.
     * @param (\Closure(Issue): void)|null $onIssue Called once per issue, for the life of the
     *     client; a line in the error log when none is given.
     */
    public function __construct(
        public readonly ContentConfig $config,
        private readonly array $shape = [],
        ?ClientInterface $http = null,
        CacheInterface|false|null $cache = null,
        ?\Closure $onIssue = null,
    )
    {
        $this->delivery = new DeliveryClient($config->delivery, $http, $cache);
        $report = $onIssue ?? Hydrator::warn(...);
        // Once per issue for the life of the client rather than per read, so a page that
        // reads its broken entry in three lists reports it once.
        $this->onIssue = function (Issue $issue) use ($report): void
        {
            $key = "{$issue->kind} {$issue->id} {$issue->field}";
            if (!isset($this->reported[$key]))
            {
                $this->reported[$key] = true;
                $report($issue);
            }
        };
    }

    /** The entry with this slug, whatever its type, or null. */
    public function bySlug(string $slug, ?int $depth = null, ?string $locale = null): ?Entry
    {
        $graph = $this->delivery->entryBySlug($this->config->ref, $slug, $depth, $locale ?? $this->config->locale);
        return $graph === null ? null : ($this->hydrate($graph)[0] ?? null);
    }

    /** The entry with this id, whatever its type, or null. */
    public function byId(string $id, ?int $depth = null, ?string $locale = null): ?Entry
    {
        $graph = $this->delivery->entry($this->config->ref, $id, $depth, $locale ?? $this->config->locale);
        return $graph === null ? null : ($this->hydrate($graph)[0] ?? null);
    }

    /**
     * The entries that exist, sorted by id. Ids not on the ref are left out.
     *
     * @param list<string> $ids At most 100.
     * @return list<Entry>
     */
    public function byIds(array $ids, ?int $depth = null, ?string $locale = null): array
    {
        return $this->hydrate($this->delivery->entriesById($this->config->ref, $ids, $depth, $locale ?? $this->config->locale));
    }

    /**
     * Reads of one content type, as `$class`. Delivery lists a type with the types that
     * extend it, so for a base type generated code also names `$family`, the types an entry
     * read here can be; without it, only `$slug`'s own.
     *
     * @template T of Entry
     * @param class-string<T> $class
     * @param list<string>|null $family
     * @return TypeReader<T>
     */
    public function type(string $slug, string $class = Entry::class, ?array $family = null): TypeReader
    {
        return new TypeReader($this, $slug, $class, $family ?? [$slug]);
    }

    /**
     * The read of a singleton type, whose one entry answers to `$entrySlug`. Generated code
     * passes the type model's `entrySlug`, so the slug rule lives in one place, the server.
     *
     * @template T of Entry
     * @param class-string<T> $class
     * @return SingletonReader<T>
     */
    public function singleton(string $slug, string $class, string $entrySlug): SingletonReader
    {
        return new SingletonReader($this, $slug, $class, $entrySlug);
    }

    /**
     * A read's answer, hydrated with this client's shape.
     *
     * @param array<string, mixed> $graph
     * @return list<Entry>
     */
    public function hydrate(array $graph): array
    {
        return Hydrator::hydrate($graph, $this->shape, $this->onIssue);
    }
}
