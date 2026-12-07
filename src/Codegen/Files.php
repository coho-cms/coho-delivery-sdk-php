<?php

declare(strict_types=1);

namespace Coho\Codegen;

use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

/** What the generator reads and writes: the type model from Coho, and the generated code on disk. */
final class Files
{
    /**
     * Fetches the type model for the configured ref and writes it to `$path` as it arrived,
     * so the committed file is exactly what the server sent.
     *
     * The server's ETag is the SHA-256 of the body, and the file is the body, so the file's
     * own hash asks whether anything changed; an unchanged model costs a `304`. A model this
     * generator cannot read is refused before anything is written.
     *
     * @return array{changed: bool, model: array<string, mixed>}
     */
    public static function pull(Config $config, string $path, #[\SensitiveParameter] string $token, ClientInterface $http): array
    {
        if (!$config->url || !$config->account || !$config->project || !$config->ref)
        {
            throw new CodegenException('pull needs url, account, project and ref in the config');
        }
        $endpoint = rtrim($config->url, '/') . '/api/v1/accounts/' . rawurlencode($config->account) . '/projects/'
            . rawurlencode($config->project) . '/refs/' . rawurlencode($config->ref) . '/type-model';

        $existing = is_file($path) ? (string) file_get_contents($path) : null;
        $headers = ['Accept' => 'application/json', 'Authorization' => "Bearer {$token}"];
        if ($existing !== null)
        {
            $headers['If-None-Match'] = '"' . hash('sha256', $existing) . '"';
        }

        $response = self::send($http, $endpoint, $headers, $config->url);
        if ($response->getStatusCode() === 304 && $existing !== null)
        {
            return ['changed' => false, 'model' => TypeModel::parse($existing, $path)];
        }
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300)
        {
            throw new CodegenException(self::failure($response, 'Pulling the type model'));
        }

        $body = (string) $response->getBody();
        $model = TypeModel::parse($body, $endpoint);

        // Written beside the file and renamed over it, so a failure never leaves half a model.
        if (!is_dir(dirname($path)))
        {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents("{$path}.tmp", $body);
        rename("{$path}.tmp", $path);
        return ['changed' => true, 'model' => $model];
    }

    /**
     * @param array<string, string> $headers
     */
    public static function send(ClientInterface $http, string $url, array $headers, string $origin): ResponseInterface
    {
        try
        {
            return $http->sendRequest(new Request('GET', $url, $headers));
        }
        catch (ClientExceptionInterface $error)
        {
            throw new CodegenException("Cannot reach Coho at {$origin}: {$error->getMessage()}");
        }
    }

    /**
     * Writes `$files` into `$outDir`, and removes the files an earlier run generated that
     * this one does not, so a type taken off the ref takes its file with it. A file without
     * the generated header is never removed.
     *
     * @param list<GeneratedFile> $files
     */
    public static function write(array $files, string $outDir): void
    {
        if (!is_dir($outDir))
        {
            mkdir($outDir, 0777, true);
        }
        $names = [];
        foreach ($files as $file)
        {
            $names[$file->path] = true;
            file_put_contents("{$outDir}/{$file->path}", $file->contents);
        }
        foreach (self::phpFiles($outDir) as $name)
        {
            if (!isset($names[$name]) && str_starts_with((string) file_get_contents("{$outDir}/{$name}"), Generator::GENERATED_MARK))
            {
                unlink("{$outDir}/{$name}");
            }
        }
    }

    /**
     * How `$outDir` differs from `$files`: each file missing or different, and each generated
     * file there that nothing generates. Empty when the generated code is up to date.
     *
     * A file of your own in the directory is left alone, as `write` leaves it: only files
     * with the generated header are the generator's to account for.
     *
     * @param list<GeneratedFile> $files
     * @return list<string>
     */
    public static function drift(array $files, string $outDir): array
    {
        $problems = [];
        $names = [];
        foreach ($files as $file)
        {
            $names[$file->path] = true;
            $path = "{$outDir}/{$file->path}";
            if (!is_file($path))
            {
                $problems[] = "{$file->path} is missing";
            }
            elseif (file_get_contents($path) !== $file->contents)
            {
                $problems[] = "{$file->path} differs from what the type model generates";
            }
        }
        foreach (self::phpFiles($outDir) as $name)
        {
            if (!isset($names[$name]) && str_starts_with((string) file_get_contents("{$outDir}/{$name}"), Generator::GENERATED_MARK))
            {
                $problems[] = "{$name} is in the output directory, but nothing generates it";
            }
        }
        return $problems;
    }

    public static function failure(ResponseInterface $response, string $doing): string
    {
        $detail = '';
        $problem = json_decode((string) $response->getBody(), true);
        if (is_array($problem))
        {
            $parts = array_filter([$problem['code'] ?? null, $problem['detail'] ?? $problem['title'] ?? null], is_string(...));
            $detail = implode(': ', $parts);
        }
        $status = $response->getStatusCode();
        $hint = in_array($status, [401, 403], true) ? ' Check COHO_TOKEN: it needs read access to the project.' : '';
        return "{$doing} failed with {$status}" . ($detail !== '' ? " ({$detail})" : '') . ".{$hint}";
    }

    /**
     * @return list<string>
     */
    private static function phpFiles(string $outDir): array
    {
        if (!is_dir($outDir))
        {
            return [];
        }
        $names = array_values(array_filter(
            scandir($outDir) ?: [],
            static fn (string $name): bool => str_ends_with($name, '.php') && is_file("{$outDir}/{$name}"),
        ));
        sort($names, SORT_STRING);
        return $names;
    }
}
