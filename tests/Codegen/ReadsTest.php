<?php

declare(strict_types=1);

namespace Coho\Tests\Codegen;

use Coho\Delivery\Asset;
use Coho\Delivery\ContentConfig;
use Coho\Delivery\Entry;
use Coho\Delivery\Hydrator;
use Coho\Delivery\Issue;
use Coho\Delivery\MountedConfig;
use Coho\Delivery\ReleasedConfig;
use Coho\Delivery\Unresolved;
use Coho\Tests\Support\Answering;
use Coho\Tests\Support\Replay;
use Golden\CliNextBlog;
use Golden\DeliveryFixture;
use Golden\Inheritance;
use Golden\Singletons;
use Golden\Traits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The recordings, read through the code generated for their types: what a project's code does. */
final class ReadsTest extends TestCase
{
    /** @var list<Issue> */
    private array $issues = [];

    private function coho(?string $locale = 'en-US'): DeliveryFixture\Coho
    {
        return new DeliveryFixture\Coho(
            new ContentConfig(new ReleasedConfig('https://delivery.test', 'p1', Replay::KEY), 'v0.0.1', $locale),
            new Replay(),
            null,
            function (Issue $issue): void
            {
                $this->issues[] = $issue;
            },
        );
    }

    /**
     * A recording's graph, hydrated by the generated code.
     *
     * @return list<Entry>
     */
    private function hydrated(string $recording): array
    {
        return Hydrator::hydrate(Replay::graph($recording), DeliveryFixture\Coho::shape(), function (Issue $issue): void
        {
            $this->issues[] = $issue;
        });
    }

    /* TYPED READS */
    /* TYPED READS */
    /* TYPED READS */

    public function testATypedReadReturnsTheTypesClassWithItsReferencesFollowed(): void
    {
        $article = $this->coho()->article->bySlug('chain-1', depth: 1);

        self::assertInstanceOf(DeliveryFixture\Article::class, $article);
        self::assertSame(['chain-1', 'article', 'en-US', 'Chain 1', 101], [$article->slug, $article->type, $article->locale, $article->title, $article->rank]);
        self::assertInstanceOf(DeliveryFixture\Article::class, $article->related[0]);
        self::assertSame('chain-2', $article->related[0]->slug);
        // One link further is beyond the depth asked for, and says so.
        self::assertInstanceOf(Unresolved::class, $article->related[0]->related[0]);
        self::assertSame('depth', $article->related[0]->related[0]->reason);
        self::assertSame([], $this->issues);
    }

    public function testReferencesBecomeTheirTargetsOrStubsThatSayWhy(): void
    {
        $article = $this->coho()->article->bySlug('chain-1', depth: 2);
        self::assertInstanceOf(DeliveryFixture\Article::class, $article);
        $second = $article->related[0];
        self::assertInstanceOf(DeliveryFixture\Article::class, $second);

        // chain-2 links chain-3, and an entry that is not on the ref.
        self::assertSame(['chain-3', 'absent'], array_map(
            static fn (Entry|Unresolved $link): string => $link instanceof Unresolved ? $link->reason : $link->slug,
            $second->related,
        ));
        // chain-3 links back to chain-1, which is still being built: a stub, not a loop.
        $third = $second->related[0];
        self::assertInstanceOf(DeliveryFixture\Article::class, $third);
        self::assertInstanceOf(Unresolved::class, $third->related[0]);
        self::assertSame(['cycle', $article->id], [$third->related[0]->reason, $third->related[0]->id]);
        self::assertSame(['chain-3'], array_map(static fn (DeliveryFixture\Article $each): string => $each->slug, Unresolved::resolved($second->related)));
    }

    public function testAListIsOrderedByASortableFieldAndSaysWhetherMoreFollow(): void
    {
        $page = $this->coho()->article->list(order: '-rank', limit: 3);

        self::assertSame(['chain-3', 'chain-2', 'chain-1'], array_map(static fn (DeliveryFixture\Article $each): string => $each->slug, $page->items));
        self::assertTrue($page->hasMore);
        self::assertCount(3, $page);
        self::assertSame($page->items, iterator_to_array($page));
    }

    public function testAnUntranslatedFieldIsNull(): void
    {
        $titles = [];
        foreach ($this->hydrated('entries-fr') as $entry)
        {
            self::assertInstanceOf(DeliveryFixture\Article::class, $entry);
            $titles[$entry->slug] = $entry->title;
        }

        self::assertNull($titles['chain-1']);
        self::assertNotNull($titles['entry-fr']);
        self::assertSame([], $this->issues);
    }

    public function testAMissingEntryIsNullAndSoIsOneOfAnotherType(): void
    {
        self::assertNull($this->coho(null)->article->bySlug('nope'));
        $coho = $this->coho();
        // A slug is unique per ref, not per type, so a typed read checks what it found.
        self::assertNull($coho->notice->bySlug('chain-1', depth: 1));
        self::assertInstanceOf(DeliveryFixture\Article::class, $coho->bySlug('chain-1', depth: 1));
    }

    #[DataProvider('answers')]
    public function testEveryRecordingReadsThroughTheGeneratedCodeWithoutAnIssue(string $recording): void
    {
        $entries = $this->hydrated($recording);

        self::assertCount(count(Replay::graph($recording)['roots']), $entries);
        self::assertSame([], $this->issues);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function answers(): iterable
    {
        foreach (Replay::names() as $name)
        {
            if (Replay::recording($name)['response']['status'] === 200)
            {
                yield $name => [$name];
            }
        }
    }

    /* ASSETS AND ITEMS */
    /* ASSETS AND ITEMS */
    /* ASSETS AND ITEMS */

    public function testAssetsAreEmbeddedAndAGoneOneIsNullOrLeftOut(): void
    {
        [$figure] = $this->hydrated('entry-with-assets');
        self::assertInstanceOf(DeliveryFixture\Figure::class, $figure);

        self::assertInstanceOf(Asset::class, $figure->image);
        self::assertSame(['bridge', 1600, 'A suspension bridge at dusk'], [$figure->image->slug, $figure->image->file?->width, $figure->image->alt]);
        self::assertStringEndsWith('?w=400&h=300&fit=fill&fx=0.25&fy=0.75', $figure->image->image(400, 300, 'fill'));
        self::assertNull($figure->poster);
        self::assertSame(['bridge', 'logo', 'brochure'], array_map(static fn (Asset $each): ?string => $each->slug, $figure->gallery));
        self::assertFalse($figure->gallery[1]->isImage());
        // The body names its figure by slug, and the entry carries what it named.
        self::assertSame("A figure, and the bridge: ![A bridge]({$figure->image->url})", $figure->prose($figure->body));
    }

    public function testRepeaterItemsAreTheirComponents(): void
    {
        [$figure] = $this->hydrated('entry-with-repeater');
        self::assertInstanceOf(DeliveryFixture\Figure::class, $figure);

        self::assertContainsOnlyInstancesOf(DeliveryFixture\Citation::class, $figure->sources);
        self::assertSame(['citation', 'ASCE', 2022], [$figure->sources[0]->type, $figure->sources[0]->authors, $figure->sources[0]->year]);
        self::assertNull($figure->sources[1]->url);
    }

    public function testLocalizedItemsAndListsAreReadAsTheLocaleHasThem(): void
    {
        [$figure] = $this->hydrated('entry-with-localized-items');
        self::assertInstanceOf(DeliveryFixture\Figure::class, $figure);

        // German has the first step's label and not the second's.
        self::assertSame(['Messen', null], array_map(static fn (DeliveryFixture\Step $step): ?string => $step->label, $figure->steps));
        // None on purpose in this locale: an empty list, which is not "untranslated".
        self::assertSame([], $figure->keywords);
        self::assertSame([3, 5], $figure->sizes);
    }

    public function testItemsInsideItemsAreTypedAtEveryLevel(): void
    {
        [$outline] = $this->hydrated('entry-with-nested-items');
        self::assertInstanceOf(DeliveryFixture\Outline::class, $outline);

        $section = $outline->sections[0];
        self::assertInstanceOf(DeliveryFixture\OutlineSection::class, $section);
        self::assertSame('Plan', $section->heading);
        $point = $section->points[0];
        self::assertSame('Survey', $point->text);
        self::assertSame('Measure', $point->children[0]->text);
        // The third level is only in pt-BR, so it is here, with its text left out.
        self::assertInstanceOf(DeliveryFixture\Point::class, $point->children[0]->children[0]);
        self::assertNull($point->children[0]->children[0]->text);
        self::assertCount(1, $section->notes);
    }

    public function testAnItemsAssetAndReferenceAreEmbeddedAndFollowedAsAnEntrysAre(): void
    {
        [$figure] = $this->hydrated('entry-with-item-links');
        self::assertInstanceOf(DeliveryFixture\Figure::class, $figure);
        [$first, $second] = $figure->steps;

        self::assertSame('bridge', $first->image?->slug);
        self::assertInstanceOf(DeliveryFixture\Article::class, $first->related);
        self::assertSame('chain-1', $first->related->slug);
        self::assertNull($second->image);
        self::assertInstanceOf(Unresolved::class, $second->related);
        self::assertSame('absent', $second->related->reason);
    }

    /* WHAT A TYPE SAYS CANNOT HAPPEN */
    /* WHAT A TYPE SAYS CANNOT HAPPEN */
    /* WHAT A TYPE SAYS CANNOT HAPPEN */

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function graph(string $type, array $fields, string $id = 'e1'): array
    {
        return ['roots' => [$id], 'entries' => [$id => ['id' => $id, 'slug' => "slug-{$id}", 'type' => $type, 'fields' => $fields]], 'unresolved' => []];
    }

    public function testAMissingFieldItsTypeAlwaysHasReadsAsItsEmptyValueAndIsReportedOnceForTheClientsLife(): void
    {
        $coho = new CliNextBlog\Coho(
            new ContentConfig(new MountedConfig('https://delivery.test/v1/projects/p1'), 'prod'),
            new Answering(body: self::graph('tag', [])),
            false,
            function (Issue $issue): void
            {
                $this->issues[] = $issue;
            },
        );

        $tag = $coho->tag->bySlug('slug-e1');
        $coho->tag->bySlug('slug-e1');

        self::assertInstanceOf(CliNextBlog\Tag::class, $tag);
        self::assertSame('', $tag->name);
        self::assertCount(1, $this->issues);
        self::assertSame([Issue::MISSING_FIELD, 'name', "tag 'slug-e1' has no 'name', which its type requires"], [$this->issues[0]->kind, $this->issues[0]->field, $this->issues[0]->message]);
    }

    public function testAValueItsClassRefusesLeavesTheEntryOutAndALinkToItIsAnInvalidStub(): void
    {
        $graph = self::graph('article', ['related' => ['e2']]);
        $graph['entries']['e2'] = ['id' => 'e2', 'slug' => 'broken', 'type' => 'article', 'fields' => ['rank' => 'first']];
        $graph['roots'][] = 'e2';

        $entries = Hydrator::hydrate($graph, DeliveryFixture\Coho::shape(), function (Issue $issue): void
        {
            $this->issues[] = $issue;
        });

        self::assertCount(1, $entries);
        self::assertInstanceOf(DeliveryFixture\Article::class, $entries[0]);
        self::assertInstanceOf(Unresolved::class, $entries[0]->related[0]);
        self::assertSame('invalid', $entries[0]->related[0]->reason);
        self::assertSame([Issue::INVALID_VALUE, 'rank'], [$this->issues[0]->kind, $this->issues[0]->field]);
        self::assertStringEndsWith('does not match its type, and is left out: rank: is not a whole number', $this->issues[0]->message);
    }

    public function testATargetOfATypeTheFieldDoesNotLinkToIsATypeStub(): void
    {
        $graph = self::graph('article', ['related' => ['e2']]);
        $graph['entries']['e2'] = ['id' => 'e2', 'slug' => 'a-notice', 'type' => 'notice', 'fields' => ['priority' => 1, 'message' => 'x']];

        [$article] = Hydrator::hydrate($graph, DeliveryFixture\Coho::shape());

        self::assertInstanceOf(DeliveryFixture\Article::class, $article);
        self::assertEquals(new Unresolved('e2', 'type'), $article->related[0]);
    }

    public function testAnItemOfAComponentTheCodeHasNoClassForIsLeftOutWhereItIsAndReported(): void
    {
        $graph = self::graph('outline', ['sections' => [[
            '_id' => 's1',
            '_type' => 'outlineSection',
            'heading' => 'Plan',
            'points' => [
                ['_id' => 'p1', '_type' => 'point', 'text' => 'Kept', 'children' => [['_id' => 'p2', '_type' => 'diagram']]],
                ['_id' => 'p3', '_type' => 'diagram'],
            ],
        ]]]);

        [$outline] = Hydrator::hydrate($graph, DeliveryFixture\Coho::shape(), function (Issue $issue): void
        {
            $this->issues[] = $issue;
        });

        self::assertInstanceOf(DeliveryFixture\Outline::class, $outline);
        self::assertCount(1, $outline->sections[0]->points);
        self::assertSame([], $outline->sections[0]->points[0]->children);
        self::assertSame(
            [[Issue::UNKNOWN_ITEM, 'sections/0/points/0/children'], [Issue::UNKNOWN_ITEM, 'sections/0/points']],
            array_map(static fn (Issue $issue): array => [$issue->kind, $issue->field], $this->issues),
        );
    }

    public function testWithoutAShapeEntriesAreUntypedAndReferencesStayIds(): void
    {
        [$entry] = Hydrator::hydrate(Replay::graph('entry-by-slug-depth-1'));

        self::assertInstanceOf(\Coho\Delivery\HydratedEntry::class, $entry);
        self::assertSame('Chain 1', $entry->get('title'));
        self::assertSame(['00000000-0000-7000-8000-0000000000c2'], $entry->get('related'));
    }

    /* FAMILIES, TRAITS AND SINGLETONS */
    /* FAMILIES, TRAITS AND SINGLETONS */
    /* FAMILIES, TRAITS AND SINGLETONS */

    public function testABaseTypeReadsItsFamilyAndKeepsEachEntryAsItsOwnType(): void
    {
        $graph = [
            'roots' => ['s1', 'p1', 'l1', 'm1'],
            'entries' => [
                's1' => ['id' => 's1', 'slug' => 'surveys', 'type' => 'servicePage', 'fields' => ['summary' => 'We survey.', 'priceBand' => 'Modest', 'related' => ['p1']]],
                'p1' => ['id' => 'p1', 'slug' => 'retainer', 'type' => 'premiumService', 'fields' => ['summary' => 'On call.', 'sla' => 4, 'blocks' => [
                    ['_id' => 'b1', '_type' => 'textBlock', 'anchor' => 'top'],
                    ['_id' => 'b2', '_type' => 'quoteBlock', 'anchor' => 'said'],
                ]]],
                'l1' => ['id' => 'l1', 'slug' => 'spring', 'type' => 'landingPage', 'fields' => []],
                'm1' => ['id' => 'm1', 'slug' => 'main', 'type' => 'menu', 'fields' => ['items' => ['l1', 's1'], 'featured' => 'l1']],
            ],
            'unresolved' => [],
            'hasMore' => false,
        ];
        $coho = new Inheritance\Coho(new ContentConfig(new MountedConfig('https://delivery.test/v1/projects/p1'), 'prod'), new Answering(body: $graph), false);

        $pages = $coho->page->list()->items;
        self::assertSame(
            [Inheritance\ServicePage::class, Inheritance\PremiumService::class, Inheritance\LandingPage::class],
            array_map(static fn (Inheritance\Page $page): string => $page::class, $pages),
        );
        // A subtype is its base type's class too, and a link to a base type holds a subtype.
        self::assertInstanceOf(Inheritance\ServicePage::class, $pages[1]);
        self::assertInstanceOf(Inheritance\PremiumService::class, $pages[0]->related[0]);
        self::assertSame(4, $pages[1]->sla);
        self::assertSame([Inheritance\TextBlock::class, Inheritance\QuoteBlock::class], array_map(static fn (Inheritance\Block $block): string => $block::class, $pages[1]->blocks));
        // Service pages are premium services too, and never a landing page.
        self::assertCount(2, $coho->servicePage->list());

        $menu = $coho->menu->list()->items[0];
        self::assertSame(['spring', 'surveys'], array_map(static fn (Inheritance\Page $page): string => $page->slug, Unresolved::resolved($menu->items)));
        // `featured` links service pages, and a landing page is not one.
        self::assertEquals(new Unresolved('l1', 'type'), $menu->featured);
    }

    public function testAnEntryOfAnyTypeWithATraitIsOne(): void
    {
        $graph = [
            'roots' => ['a1', 'p1'],
            'entries' => [
                'a1' => ['id' => 'a1', 'slug' => 'news', 'type' => 'article', 'fields' => ['title' => 'News today', 'metaTitle' => 'News', 'publishedAt' => '2026-10-01T09:00:00Z', 'status' => 'live', 'priority' => 2]],
                'p1' => ['id' => 'p1', 'slug' => 'priya', 'type' => 'person', 'fields' => ['fullName' => 'Priya Shah']],
            ],
            'unresolved' => [],
        ];

        [$article, $person] = Hydrator::hydrate($graph, Traits\Coho::shape());

        self::assertInstanceOf(Traits\Seo::class, $article);
        self::assertInstanceOf(Traits\Publishing::class, $article);
        self::assertInstanceOf(Traits\SocialCard::class, $person);
        self::assertNotInstanceOf(Traits\Seo::class, $person);
        self::assertInstanceOf(Traits\Article::class, $article);
        self::assertSame('News', $article->metaTitle);
        self::assertSame('2026-10-01T09:00:00+00:00', $article->publishedAt->format(DATE_ATOM));
        // The same fields, read by code that knows the trait and not the type.
        self::assertSame('News', ThroughTraits::heading($article));
        self::assertSame('2026-10-01T09:00:00+00:00', ThroughTraits::published($article));
        self::assertSame(['News', null], [ThroughTraits::headingOfAny($article), ThroughTraits::headingOfAny($person)]);
    }

    public function testAFieldThatAnEntryDoesNotHaveIsNotSet(): void
    {
        [$person] = Hydrator::hydrate(
            ['roots' => ['p1'], 'entries' => ['p1' => ['id' => 'p1', 'slug' => 'priya', 'type' => 'person', 'fields' => ['fullName' => 'Priya Shah']]], 'unresolved' => []],
            Traits\Coho::shape(),
        );

        self::assertInstanceOf(Traits\Person::class, $person);
        self::assertTrue(isset($person->fullName));
        self::assertFalse(isset($person->metaTitle));
    }

    public function testASingletonIsReadByItsGetterAtItsFixedSlug(): void
    {
        $answering = new Answering(body: self::graph('siteSettings', ['siteName' => 'Field notes']));
        $coho = new Singletons\Coho(new ContentConfig(new MountedConfig('https://delivery.test/v1/projects/p1'), 'prod'), $answering, false);

        $settings = $coho->siteSettings->get();

        self::assertInstanceOf(Singletons\SiteSettings::class, $settings);
        self::assertSame('Field notes', $settings->siteName);
        self::assertSame('https://delivery.test/v1/projects/p1/prod/entries-by-slug/site-settings', $answering->calls[0]['url']);
        // Another type's entry at that slug is not the singleton's.
        self::assertNull($coho->homePage->get());
    }

    public function testTheSourceNamesTheTypeModel(): void
    {
        $source = DeliveryFixture\Coho::source();

        self::assertTrue($source->immutable);
        self::assertStringStartsWith('sha256:', $source->schemaHash);
        self::assertSame(['article', 'figure', 'notice', 'outline'], DeliveryFixture\Coho::CONTENT_TYPES);
    }
}
