<?php

declare(strict_types=1);

namespace Coho\Laravel;

use Coho\Delivery\ContentConfig;
use Coho\Delivery\Env;
use Coho\Delivery\Issue;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Coho in a Laravel app. Discovered by itself; nothing to register.
 *
 * It binds the {@see ContentConfig} the app's `COHO_*` variables describe, and the client
 * `coho-codegen generate` wrote, so a controller asks for it by type:
 *
 *     public function show(Coho $coho, string $slug)
 *
 * The client reads through the app's cache, so delivery's answers outlive the request, and
 * reports anything odd about an entry to the app's log.
 */
final class CohoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2) . '/config/coho.php', 'coho');

        $this->app->singleton(ContentConfig::class, static function (Application $app): ContentConfig
        {
            // From config, not the environment: once an app caches its config, env() is empty.
            $config = (array) $app->make('config')->get('coho', []);
            return Env::config([
                'COHO_PROJECT' => $config['project'] ?? null,
                'COHO_REF' => $config['ref'] ?? null,
                'COHO_LOCALE' => $config['locale'] ?? null,
                'COHO_DELIVERY_URL' => $config['delivery_url'] ?? null,
                'COHO_DELIVERY_KEY' => $config['delivery_key'] ?? null,
                'COHO_PREVIEW_TOKEN' => $config['preview_token'] ?? null,
                'COHO_URL' => $config['url'] ?? null,
                'COHO_ACCOUNT' => $config['account'] ?? null,
            ]);
        });

        // The app's cache, as the client takes one: false for none.
        $this->app->bind('coho.cache', static function (Application $app): CacheInterface|false
        {
            $store = $app->make('config')->get('coho.cache_store');
            if ($store === false || $store === 'false' || $store === 'none')
            {
                return false;
            }
            return $app->make('cache')->store(is_string($store) && $store !== '' ? $store : null);
        });

        // One instance for the life of the app, which under Octane or a queue worker is many
        // requests: it reports each odd entry once, and holds nothing of any one request.
        $client = $this->app->make('config')->get('coho.client');
        if (is_string($client) && $client !== '')
        {
            $this->app->singleton($client, static function (Application $app) use ($client): object
            {
                if (!class_exists($client))
                {
                    throw new \RuntimeException(
                        "Coho: there is no {$client}. Run vendor/bin/coho-codegen generate, or name your generated client in config/coho.php."
                    );
                }
                return new $client(
                    $app->make(ContentConfig::class),
                    // The app's own PSR-18 client where it binds one, such as a fake in a test.
                    $app->bound(ClientInterface::class) ? $app->make(ClientInterface::class) : null,
                    $app->make('coho.cache'),
                    static function (Issue $issue) use ($app): void
                    {
                        $app->make('log')->warning("[coho] {$issue->message}", ['kind' => $issue->kind, 'entry' => $issue->id, 'field' => $issue->field]);
                    },
                );
            });
        }
    }

    public function boot(): void
    {
        // <x-coho-image> and <x-coho-asset-link>, for any view.
        $this->loadViewComponentsAs('coho', [Image::class, AssetLink::class]);

        if ($this->app->runningInConsole())
        {
            $this->publishes([dirname(__DIR__, 2) . '/config/coho.php' => $this->app->configPath('coho.php')], 'coho-config');
        }
    }
}
