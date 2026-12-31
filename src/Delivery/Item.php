<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * The system values on every repeater item, and the base of every generated component
 * type's class: its identity, stable across edits and merges, and the component type it is.
 */
abstract class Item extends Fields
{
    public readonly string $id;

    /** The component type's slug. Empty on an item of a repeater whose components are not on the ref. */
    public readonly string $type;

    public function __construct(Values $values)
    {
        $this->id = $values->text('_id');
        $this->type = $values->text('_type');
    }
}
