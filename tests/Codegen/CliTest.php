<?php

declare(strict_types=1);

namespace Coho\Tests\Codegen;

use Coho\Codegen\Cli;
use Coho\Codegen\Generator;
use Coho\Tests\Support\Replay;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class CliTest extends TestCase
{
    private const TOKEN = 'coho_pt_bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private string $project;

    /** @var list<string> */
    private array $out = [];

    /** @var list<string> */
    private array $err = [];

    /** @var list<RequestInterface> */
    private array $asked = [];

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/coho-codegen-' . bin2hex(random_bytes(6));
        mkdir($this->project);
        file_put_contents("{$this->project}/coho.config.json", json_encode(['url' => 'https://coho.test', 'ref' => 'dev', 'outDir' => 'app/Content', 'namespace' => 'App\\Content']) . "\n");
        file_put_contents("{$this->project}/.env.example", "# The token.\nCOHO_TOKEN=\nCOHO_REF=\n");
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->project, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file)
        {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->project);
    }

    /**
     * Coho's two answers codegen asks for: a token's description, and a ref's type model.
     *
     * @param array<string, string> $environ
     */
    private function cli(array $environ = []): Cli
    {
        $model = (string) file_get_contents(Replay::spec('type-model/fixtures/cli-next-blog.json'));
        $coho = new class($model, self::TOKEN, $this->asked) implements ClientInterface
        {
            /**
             * @param list<RequestInterface> $asked
             */
            public function __construct(private string $model, private string $token, private array &$asked)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->asked[] = $request;
                $json = static fn (int $status, array $body): Response => new Response($status, ['content-type' => 'application/json'], (string) json_encode($body));
                if ($request->getHeaderLine('Authorization') !== "Bearer {$this->token}")
                {
                    return $json(401, ['code' => 'UNAUTHENTICATED', 'title' => 'Unauthenticated']);
                }
                $path = $request->getUri()->getPath();
                if ($path === '/api/v1/token')
                {
                    return $json(200, [
                        'account' => ['id' => 'acct-1', 'name' => 'Acme'],
                        'project' => ['id' => 'proj-1', 'name' => 'blog-sample'],
                        'token' => ['id' => 't1', 'label' => 'lib', 'role' => 'viewer'],
                    ]);
                }
                if ($path === '/api/v1/accounts/acct-1/projects/proj-1/refs/dev/type-model')
                {
                    $etag = '"' . hash('sha256', $this->model) . '"';
                    return $request->getHeaderLine('If-None-Match') === $etag ? new Response(304) : new Response(200, ['etag' => $etag], $this->model);
                }
                return $json(404, ['code' => 'NOT_FOUND', 'title' => 'Not found']);
            }
        };
        return new Cli(
            $this->project,
            static fn (string $name): ?string => $environ[$name] ?? null,
            function (string $line): void
            {
                $this->out[] = $line;
            },
            function (string $line): void
            {
                $this->err[] = $line;
            },
            $coho,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return json_decode((string) file_get_contents("{$this->project}/coho.config.json"), true);
    }

    public function testInitAsksCohoWhoseTokenItIsAndWritesTheConfigAndTheEnv(): void
    {
        self::assertSame(0, $this->cli()->run(['init', '--token', self::TOKEN]));

        self::assertSame(
            ['url' => 'https://coho.test', 'ref' => 'dev', 'outDir' => 'app/Content', 'namespace' => 'App\\Content', 'account' => 'acct-1', 'project' => 'proj-1'],
            $this->config(),
        );
        // The example's other lines are kept, and only the owner can read the file.
        self::assertSame("# The token.\nCOHO_TOKEN=" . self::TOKEN . "\nCOHO_REF=\n", file_get_contents("{$this->project}/.env"));
        self::assertSame(0600, fileperms("{$this->project}/.env") & 0777);
        self::assertContains('It reads blog-sample, in Acme, with the token in .env.', $this->out);
        self::assertStringNotContainsString(self::TOKEN, implode("\n", [...$this->out, ...$this->err]));
    }

    public function testInitWritesNothingWhenCohoRefusesTheToken(): void
    {
        $before = file_get_contents("{$this->project}/coho.config.json");

        self::assertSame(1, $this->cli()->run(['init', '--token', 'coho_pt_revoked', '--ref', 'v2.0.0']));

        self::assertSame($before, file_get_contents("{$this->project}/coho.config.json"));
        self::assertFileDoesNotExist("{$this->project}/.env");
        self::assertStringStartsWith('error: Coho refused the token. Asking Coho about the token failed with 401 (UNAUTHENTICATED: Unauthenticated).', $this->err[0]);
    }

    public function testPullThenGenerateThenCheck(): void
    {
        $this->cli()->run(['init', '--token', self::TOKEN]);
        $this->out = [];

        // The token comes from the .env init wrote; nothing is in the environment.
        self::assertSame(0, $this->cli()->run(['pull']));
        self::assertSame(['Updated coho-ir.json from v1.0.0.'], $this->out);
        self::assertFileEquals(Replay::spec('type-model/fixtures/cli-next-blog.json'), "{$this->project}/coho-ir.json");

        // A second pull names what it has, and costs a 304.
        self::assertSame(0, $this->cli()->run(['pull']));
        self::assertSame('coho-ir.json is up to date.', $this->out[1]);
        self::assertNotSame('', end($this->asked)->getHeaderLine('If-None-Match'));

        self::assertSame(1, $this->cli()->run(['check']));
        self::assertSame(0, $this->cli()->run(['generate']));
        self::assertSame('Wrote 4 files to app/Content.', end($this->out));
        self::assertStringContainsString('namespace App\Content;', (string) file_get_contents("{$this->project}/app/Content/BlogPost.php"));
        self::assertSame(0, $this->cli()->run(['check']));

        // A change made by hand is drift.
        file_put_contents("{$this->project}/app/Content/Tag.php", "\n", FILE_APPEND);
        self::assertSame(1, $this->cli()->run(['check']));
        self::assertContains('app/Content: Tag.php differs from what the type model generates', $this->err);
    }

    public function testGenerateRemovesWhatItNoLongerGeneratesAndNothingElse(): void
    {
        copy(Replay::spec('type-model/fixtures/cli-next-blog.json'), "{$this->project}/coho-ir.json");
        mkdir("{$this->project}/app/Content", 0777, true);
        file_put_contents("{$this->project}/app/Content/Retired.php", Generator::GENERATED_MARK . " An earlier run's.\n");
        file_put_contents("{$this->project}/app/Content/Mine.php", "<?php\n\n// Written by hand.\n");

        self::assertSame(0, $this->cli()->run(['generate']));

        self::assertFileDoesNotExist("{$this->project}/app/Content/Retired.php");
        self::assertFileExists("{$this->project}/app/Content/Mine.php");
        // A file of your own beside the generated ones is not drift either.
        self::assertSame(0, $this->cli()->run(['check']));
    }

    public function testPullNeedsAToken(): void
    {
        self::assertSame(1, $this->cli(['COHO_TOKEN' => ' '])->run(['pull']));
        self::assertSame(['error: COHO_TOKEN is not set: pull needs a project token with read access'], $this->err);
    }

    public function testGenerateNeedsANamespace(): void
    {
        file_put_contents("{$this->project}/coho.config.json", '{"ref": "dev"}');
        copy(Replay::spec('type-model/fixtures/cli-next-blog.json'), "{$this->project}/coho-ir.json");

        self::assertSame(1, $this->cli()->run(['generate']));
        self::assertStringContainsString('coho.config.json has no namespace', $this->err[0]);
    }

    public function testAnUnknownOptionOrCommandIsNamed(): void
    {
        self::assertSame(1, $this->cli()->run(['generate', '--fast']));
        self::assertSame("error: Unknown option '--fast'. See coho-codegen --help.", $this->err[0]);
        self::assertSame(1, $this->cli()->run(['deploy']));
        self::assertStringStartsWith("Unknown command 'deploy'.", $this->err[1]);
        self::assertSame(0, $this->cli()->run(['--help']));
    }
}
