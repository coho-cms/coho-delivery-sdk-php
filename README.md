# coho-delivery-sdk-php

Read content from [Coho CMS](https://coho-cms.com) in PHP: the delivery client, typed reads
of your own content types, and the generator that writes them. One Composer package,
`coho-cms/delivery-sdk`, with a service provider for Laravel.

```bash
composer require coho-cms/delivery-sdk
```

PHP 8.3 or later. The [Laravel blog starter](https://github.com/coho-cms/coho-samples/tree/HEAD/php/laravel-blog-starter)
is a working site built on it.

> **Delivery, not management.** This package reads published and preview content with a
> delivery key or a project token, and cannot change anything. Authoring, branching and
> releasing are the `coho` CLI's and the management SDK's, which take a person's credential
> and belong in tools and CI, never in a website.

## Generate your types

`coho-codegen` turns your project's content types into PHP classes: a class per content
type, with a typed property per field, and a `Coho` client with a reader per type.

```bash
vendor/bin/coho-codegen init --url https://api.coho-cms.com --ref v1.0.0
vendor/bin/coho-codegen pull
vendor/bin/coho-codegen generate
```

`init` asks for a project token (`coho token create --role viewer`), asks Coho which
account and project it is for, and writes them to `coho.config.json`, and the token to
`.env` as `COHO_TOKEN`. `pull` fetches the type model for the ref into `coho-ir.json`, and
`generate` writes the PHP. Commit all three: the config, the type model, and the generated
code. `coho-codegen check` fails when the code is not what the type model generates, which
is a check for CI.

```json
{
  "url": "https://api.coho-cms.com",
  "account": "your-account-id",
  "project": "your-project-id",
  "ref": "v1.0.0",
  "typeModel": "coho-ir.json",
  "outDir": "app/Content",
  "namespace": "App\\Content"
}
```

`outDir` and `namespace` go together: the directory your autoloader maps the namespace to.
In a Laravel app, `app/Content` is `App\Content` already.

## Read your content

```php
use App\Content\Coho;
use App\Content\TeamMember;
use Coho\Delivery\Env;

$coho = new Coho(Env::config(getenv()));

// Newest first. Depth 1 brings each post's author and tags in the same request.
$posts = $coho->blogPost->list(order: '-publishedAt', depth: 1);
foreach ($posts as $post)
{
    echo $post->title, ' · ', $post->publishedAt->format('F j, Y'), "\n";
    if ($post->author instanceof TeamMember)
    {
        echo '  by ', $post->author->fullName, "\n";
    }
}

$post = $coho->blogPost->bySlug('elm-street-drainage', depth: 1);   // null when there is none
```

What a read gives you:

- **Typed, immutable objects.** Every field is a `readonly` property of its kind: `string`,
  `int`, `float`, `bool`, `DateTimeImmutable`, a list, an `Asset`. A field that can be
  absent, such as a localized one with no translation in the locale, is nullable.
- **References as their targets.** A reference is the entry it links, or an `Unresolved`
  saying why it is not here: `depth` beyond what you asked for, `absent` from the ref,
  `cycle`, `type`, or `invalid`. Check with `instanceof`; `Unresolved::resolved($post->tags)`
  is the tags that are here.
- **Repeater items as their components**, at every level, with an item of a component your
  code was generated before left out and reported.
- **Type inheritance as class inheritance.** A type that extends another extends its class,
  and a read of a base type returns each entry as its own type.
- **Traits as interfaces**, so a function that takes a `Seo` takes an entry of any type
  with the trait. PHPStan checks the fields it reads, as it does an entry's own.
- **Singletons** by one getter: `$coho->siteSettings->get()`.

Something about an entry that its type says cannot happen, such as a required field an old
entry lacks, is reported to `onIssue` and never thrown, so one odd entry does not take a
page down.

### Where it reads from

`Env::config()` reads the variables every Coho SDK reads, so a deployment chooses what an
app reads without a code change:

| Variable | |
|---|---|
| `COHO_PROJECT`, `COHO_REF` | Always. The ref is a tag or an environment, or with a preview token, a branch or `dev` |
| `COHO_LOCALE` | Optional |
| `COHO_DELIVERY_URL`, `COHO_DELIVERY_KEY` | Released content, from delivery. The key may be left out for a public environment |
| `COHO_PREVIEW_TOKEN`, `COHO_URL`, `COHO_ACCOUNT` | Unreleased content, live through Coho: a project token, Coho's URL, and the project's account |

Or build one in code: `new ContentConfig(new ReleasedConfig($url, $project, $key), 'prod', 'en-US')`.

### Caching

The client follows delivery's `Cache-Control` and `ETag`: a tag is fetched once, and an
environment is revalidated when its short freshness runs out, which costs a `304` rather
than a body when nothing was promoted. A preview is never cached.

A PHP process usually lives for one request, so pass any PSR-16 cache to keep answers
between requests: `new Coho($config, cache: $cache)`. Without one they are kept in memory,
for the life of the process; `cache: false` keeps none. Pass any PSR-18 client as `http` to
set timeouts or a proxy.

### Images and files

An asset field is an `Asset`, with its URLs built from what it carries:

```php
$post->heroImage?->image(width: 800, format: 'auto');            // resized at the edge
$post->heroImage?->srcset(format: 'auto');                        // "… 640w, … 750w, …"
$post->heroImage?->srcset(width: 300, densities: [1, 2]);         // "… 1x, … 2x"
$post->datasheet?->download();                                    // sent as an attachment
```

A Markdown or HTML field names an asset by slug, `![A bridge](asset:bridge-at-dusk)`.
`$post->prose($post->body)` is the body with each reference replaced by its asset's URL:
what to hand a renderer. It is for showing, never for saving.

## Laravel

The service provider is discovered by itself. Set the `COHO_*` variables in `.env`, generate
into `app/Content`, and ask for the client by type:

```php
use App\Content\Coho;

final class PostController
{
    public function show(Coho $coho, string $slug)
    {
        $post = $coho->blogPost->bySlug($slug, depth: 1) ?? abort(404);
        return view('posts.show', ['post' => $post]);
    }
}
```

The client reads through the app's cache store and reports issues to the app's log.
`php artisan vendor:publish --tag=coho-config` publishes `config/coho.php`, to name another
cache store, or a client generated into another namespace.

Where the app binds a `Psr\Http\Client\ClientInterface`, the client reads through it. A test
binds a fake, and the pages are tested with no network:
`$this->app->instance(ClientInterface::class, $fake)`.

### Images and downloads

Two Blade components are registered with the provider. `<x-coho-image>` shows an image
resized by Coho's CDN, at the size given and twice it for high-density screens, cropped
around the asset's focal point. `<x-coho-asset-link>` links to a file, which downloads
under its own name. Both build their URLs from the asset an entry embeds, so they make no
request, and a missing asset renders nothing:

```blade
<x-coho-image :src="$post->image" width="800" height="200" fit="fill" class="hero" />

<x-coho-asset-link :asset="$file" />
```

Outside Laravel, `Coho\Delivery\Html` builds the same attributes for any template:
`Html::tag('img', Html::image($post->image, 800, 200, 'fill'))`.

## Webhooks

```php
use Coho\Delivery\WebhookException;
use Coho\Delivery\Webhooks;

try
{
    $event = Webhooks::verify($request->getContent(), $request->headers->all(), $secret);
}
catch (WebhookException $refused)
{
    abort(400);
}
```

Pass the body exactly as it was received, and both secrets while one is being rotated.

## Without generated types

`DeliveryClient` is the delivery API as it is, answering arrays; `ContentClient` hydrates
them with no shape, as `HydratedEntry`s whose fields are untyped and whose references stay
ids. Generated code is built on both.

## Development

PHP 8.3 or later, and Composer.

```bash
composer install
composer test
composer analyse
```

`spec/` is a copy of [coho-sdk-spec](https://github.com/coho-cms/coho-sdk-spec): recorded
delivery responses, type model fixtures and webhook signatures, produced by the Coho
server. The tests run against it, so this package agrees with the server and with Coho's
other SDKs. Don't edit it by hand.

`tests/Codegen/Expected` holds what the generator writes for each type model fixture. The
tests compare the generator's output with it byte for byte and read the recordings through
it, and PHPStan analyses it, so generated code is checked on every change. After changing
the generator, rewrite it and review the diff:

```bash
composer expected
```

## License

Apache-2.0
