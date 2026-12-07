<?php

declare(strict_types=1);

namespace Coho\Laravel;

use Coho\Delivery\Asset;
use Coho\Delivery\Html;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;

/**
 * `<x-coho-image :src="$post->image" width="160" height="120" fit="fill" />`: an image,
 * resized by Coho's CDN. It renders an `img` whose URLs come from the asset, at the width
 * given and twice it for high-density screens, or at a range of widths with `sizes`.
 * A missing image renders nothing. Any other attribute, such as `class`, goes on the `img`.
 */
final class Image extends Component
{
    /**
     * @param 'scale'|'pad'|'fill'|'crop'|'thumb' $fit
     * @param 'auto'|'avif'|'webp'|'jpg'|'png' $format
     * @param list<int>|null $widths
     */
    public function __construct(
        public ?Asset $src = null,
        public int|string|null $width = null,
        public int|string|null $height = null,
        public string $fit = 'scale',
        public string $format = 'auto',
        public int|string|null $quality = null,
        public ?string $sizes = null,
        public ?array $widths = null,
        public ?string $alt = null,
    )
    {
    }

    /** The `img`'s attributes: the page's win over the defaults, and lose to what the asset builds. */
    public function markup(ComponentAttributeBag $attributes): ?ComponentAttributeBag
    {
        $number = static fn (int|string|null $value): ?int => $value === null || $value === '' ? null : (int) $value;
        $built = Html::image(
            $this->src,
            $number($this->width),
            $number($this->height),
            strtolower($this->fit),
            strtolower($this->format),
            $number($this->quality),
            $this->sizes,
            $this->widths,
            $this->alt,
        );
        if ($built === null)
        {
            return null;
        }
        // The bag prints its values as they are: the page's were escaped when Blade compiled the
        // tag, and these come from content, so they are escaped here.
        return new ComponentAttributeBag(array_map('e', $built) + $attributes->getAttributes() + ['loading' => 'lazy', 'decoding' => 'async']);
    }

    public function render(): string
    {
        // A fixed template: nothing from the content is ever compiled as Blade.
        return '@if ($built = $markup($attributes))<img {{ $built }}>@endif';
    }
}
