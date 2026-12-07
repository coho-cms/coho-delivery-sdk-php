<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Where a client reads, and with which credential: a {@see ReleasedConfig}, a
 * {@see PreviewConfig}, or a {@see MountedConfig}.
 */
interface DeliveryConfig
{
    /** The base every request's path is added to, with no trailing slash. */
    public function baseUrl(): string;

    /** What authorizes a request, sent as `Authorization: Bearer` and never in a URL. Null for keyless reads. */
    public function credential(): ?string;

    /** Whether this reads unreleased content, live through Coho's preview mount. */
    public function isPreview(): bool;
}
