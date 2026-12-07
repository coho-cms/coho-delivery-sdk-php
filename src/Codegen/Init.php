<?php

declare(strict_types=1);

namespace Coho\Codegen;

use Psr\Http\Client\ClientInterface;

/** Points a project at a Coho project. */
final class Init
{
    /** How a project token announces itself. */
    public const TOKEN_PREFIX = 'coho_pt_';

    /**
     * Asks Coho at `$url` which account and project `$token` is for: Coho's
     * `GET /api/v1/token`. A token names its own project, so nothing else is needed to find
     * them: no account or project ids to copy.
     *
     * @return array{account: array{id: string, name: string|null}, project: array{id: string, name: string|null}, role: string}
     */
    public static function describeToken(string $url, #[\SensitiveParameter] string $token, ClientInterface $http): array
    {
        if (!str_starts_with($url, 'http://') && !str_starts_with($url, 'https://'))
        {
            throw new CodegenException("'{$url}' is not a URL, such as https://app.coho.example");
        }
        if (!str_starts_with($token, self::TOKEN_PREFIX))
        {
            throw new CodegenException('A project token starts ' . self::TOKEN_PREFIX . '. Create one with: coho token create --role viewer');
        }

        $response = Files::send($http, rtrim($url, '/') . '/api/v1/token', ['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"], $url);
        $status = $response->getStatusCode();
        if ($status >= 200 && $status < 300)
        {
            $body = json_decode((string) $response->getBody(), true);
            $account = $body['account'] ?? null;
            $project = $body['project'] ?? null;
            $role = $body['token']['role'] ?? null;
            if (!is_array($account) || !is_array($project) || !is_string($account['id'] ?? null) || !is_string($project['id'] ?? null) || !is_string($role))
            {
                throw new CodegenException("Coho's description of the token is not what this tool reads");
            }
            $name = static fn (array $named): ?string => is_string($named['name'] ?? null) ? $named['name'] : null;
            return [
                'account' => ['id' => $account['id'], 'name' => $name($account)],
                'project' => ['id' => $project['id'], 'name' => $name($project)],
                'role' => $role,
            ];
        }

        $hint = [
            401 => ' Check that it is a current project token, not revoked or expired.',
            403 => ' The account is suspended or closed.',
            404 => " Check the URL: it is Coho's, as `coho status` shows it, not delivery's.",
        ][$status] ?? '';
        $said = str_replace(' Check COHO_TOKEN: it needs read access to the project.', '', Files::failure($response, 'Asking Coho about the token'));
        throw new CodegenException("Coho refused the token. {$said}{$hint}");
    }
}
