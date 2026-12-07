<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * Turning an `asset:` reference in a body into the file it names.
 *
 * A Markdown or HTML field names an asset by **slug**, `![A bridge](asset:bridge-at-dusk)`,
 * rather than by URL, so the body carries no asset domain, survives being moved between
 * branches, and is seen by everything that counts a file as used. Nothing renders that on
 * its own: Coho records what the prose named in the entry's `bodyAssets`, delivery embeds
 * those assets as it embeds any asset field, and this turns one into the other.
 *
 * It is here rather than in each application because the rule is not obvious and has to
 * match the server's.
 *
 * ## Resolve for showing, and never before a write
 *
 * ⛔ **Never resolve a body you may write back.** A resolved body holds URLs, and saving one
 * destroys the reference the scheme exists to keep: the asset stops counting as used, the
 * link breaks when the file is replaced, and moving the entry to another project carries
 * the old domain with it. That is why resolving is a call you make, {@see Entry::prose()} or
 * one of these, and not something a read does for you.
 *
 * ## What an unresolved reference does
 *
 * A reference to an asset the entry does not carry is **left exactly as written**. That is
 * an asset not merged onto this ref, or a slug typed by hand; an image then falls back to
 * its alt text. Rewriting it to nothing would hide it, and throwing would stop a page over
 * one figure.
 */
final class Prose
{
    /** The scheme a body names an asset by. */
    public const ASSET_SCHEME = 'asset:';

    /** The key delivery sends an entry's prose assets under. */
    public const BODY_ASSETS_FIELD = '_bodyAssets';

    /** A slug's shape, as the server reads one. These must agree. */
    private const SLUG = '[A-Za-z0-9][A-Za-z0-9._-]*';

    /** What a body writes to name the asset with this slug. */
    public static function reference(string $slug): string
    {
        return self::ASSET_SCHEME . $slug;
    }

    /**
     * The slug `$value` references, or null when it is an ordinary URL or anything else. For
     * code that wants to find references rather than replace them.
     */
    public static function referencedSlug(mixed $value): ?string
    {
        if (!is_string($value) || !str_starts_with($value, self::ASSET_SCHEME))
        {
            return null;
        }
        $slug = substr($value, strlen(self::ASSET_SCHEME));
        return preg_match('/^' . self::SLUG . '$/D', $slug) === 1 ? $slug : null;
    }

    /**
     * `$text` with every `asset:` reference `$assets` can place replaced by that asset's URL.
     * A reference to an asset that is not there, or to one with no URL, is left as written.
     *
     * @param iterable<Asset|array<string, mixed>> $assets An entry's `bodyAssets`, or the
     *     `_bodyAssets` of an untyped read.
     */
    public static function resolve(string $text, iterable $assets): string
    {
        if (!str_contains($text, self::ASSET_SCHEME))
        {
            return $text;
        }
        $urls = self::urls($assets);
        if ($urls === [])
        {
            return $text;
        }
        $swap = static fn (array $match): string => isset($urls[$match[2]]) ? $match[1] . $urls[$match[2]] . $match[3] : $match[0];

        // `![alt](asset:slug)` and `[label](asset:slug)`, with Markdown's optional title after
        // it. Bare text is deliberately not a reference, so a body can write about the scheme.
        $target = '/(!?\[[^\]]*\]\(\s*)' . self::ASSET_SCHEME . '(' . self::SLUG . ')(\s*(?:"[^"]*")?\s*\))/';
        // `src`, `href` or `poster` naming an asset: a video directive's attribute in Markdown,
        // or an attribute in an HTML field. Only attributes that fetch something, and only when
        // the whole value is the reference, so `alt="asset:x"` is not mistaken for one.
        $attribute = '/(\b(?:src|href|poster)\s*=\s*["\'])' . self::ASSET_SCHEME . '(' . self::SLUG . ')(["\'])/';

        $resolved = preg_replace_callback($target, $swap, $text) ?? $text;
        return preg_replace_callback($attribute, $swap, $resolved) ?? $resolved;
    }

    /**
     * An untyped read's graph with every `asset:` reference in it resolved: each entry's
     * strings, at any depth, against that entry's own `_bodyAssets`. A linked entry carries
     * its own, so a page does not resolve a linked article's figures against its own list.
     *
     * Hydrated entries are immutable, so theirs are resolved where they are shown, with
     * {@see Entry::prose()}. The result is for rendering, never for saving.
     *
     * @param array<string, mixed> $graph A read's answer, as {@see DeliveryClient} returns it.
     * @return array<string, mixed>
     */
    public static function resolveGraph(array $graph): array
    {
        foreach ($graph['entries'] ?? [] as $id => $entry)
        {
            $fields = $entry['fields'] ?? null;
            $assets = is_array($fields) ? ($fields[self::BODY_ASSETS_FIELD] ?? null) : null;
            if (!is_array($fields) || !is_array($assets) || $assets === [])
            {
                continue;
            }
            foreach ($fields as $name => $value)
            {
                if ($name !== self::BODY_ASSETS_FIELD)
                {
                    $graph['entries'][$id]['fields'][$name] = self::walk($value, $assets);
                }
            }
        }
        return $graph;
    }

    /**
     * @param array<mixed> $assets
     */
    private static function walk(mixed $value, array $assets): mixed
    {
        if (is_string($value))
        {
            return self::resolve($value, $assets);
        }
        if (is_array($value))
        {
            return array_map(static fn (mixed $each): mixed => self::walk($each, $assets), $value);
        }
        return $value;
    }

    /**
     * Slug to URL, for the assets that have both: one with no URL cannot be resolved to.
     *
     * @param iterable<mixed> $assets
     * @return array<string, string>
     */
    private static function urls(iterable $assets): array
    {
        $by = [];
        foreach ($assets as $asset)
        {
            [$slug, $url] = match (true)
            {
                $asset instanceof Asset => [$asset->slug, $asset->url],
                is_array($asset) => [$asset['slug'] ?? null, $asset['url'] ?? null],
                default => [null, null],
            };
            if (is_string($slug) && $slug !== '' && is_string($url) && $url !== '')
            {
                $by[$slug] = $url;
            }
        }
        return $by;
    }
}
