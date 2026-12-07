<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Released content: tags, and environments pointing at them, such as `qa` and `prod`, from
 * delivery, with a delivery key.
 */
final class ReleasedConfig implements DeliveryConfig
{
    /**
     * @param string $url Where delivery is served, such as `https://delivery.coho.example`.
     * @param string $project The project id. It selects the project; the key is what authorizes.
     * @param string|null $key A delivery key. Leave it out only for an environment the project
     *     has opened to keyless reads.
     */
    public function __construct(
        public readonly string $url,
        public readonly string $project,
        #[\SensitiveParameter]
        private readonly ?string $key = null,
    )
    {
    }

    public function baseUrl(): string
    {
        return rtrim($this->url, '/') . '/v1/projects/' . rawurlencode($this->project);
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
        return ['url' => $this->url, 'project' => $this->project, 'key' => $this->key === null ? null : '***'];
    }
}
