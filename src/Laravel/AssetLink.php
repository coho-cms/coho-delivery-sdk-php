<?php

declare(strict_types=1);

namespace Coho\Laravel;

use Coho\Delivery\Asset;
use Coho\Delivery\Html;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;

/**
 * `<x-coho-asset-link :asset="$file" />`: a link to a file, which downloads it under its
 * own name. Its text is the asset's title, or its filename, unless the tag has content.
 * `:download="false"` opens the file instead. A missing asset renders nothing.
 */
final class AssetLink extends Component
{
    public function __construct(
        public ?Asset $asset = null,
        public bool $download = true,
    )
    {
    }

    public function markup(ComponentAttributeBag $attributes): ?ComponentAttributeBag
    {
        $built = Html::link($this->asset, $this->download);
        // Escaped here: the bag prints its values as they are.
        return $built === null ? null : new ComponentAttributeBag(array_map('e', $built) + $attributes->getAttributes());
    }

    public function text(): string
    {
        return Html::linkText($this->asset);
    }

    public function render(): string
    {
        return '@if ($built = $markup($attributes))<a {{ $built }}>{{ $slot->isNotEmpty() ? $slot : $text() }}</a>@endif';
    }
}
