<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * An entry of a type no generated code declares: its fields are kept, untyped, as delivery
 * sent them. Without a shape, a reference stays the id it holds.
 */
final class HydratedEntry extends Entry
{
    /** @var array<string, mixed> By field id. */
    public readonly array $fields;

    public function __construct(Values $values)
    {
        parent::__construct($values);
        $this->fields = $values->fields();
    }

    /** One field, or null when the entry has none by that id. */
    public function get(string $name): mixed
    {
        return $this->fields[$name] ?? null;
    }
}
