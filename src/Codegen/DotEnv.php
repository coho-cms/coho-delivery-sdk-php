<?php

declare(strict_types=1);

namespace Coho\Codegen;

/** A `.env` file: `NAME=value` lines, as Coho's other generators read them. */
final class DotEnv
{
    /**
     * The variables in `$path`, or none when there is no such file.
     *
     * @return array<string, string>
     */
    public static function read(string $path): array
    {
        $values = [];
        if (!is_file($path))
        {
            return $values;
        }
        foreach (preg_split('/\R/', (string) file_get_contents($path)) ?: [] as $raw)
        {
            $line = trim($raw);
            if ($line === '' || str_starts_with($line, '#'))
            {
                continue;
            }
            if (str_starts_with($line, 'export '))
            {
                $line = ltrim(substr($line, strlen('export ')));
            }
            $at = strpos($line, '=');
            $name = $at === false ? '' : trim(substr($line, 0, $at));
            if ($at === false || $name === '')
            {
                continue;
            }
            $value = trim(substr($line, $at + 1));
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0])
            {
                $value = substr($value, 1, -1);
            }
            $values[$name] = $value;
        }
        return $values;
    }

    /**
     * Sets `$name` to `$value` in `$path`, keeping anything else it already set. A file that
     * is not there yet starts from `$example`, and only its owner can read it.
     */
    public static function write(string $path, string $example, string $name, #[\SensitiveParameter] string $value): void
    {
        $source = is_file($path) ? $path : $example;
        $text = is_file($source) ? rtrim((string) file_get_contents($source), "\r\n") : '';
        $lines = $text === '' ? [] : (preg_split('/\R/', $text) ?: []);
        $set = false;
        foreach ($lines as $index => $line)
        {
            if (str_starts_with($line, "{$name}="))
            {
                $lines[$index] = "{$name}={$value}";
                $set = true;
                break;
            }
        }
        if (!$set)
        {
            array_unshift($lines, "{$name}={$value}");
        }

        if (!is_file($path))
        {
            touch($path);
            chmod($path, 0600);
        }
        file_put_contents($path, implode("\n", $lines) . "\n");
    }
}
