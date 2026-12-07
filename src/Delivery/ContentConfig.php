<?php

declare(strict_types=1);

namespace Coho\Delivery;

/** What a content client reads, and where from. */
final class ContentConfig
{
    /**
     * @param DeliveryConfig $delivery Where it reads, with which credential: released content, or a preview.
     * @param string $ref The ref to read: an environment such as `prod`, or a tag. With a
     *     project token, a branch, or an environment pointing at one such as `dev`.
     * @param string|null $locale The locale to project to, unless a read names its own.
     *     Without one, localized fields are absent.
     */
    public function __construct(
        public readonly DeliveryConfig $delivery,
        public readonly string $ref,
        public readonly ?string $locale = null,
    )
    {
    }
}
