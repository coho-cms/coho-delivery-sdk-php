<?php

declare(strict_types=1);

namespace Coho\Delivery;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * The delivery API, untyped. Entries come back as the server sends them, as arrays:
 *
 *     ['roots' => [id, …], 'entries' => [id => ['id', 'slug', 'type', 'locale'?, 'fields']], 'unresolved' => [id => reason]]
 *
 * and a list adds `hasMore`. `warnings`, when present, says what the response could not give
 * in full, such as an asset field whose asset is gone.
 *
 * Keeps a private cache of responses, following `Cache-Control` and `ETag`. Private is what
 * makes it allowed: the client holds the key, so it may keep keyed responses that a shared
 * cache must not. A tag named directly is `immutable` for a year and is fetched once. An
 * environment is fresh for its short `max-age`, then revalidated with `If-None-Match`, which
 * costs a `304` rather than a body when nothing was promoted. A preview is never cached.
 */
final class DeliveryClient
{
    /** How long a stale answer is kept for the sake of its ETag, in seconds: a `304` then saves its body. */
    private const REVALIDATE_FOR = 86400;

    /**
     * What to check, for the refusals whose answer is deliberately vague. A credential for
     * another project is answered exactly as a project that does not exist, so that one
     * customer's cannot confirm another's project; and each side serves only its own refs.
     */
    private const HINTS = [
        'released' => [
            'PROJECT_NOT_FOUND' => ' Check that the key was issued for this project.',
            'REF_NOT_FOUND' => ' Delivery serves tags and the environments pointing at them; read a branch, or dev, with a project token.',
        ],
        'preview' => [
            'PROJECT_NOT_FOUND' => ' Check that the token was issued for this project, and that the account is the one it belongs to.',
            'REF_NOT_FOUND' => ' A preview reads branches, and environments pointing at one such as dev; a release is read from delivery, with a key.',
        ],
    ];

    private readonly string $base;

    private readonly ?string $credential;

    private readonly bool $preview;

    private readonly ClientInterface $http;

    private readonly ?CacheInterface $cache;

    /** @var \Closure(): float */
    private readonly \Closure $clock;

    /**
     * @param ClientInterface|null $http Any PSR-18 client, to set timeouts, proxies or
     *     middleware. Guzzle, with a 10 second timeout, when none is given.
     * @param CacheInterface|false|null $cache Any PSR-16 cache, such as Laravel's, so answers
     *     outlive the request. Null keeps them in this process's memory; false keeps none.
     * @param (\Closure(): float)|null $clock The time, in seconds since the epoch. The system's when none is given.
     */
    public function __construct(
        DeliveryConfig $config,
        ?ClientInterface $http = null,
        CacheInterface|false|null $cache = null,
        ?\Closure $clock = null,
    )
    {
        $this->base = $config->baseUrl();
        $this->credential = $config->credential();
        $this->preview = $config->isPreview();
        $this->http = $http ?? new Client(['timeout' => 10, 'connect_timeout' => 5, 'http_errors' => false]);
        $this->cache = match (true)
        {
            $this->preview, $cache === false => null,
            $cache === null => new ArrayCache(),
            default => $cache,
        };
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    /**
     * A page of entries on `$ref`, in the order `$order` asks for, or by id. `$order` is a
     * sortable field of `$type`, prefixed `-` for descending, and needs `$type`.
     *
     * @return array<string, mixed>
     */
    public function entries(
        string $ref,
        ?string $type = null,
        ?string $order = null,
        ?int $limit = null,
        ?int $offset = null,
        ?int $depth = null,
        ?string $locale = null,
    ): array
    {
        return $this->get(self::at($ref) . '/entries', [
            'type' => $type,
            'order' => $order,
            'limit' => $limit,
            'offset' => $offset,
            'depth' => $depth,
            'locale' => $locale,
        ]);
    }

    /**
     * One entry by id, or null if it is not on `$ref`.
     *
     * @return array<string, mixed>|null
     */
    public function entry(string $ref, string $id, ?int $depth = null, ?string $locale = null): ?array
    {
        return $this->one(self::at($ref) . '/entries/' . rawurlencode($id), ['depth' => $depth, 'locale' => $locale]);
    }

    /**
     * One entry by slug, or null if it is not on `$ref`.
     *
     * @return array<string, mixed>|null
     */
    public function entryBySlug(string $ref, string $slug, ?int $depth = null, ?string $locale = null): ?array
    {
        return $this->one(self::at($ref) . '/entries-by-slug/' . rawurlencode($slug), ['depth' => $depth, 'locale' => $locale]);
    }

    /**
     * Several entries by id, at most 100. An id not on `$ref` is reported as `absent`.
     *
     * @param list<string> $ids
     * @return array<string, mixed>
     */
    public function entriesById(string $ref, array $ids, ?int $depth = null, ?string $locale = null): array
    {
        if ($ids === [])
        {
            return ['roots' => [], 'entries' => [], 'unresolved' => []];
        }
        return $this->get(self::at($ref) . '/entries-by-id', ['ids' => implode(',', $ids), 'depth' => $depth, 'locale' => $locale]);
    }

    /**
     * A single read, whose refusal for a missing entry is a null, not an error.
     *
     * @param array<string, string|int|null> $query
     * @return array<string, mixed>|null
     */
    private function one(string $path, array $query): ?array
    {
        try
        {
            return $this->get($path, $query);
        }
        catch (DeliveryException $error)
        {
            if ($error->errorCode === 'ENTRY_NOT_FOUND')
            {
                return null;
            }
            throw $error;
        }
    }

    /**
     * @param array<string, string|int|null> $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query): array
    {
        $url = $this->base . $path . self::queryString($query);
        $key = $this->cacheKey($url);
        $cached = $this->cached($key);
        $now = ($this->clock)();
        if ($cached !== null && $cached['freshUntil'] > $now)
        {
            return self::parse($cached['body'], 200);
        }

        $headers = ['Accept' => 'application/json'];
        if ($this->credential !== null)
        {
            $headers['Authorization'] = 'Bearer ' . $this->credential;
        }
        if ($cached !== null && $cached['etag'] !== null)
        {
            $headers['If-None-Match'] = $cached['etag'];
        }

        try
        {
            $response = $this->http->sendRequest(new Request('GET', $url, $headers));
        }
        catch (ClientExceptionInterface $error)
        {
            throw new DeliveryException(0, 'UNREACHABLE', 'Coho could not be reached: ' . $error->getMessage(), null, $error);
        }

        $status = $response->getStatusCode();
        if ($status === 304 && $cached !== null)
        {
            $this->remember($key, $cached['body'], $response, $cached['etag']);
            return self::parse($cached['body'], 200);
        }
        if ($status < 200 || $status >= 300)
        {
            throw $this->refusal($response);
        }

        $body = (string) $response->getBody();
        $parsed = self::parse($body, $status);
        $this->remember($key, $body, $response, null);
        return $parsed;
    }

    /**
     * Each read parses its own copy of the body, so no caller can change another's.
     *
     * @return array<string, mixed>
     */
    private static function parse(string $body, int $status): array
    {
        $parsed = json_decode($body, true);
        if (!is_array($parsed))
        {
            throw new DeliveryException($status, 'UNEXPECTED_RESPONSE', "Delivery answered {$status} with a body that is not JSON");
        }
        return $parsed;
    }

    /**
     * The key is part of what a cached answer is for, so two clients sharing one cache with
     * different credentials never read each other's.
     */
    private function cacheKey(string $url): string
    {
        return 'coho.' . hash('sha256', ($this->credential ?? '') . "\n" . $url);
    }

    /**
     * @return array{body: string, etag: string|null, freshUntil: float}|null
     */
    private function cached(string $key): ?array
    {
        $held = $this->cache?->get($key);
        if (!is_array($held) || !is_string($held['body'] ?? null) || !is_numeric($held['freshUntil'] ?? null))
        {
            return null;
        }
        $etag = $held['etag'] ?? null;
        return ['body' => $held['body'], 'etag' => is_string($etag) ? $etag : null, 'freshUntil' => (float) $held['freshUntil']];
    }

    private function remember(string $key, string $body, ResponseInterface $response, ?string $previousEtag): void
    {
        if ($this->cache === null)
        {
            return;
        }
        $now = ($this->clock)();
        $until = self::freshUntil($response->getHeaderLine('Cache-Control'), $now);
        $etag = $response->getHeaderLine('ETag') !== '' ? $response->getHeaderLine('ETag') : $previousEtag;
        // Nothing to gain from keeping a body that can neither be served nor revalidated.
        if ($until === null || ($until <= $now && $etag === null))
        {
            $this->cache->delete($key);
            return;
        }
        $keep = (int) ceil($until - $now) + ($etag !== null ? self::REVALIDATE_FOR : 0);
        $this->cache->set($key, ['body' => $body, 'etag' => $etag, 'freshUntil' => $until], $keep);
    }

    /**
     * Until when a response may be used without asking, from its `Cache-Control`, or null
     * when it must not be stored at all. A response that makes no claim is stale at once, so
     * it is only ever reused after a `304`.
     */
    public static function freshUntil(?string $cacheControl, float $now): ?float
    {
        $noStore = false;
        $noCache = false;
        $maxAge = null;
        foreach (explode(',', $cacheControl ?? '') as $directive)
        {
            [$name, $value] = array_pad(explode('=', strtolower(trim($directive)), 2), 2, '');
            if ($name === 'no-store')
            {
                $noStore = true;
            }
            elseif ($name === 'no-cache')
            {
                $noCache = true;
            }
            elseif ($name === 'max-age' && ctype_digit($value))
            {
                $maxAge = (int) $value;
            }
        }
        if ($noStore)
        {
            return null;
        }
        if ($noCache || $maxAge === null)
        {
            return $now;
        }
        return $now + $maxAge;
    }

    private function refusal(ResponseInterface $response): DeliveryException
    {
        $status = $response->getStatusCode();
        $problem = self::problemOf($response);
        if ($problem === null)
        {
            return new DeliveryException($status, 'UNEXPECTED_RESPONSE', "Delivery answered {$status} with no problem document");
        }
        $code = $problem['code'];
        $detail = $problem['detail'] ?? null;
        $title = $problem['title'] ?? null;
        $text = rtrim(is_string($detail) && $detail !== '' ? $detail : (is_string($title) ? $title : ''), '.');
        $hint = self::HINTS[$this->preview ? 'preview' : 'released'][$code] ?? '';
        return new DeliveryException($status, $code, "{$code}: {$text}.{$hint}", $problem);
    }

    /**
     * @return (array<string, mixed>&array{code: string})|null
     */
    private static function problemOf(ResponseInterface $response): ?array
    {
        // Read either JSON type. The contract says `application/problem+json`, and servers
        // before 2026-10-13 labelled problems `application/json`.
        if (!str_contains($response->getHeaderLine('Content-Type'), 'json'))
        {
            return null;
        }
        $body = json_decode((string) $response->getBody(), true);
        return is_array($body) && is_string($body['code'] ?? null) ? $body : null;
    }

    private static function at(string $ref): string
    {
        return '/' . rawurlencode($ref);
    }

    /**
     * Parameters in name order, whatever order the caller gave, so two call sites asking the
     * same question share one URL, and so one cache entry here and one at any edge. Commas
     * are left readable: `ids` is a comma-separated list.
     *
     * @param array<string, string|int|null> $query
     */
    private static function queryString(array $query): string
    {
        ksort($query);
        $parts = [];
        foreach ($query as $name => $value)
        {
            if ($value !== null)
            {
                $parts[] = $name . '=' . str_replace('%2C', ',', rawurlencode((string) $value));
            }
        }
        return $parts === [] ? '' : '?' . implode('&', $parts);
    }
}
