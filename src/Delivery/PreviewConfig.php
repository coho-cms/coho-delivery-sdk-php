<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Unreleased content: `dev` and branch heads, read live through Coho with a project token.
 * The same answers in the same shapes as delivery, never cached, so a preview runs the code
 * production runs.
 */
final class PreviewConfig implements DeliveryConfig
{
    /** The project token prefix, by which Coho tells a token from a person's sign-in. */
    public const TOKEN_PREFIX = 'coho_pt_';

    /**
     * @param string $url Coho's own URL, where you sign in, such as `https://api.coho.example`. Not delivery's.
     * @param string $account The account the project belongs to.
     * @param string $token A project token, `coho_pt_…`, with read access to the project: the
     *     viewer role is enough. It reads everything unreleased, so keep it on the server.
     */
    public function __construct(
        public readonly string $url,
        public readonly string $account,
        public readonly string $project,
        #[\SensitiveParameter]
        private readonly string $token,
    )
    {
        if (!str_starts_with($token, self::TOKEN_PREFIX))
        {
            throw new \InvalidArgumentException('A Coho preview token is a project token, starting ' . self::TOKEN_PREFIX);
        }
    }

    public function baseUrl(): string
    {
        return rtrim($this->url, '/') . '/api/v1/accounts/' . rawurlencode($this->account)
            . '/projects/' . rawurlencode($this->project) . '/preview';
    }

    public function credential(): string
    {
        return $this->token;
    }

    public function isPreview(): bool
    {
        return true;
    }

    /**
     * What a dump shows: never the token.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['url' => $this->url, 'account' => $this->account, 'project' => $this->project, 'token' => '***'];
    }
}
