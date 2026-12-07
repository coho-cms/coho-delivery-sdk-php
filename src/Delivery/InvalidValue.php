<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * A value its type refuses, such as text where a number belongs. Hydration catches it,
 * reports it as an `invalid-value` issue and leaves the entry or item out; it reaches a
 * caller only from code that builds a model by hand.
 */
final class InvalidValue extends \UnexpectedValueException
{
    /**
     * @param string $field The field's id.
     * @param string $what What is wrong with it, to follow the field's name.
     */
    public function __construct(
        public readonly string $field,
        public readonly string $what,
    )
    {
        parent::__construct($field === '' ? $what : "{$field}: {$what}");
    }
}
