<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * An asset, as delivery embeds it in the entry that links it, and its URLs: an image resized
 * on request, a set of widths for `srcset`, and a file to download. Built from what the
 * asset carries, with no request and no secret.
 *
 * The edge serves an asset two ways: `url`, the original bytes of any file, and for raster
 * images only `imageUrl`, which resizes on request from query parameters. The edge
 * normalizes what it is sent, snapping widths up to {@see Asset::IMAGE_WIDTHS}, so these only
 * spell the request; they never resize.
 *
 * An asset is as public as its URL, drafts included, and deleting it does not stop its URL
 * working.
 */
class Asset implements \JsonSerializable
{
    /** The widths the edge serves. A requested width snaps up to the next one. */
    public const IMAGE_WIDTHS = [
        16, 32, 48, 64, 96, 128, 192, 256, 320, 384, 480, 640, 750, 828, 960, 1080, 1200, 1440,
        1600, 1920, 2048, 2560, 3840,
    ];

    /** The media types an {@see ImageAsset} can be: the raster images the edge resizes. */
    public const RASTER_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'image/heic'];

    /** The asset's id: what the entry's field links. */
    public readonly ?string $id;

    /**
     * The asset's slug, since delivery 2.3.0. What prose names it by: a Markdown or HTML
     * field writes `asset:<slug>`, and a page resolving one matches it against this.
     */
    public readonly ?string $slug;

    /** The original bytes, from the asset CDN. */
    public readonly ?string $url;

    /** Raster images only: the base that resizes on request. Use {@see Asset::image()} to build a URL. */
    public readonly ?string $imageUrl;

    public readonly ?AssetFile $file;

    /** Where a crop centres, as fractions of the width and height. */
    public readonly ?FocalPoint $focalPoint;

    public readonly ?string $title;

    public readonly ?string $alt;

    /**
     * @param array<string, mixed> $data The asset as delivery sent it.
     */
    public function __construct(array $data)
    {
        $text = static fn (string $name): ?string => is_string($data[$name] ?? null) ? $data[$name] : null;
        $this->id = $text('id');
        $this->slug = $text('slug');
        $this->url = $text('url');
        $this->imageUrl = $text('imageUrl');
        $this->title = $text('title');
        $this->alt = $text('alt');
        $this->file = is_array($data['file'] ?? null) ? new AssetFile($data['file']) : null;
        $focal = $data['focalPoint'] ?? null;
        $this->focalPoint = is_array($focal) && is_numeric($focal['x'] ?? null) && is_numeric($focal['y'] ?? null)
            ? new FocalPoint((float) $focal['x'], (float) $focal['y'])
            : null;
    }

    /** Whether the edge resizes it: a raster image. */
    public function isImage(): bool
    {
        return $this->imageUrl !== null;
    }

    /**
     * The asset's URL, resized when asked. A file that is not a raster image, such as an SVG
     * or a PDF, has no resizing, so its original is returned whatever the options.
     *
     * There is no background colour. A `pad` is filled, and a `jpg` flattened, with a colour
     * the deployment sets rather than one a URL carries, so one image does not have millions
     * of cache keys anyone could walk.
     *
     * @param 'scale'|'pad'|'fill'|'crop'|'thumb'|null $fit `scale`, the default, keeps the
     *     aspect ratio; `fill` crops to exactly the width and height around the focal point,
     *     as `crop` and `thumb` do; `pad` fits the image inside them and fills the rest.
     * @param 'auto'|'avif'|'webp'|'jpg'|'png'|null $format `auto` lets the edge pick AVIF,
     *     WebP or JPEG from what the browser accepts.
     * @param int|null $quality 1 to 100, which the edge rounds to a multiple of 5; its default is 75.
     */
    public function image(
        ?int $width = null,
        ?int $height = null,
        ?string $fit = null,
        ?string $format = null,
        ?int $quality = null,
    ): string
    {
        $query = $this->imageQuery($width, $height, $fit, $format, $quality);
        if ($query === '' || $this->imageUrl === null)
        {
            return $this->original();
        }
        return "{$this->imageUrl}?{$query}";
    }

    /**
     * A `srcset` for the asset: `url 640w, url 750w, …` for a responsive image, or
     * `url 1x, url 2x` with `$densities` for one shown at a fixed `$width`. Widths beyond the
     * original are left out, since the edge never enlarges. A file that is not a raster
     * image has one candidate, its original.
     *
     * @param 'scale'|'pad'|'fill'|'crop'|'thumb'|null $fit
     * @param 'auto'|'avif'|'webp'|'jpg'|'png'|null $format
     * @param list<int>|null $widths The widths to offer; from 640 up when none are given.
     * @param list<int|float>|null $densities
     */
    public function srcset(
        ?int $width = null,
        ?int $height = null,
        ?string $fit = null,
        ?string $format = null,
        ?int $quality = null,
        ?array $widths = null,
        ?array $densities = null,
    ): string
    {
        if ($this->imageUrl === null)
        {
            return $this->original();
        }

        $ratio = $width !== null && $height !== null ? $height / $width : null;
        $at = fn (int $each): string => $this->image(
            $each,
            $ratio !== null ? (int) round($each * $ratio) : null,
            $fit,
            $format,
            $quality,
        );

        if ($densities !== null)
        {
            if ($width === null)
            {
                throw new \InvalidArgumentException('srcset with densities needs a width');
            }
            return implode(', ', array_map(
                static fn (int|float $density): string => $at((int) round($width * $density)) . ' ' . self::plain($density) . 'x',
                $densities,
            ));
        }

        $largest = $this->file?->width;
        $offered = array_values(array_unique(array_filter(
            $widths ?? array_values(array_filter(self::IMAGE_WIDTHS, static fn (int $each): bool => $each >= 640)),
            static fn (int $each): bool => $largest === null || $each <= $largest,
        )));
        sort($offered);
        // An image smaller than every width offered is still offered, at its own size.
        if ($offered === [] && $largest !== null)
        {
            $offered = [$largest];
        }
        return implode(', ', array_map(static fn (int $each): string => "{$at($each)} {$each}w", $offered));
    }

    /**
     * A URL that downloads the asset rather than opening it: the original, with `dl=1` asking
     * the edge to send it as an attachment under its filename. A browser ignores the
     * `download` attribute on a link to another origin, which the asset CDN is, so the edge
     * has to say it.
     */
    public function download(): string
    {
        $url = $this->original();
        return $url . (str_contains($url, '?') ? '&' : '?') . 'dl=1';
    }

    /**
     * The asset as delivery sent it.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return array_filter([
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'alt' => $this->alt,
            'focalPoint' => $this->focalPoint === null ? null : ['x' => $this->focalPoint->x, 'y' => $this->focalPoint->y],
            'file' => $this->file?->jsonSerialize(),
            'url' => $this->url,
            'imageUrl' => $this->imageUrl,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /** The query the edge resizes from, in a fixed order, so equal options make equal URLs. */
    private function imageQuery(?int $width, ?int $height, ?string $fit, ?string $format, ?int $quality): string
    {
        $params = ['w' => $width, 'h' => $height, 'fit' => $fit, 'fm' => $format, 'q' => $quality];
        // The edge cannot look the focal point up, so a crop is told where to centre.
        if ($this->focalPoint !== null && in_array($fit, ['fill', 'crop', 'thumb'], true))
        {
            $params['fx'] = self::plain(round($this->focalPoint->x * 100) / 100);
            $params['fy'] = self::plain(round($this->focalPoint->y * 100) / 100);
        }
        $parts = [];
        foreach ($params as $name => $value)
        {
            if ($value !== null)
            {
                $parts[] = $name . '=' . rawurlencode((string) $value);
            }
        }
        return implode('&', $parts);
    }

    private function original(): string
    {
        if ($this->url === null)
        {
            throw new \LogicException('This asset has no URL: the deployment serving it has no asset CDN');
        }
        return $this->url;
    }

    /** `2` for 2.0, and `1.5` for 1.5. */
    private static function plain(int|float $value): string
    {
        return $value == (int) $value ? (string) (int) $value : (string) $value;
    }
}
