<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Something about an entry that its type says cannot happen. Reported, never thrown.
 *
 * `missing-field`: a field the type always has is absent, as old entries are after a field
 * becomes required; it reads as its kind's empty value. `unexpected-value`: one link where
 * the type says many, or the other way round. `unlisted-link`: a link delivery neither
 * resolved nor reported. `unknown-item`: a repeater item of a component the code has no
 * class for, left out. `invalid-value`: a value its class refuses, such as text where a
 * number belongs; the entry is left out, and a link to it is an `invalid` stub.
 */
final class Issue
{
    public const MISSING_FIELD = 'missing-field';

    public const UNEXPECTED_VALUE = 'unexpected-value';

    public const UNLISTED_LINK = 'unlisted-link';

    public const UNKNOWN_ITEM = 'unknown-item';

    public const INVALID_VALUE = 'invalid-value';

    /**
     * @param string $kind One of the constants above.
     * @param string $id The entry's id.
     * @param string $field The field's id, or for one inside a repeater item, its path from
     *     the entry: `sections/0/points/1/children`.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $id,
        public readonly string $slug,
        public readonly string $type,
        public readonly string $field,
        public readonly string $message,
    )
    {
    }
}
