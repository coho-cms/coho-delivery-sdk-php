<?php

declare(strict_types=1);

namespace Coho\Delivery;

/** Where generated code's types came from, for reporting which release a build was made from. */
final class Source
{
    /**
     * @param string $ref The branch or tag the types came from.
     * @param bool $immutable True for a tag, whose types can never change.
     */
    public function __construct(
        public readonly string $project,
        public readonly string $ref,
        public readonly bool $immutable,
        public readonly string $schemaHash,
        public readonly string $irVersion,
    )
    {
    }
}
