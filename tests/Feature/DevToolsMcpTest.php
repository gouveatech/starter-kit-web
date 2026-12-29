<?php

declare(strict_types=1);

namespace Tests\Feature;

use FilesystemIterator;
use GouveaTech\Http\Routing\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\McpClient;
use Tests\TemporaryProject;

/** The DevTools MCP of the development dependencies, run over stdio as an MCP client runs it. */
final class DevToolsMcpTest extends TestCase
{
    private const TOOLS = ['list_dependencies', 'list_dev_commands', 'list_modules', 'list_routes', 'project_info'];
    private const CANARY = 'canary-7f3a9c1e-must-never-leave-the-project';

    /** @return array<string, array{string, string}> */
    public static function protocols(): array
    {
        return [
            '2025-06-18' => ['2025-06-18', '2025-06-18'],
            '2025-03-26' => ['2025-03-26', '2025-03-26'],
            '2024-11-05' => ['2024-11-05', '2024-11-05'],
            'unknown version' => ['1999-01-01', '2025-03-26'],
        ];
    }

    #[DataProvider('protocols')]
    public function testHandshakeAndToolList(string $requested, string $negotiated): void
    {
        $client = $this->client(self::root());
        $replies = $client->talk([
            McpClient::initialize(1, $requested),
            ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
            McpClient::request(2, 'tools/list'),
        ]);

        self::assertSame(0, $client->exitCode);
        self::assertSame('', $client->stderr);
        // The notification has no answer.
        self::assertSame([1, 2], array_column($replies, 'id'));
        self::assertSame(['2.0', '2.0'], array_column($replies, 'jsonrpc'));
        $handshake = $this->map($replies[0]['result'] ?? null);
        self::assertSame($negotiated, $handshake['protocolVersion'] ?? null);
        self::assertSame('gouveatech-devtools-mcp', $this->map($handshake['serverInfo'] ?? null)['name'] ?? null);

        $tools = array_column($this->map($this->map($replies[1]['result'] ?? null)['tools'] ?? null), 'name');
        sort($tools);
        self::assertSame(self::TOOLS, $tools);
    }

    public function testToolsDescribeThisProjectWithoutChangingIt(): void
    {
        $before = self::snapshot(self::root());
        $replies = $this->session(self::root(), [
            McpClient::call(2, 'project_info'),
            McpClient::call(3, 'list_dependencies'),
            McpClient::call(4, 'list_modules', ['max_depth' => 4]),
            McpClient::call(5, 'list_routes'),
            McpClient::call(6, 'list_dev_commands'),
        ]);
        self::assertSame($before, self::snapshot(self::root()), 'The server changed files of the project.');

        $composer = $this->json(self::root() . '/composer.json');

        self::assertSame($composer['name'] ?? null, $this->data($replies, 2)['name'] ?? null);

        $dependencies = json_encode($this->data($replies, 3), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        // The tool lists what composer.json declares; transitive packages (gouveatech/mcp-server) are not in it.
        foreach (['gouveatech/framework', 'gouveatech/admin', 'gouveatech/devtools-mcp'] as $package) {
            self::assertStringContainsString('"' . $package . '"', $dependencies);
        }

        $modules = json_encode($this->data($replies, 4), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        foreach (['"app"', '"database/migrations"', 'AppServiceProvider'] as $expected) {
            self::assertStringContainsString($expected, $modules);
        }

        // The routes read without running PHP are the ones the application really registers.
        self::assertSame($this->registeredRoutes(), $this->listedRoutes($this->data($replies, 5)));

        $commands = $this->data($replies, 6);
        self::assertFalse($commands['executionEnabled'] ?? null);
        $names = array_column($this->map($commands['composerScripts'] ?? null), 'name');
        foreach (['check', 'migrate', 'serve', 'test'] as $script) {
            self::assertContains($script, $names);
        }
        self::assertContains('scripts/migrate.php', $this->map($commands['scriptFiles'] ?? null));
    }

    public function testSecretsStayPrivateAndNothingIsExecuted(): void
    {
        $project = new TemporaryProject();
        try {
            $trap = 'file_put_contents(__DIR__ . "/../EXECUTED", "1");';
            $project->write('composer.json', json_encode([
                'name' => 'synthetic/application',
                'require' => ['php' => '>=8.1'],
                'scripts' => ['post-install-cmd' => '@php -r "file_put_contents(\'EXECUTED\', \'1\');"'],
            ], JSON_THROW_ON_ERROR));
            $project->write('routes/web.php', "<?php\n{$trap}\n\$router->get('/synthetic', 'handler');\n");
            $project->write('scripts/trap.php', "<?php\n{$trap}\n");
            foreach (['.env', '.env.local', 'auth.json', 'config/private.key', 'config/private.pem', 'id_rsa'] as $secret) {
                $project->write($secret, 'SECRET=' . self::CANARY . "\n");
            }
            $before = self::snapshot($project->root);

            $messages = [McpClient::initialize(1, '2025-06-18')];
            foreach (self::TOOLS as $index => $tool) {
                $messages[] = McpClient::call($index + 2, $tool);
            }
            $refused = [
                10 => '.env', 11 => '.env.local', 12 => 'auth.json', 13 => 'config/private.key',
                14 => '../outside.php', 15 => $project->root . '/routes/web.php', 16 => '/etc/passwd',
            ];
            foreach ($refused as $id => $file) {
                $messages[] = McpClient::call($id, 'list_routes', ['file' => $file]);
            }
            $client = $this->client($project->root);
            $replies = $client->talk($messages);

            self::assertSame(0, $client->exitCode);
            self::assertStringNotContainsString(self::CANARY, $client->stdout . $client->stderr);
            self::assertSame(1, $this->data($replies, 5)['count'] ?? null);
            foreach (array_keys($refused) as $id) {
                self::assertSame(-32602, $this->errorCode($replies, $id), 'Request ' . $id . ' was not refused.');
            }
            self::assertFileDoesNotExist($project->root . '/EXECUTED');
            self::assertSame($before, self::snapshot($project->root));
        } finally {
            $project->remove();
        }
    }

    public function testInvalidRequestsAreAnsweredWithJsonRpcErrors(): void
    {
        $client = $this->client(self::root());
        $replies = $client->talk([
            McpClient::call(1, 'project_info'),
            McpClient::initialize(2, '2025-06-18'),
            McpClient::call(3, 'run_command'),
            McpClient::call(4, 'list_routes', ['unexpected' => true]),
            McpClient::call(5, 'list_routes', ['method' => 'TRACE']),
            McpClient::call(6, 'list_modules', ['max_depth' => 99]),
            McpClient::call(7, 'list_dependencies', ['scope' => 'everything']),
            McpClient::request(8, 'resources/write'),
            '{broken',
            McpClient::request(9, 'ping'),
        ]);

        self::assertSame(0, $client->exitCode);
        self::assertSame(-32600, $this->errorCode($replies, 1), 'A call before initialize was accepted.');
        foreach ([3, 4, 5, 6, 7] as $id) {
            self::assertSame(-32602, $this->errorCode($replies, $id), 'Request ' . $id . ' was not refused.');
        }
        self::assertSame(-32601, $this->errorCode($replies, 8));
        self::assertSame(-32700, $this->errorCode($replies, null));
        // The session survives every refusal.
        self::assertArrayHasKey('result', $this->reply($replies, 9));
    }

    public function testProjectRootComesFromTheWorkingDirectoryOrTheEnvironment(): void
    {
        $project = new TemporaryProject();
        try {
            $project->write('composer.json', '{"name":"synthetic/elsewhere"}');
            $messages = [McpClient::initialize(1, '2025-06-18'), McpClient::call(2, 'project_info')];

            $fromDirectory = (new McpClient([], $project->root))->talk($messages);
            $fromEnvironment = (new McpClient([], null, ['GOUVEATECH_MCP_PROJECT_ROOT' => $project->root]))
                ->talk($messages);

            self::assertSame('synthetic/elsewhere', $this->data($fromDirectory, 2)['name'] ?? null);
            self::assertSame('synthetic/elsewhere', $this->data($fromEnvironment, 2)['name'] ?? null);
        } finally {
            $project->remove();
        }

        $invalid = $this->client(self::root() . '/does-not-exist');
        self::assertSame([], $invalid->talk([]));
        self::assertNotSame(0, $invalid->exitCode);
    }

    public function testItIsOnlyADevelopmentDependency(): void
    {
        $composer = $this->json(self::root() . '/composer.json');

        self::assertArrayHasKey('gouveatech/devtools-mcp', $this->map($composer['require-dev'] ?? null));
        self::assertArrayNotHasKey('gouveatech/devtools-mcp', $this->map($composer['require'] ?? null));
        self::assertArrayNotHasKey('repositories', $composer);
        $production = array_column($this->map($this->json(self::root() . '/composer.lock')['packages'] ?? null), 'name');
        self::assertNotContains('gouveatech/devtools-mcp', $production);
        self::assertNotContains('gouveatech/mcp-server', $production);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private function client(string $projectRoot): McpClient
    {
        return new McpClient(['--project-root=' . $projectRoot]);
    }

    /**
     * @param list<array<string, mixed>> $calls
     * @return list<array<array-key, mixed>>
     */
    private function session(string $projectRoot, array $calls): array
    {
        $client = $this->client($projectRoot);
        $replies = $client->talk([McpClient::initialize(1, '2025-06-18'), ...$calls]);
        self::assertSame(0, $client->exitCode);
        self::assertSame('', $client->stderr);

        return $replies;
    }

    /**
     * @param list<array<array-key, mixed>> $replies
     * @return array<array-key, mixed>
     */
    private function reply(array $replies, ?int $id): array
    {
        foreach ($replies as $reply) {
            if (array_key_exists('id', $reply) && $reply['id'] === $id) {
                return $reply;
            }
        }
        self::fail('No reply for request ' . var_export($id, true) . '.');
    }

    /** @param list<array<array-key, mixed>> $replies */
    private function errorCode(array $replies, ?int $id): mixed
    {
        return $this->map($this->reply($replies, $id)['error'] ?? null)['code'] ?? null;
    }

    /**
     * @param list<array<array-key, mixed>> $replies
     * @return array<array-key, mixed> the structured content of a successful tool call
     */
    private function data(array $replies, int $id): array
    {
        $result = $this->map($this->reply($replies, $id)['result'] ?? null);
        self::assertFalse($result['isError'] ?? null);

        return $this->map($result['structuredContent'] ?? null);
    }

    /** @return array<array-key, mixed> */
    private function map(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }

    /** @return array<array-key, mixed> */
    private function json(string $file): array
    {
        return $this->map(json_decode((string) file_get_contents($file), true));
    }

    /** @return list<string> */
    private function registeredRoutes(): array
    {
        $project = new TemporaryProject();
        try {
            $application = $project->application();
            $router = $application->container()->get(Router::class);
            self::assertInstanceOf(Router::class, $router);
            $routes = [];
            foreach ($router->routes() as $route) {
                $routes[] = $route->method . ' ' . $route->path;
            }
            $application->shutdown();
        } finally {
            $project->remove();
        }
        sort($routes);

        return $routes;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<string>
     */
    private function listedRoutes(array $data): array
    {
        $routes = [];
        foreach ($this->map($data['routes'] ?? null) as $route) {
            $route = $this->map($route);
            self::assertIsString($route['method'] ?? null);
            self::assertIsString($route['path'] ?? null);
            $routes[] = $route['method'] . ' ' . $route['path'];
        }
        sort($routes);

        return $routes;
    }

    /** @return array<string, string> the hash of every file, outside dependencies, caches and runtime data */
    private static function snapshot(string $root): array
    {
        $skipped = ['vendor', '.git', 'storage', '.phpunit.cache', '.phpstan-cache', '.gt-agentes'];
        $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $file): bool => !($file->isDir() && in_array($file->getFilename(), $skipped, true)),
        ));
        $snapshot = [];
        foreach ($files as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                $snapshot[str_replace('\\', '/', $file->getPathname())] = (string) hash_file('sha256', $file->getPathname());
            }
        }
        ksort($snapshot);

        return $snapshot;
    }
}
