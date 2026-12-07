<?php

declare(strict_types=1);

namespace Coho\Tests\Delivery;

use Coho\Delivery\Asset;
use Coho\Delivery\HydratedEntry;
use Coho\Delivery\Hydrator;
use Coho\Delivery\Prose;
use Coho\Tests\Support\Replay;
use PHPUnit\Framework\TestCase;

/**
 * Resolving what a body points at, against the three shapes the portal writes, and leaving
 * everything else, a reference nothing can place included, exactly as it was. The same cases
 * as Coho's other SDKs, because the rule has to be one rule.
 */
final class ProseTest extends TestCase
{
    private const BRIDGE = 'https://assets.test/a/h1/bridge.jpg';

    private const TOUR = 'https://assets.test/a/h2/tour.mp4';

    private const SHEET = 'https://assets.test/a/h3/d.pdf';

    /**
     * @return list<Asset>
     */
    private static function assets(): array
    {
        return [
            new Asset(['id' => 'e1', 'slug' => 'bridge-at-dusk', 'url' => self::BRIDGE]),
            new Asset(['id' => 'e2', 'slug' => 'ring-road', 'url' => self::TOUR]),
            new Asset(['id' => 'e3', 'slug' => 'datasheet-2026', 'url' => self::SHEET]),
        ];
    }

    public function testAnImageAVideoDirectiveAndADownloadLinkEachResolve(): void
    {
        self::assertSame('![A bridge](' . self::BRIDGE . ')', Prose::resolve('![A bridge](asset:bridge-at-dusk)', self::assets()));
        self::assertSame(
            '::video[The tour]{src="' . self::TOUR . '"}',
            Prose::resolve('::video[The tour]{src="asset:ring-road"}', self::assets()),
        );
        self::assertSame('[The datasheet](' . self::SHEET . ')', Prose::resolve('[The datasheet](asset:datasheet-2026)', self::assets()));
    }

    public function testAMarkdownTitleSurvivesAndAnHtmlAttributeResolvesToo(): void
    {
        self::assertSame(
            '![A bridge](' . self::BRIDGE . ' "At dusk")',
            Prose::resolve('![A bridge](asset:bridge-at-dusk "At dusk")', self::assets()),
        );
        self::assertSame('<img src="' . self::BRIDGE . '">', Prose::resolve('<img src="asset:bridge-at-dusk">', self::assets()));
        self::assertSame("<video poster='" . self::BRIDGE . "'>", Prose::resolve("<video poster='asset:bridge-at-dusk'>", self::assets()));
    }

    public function testOnlyAnAttributeThatFetchesAndOnlyWhenTheValueIsTheWholeReference(): void
    {
        // `alt` fetches nothing, and a URL with the text inside it is not a reference. Bare
        // text is not one either, so a body can write about the scheme.
        foreach ([
            '<img alt="asset:bridge-at-dusk">',
            '[x](https://other.test/asset:bridge-at-dusk)',
            'Write asset:bridge-at-dusk to name it.',
        ] as $text)
        {
            self::assertSame($text, Prose::resolve($text, self::assets()));
        }
    }

    public function testAReferenceTheEntryDoesNotCarryIsLeftExactlyAsWritten(): void
    {
        self::assertSame('![Not here](asset:not-here-yet)', Prose::resolve('![Not here](asset:not-here-yet)', self::assets()));
        // An asset with no URL cannot be resolved to either.
        self::assertSame('![A](asset:pending)', Prose::resolve('![A](asset:pending)', [new Asset(['id' => 'e4', 'slug' => 'pending'])]));
    }

    public function testAnEntryResolvesItsProseAgainstItsOwnAssetsAndStaysAsDelivered(): void
    {
        $entry = Hydrator::hydrate(Replay::graph('entry-with-assets'))[0];
        self::assertInstanceOf(HydratedEntry::class, $entry);
        $bridge = $entry->bodyAssets[0]->url;

        self::assertSame("A figure, and the bridge: ![A bridge]({$bridge})", $entry->prose($entry->get('body')));
        self::assertNull($entry->prose(null));
        // The entry as delivered is still the entry as delivered, which is what keeps a
        // resolved body from reaching a write by accident.
        self::assertSame('A figure, and the bridge: ![A bridge](asset:bridge)', $entry->get('body'));
    }

    public function testAnUntypedGraphResolvesEachEntryAgainstTheKeyDeliverySentIt(): void
    {
        $graph = [
            'roots' => ['p2'],
            'entries' => [
                'p2' => ['id' => 'p2', 'slug' => 'page', 'type' => 'article', 'fields' => [
                    'body' => '![A bridge](asset:bridge-at-dusk) ![Cones](asset:cone-field)',
                    'modules' => [['_id' => 'm1', 'note' => 'See [the bridge](asset:bridge-at-dusk).']],
                    '_bodyAssets' => [['slug' => 'bridge-at-dusk', 'url' => self::BRIDGE]],
                ]],
                'p3' => ['id' => 'p3', 'slug' => 'featured', 'type' => 'article', 'fields' => [
                    'body' => '![Cones](asset:cone-field)',
                    '_bodyAssets' => [['slug' => 'cone-field', 'url' => 'https://assets.test/a/h9/cones.png']],
                ]],
                'p4' => ['id' => 'p4', 'slug' => 'plain', 'type' => 'article', 'fields' => ['body' => '![A bridge](asset:bridge-at-dusk)']],
            ],
            'unresolved' => [],
        ];

        $resolved = Prose::resolveGraph($graph)['entries'];

        // Each against its own list: the page cannot place the linked entry's figure.
        self::assertSame('![A bridge](' . self::BRIDGE . ') ![Cones](asset:cone-field)', $resolved['p2']['fields']['body']);
        self::assertSame('See [the bridge](' . self::BRIDGE . ').', $resolved['p2']['fields']['modules'][0]['note']);
        self::assertSame('![Cones](https://assets.test/a/h9/cones.png)', $resolved['p3']['fields']['body']);
        self::assertSame($graph['entries']['p4'], $resolved['p4']);
        // The list itself comes back untouched: the assets are not prose.
        self::assertSame($graph['entries']['p2']['fields']['_bodyAssets'], $resolved['p2']['fields']['_bodyAssets']);
    }

    public function testAReferenceReadsBackAsTheSlugItNames(): void
    {
        self::assertSame('asset:bridge-at-dusk', Prose::reference('bridge-at-dusk'));
        self::assertSame('bridge-at-dusk', Prose::referencedSlug('asset:bridge-at-dusk'));
        self::assertNull(Prose::referencedSlug(self::BRIDGE));
        self::assertNull(Prose::referencedSlug('asset:'));
        self::assertNull(Prose::referencedSlug('asset:not a slug'));
        self::assertNull(Prose::referencedSlug(42));
    }
}
