<?php

declare(strict_types=1);

namespace Coho\Delivery;

/** The bytes behind an asset, as the server sniffed them. */
final class AssetFile implements \JsonSerializable
{
    public readonly ?string $filename;

    public readonly ?string $mediaType;

    public readonly ?int $byteSize;

    /** Raster images only, as is `height`. */
    public readonly ?int $width;

    public readonly ?int $height;

    /**
     * @param array<string, mixed> $data The file as delivery sent it.
     */
    public function __construct(array $data)
    {
        $this->filename = is_string($data['filename'] ?? null) ? $data['filename'] : null;
        $this->mediaType = is_string($data['mediaType'] ?? null) ? $data['mediaType'] : null;
        $this->byteSize = is_int($data['byteSize'] ?? null) ? $data['byteSize'] : null;
        $this->width = is_int($data['width'] ?? null) ? $data['width'] : null;
        $this->height = is_int($data['height'] ?? null) ? $data['height'] : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return array_filter([
            'mediaType' => $this->mediaType,
            'byteSize' => $this->byteSize,
            'width' => $this->width,
            'height' => $this->height,
            'filename' => $this->filename,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
