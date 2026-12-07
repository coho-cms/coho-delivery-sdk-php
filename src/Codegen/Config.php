<?php

declare(strict_types=1);

namespace Coho\Codegen;

/**
 * `coho.config.json`, the same file every Coho generator reads. Paths are relative to it.
 * The token is never here: `pull` reads it from `COHO_TOKEN`, so the file can be committed.
 */
final class Config
{
    public const DEFAULT_TYPE_MODEL = 'coho-ir.json';

    public const DEFAULT_OUT_DIR = 'src/Coho';

    /**
     * @param string|null $url The Coho API's origin, such as `https://app.coho.example`. Only `pull` needs it.
     * @param string|null $ref The tag or branch to generate from. Release builds should name a tag.
     * @param string|null $typeModel The type model file. Default `coho-ir.json`.
     * @param string|null $outDir Where generated code goes: the directory of its namespace.
     * @param string|null $namespace The PHP namespace of the generated classes, such as
     *     `App\Content`, which your autoloader maps to `outDir`.
     * @param string $file The config file, resolved.
     */
    public function __construct(
        public readonly ?string $url = null,
        public readonly ?string $account = null,
        public readonly ?string $project = null,
        public readonly ?string $ref = null,
        public readonly ?string $typeModel = null,
        public readonly ?string $outDir = null,
        public readonly ?string $namespace = null,
        public readonly string $file = '',
    )
    {
    }

    public function withRef(string $ref): self
    {
        return new self($this->url, $this->account, $this->project, $ref, $this->typeModel, $this->outDir, $this->namespace, $this->file);
    }

    /** The type model file, resolved. */
    public function typeModelPath(): string
    {
        return self::resolve(dirname($this->file), $this->typeModel ?? self::DEFAULT_TYPE_MODEL);
    }

    /** The output directory, resolved. */
    public function outDirPath(): string
    {
        return self::resolve(dirname($this->file), $this->outDir ?? self::DEFAULT_OUT_DIR);
    }

    public static function load(string $file): self
    {
        $raw = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_file($file) || json_last_error() !== JSON_ERROR_NONE)
        {
            throw new CodegenException("Cannot read {$file}: " . (is_file($file) ? json_last_error_msg() : 'no such file'));
        }
        if (!is_array($raw) || ($raw !== [] && array_is_list($raw)))
        {
            throw new CodegenException("{$file} is not a JSON object");
        }
        $text = static function (string $key) use ($raw, $file): ?string
        {
            $value = $raw[$key] ?? null;
            if ($value !== null && !is_string($value))
            {
                throw new CodegenException("{$file}: {$key} is not a string");
            }
            return $value;
        };
        return new self(
            $text('url'),
            $text('account'),
            $text('project'),
            $text('ref'),
            $text('typeModel'),
            $text('outDir'),
            $text('namespace'),
            $file,
        );
    }

    /**
     * Sets `$values` in the config file, keeping everything else in it as it was.
     *
     * @param array<string, string|null> $values
     */
    public static function edit(string $file, array $values): void
    {
        $current = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
        if (!is_array($current) || ($current !== [] && array_is_list($current)))
        {
            throw new CodegenException("{$file} is not a JSON object");
        }
        foreach ($values as $key => $value)
        {
            if ($value !== null && $value !== '')
            {
                $current[$key] = $value;
            }
        }
        // Two spaces, as Coho's other generators write the file, so no tool reformats another's.
        $json = json_encode((object) $current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $json = (string) preg_replace_callback('/^(?: {4})+/m', static fn (array $match): string => str_repeat('  ', intdiv(strlen($match[0]), 4)), $json);
        file_put_contents($file, $json . "\n");
    }

    private static function resolve(string $base, string $path): string
    {
        return str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1 ? $path : "{$base}/{$path}";
    }
}
