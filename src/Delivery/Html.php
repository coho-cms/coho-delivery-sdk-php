<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * An asset as HTML: the attributes of the `img` that shows an image, and of the `a` that
 * links a file. Built from the asset alone, with no request and no credential. Laravel's
 * `<x-coho-image>` and `<x-coho-asset-link>` render these; a template of any other kind can
 * render them with {@see Html::tag()}.
 */
final class Html
{
    /**
     * An image's `img` attributes, or null to render nothing, for a missing image.
     *
     * Given a width, the image is offered at that size and twice it, for high-density
     * screens. Given `$sizes`, it is offered at a range of widths for the browser to choose
     * from. The alt text is the asset's unless one is passed; pass `''` for a decorative image.
     *
     * @param 'scale'|'pad'|'fill'|'crop'|'thumb' $fit
     * @param 'auto'|'avif'|'webp'|'jpg'|'png' $format
     * @param list<int>|null $widths The widths to offer with `$sizes`.
     * @return array<string, string>|null
     */
    public static function image(
        ?Asset $asset,
        ?int $width = null,
        ?int $height = null,
        string $fit = 'scale',
        string $format = 'auto',
        ?int $quality = null,
        ?string $sizes = null,
        ?array $widths = null,
        ?string $alt = null,
    ): ?array
    {
        if ($asset === null)
        {
            return null;
        }

        $natural = $asset->file;
        $shownWidth = $width ?? $natural?->width;
        // Shown at the original's aspect ratio unless a crop sets the shape.
        $shownHeight = $height;
        if ($shownHeight === null && in_array($fit, ['scale', 'pad'], true) && $shownWidth !== null && $natural?->width > 0 && $natural->height !== null)
        {
            $shownHeight = (int) round($shownWidth * $natural->height / $natural->width);
        }

        // Scale is the edge's own default, so it is left out of the URL.
        $urlFit = $fit === 'scale' ? null : $fit;
        $srcset = null;
        if ($asset->isImage())
        {
            if ($sizes !== null)
            {
                $srcset = $asset->srcset($shownWidth, $height, $urlFit, $format, $quality, $widths);
            }
            elseif ($shownWidth !== null)
            {
                $srcset = $asset->srcset($shownWidth, $height, $urlFit, $format, $quality, densities: [1, 2]);
            }
        }

        return array_filter([
            'alt' => $alt ?? $asset->alt ?? '',
            'src' => $asset->image($shownWidth, $height, $urlFit, $format, $quality),
            'srcset' => $srcset,
            'sizes' => $sizes,
            'width' => $shownWidth === null ? null : (string) $shownWidth,
            'height' => $shownHeight === null ? null : (string) $shownHeight,
        ], static fn (?string $value): bool => $value !== null);
    }

    /**
     * A link's `a` attributes, or null to render nothing, for a missing asset or one with no URL.
     *
     * @param bool $download Whether the link downloads the file, under its own name, or opens it.
     * @return array<string, string>|null
     */
    public static function link(?Asset $asset, bool $download = true): ?array
    {
        if ($asset?->url === null)
        {
            return null;
        }
        return array_filter([
            'href' => $download ? $asset->download() : $asset->url,
            // Honoured only on the site's own origin; the edge's dl=1 covers the rest.
            'download' => $download ? ($asset->file->filename ?? '') : null,
            'type' => $asset->file->mediaType ?? null,
        ], static fn (?string $value): bool => $value !== null);
    }

    /** A link's text when the page gives none: the asset's title, or else its filename. */
    public static function linkText(?Asset $asset): string
    {
        return $asset->title ?? $asset->file->filename ?? 'Download';
    }

    /**
     * A tag with these attributes, escaped: `Html::tag('img', Html::image($post->image, 160))`.
     * Null attributes, as for a missing asset, are an empty string. `$text` is escaped too.
     *
     * @param array<string, string>|null $attributes
     */
    public static function tag(string $name, ?array $attributes, ?string $text = null): string
    {
        if ($attributes === null)
        {
            return '';
        }
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $html = "<{$name}";
        foreach ($attributes as $attribute => $value)
        {
            $html .= " {$attribute}=\"{$escape($value)}\"";
        }
        return $text === null ? "{$html}>" : "{$html}>{$escape($text)}</{$name}>";
    }
}
