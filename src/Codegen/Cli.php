<?php

declare(strict_types=1);

namespace Coho\Codegen;

use Psr\Http\Client\ClientInterface;

/** `coho-codegen`: point a project at a Coho project, and generate its code. */
final class Cli
{
    public const USAGE = <<<'USAGE'
        Usage: coho-codegen <command> [--config coho.config.json]

        Commands:
          init      Point this project at a Coho project: asks Coho which account and project a
                    project token is for, and writes them to the config and the token to .env.
                    --url <url>, --token <token> (or COHO_TOKEN), --ref <tag>,
                    --namespace <namespace>, --out <directory>, -y to ask nothing.
          pull      Fetch the type model for the configured ref into the type model file.
                    Needs COHO_TOKEN, from the environment or a .env beside the config.
                    --ref <ref> pulls another tag or branch than the config names.
          generate  Write PHP for the type model into the output directory.
          check     Fail if the output directory differs from what generate would write.
        USAGE;

    private const OPTIONS = ['config' => 'c', 'ref' => null, 'url' => null, 'token' => null, 'namespace' => null, 'out' => null];

    /**
     * @param string $cwd The directory the command runs in.
     * @param \Closure(string): (string|null) $environ The environment, by name.
     * @param \Closure(string): void $out
     * @param \Closure(string): void $err
     * @param (\Closure(string, string): string)|null $ask A question and its fallback, answered by
     *     whoever runs the command; null when there is no terminal to ask in.
     * @param (\Closure(string): string)|null $askSecret The same, for an answer that must not be shown.
     */
    public function __construct(
        private readonly string $cwd,
        private readonly \Closure $environ,
        private readonly \Closure $out,
        private readonly \Closure $err,
        private readonly ClientInterface $http,
        private readonly ?\Closure $ask = null,
        private readonly ?\Closure $askSecret = null,
    )
    {
    }

    /**
     * @param list<string> $argv The arguments, without the command's own name.
     * @return int The exit code.
     */
    public function run(array $argv): int
    {
        try
        {
            return $this->dispatch($argv);
        }
        catch (CodegenException $error)
        {
            ($this->err)("error: {$error->getMessage()}");
            return 1;
        }
    }

    /**
     * @param list<string> $argv
     */
    private function dispatch(array $argv): int
    {
        [$commands, $options] = self::parse($argv);
        if (isset($options['help']))
        {
            ($this->out)(self::USAGE);
            return 0;
        }
        if ($commands === [])
        {
            ($this->err)(self::USAGE);
            return 1;
        }
        if (count($commands) > 1)
        {
            throw new CodegenException("One command at a time: '{$commands[0]}', then '{$commands[1]}'");
        }

        $configFile = $this->path((string) ($options['config'] ?? 'coho.config.json'));
        switch ($commands[0])
        {
            case 'init':
                return $this->init($options, $configFile);
            case 'pull':
                $config = Config::load($configFile);
                // A .env beside the config may hold the token for local runs. CI sets the
                // variable, which wins: a value already in the environment is never replaced.
                $token = self::value(($this->environ)('COHO_TOKEN')) ?? self::value(DotEnv::read(dirname($configFile) . '/.env')['COHO_TOKEN'] ?? null);
                if ($token === null)
                {
                    throw new CodegenException('COHO_TOKEN is not set: pull needs a project token with read access');
                }
                $pulled = Files::pull(isset($options['ref']) ? $config->withRef((string) $options['ref']) : $config, $config->typeModelPath(), $token, $this->http);
                $shown = $this->shown($config->typeModelPath());
                ($this->out)($pulled['changed'] ? "Updated {$shown} from {$pulled['model']['source']['ref']}." : "{$shown} is up to date.");
                return 0;
            case 'generate':
                $config = Config::load($configFile);
                $generated = $this->generated($config);
                Files::write($generated->files, $config->outDirPath());
                foreach ($generated->warnings as $warning)
                {
                    ($this->err)("warning: {$warning}");
                }
                $count = count($generated->files);
                ($this->out)("Wrote {$count} " . ($count === 1 ? 'file' : 'files') . " to {$this->shown($config->outDirPath())}.");
                return 0;
            case 'check':
                $config = Config::load($configFile);
                $problems = Files::drift($this->generated($config)->files, $config->outDirPath());
                if ($problems === [])
                {
                    ($this->out)('Generated code is up to date.');
                    return 0;
                }
                foreach ($problems as $problem)
                {
                    ($this->err)("{$this->shown($config->outDirPath())}: {$problem}");
                }
                ($this->err)('Generated code is out of date: run coho-codegen generate.');
                return 1;
        }

        ($this->err)("Unknown command '{$commands[0]}'.\n\n" . self::USAGE);
        return 1;
    }

    private function generated(Config $config): Generated
    {
        if ($config->namespace === null || $config->namespace === '')
        {
            throw new CodegenException("{$this->shown($config->file)} has no namespace: the PHP namespace of the generated classes, such as \"App\\\\Content\"");
        }
        return Generator::generate(TypeModel::readFile($config->typeModelPath()), $config->namespace);
    }

    /**
     * Asks for what was not given, in a terminal, and checks the token with Coho before
     * anything is written: a token Coho refuses leaves the project as it was.
     *
     * @param array<string, string|true> $options
     */
    private function init(array $options, string $configFile): int
    {
        $ask = isset($options['yes']) ? null : $this->ask;
        $askSecret = isset($options['yes']) ? null : $this->askSecret;
        $existing = is_file($configFile) ? Config::load($configFile) : new Config();
        $given = static fn (string $name): ?string => is_string($options[$name] ?? null) ? $options[$name] : null;

        $url = $given('url') ?? ($ask !== null ? $ask('Coho URL, as `coho status` shows it', $existing->url ?? '') : $existing->url ?? '');
        // COHO_TOKEN only with a URL to ask: the coho CLI reads the same variable, so it may be set for that.
        $token = $given('token')
            ?? ($url !== '' ? self::value(($this->environ)('COHO_TOKEN')) : null)
            ?? ($url !== '' && $askSecret !== null ? self::value($askSecret('Project token, coho_pt_… (blank to set it later)')) : null)
            ?? '';
        if ($token !== '' && $url === '')
        {
            throw new CodegenException('A token needs the Coho URL to ask: pass --url');
        }
        $described = $token !== '' ? Init::describeToken($url, $token, $this->http) : null;
        $ref = $given('ref') ?? ($ask !== null ? $ask('Tag to generate from', $existing->ref ?? '') : '');
        // Asked only of a project that does not say yet: a starter's config already does.
        $namespace = $given('namespace') ?? $existing->namespace ?? ($ask !== null ? $ask('Namespace of the generated classes', 'App\\Content') : '');
        $outDir = $given('out') ?? $existing->outDir ?? ($ask !== null ? $ask('Directory to generate them into', 'app/Content') : '');

        Config::edit($configFile, [
            'url' => $url,
            'account' => $described['account']['id'] ?? null,
            'project' => $described['project']['id'] ?? null,
            'ref' => $ref,
            'namespace' => trim($namespace, '\\'),
            'outDir' => $outDir,
        ]);
        $directory = dirname($configFile);
        if ($token !== '')
        {
            DotEnv::write("{$directory}/.env", "{$directory}/.env.example", 'COHO_TOKEN', $token);
        }

        $name = basename($configFile);
        ($this->out)("Updated {$name}.");
        if ($described !== null)
        {
            $project = $described['project']['name'] ?? $described['project']['id'];
            $account = $described['account']['name'] ?? $described['account']['id'];
            ($this->out)("It reads {$project}, in {$account}, with the token in .env.");
            // The generator only reads types; a token that can do more is more to lose if it leaks.
            if ($described['role'] !== 'viewer')
            {
                ($this->out)("That token is a {$described['role']}. Generating only reads, so a viewer token is enough: coho token create --role viewer");
            }
        }

        $config = Config::load($configFile);
        $unset = array_keys(array_filter(
            ['url' => $config->url, 'account' => $config->account, 'project' => $config->project, 'ref' => $config->ref, 'namespace' => $config->namespace],
            static fn (?string $value): bool => $value === null || $value === '',
        ));
        ($this->out)("\nNext:");
        if ($unset !== [])
        {
            ($this->out)('  set ' . implode(', ', $unset) . " in {$name}");
        }
        if ($token === '')
        {
            ($this->out)('  set COHO_TOKEN in .env: a project token with read access');
        }
        ($this->out)('  vendor/bin/coho-codegen pull');
        ($this->out)('  vendor/bin/coho-codegen generate');
        return 0;
    }

    /**
     * @param list<string> $argv
     * @return array{list<string>, array<string, string|true>}
     */
    private static function parse(array $argv): array
    {
        $commands = [];
        $options = [];
        for ($index = 0; $index < count($argv); $index++)
        {
            $argument = $argv[$index];
            if ($argument === '-h' || $argument === '--help')
            {
                $options['help'] = true;
                continue;
            }
            if ($argument === '-y' || $argument === '--yes')
            {
                $options['yes'] = true;
                continue;
            }
            if (!str_starts_with($argument, '-'))
            {
                $commands[] = $argument;
                continue;
            }
            [$flag, $inline] = array_pad(explode('=', $argument, 2), 2, null);
            $name = null;
            foreach (self::OPTIONS as $long => $short)
            {
                if ($flag === "--{$long}" || ($short !== null && $flag === "-{$short}"))
                {
                    $name = $long;
                }
            }
            if ($name === null)
            {
                throw new CodegenException("Unknown option '{$flag}'. See coho-codegen --help.");
            }
            $value = $inline ?? ($argv[++$index] ?? null);
            if ($value === null)
            {
                throw new CodegenException("{$flag} needs a value");
            }
            $options[$name] = $value;
        }
        return [$commands, $options];
    }

    private function path(string $path): string
    {
        return str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1 ? $path : "{$this->cwd}/{$path}";
    }

    private function shown(string $path): string
    {
        return str_starts_with($path, "{$this->cwd}/") ? substr($path, strlen($this->cwd) + 1) : $path;
    }

    /** An empty value, such as `COHO_TOKEN=`, counts as unset. */
    private static function value(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }
}
