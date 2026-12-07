<?php

declare(strict_types=1);

namespace Coho\Delivery;

/** The whole base URL, `…/v1/projects/{project}`, for a mount `url` and `project` cannot express. */
final class MountedConfig implements DeliveryConfig
{
    /**
     * @param string|null $key A delivery key, sent as `Authorization: Bearer` and never in a URL.
     */
    public function __construct(
        public readonly string $baseUrl,
        #[\SensitiveParameter]
        private readonly ?string $key = null,
    )
    {
    }

    public function baseUrl(): string
    {
        return rtrim($this->baseUrl, '/');
    }

    public function credential(): ?string
    {
        return $this->key;
    }

    public function isPreview(): bool
    {
        return false;
    }

    /**
     * What a dump shows: never the key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'key' => $this->key === null ? null : '***'];
    }
}
