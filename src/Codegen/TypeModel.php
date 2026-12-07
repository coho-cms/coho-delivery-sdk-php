<?php

declare(strict_types=1);

namespace Coho\Codegen;

/**
 * The type model: a language-neutral description of one ref's content types, produced by the
 * Coho server. See `type-model.schema.json` in coho-sdk-spec.
 *
 * It is read as the array it decodes to. Readers ignore keys they do not know, which is what
 * lets a minor version add them.
 */
final class TypeModel
{
    /** The type model's major version this generator reads. */
    public const SUPPORTED_MAJOR = 1;

    /**
     * Checks that `$json` is a type model this generator can read, and returns it. An unknown
     * major version is refused: the shape may mean something this generator cannot know.
     *
     * @return array<string, mixed>
     */
    public static function read(mixed $json): array
    {
        if (!is_array($json) || ($json !== [] && array_is_list($json)))
        {
            throw new CodegenException('The type model is not a JSON object');
        }

        $version = $json['irVersion'] ?? null;
        if (!is_string($version) || preg_match('/^\d+\.\d+$/D', $version) !== 1)
        {
            throw new CodegenException('The type model has no valid irVersion: ' . json_encode($version));
        }
        if ((int) explode('.', $version)[0] !== self::SUPPORTED_MAJOR)
        {
            throw new CodegenException(
                "The type model is version {$version}; this generator reads " . self::SUPPORTED_MAJOR . '.x. Upgrade coho-cms/delivery-sdk.'
            );
        }

        if (!is_array($json['source'] ?? null))
        {
            throw new CodegenException('The type model has no source');
        }
        foreach (['types' => 'Type', 'components' => 'Component type', 'traits' => 'Trait'] as $key => $what)
        {
            $group = $json[$key] ?? null;
            if ($group === null && $key !== 'types')
            {
                continue;
            }
            if (!is_array($group))
            {
                throw new CodegenException("The type model's {$key} are not an object");
            }
            foreach ($group as $slug => $each)
            {
                if (!is_array($each) || !is_array($each['fields'] ?? null))
                {
                    throw new CodegenException("{$what} '{$slug}' in the type model has no fields");
                }
            }
        }
        return $json;
    }

    /**
     * The type model in a file, read and checked.
     *
     * @return array<string, mixed>
     */
    public static function readFile(string $path): array
    {
        if (!is_file($path))
        {
            throw new CodegenException("No type model at {$path}: run coho-codegen pull");
        }
        return self::parse((string) file_get_contents($path), $path);
    }

    /**
     * @return array<string, mixed>
     */
    public static function parse(string $body, string $source): array
    {
        try
        {
            $parsed = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        }
        catch (\JsonException)
        {
            throw new CodegenException("{$source} is not JSON");
        }
        return self::read($parsed);
    }
}
