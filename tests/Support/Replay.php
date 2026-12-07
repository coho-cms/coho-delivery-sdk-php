<?php

declare(strict_types=1);

namespace Coho\Tests\Support;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Assert;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Replays the spec's delivery recordings as a PSR-18 client, so tests check against what the
 * server sends. Answers as the server did, plus `304` for an `If-None-Match` naming the
 * recording's ETag. Each recording's ETag is its name.
 */
final class Replay implements ClientInterface
{
    public const BASE = 'https://delivery.test/v1/projects/p1';

    public const KEY = 'test-key';

    public const OTHER_KEY = 'other-key';

    /** @var list<array{url: string, headers: array<string, string>}> */
    public array $calls = [];

    /** @var array<string, array<string, mixed>> */
    private array $all = [];

    public function __construct()
    {
        foreach (self::names() as $name)
        {
            $this->all[$name] = self::recording($name);
        }
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        $files = glob(self::spec('delivery/recordings/*.json')) ?: [];
        sort($files);
        return array_map(static fn (string $file): string => basename($file, '.json'), $files);
    }

    public static function spec(string $path): string
    {
        return dirname(__DIR__, 2) . '/spec/' . $path;
    }

    /**
     * @return array<string, mixed>
     */
    public static function recording(string $name): array
    {
        return json_decode((string) file_get_contents(self::spec("delivery/recordings/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * A recording's body, as the graph it is.
     *
     * @return array<string, mixed>
     */
    public static function graph(string $name): array
    {
        return self::recording($name)['response']['body'];
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $url = (string) $request->getUri();
        $headers = [];
        foreach ($request->getHeaders() as $name => $values)
        {
            $headers[strtolower($name)] = implode(', ', $values);
        }
        $this->calls[] = ['url' => $url, 'headers' => $headers];
        Assert::assertStringStartsWith(self::BASE, $url, "Not a delivery URL: {$url}");

        $authorization = $headers['authorization'] ?? null;
        $auth = match ($authorization)
        {
            null => 'none',
            'Bearer ' . self::KEY => 'key',
            default => 'other-key',
        };
        $wanted = self::normalize(substr($url, strlen(self::BASE)));
        foreach ($this->all as $name => $recorded)
        {
            if ($recorded['request']['auth'] !== $auth || self::normalize($recorded['request']['path']) !== $wanted)
            {
                continue;
            }
            $response = $recorded['response'];
            $answer = [];
            foreach (['content-type', 'cache-control'] as $header)
            {
                if (isset($response['headers'][$header]))
                {
                    $answer[$header] = $response['headers'][$header];
                }
            }
            $etag = ($response['headers']['etag'] ?? false) ? "\"{$name}\"" : null;
            if ($etag !== null)
            {
                $answer['etag'] = $etag;
            }
            if ($etag !== null && ($headers['if-none-match'] ?? null) === $etag)
            {
                return new Response(304, $answer);
            }
            return new Response($response['status'], $answer, json_encode($response['body'], JSON_THROW_ON_ERROR));
        }
        Assert::fail("Nothing recorded for {$auth} {$wanted}");
    }

    /** The path, and the query in name order and decoded, so equal requests compare equal. */
    private static function normalize(string $pathAndQuery): string
    {
        [$path, $query] = array_pad(explode('?', $pathAndQuery, 2), 2, '');
        $params = $query === '' ? [] : array_map(rawurldecode(...), explode('&', $query));
        sort($params);
        return rawurldecode($path) . '?' . implode('&', $params);
    }
}
