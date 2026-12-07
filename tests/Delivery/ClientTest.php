<?php

declare(strict_types=1);

namespace Coho\Tests\Delivery;

use Coho\Delivery\DeliveryClient;
use Coho\Delivery\DeliveryException;
use Coho\Delivery\MountedConfig;
use Coho\Delivery\PreviewConfig;
use Coho\Delivery\ReleasedConfig;
use Coho\Tests\Support\Answering;
use Coho\Tests\Support\Replay;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    private const TOKEN = 'coho_pt_aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /* REQUESTS */
    /* REQUESTS */
    /* REQUESTS */

    public function testRequestsGoToTheContractsPathsWithTheKeyInAHeaderAndTheParametersInNameOrder(): void
    {
        $answering = new Answering();
        $client = new DeliveryClient(new ReleasedConfig('https://delivery.test/', 'p1', 'secret'), $answering, false);

        $client->entries('v1.0.0', type: 'article', order: '-rank', limit: 3, locale: 'en-US');
        $client->entryBySlug('release/1', 'a b');
        $client->entriesById('prod', ['id-2', 'id-1'], depth: 1);

        self::assertSame([
            'https://delivery.test/v1/projects/p1/v1.0.0/entries?limit=3&locale=en-US&order=-rank&type=article',
            'https://delivery.test/v1/projects/p1/release%2F1/entries-by-slug/a%20b',
            'https://delivery.test/v1/projects/p1/prod/entries-by-id?depth=1&ids=id-2,id-1',
        ], array_column($answering->calls, 'url'));
        foreach ($answering->calls as $call)
        {
            self::assertSame('Bearer secret', $call['headers']['authorization']);
            self::assertStringNotContainsString('secret', $call['url']);
        }
    }

    public function testABaseUrlReplacesTheUrlAndProjectForMountsTheyCannotExpress(): void
    {
        $answering = new Answering();
        $client = new DeliveryClient(new MountedConfig('https://proxy.test/coho/v1/projects/p1/'), $answering, false);

        $client->entries('prod');

        self::assertSame('https://proxy.test/coho/v1/projects/p1/prod/entries', $answering->calls[0]['url']);
        self::assertArrayNotHasKey('authorization', $answering->calls[0]['headers']);
    }

    public function testNoIdsAsksNothing(): void
    {
        $answering = new Answering();
        $client = new DeliveryClient(new ReleasedConfig('https://delivery.test', 'p1'), $answering);

        self::assertSame(['roots' => [], 'entries' => [], 'unresolved' => []], $client->entriesById('prod', []));
        self::assertSame([], $answering->calls);
    }

    public function testAConfigNeverPrintsItsCredential(): void
    {
        self::assertStringNotContainsString('secret', print_r(new ReleasedConfig('https://delivery.test', 'p1', 'secret'), true));
        self::assertStringNotContainsString('secret', print_r(new MountedConfig('https://delivery.test/v1/projects/p1', 'secret'), true));
        self::assertStringNotContainsString(self::TOKEN, print_r(new PreviewConfig('https://coho.test', 'acme', 'p1', self::TOKEN), true));
    }

    /* PREVIEWS */
    /* PREVIEWS */
    /* PREVIEWS */

    public function testAPreviewReadsThroughCohosPreviewMountWithTheTokenInAHeader(): void
    {
        $answering = new Answering(headers: ['content-type' => 'application/json', 'cache-control' => 'no-cache']);
        $client = new DeliveryClient(new PreviewConfig('https://coho.test/', 'acme', 'p1', self::TOKEN), $answering);

        $client->entries('dev', type: 'article', locale: 'en-US');
        $client->entryBySlug('feature/x', 'hello');

        self::assertSame([
            'https://coho.test/api/v1/accounts/acme/projects/p1/preview/dev/entries?locale=en-US&type=article',
            'https://coho.test/api/v1/accounts/acme/projects/p1/preview/feature%2Fx/entries-by-slug/hello',
        ], array_column($answering->calls, 'url'));
        foreach ($answering->calls as $call)
        {
            self::assertSame('Bearer ' . self::TOKEN, $call['headers']['authorization']);
            self::assertStringNotContainsString(self::TOKEN, $call['url']);
        }
    }

    public function testAPreviewIsNeverAnsweredFromTheCacheEvenOneThatSaysItMayBe(): void
    {
        $answering = new Answering(headers: ['content-type' => 'application/json', 'cache-control' => 'max-age=600', 'etag' => '"a"']);
        $client = new DeliveryClient(new PreviewConfig('https://coho.test', 'acme', 'p1', self::TOKEN), $answering);

        $client->entries('dev');
        $client->entries('dev');

        self::assertCount(2, $answering->calls);
        self::assertArrayNotHasKey('if-none-match', $answering->calls[1]['headers']);
    }

    public function testAPreviewTakesAProjectToken(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('starting coho_pt_');
        new PreviewConfig('https://coho.test', 'acme', 'p1', 'eyJhbGciOi');
    }

    /* REPLAYED */
    /* REPLAYED */
    /* REPLAYED */

    private static function released(Replay $replay, ?string $key = Replay::KEY, ?\Closure $clock = null): DeliveryClient
    {
        return new DeliveryClient(new ReleasedConfig('https://delivery.test', 'p1', $key), $replay, null, $clock);
    }

    public function testReadsReturnTheGraphAsDeliverySentIt(): void
    {
        $client = self::released(new Replay());

        self::assertSame(Replay::graph('entry-by-slug-depth-1'), $client->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US'));
        $page = $client->entries('v0.0.1', type: 'article', order: '-rank', limit: 3, locale: 'en-US');
        self::assertSame(Replay::graph('entries-ordered'), $page);
        self::assertTrue($page['hasMore']);
    }

    public function testAMissingEntryIsNullNotAnError(): void
    {
        self::assertNull(self::released(new Replay())->entryBySlug('v0.0.1', 'nope'));
    }

    public function testEveryRefusalCarriesItsCodeAndStatus(): void
    {
        $replay = new Replay();
        foreach (Replay::names() as $name)
        {
            $recorded = Replay::recording($name);
            $status = $recorded['response']['status'];
            if ($status < 400 || $recorded['response']['body']['code'] === 'ENTRY_NOT_FOUND')
            {
                continue;
            }
            $key = match ($recorded['request']['auth'])
            {
                'none' => null,
                'key' => Replay::KEY,
                default => Replay::OTHER_KEY,
            };
            [$path, $query] = array_pad(explode('?', $recorded['request']['path'], 2), 2, '');
            $mounted = new DeliveryClient(new MountedConfig(Replay::BASE, $key), $replay, false);
            try
            {
                // The recorded path, asked through the untyped read it belongs to.
                self::ask($mounted, $path, $query);
                self::fail("{$name} was not refused");
            }
            catch (DeliveryException $error)
            {
                self::assertSame($recorded['response']['body']['code'], $error->errorCode, $name);
                self::assertSame($status, $error->status, $name);
                self::assertSame($recorded['response']['body'], $error->problem, $name);
                self::assertStringStartsWith($error->errorCode . ': ', $error->getMessage());
            }
        }
    }

    private static function ask(DeliveryClient $client, string $path, string $query): void
    {
        parse_str($query, $params);
        $parts = explode('/', ltrim($path, '/'));
        $ref = rawurldecode($parts[0]);
        $depth = isset($params['depth']) ? (int) $params['depth'] : null;
        $locale = $params['locale'] ?? null;
        match ($parts[1])
        {
            'entries' => isset($parts[2])
                ? $client->entry($ref, rawurldecode($parts[2]), $depth, $locale)
                : $client->entries($ref, $params['type'] ?? null, $params['order'] ?? null, isset($params['limit']) ? (int) $params['limit'] : null, null, $depth, $locale),
            'entries-by-slug' => $client->entryBySlug($ref, rawurldecode($parts[2]), $depth, $locale),
            'entries-by-id' => $client->entriesById($ref, explode(',', $params['ids']), $depth, $locale),
        };
    }

    public function testARefDeliveryDoesNotServeSaysToPreviewIt(): void
    {
        $recorded = Replay::recording('ref-not-found');
        $ref = rawurldecode(explode('/', ltrim($recorded['request']['path'], '/'))[0]);
        try
        {
            self::released(new Replay())->entries($ref);
            self::fail('The ref was served');
        }
        catch (DeliveryException $error)
        {
            self::assertSame('REF_NOT_FOUND', $error->errorCode);
            self::assertStringContainsString('with a project token', $error->getMessage());
        }
    }

    public function testAnAnswerThatIsNotAProblemDocumentIsUnexpected(): void
    {
        $proxy = new Answering(502, '<html>Bad gateway</html>', ['content-type' => 'text/html']);
        try
        {
            (new DeliveryClient(new ReleasedConfig('https://delivery.test', 'p1'), $proxy))->entries('prod');
            self::fail('The error page was read');
        }
        catch (DeliveryException $error)
        {
            self::assertSame('UNEXPECTED_RESPONSE', $error->errorCode);
            self::assertSame(502, $error->status);
        }

        $page = new Answering(200, '<html>Welcome</html>', ['content-type' => 'text/html']);
        try
        {
            (new DeliveryClient(new ReleasedConfig('https://delivery.test', 'p1'), $page))->entries('prod');
            self::fail('The page was read');
        }
        catch (DeliveryException $error)
        {
            self::assertSame('UNEXPECTED_RESPONSE', $error->errorCode);
        }
    }

    /* CACHING */
    /* CACHING */
    /* CACHING */

    public function testATagIsFetchedOnce(): void
    {
        $replay = new Replay();
        $client = self::released($replay);

        $first = $client->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');
        $second = $client->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');

        self::assertSame($first, $second);
        self::assertCount(1, $replay->calls);
    }

    public function testAStaleAnswerIsRevalidatedAndA304ReusesIt(): void
    {
        $replay = new Replay();
        $now = 1_800_000_000.0;
        $client = self::released($replay, clock: static function () use (&$now): float
        {
            return $now;
        });
        $client->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');

        // A year and a day later, the tag's answer is stale, so the client asks again.
        $now += 366 * 24 * 3600;
        $again = $client->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');

        self::assertSame(Replay::graph('entry-by-slug-depth-1'), $again);
        self::assertSame('"entry-by-slug-depth-1"', $replay->calls[1]['headers']['if-none-match']);
    }

    public function testNoCacheTurnsTheCacheOff(): void
    {
        $replay = new Replay();
        $client = new DeliveryClient(new ReleasedConfig('https://delivery.test', 'p1', Replay::KEY), $replay, false);

        $client->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');
        $client->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');

        self::assertCount(2, $replay->calls);
    }

    public function testACacheSharedBetweenClientsOutlivesEachAndNeverCrossesCredentials(): void
    {
        $cache = new \Coho\Delivery\ArrayCache();
        $replay = new Replay();
        $config = new ReleasedConfig('https://delivery.test', 'p1', Replay::KEY);

        (new DeliveryClient($config, $replay, $cache))->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');
        (new DeliveryClient($config, $replay, $cache))->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');
        self::assertCount(1, $replay->calls);

        // Another credential asks for itself: what the first key was given is not its to read.
        $other = new Answering();
        (new DeliveryClient(new ReleasedConfig('https://delivery.test', 'p1', 'another'), $other, $cache))
            ->entryBySlug('v0.0.1', 'chain-1', depth: 1, locale: 'en-US');
        self::assertCount(1, $other->calls);
    }

    public function testFreshUntilFollowsCacheControl(): void
    {
        self::assertNull(DeliveryClient::freshUntil('no-store', 100));
        self::assertSame(100.0, DeliveryClient::freshUntil('no-cache, max-age=60', 100));
        self::assertSame(100.0, DeliveryClient::freshUntil(null, 100));
        self::assertSame(160.0, DeliveryClient::freshUntil('private, max-age=60', 100));
    }
}
