<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Where a reference's target would be, and why it is not. A reference is its target or one
 * of these, so check before reading it: `$post->author instanceof TeamMember`.
 */
final class Unresolved implements \JsonSerializable
{
    /**
     * @param string $id The id the reference holds.
     * @param string $reason `depth` and `absent` as delivery reports them: beyond the requested
     *     depth, or not on the ref. `cycle` where following the link would close a loop, `type`
     *     where the target is of a type the field does not link to, and `invalid` where it does
     *     not match its type. Open, so a reason the server adds later still reads.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $reason,
    )
    {
    }

    /**
     * The targets in a list of references that are here, leaving out the stubs.
     *
     * @template T of object
     * @param iterable<T|Unresolved> $links
     * @return list<T>
     */
    public static function resolved(iterable $links): array
    {
        $here = [];
        foreach ($links as $link)
        {
            if (!$link instanceof self)
            {
                $here[] = $link;
            }
        }
        return $here;
    }

    /**
     * @return array{_id: string, _unresolved: string}
     */
    public function jsonSerialize(): array
    {
        return ['_id' => $this->id, '_unresolved' => $this->reason];
    }
}
