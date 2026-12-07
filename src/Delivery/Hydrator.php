<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Hydration: a delivery graph's roots as objects, with each reference replaced by its target.
 */
final class Hydrator
{
    /** @var array<string, true> What this hydration has reported, so each issue is reported once. */
    private array $reported = [];

    /** @var \Closure(Issue): void */
    private readonly \Closure $onIssue;

    /**
     * @param array<string, mixed> $graph
     * @param array<string, TypeShape> $shape
     */
    private function __construct(
        private readonly array $graph,
        private readonly array $shape,
        ?\Closure $onIssue,
    )
    {
        $this->onIssue = $onIssue ?? self::warn(...);
    }

    /**
     * The graph's roots, in order, as objects, with each reference replaced by its target or
     * a stub.
     *
     * Each root gets its own pass, so its tree holds everything reachable from it. Within a
     * pass an entry is built once and shared, and a link back to an entry still being built
     * becomes a `cycle` stub, so the result has no cycles. Objects are built from the leaves
     * up, so each reference holds the object of its target's own type, which is how a link to
     * a base type holds a subtype.
     *
     * @param array<string, mixed> $graph A read's answer, as {@see DeliveryClient} returns it.
     * @param array<string, TypeShape> $shape Type shapes, by content or component type slug.
     * @param (\Closure(Issue): void)|null $onIssue Called for each issue. A line in the error log when none is given.
     * @return list<Entry>
     */
    public static function hydrate(array $graph, array $shape = [], ?\Closure $onIssue = null): array
    {
        $hydration = new self($graph, $shape, $onIssue);
        $roots = [];
        foreach ($graph['roots'] ?? [] as $id)
        {
            $root = $graph['entries'][$id] ?? null;
            if (!is_array($root))
            {
                continue;
            }
            $built = [];
            $building = [];
            $entry = $hydration->build($root, $built, $building);
            if ($entry instanceof Entry)
            {
                $roots[] = $entry;
            }
        }
        return $roots;
    }

    /** The default `onIssue`: a line in PHP's error log. */
    public static function warn(Issue $issue): void
    {
        error_log("[coho] {$issue->message}");
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function report(string $kind, array $entry, string $field, string $what): void
    {
        [$id, $slug, $type] = [self::text($entry, 'id'), self::text($entry, 'slug'), self::text($entry, 'type')];
        $key = "{$kind} {$id} {$field}";
        if (isset($this->reported[$key]))
        {
            return;
        }
        $this->reported[$key] = true;
        ($this->onIssue)(new Issue($kind, $id, $slug, $type, $field, "{$type} '{$slug}' {$what}"));
    }

    /**
     * One entry of a root's tree.
     *
     * @param array<string, mixed> $entry
     * @param array<string, Entry|Unresolved> $built What this pass has built, by id.
     * @param array<string, true> $building The entries being built, from the root down to this one.
     */
    private function build(array $entry, array &$built, array &$building): Entry|Unresolved
    {
        $id = self::text($entry, 'id');
        $type = self::text($entry, 'type');
        $building[$id] = true;
        $shape = $this->shape[$type] ?? null;
        $out = ['_id' => $id, '_type' => $type, '_slug' => self::text($entry, 'slug')];
        if (isset($entry['locale']))
        {
            $out['_locale'] = $entry['locale'];
        }
        $this->fields($entry, is_array($entry['fields'] ?? null) ? $entry['fields'] : [], $shape, $out, '', $built, $building);

        $class = $shape->class ?? HydratedEntry::class;
        try
        {
            $result = new $class(new Values($out));
            if (!$result instanceof Entry)
            {
                throw new InvalidValue('', "{$class} is not an entry's class");
            }
        }
        catch (InvalidValue | \TypeError $error)
        {
            $field = $error instanceof InvalidValue ? $error->field : '';
            $this->report(Issue::INVALID_VALUE, $entry, $field, 'does not match its type, and is left out: ' . self::said($error));
            $result = new Unresolved($id, 'invalid');
        }

        unset($building[$id]);
        $built[$id] = $result;
        return $result;
    }

    /**
     * An entry's or an item's fields, with links followed and items built, into `$out`.
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $values
     * @param array<string, mixed> $out
     * @param string $at An item's path from the entry, `sections/0/`, so an issue inside one says where.
     * @param array<string, Entry|Unresolved> $built
     * @param array<string, true> $building
     */
    private function fields(array $entry, array $values, ?TypeShape $shape, array &$out, string $at, array &$built, array &$building): void
    {
        foreach ($values as $name => $value)
        {
            $name = (string) $name;
            $link = $shape?->links[$name] ?? null;
            $components = $shape?->items[$name] ?? null;
            $where = $at . $name;
            $isList = is_array($value) && array_is_list($value);
            if ($components !== null && $isList)
            {
                $items = [];
                foreach ($value as $index => $item)
                {
                    $made = $this->item($entry, $where, $index, $item, $components, $built, $building);
                    if ($made !== null)
                    {
                        $items[] = $made;
                    }
                }
                $out[$name] = $items;
            }
            elseif ($link === null || $value === null)
            {
                $out[$name] = $value;
            }
            elseif ($link->many && $isList)
            {
                $out[$name] = array_map(fn (mixed $each): mixed => $this->follow($entry, $where, $each, $link, $built, $building), $value);
            }
            elseif (!$link->many && !is_array($value))
            {
                $out[$name] = $this->follow($entry, $where, $value, $link, $built, $building);
            }
            else
            {
                [$have, $want] = $link->many ? ['one link', 'several'] : ['several links', 'one'];
                $this->report(Issue::UNEXPECTED_VALUE, $entry, $where, "has {$have} in '{$where}', where its type has {$want}");
                $out[$name] = $value;
            }
        }

        foreach ($shape->always ?? [] as $name)
        {
            if (!array_key_exists($name, $values))
            {
                $where = $at . $name;
                $this->report(Issue::MISSING_FIELD, $entry, $where, "has no '{$where}', which its type requires");
            }
        }
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, Entry|Unresolved> $built
     * @param array<string, true> $building
     */
    private function follow(array $entry, string $field, mixed $value, Link $link, array &$built, array &$building): mixed
    {
        // Not an id: left as delivery sent it.
        if (!is_string($value))
        {
            return $value;
        }
        $done = $built[$value] ?? null;
        if ($done !== null)
        {
            // An entry this pass already built, as this link may hold it.
            if ($done instanceof Entry && $link->targets !== null && !in_array($done->type, $link->targets, true))
            {
                return new Unresolved($done->id, 'type');
            }
            return $done;
        }
        if (isset($building[$value]))
        {
            return new Unresolved($value, 'cycle');
        }
        $target = $this->graph['entries'][$value] ?? null;
        if (is_array($target))
        {
            if ($link->targets !== null && !in_array($target['type'], $link->targets, true))
            {
                return new Unresolved($value, 'type');
            }
            return $this->build($target, $built, $building);
        }
        $reason = $this->graph['unresolved'][$value] ?? null;
        if (!is_string($reason))
        {
            $this->report(Issue::UNLISTED_LINK, $entry, $field, "links '{$field}' to {$value}, which delivery neither returned nor reported");
            $reason = 'absent';
        }
        return new Unresolved($value, $reason);
    }

    /**
     * One item of the repeater at `$field`, or null when it is left out. Its own links and
     * repeaters are followed and built the same way, through `fields`, so the recursion goes
     * as deep as the data does and no deeper: delivery nests items 5 deep at most.
     *
     * @param array<string, mixed> $entry
     * @param list<string> $components
     * @param array<string, Entry|Unresolved> $built
     * @param array<string, true> $building
     */
    private function item(array $entry, string $field, int $index, mixed $item, array $components, array &$built, array &$building): ?Item
    {
        $component = is_array($item) ? ($item['_type'] ?? null) : null;
        if (!is_array($item) || !is_string($component) || !in_array($component, $components, true))
        {
            $named = is_string($component) ? $component : '';
            $this->report(Issue::UNKNOWN_ITEM, $entry, $field, "has an item of '{$named}' in '{$field}', which this code has no type for; it is left out");
            return null;
        }
        $shape = $this->shape[$component] ?? null;
        $at = "{$field}/{$index}";
        $system = static fn (string|int $key): bool => str_starts_with((string) $key, '_');
        $out = array_filter($item, $system, ARRAY_FILTER_USE_KEY);
        $own = array_filter($item, static fn (string|int $key): bool => !$system($key), ARRAY_FILTER_USE_KEY);
        $this->fields($entry, $own, $shape, $out, "{$at}/", $built, $building);

        $class = $shape->class ?? RepeaterItem::class;
        try
        {
            $made = new $class(new Values($out));
            if (!$made instanceof Item)
            {
                throw new InvalidValue('', "{$class} is not an item's class");
            }
            return $made;
        }
        catch (InvalidValue | \TypeError $error)
        {
            $inside = $error instanceof InvalidValue && $error->field !== '' ? "{$at}/{$error->field}" : $at;
            $this->report(Issue::INVALID_VALUE, $entry, $inside, "has an item in '{$field}' that does not match '{$component}', and is left out: " . self::said($error));
            return null;
        }
    }

    /**
     * One of an entry's own values, `id`, `slug` or `type`, which delivery always sends as text.
     *
     * @param array<string, mixed> $entry
     */
    private static function text(array $entry, string $key): string
    {
        return is_string($entry[$key] ?? null) ? $entry[$key] : '';
    }

    private static function said(\Throwable $error): string
    {
        // A TypeError names the class and the property; only what was wrong is for a reader.
        return $error instanceof \TypeError
            ? (string) preg_replace('/^Cannot assign (\S+) to property \S+::\$(\w+) of type (.+)$/', '$2: is $1, not $3', $error->getMessage())
            : $error->getMessage();
    }
}
