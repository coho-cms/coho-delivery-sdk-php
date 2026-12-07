<?php

declare(strict_types=1);

namespace Coho\Tests\Delivery;

use Coho\Delivery\Asset;
use Coho\Delivery\ImageAsset;
use Coho\Delivery\InvalidValue;
use PHPUnit\Framework\TestCase;

final class AssetsTest extends TestCase
{
    private const BASE = 'https://assets.test/p1';

    private const PHOTO = [
        'url' => self::BASE . '/a/abc/culvert.png',
        'imageUrl' => self::BASE . '/i/abc/culvert.png',
        'file' => ['filename' => 'culvert.png', 'mediaType' => 'image/png', 'width' => 2000, 'height' => 1000],
        'focalPoint' => ['x' => 0.25, 'y' => 0.333],
        'alt' => 'A culvert under Elm Street',
    ];

    private const PDF = [
        'url' => self::BASE . '/a/def/roundabout-functionality.pdf',
        'file' => ['filename' => 'roundabout-functionality.pdf', 'mediaType' => 'application/pdf', 'byteSize' => 52000],
    ];

    public function testAnImageWithNoOptionsIsItsOriginal(): void
    {
        $photo = new Asset(self::PHOTO);
        self::assertSame($photo->url, $photo->image());
    }

    public function testAResizeGoesToTheImageBaseItsParametersInAFixedOrder(): void
    {
        self::assertSame(
            self::BASE . '/i/abc/culvert.png?w=800&fm=auto&q=80',
            (new Asset(self::PHOTO))->image(quality: 80, format: 'auto', width: 800),
        );
    }

    public function testACropCentresOnTheFocalPointRoundedToTwoDecimals(): void
    {
        $photo = new Asset(self::PHOTO);
        self::assertSame(self::BASE . '/i/abc/culvert.png?w=400&h=400&fit=fill&fx=0.25&fy=0.33', $photo->image(400, 400, 'fill'));
        // A scale keeps the whole image, so it has nothing to centre.
        self::assertSame(self::BASE . '/i/abc/culvert.png?w=400&fit=scale', $photo->image(width: 400, fit: 'scale'));
    }

    public function testAFileThatIsNotARasterImageIsItsOriginalWhateverTheOptions(): void
    {
        $pdf = new Asset(self::PDF);
        self::assertSame($pdf->url, $pdf->image(width: 400));
        self::assertSame($pdf->url, $pdf->srcset());
        self::assertFalse($pdf->isImage());
    }

    public function testAResponsiveSrcsetOffersTheEdgeWidthsFrom640UpToTheOriginal(): void
    {
        $candidates = explode(', ', (new Asset(self::PHOTO))->srcset(format: 'auto'));
        $expected = [];
        foreach (Asset::IMAGE_WIDTHS as $width)
        {
            if ($width >= 640 && $width <= 2000)
            {
                $expected[] = "{$width}w";
            }
        }
        self::assertSame($expected, array_map(static fn (string $each): string => explode(' ', $each)[1], $candidates));
        self::assertSame(self::BASE . '/i/abc/culvert.png?w=640&fm=auto 640w', $candidates[0]);
    }

    public function testGivenWidthsAreSortedAndDeduplicatedAndACropKeepsItsShapeAtEach(): void
    {
        self::assertSame(
            self::BASE . '/i/abc/culvert.png?w=400&h=200&fit=fill&fx=0.25&fy=0.33 400w, '
                . self::BASE . '/i/abc/culvert.png?w=800&h=400&fit=fill&fx=0.25&fy=0.33 800w',
            (new Asset(self::PHOTO))->srcset(widths: [800, 400, 800], width: 400, height: 200, fit: 'fill'),
        );
    }

    public function testAnImageSmallerThanEveryWidthIsOfferedAtItsOwnSize(): void
    {
        $icon = new Asset(['file' => ['width' => 120, 'height' => 120]] + self::PHOTO);
        self::assertSame(self::BASE . '/i/abc/culvert.png?w=120 120w', $icon->srcset());
    }

    public function testDensitiesGive1xAnd2xOfAFixedWidth(): void
    {
        $photo = new Asset(self::PHOTO);
        self::assertSame(
            self::BASE . '/i/abc/culvert.png?w=300 1x, ' . self::BASE . '/i/abc/culvert.png?w=600 2x',
            $photo->srcset(width: 300, densities: [1, 2]),
        );
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('needs a width');
        $photo->srcset(densities: [1, 2]);
    }

    public function testADownloadIsTheOriginalAskedForAsAnAttachment(): void
    {
        $pdf = new Asset(self::PDF);
        self::assertSame("{$pdf->url}?dl=1", $pdf->download());
        self::assertSame('https://assets.test/a?v=1&dl=1', (new Asset(['url' => 'https://assets.test/a?v=1']))->download());
    }

    public function testAnAssetWithNoUrlIsRefusedNotLinkedToNothing(): void
    {
        foreach (['download', 'image'] as $method)
        {
            try
            {
                (new Asset([]))->$method();
                self::fail("{$method} linked to nothing");
            }
            catch (\LogicException $error)
            {
                self::assertStringContainsString('no URL', $error->getMessage());
            }
        }
    }

    public function testAnImageAssetAlwaysHasDimensions(): void
    {
        $image = new ImageAsset(self::PHOTO);
        self::assertSame([2000, 1000], [$image->width, $image->height]);
        $this->expectException(InvalidValue::class);
        new ImageAsset(self::PDF);
    }

    public function testAnAssetSerializesAsDeliverySentIt(): void
    {
        $dumped = json_decode((string) json_encode(new Asset(self::PHOTO)), true);
        self::assertSame(self::BASE . '/i/abc/culvert.png', $dumped['imageUrl']);
        self::assertSame(['x' => 0.25, 'y' => 0.333], $dumped['focalPoint']);
        self::assertSame('image/png', $dumped['file']['mediaType']);
        self::assertArrayNotHasKey('title', $dumped);
    }
}
