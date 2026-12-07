<?php

declare(strict_types=1);

namespace Coho\Delivery;

/** An item of a repeater whose component types are not on the ref, so its fields are untyped. */
final class RepeaterItem extends Item
{
    /** @var array<string, mixed> By field id. */
    public readonly array $fields;

    public function __construct(Values $values)
    {
        parent::__construct($values);
        $this->fields = $values->fields();
    }

    /** One field, or null when the item has none by that id. */
    public function get(string $name): mixed
    {
        return $this->fields[$name] ?? null;
    }
}
