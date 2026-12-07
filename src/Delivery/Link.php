<?php

declare(strict_types=1);

namespace Coho\Delivery;

/** A reference field: one link or a list, and the types its targets may be. */
final class Link
{
    /**
     * @param list<string>|null $targets The concrete types a target may be, a base type's
     *     descendants included. A target of any other type becomes a `type` stub. Null accepts any.
     */
    public function __construct(
        public readonly bool $many,
        public readonly ?array $targets = null,
    )
    {
    }
}
