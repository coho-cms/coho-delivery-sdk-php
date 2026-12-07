<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * What hydration needs to know about one content or component type. Generated code writes it
 * from the type model. Untyped callers may write one by hand, or pass none, in which case
 * entries are {@see HydratedEntry}s and references stay ids.
 */
final class TypeShape
{
    /**
     * @param class-string<Entry|Item>|null $class The class an entry or item of the type is built as.
     * @param array<string, Link> $links The reference fields, by field id.
     * @param list<string> $always The fields delivery always includes. An entry without one,
     *     as older entries may be after a field becomes required, is reported, and reads as
     *     its kind's empty value.
     * @param array<string, list<string>> $items The repeater fields, by field id, each with the
     *     component types its generated code knows. An item of any other component is left
     *     out, and reported, so code generated before a component was added never meets an
     *     item it has no class for. A component's shape has them too, so items inside items
     *     are filtered the same way, at every level.
     */
    public function __construct(
        public readonly ?string $class = null,
        public readonly array $links = [],
        public readonly array $always = [],
        public readonly array $items = [],
    )
    {
    }
}
