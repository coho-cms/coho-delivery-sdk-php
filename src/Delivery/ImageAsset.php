<?php

declare(strict_types=1);

namespace Coho\Delivery;

/**
 * An asset whose field accepts only raster images, so it always has dimensions and resizes
 * at the edge. A field that also accepts SVG, or any image, is an {@see Asset}.
 */
final class ImageAsset extends Asset
{
    public readonly int $width;

    public readonly int $height;

    /**
     * @param array<string, mixed> $data The asset as delivery sent it.
     */
    public function __construct(array $data)
    {
        parent::__construct($data);
        if ($this->imageUrl === null || $this->file?->width === null || $this->file->height === null)
        {
            throw new InvalidValue('', 'an image with no dimensions, or none the edge resizes');
        }
        $this->width = $this->file->width;
        $this->height = $this->file->height;
    }
}
