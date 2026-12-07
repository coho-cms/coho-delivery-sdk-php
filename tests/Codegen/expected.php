<?php

declare(strict_types=1);

/*
 * Rewrites tests/Codegen/Expected from the spec's type model fixtures: what the generator
 * writes for each. Run it after changing the generator, and review the diff.
 *
 *     composer expected
 */

use Coho\Codegen\Files;
use Coho\Codegen\Generator;
use Coho\Codegen\TypeModel;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$fixtures = glob(dirname(__DIR__, 2) . '/spec/type-model/fixtures/*.json') ?: [];
sort($fixtures);
foreach ($fixtures as $fixture)
{
    $name = basename($fixture, '.json');
    $pascal = str_replace(' ', '', ucwords(str_replace('-', ' ', $name)));
    $generated = Generator::generate(TypeModel::readFile($fixture), "Golden\\{$pascal}");
    Files::write($generated->files, __DIR__ . "/Expected/{$pascal}");
    echo "{$name}: " . count($generated->files) . " files\n";
    foreach ($generated->warnings as $warning)
    {
        echo "  warning: {$warning}\n";
    }
}
