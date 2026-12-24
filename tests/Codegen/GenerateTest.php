<?php

declare(strict_types=1);

namespace Coho\Tests\Codegen;

use Coho\Codegen\CodegenException;
use Coho\Codegen\Generated;
use Coho\Codegen\Generator;
use Coho\Codegen\TypeModel;
use Coho\Tests\Support\Replay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GenerateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtures(): iterable
    {
        foreach (glob(Replay::spec('type-model/fixtures/*.json')) ?: [] as $file)
        {
            $name = basename($file, '.json');
            yield $name => [$file, str_replace(' ', '', ucwords(str_replace('-', ' ', $name)))];
        }
    }

    /* THE FIXTURES */
    /* THE FIXTURES */
    /* THE FIXTURES */

    #[DataProvider('fixtures')]
    public function testEachFixtureGeneratesWhatIsCommitted(string $file, string $pascal): void
    {
        $generated = Generator::generate(TypeModel::readFile($file), "Golden\\{$pascal}");
        $expected = __DIR__ . "/Expected/{$pascal}";

        foreach ($generated->files as $each)
        {
            self::assertFileExists("{$expected}/{$each->path}", 'Run composer expected, and review the diff');
            self::assertSame(file_get_contents("{$expected}/{$each->path}"), $each->contents, "{$pascal}/{$each->path}: run composer expected, and review the diff");
        }
        self::assertSame(
            array_map(static fn ($each): string => $each->path, $generated->files),
            array_values(array_intersect(array_map(static fn ($each): string => $each->path, $generated->files), scandir($expected) ?: [])),
        );
        self::assertCount(count($generated->files), glob("{$expected}/*.php") ?: []);
    }

    public function testGenerationIsAPureFunctionOfTheModel(): void
    {
        $model = TypeModel::readFile(Replay::spec('type-model/fixtures/cli-next-blog.json'));
        // The same types, listed in another order.
        $shuffled = $model;
        $shuffled['types'] = array_reverse($model['types'], true);

        self::assertEquals(Generator::generate($model, 'Acme\Content'), Generator::generate($shuffled, 'Acme\Content'));
    }

    /* NAMES */
    /* NAMES */
    /* NAMES */

    /**
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed> $more
     * @return array<string, mixed>
     */
    private static function model(array $fields, array $more = [], string $slug = 'thing'): array
    {
        return [
            'irVersion' => '1.8',
            'source' => ['project' => 'p1', 'ref' => 'v1.0.0', 'immutable' => true, 'schemaHash' => 'sha256:0'],
            'types' => [$slug => ['slug' => $slug, 'name' => 'Thing', 'version' => '1', 'fields' => $fields] + $more],
        ];
    }

    /**
     * @param array<string, mixed> $more
     * @return array<string, mixed>
     */
    private static function field(string $id, string $kind, array $more = []): array
    {
        return $more + ['id' => $id, 'name' => $id, 'kind' => $kind, 'presence' => 'maybe', 'required' => false, 'localized' => false, 'sortable' => false];
    }

    private static function file(Generated $generated, string $path): string
    {
        foreach ($generated->files as $each)
        {
            if ($each->path === $path)
            {
                return $each->contents;
            }
        }
        self::fail("Nothing generated {$path}");
    }

    public function testAFieldNamedLikeASystemValueGetsAnUnderscoreAndKeepsItsId(): void
    {
        $thing = self::file(Generator::generate(self::model([self::field('slug', 'text'), self::field('type', 'text')]), 'Acme'), 'Thing.php');

        self::assertStringContainsString('public readonly ?string $slug_;', $thing);
        self::assertStringContainsString("\$this->slug_ = \$values->textOrNull('slug');", $thing);
        self::assertStringContainsString("\$this->type_ = \$values->textOrNull('type');", $thing);
    }

    public function testATypeNamedLikePhpOrTheGeneratedCodeGetsEntryAfterIt(): void
    {
        foreach (['list' => 'ListEntry', 'coho' => 'CohoEntry', 'string' => 'StringEntry'] as $slug => $class)
        {
            $generated = Generator::generate(self::model([], [], $slug), 'Acme');
            self::assertStringContainsString("final class {$class} extends Runtime\\Entry", self::file($generated, "{$class}.php"));
            self::assertStringContainsString("is named {$class}", $generated->warnings[0]);
        }
    }

    public function testATypeReadLikeAMemberOfTheClientIsReadWithTypeAfterIt(): void
    {
        $generated = Generator::generate(self::model([], [], 'content'), 'Acme');

        self::assertStringContainsString("\$this->contentType = \$this->content->type('content', Content::class);", self::file($generated, 'Coho.php'));
        self::assertStringContainsString('$coho->contentType', $generated->warnings[0]);
    }

    public function testATraitSaysWhatHasIt(): void
    {
        $trait = static fn (string $slug): array => ['slug' => $slug, 'name' => $slug, 'version' => '1', 'fields' => [self::field('anchor', 'text')]];
        $model = self::model([self::field('anchor', 'text')], ['traits' => ['onEntries', 'onBoth']]);
        $model['components'] = ['block' => ['slug' => 'block', 'name' => 'Block', 'version' => '1', 'fields' => [self::field('anchor', 'text')], 'traits' => ['onItems', 'onBoth']]];
        $model['traits'] = array_map($trait, ['onEntries' => 'onEntries', 'onItems' => 'onItems', 'onBoth' => 'onBoth', 'onNothing' => 'onNothing']);

        $generated = Generator::generate($model, 'Acme');

        foreach (['OnEntries' => 'Entry', 'OnItems' => 'Item', 'OnBoth' => 'Fields', 'OnNothing' => 'Fields'] as $name => $holder)
        {
            self::assertStringContainsString(" * @phpstan-require-extends Runtime\\{$holder}\n */\ninterface {$name}\n", self::file($generated, "{$name}.php"));
        }
    }

    public function testTwoTypesOneClassAreRefused(): void
    {
        $model = self::model([]);
        $model['types']['Thing'] = ['slug' => 'Thing', 'name' => 'Other', 'version' => '1', 'fields' => []];

        $this->expectException(CodegenException::class);
        $this->expectExceptionMessage('would both be the class Thing');
        Generator::generate($model, 'Acme');
    }

    public function testANamespaceThatIsNotOneIsRefused(): void
    {
        $this->expectException(CodegenException::class);
        $this->expectExceptionMessage('is not a PHP namespace');
        Generator::generate(self::model([]), 'acme content');
    }

    /* KINDS */
    /* KINDS */
    /* KINDS */

    public function testAnUnknownKindIsUntypedWithAWarningNeverAFailure(): void
    {
        $generated = Generator::generate(self::model([self::field('where', 'geopoint')]), 'Acme');

        self::assertStringContainsString('public readonly mixed $where;', self::file($generated, 'Thing.php'));
        self::assertStringContainsString("thing.where is a 'geopoint'", $generated->warnings[0]);
    }

    public function testAListIsAListOfItsItemsKindAndEmptyWhenAbsent(): void
    {
        $thing = self::file(Generator::generate(self::model([
            self::field('names', 'list', ['item' => 'text']),
            self::field('sizes', 'list', ['item' => 'integer', 'presence' => 'always']),
            self::field('dates', 'list', ['item' => 'datetime']),
        ]), 'Acme'), 'Thing.php');

        self::assertStringContainsString("     * @var list<string>\n     */\n    public readonly array \$names;", $thing);
        self::assertStringContainsString("\$this->names = \$values->texts('names');", $thing);
        self::assertStringContainsString("\$this->sizes = \$values->integers('sizes');", $thing);
        self::assertStringContainsString('@var list<\DateTimeImmutable>', $thing);
    }

    public function testALocalizedListIsNullWhereUntranslatedAndEmptyIsAValue(): void
    {
        $thing = self::file(Generator::generate(self::model([self::field('keywords', 'list', ['item' => 'text', 'localized' => true])]), 'Acme'), 'Thing.php');

        self::assertStringContainsString('Empty is a value: none in this locale.', $thing);
        self::assertStringContainsString("     * @var list<string>|null\n     */\n    public readonly ?array \$keywords;", $thing);
        self::assertStringContainsString("\$this->keywords = \$values->textsOrNull('keywords');", $thing);
    }

    public function testAListOfAKindTheGeneratorDoesNotKnowHoldsAnythingWithAWarning(): void
    {
        $generated = Generator::generate(self::model([self::field('spots', 'list', ['item' => 'geopoint'])]), 'Acme');

        self::assertStringContainsString("\$this->spots = \$values->values('spots');", self::file($generated, 'Thing.php'));
        self::assertStringContainsString("is a list of 'geopoint'", $generated->warnings[0]);
    }

    public function testAChoiceAcceptsValuesAddedAfterGeneration(): void
    {
        $thing = self::file(Generator::generate(self::model([self::field('layout', 'choice', ['values' => ['wide', "it's"], 'presence' => 'always'])]), 'Acme'), 'Thing.php');

        self::assertStringContainsString("@var 'wide'|'it\\'s'|string", $thing);
        self::assertStringContainsString('public readonly string $layout;', $thing);
    }

    public function testAFieldAlwaysPresentIsNotNullableAndIsInTheShape(): void
    {
        $generated = Generator::generate(self::model([self::field('title', 'text', ['presence' => 'always']), self::field('note', 'text')]), 'Acme');

        self::assertStringContainsString('public readonly string $title;', self::file($generated, 'Thing.php'));
        self::assertStringContainsString("always: ['title'],", self::file($generated, 'Coho.php'));
    }

    public function testASingletonIsReadByOneGetterAtTheSlugTheTypeModelNames(): void
    {
        $generated = Generator::generate(self::model([], ['singleton' => true, 'entrySlug' => 'the-thing']), 'Acme');
        $client = self::file($generated, 'Coho.php');

        self::assertStringContainsString("\$this->thing = \$this->content->singleton('thing', Thing::class, 'the-thing');", $client);
        self::assertStringContainsString('@var Runtime\SingletonReader<Thing>', $client);
        self::assertStringContainsString("A singleton: its one entry answers to 'the-thing'.", self::file($generated, 'Thing.php'));
    }

    public function testASingletonWithNoEntrySlugIsReadAsAnOrdinaryTypeWithAWarning(): void
    {
        $generated = Generator::generate(self::model([], ['singleton' => true]), 'Acme');

        self::assertStringContainsString("\$this->thing = \$this->content->type('thing', Thing::class);", self::file($generated, 'Coho.php'));
        self::assertStringContainsString('singleton with no entrySlug', $generated->warnings[0]);
    }

    public function testSortableFieldsNameTheOrdersAListTakes(): void
    {
        $generated = Generator::generate(self::model([self::field('rank', 'integer', ['sortable' => true]), self::field('at', 'datetime', ['sortable' => true])]), 'Acme');

        self::assertStringContainsString('Order a list by rank or at, or the same with `-` before it for descending.', self::file($generated, 'Coho.php'));
    }

    /* WARNINGS AND REFUSALS */
    /* WARNINGS AND REFUSALS */
    /* WARNINGS AND REFUSALS */

    public function testABranchWarnsThatItsTypesCanChange(): void
    {
        $model = self::model([]);
        $model['source'] = ['ref' => 'dev', 'immutable' => false] + $model['source'];
        $generated = Generator::generate($model, 'Acme');

        self::assertStringContainsString("Generated from 'dev', a branch", $generated->warnings[0]);
        self::assertStringContainsString('ref dev (a branch, whose types can change)', self::file($generated, 'Coho.php'));
    }

    public function testNamesInDocblocksCannotEndThem(): void
    {
        $model = self::model([self::field('title', 'text', ['name' => "Title */ echo 'x'; /*"])]);
        $thing = self::file(Generator::generate($model, 'Acme'), 'Thing.php');

        self::assertStringContainsString("/** Title * / echo 'x'; /* */", $thing);
    }

    public function testAnUnsupportedMajorVersionIsRefused(): void
    {
        $this->expectException(CodegenException::class);
        $this->expectExceptionMessage('The type model is version 2.0; this generator reads 1.x');
        TypeModel::read(['irVersion' => '2.0'] + self::model([]));
    }
}
