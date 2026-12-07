<?php

declare(strict_types=1);

namespace Coho\Tests\Delivery;

use Coho\Delivery\Asset;
use Coho\Delivery\Html;
use PHPUnit\Framework\TestCase;

final class HtmlTest extends TestCase
{
    private static function image(): Asset
    {
        return new Asset([
            'id' => 'a1',
            'url' => 'https://assets.test/p/o/h/roundabout.png',
            'imageUrl' => 'https://assets.test/p/i/h/roundabout.png',
            'title' => 'Roundabout "anatomy"',
            'alt' => 'A <single-lane> roundabout',
            'focalPoint' => ['x' => 0.5, 'y' => 0.52],
            'file' => ['filename' => 'roundabout.png', 'mediaType' => 'image/png', 'byteSize' => 10, 'width' => 1600, 'height' => 1200],
        ]);
    }

    private static function pdf(): Asset
    {
        return new Asset([
            'id' => 'a2',
            'url' => 'https://assets.test/p/o/h/guide.pdf',
            'title' => 'How a roundabout works',
            'file' => ['filename' => 'guide.pdf', 'mediaType' => 'application/pdf', 'byteSize' => 10],
        ]);
    }

    public function testACroppedImageIsOfferedAtItsSizeAndTwiceItAroundTheFocalPoint(): void
    {
        $img = Html::image(self::image(), 160, 120, 'fill');

        self::assertSame([
            'alt' => 'A <single-lane> roundabout',
            'src' => 'https://assets.test/p/i/h/roundabout.png?w=160&h=120&fit=fill&fm=auto&fx=0.5&fy=0.52',
            'srcset' => 'https://assets.test/p/i/h/roundabout.png?w=160&h=120&fit=fill&fm=auto&fx=0.5&fy=0.52 1x, '
                . 'https://assets.test/p/i/h/roundabout.png?w=320&h=240&fit=fill&fm=auto&fx=0.5&fy=0.52 2x',
            'width' => '160',
            'height' => '120',
        ], $img);
    }

    public function testAScaledImageKeepsItsShapeAndLeavesTheFitOutOfTheUrl(): void
    {
        $img = Html::image(self::image(), 400);

        self::assertNotNull($img);
        self::assertSame('https://assets.test/p/i/h/roundabout.png?w=400&fm=auto', $img['src']);
        self::assertSame(['400', '300'], [$img['width'], $img['height']]);
    }

    public function testSizesOffersARangeOfWidthsNoWiderThanTheOriginal(): void
    {
        $img = Html::image(self::image(), sizes: '100vw', widths: [640, 1200, 2048]);

        self::assertNotNull($img);
        self::assertSame('100vw', $img['sizes']);
        self::assertStringEndsWith('?w=1200&fm=auto 1200w', $img['srcset']);
        self::assertStringNotContainsString('2048w', $img['srcset']);
    }

    public function testAltCanBeOverriddenAndAMissingImageIsNothing(): void
    {
        self::assertSame('', Html::image(self::image(), 100, alt: '')['alt'] ?? null);
        self::assertNull(Html::image(null, 100));
        self::assertSame('', Html::tag('img', Html::image(null)));
    }

    public function testALinkDownloadsTheFileUnderItsNameOrOpensIt(): void
    {
        self::assertSame(
            ['href' => 'https://assets.test/p/o/h/guide.pdf?dl=1', 'download' => 'guide.pdf', 'type' => 'application/pdf'],
            Html::link(self::pdf()),
        );
        self::assertSame(
            ['href' => 'https://assets.test/p/o/h/guide.pdf', 'type' => 'application/pdf'],
            Html::link(self::pdf(), download: false),
        );
        self::assertNull(Html::link(null));
        self::assertSame('How a roundabout works', Html::linkText(self::pdf()));
        self::assertSame('Download', Html::linkText(null));
    }

    public function testATagEscapesItsAttributesAndItsText(): void
    {
        self::assertSame(
            '<img alt="A &lt;single-lane&gt; roundabout" src="https://assets.test/p/i/h/roundabout.png?w=16&amp;fm=auto">',
            Html::tag('img', array_intersect_key((array) Html::image(self::image(), 16), ['alt' => 1, 'src' => 1])),
        );
        self::assertSame(
            '<a href="https://assets.test/p/o/h/guide.pdf" type="application/pdf">Roundabout &quot;anatomy&quot;</a>',
            Html::tag('a', Html::link(self::pdf(), false), Html::linkText(self::image())),
        );
    }
}
