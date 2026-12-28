<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\ApplicationTestCase;
use Tests\Page;
use Tests\PhpServer;

/** Broken configuration, broken database and broken code: a generic answer, and a log without secrets. */
final class FailureTest extends TestCase
{
    private ?PhpServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
    }

    /** @return iterable<string, array{array<string, string>, string}> settings and the name the log must give */
    public static function brokenConfiguration(): iterable
    {
        yield 'no secret' => [['AUTH_RATE_LIMIT_KEY' => 'synthetic-short'], 'AUTH_RATE_LIMIT_KEY'];
        yield 'unknown driver' => [['DB_DRIVER' => 'synthetic-driver'], 'database.driver'];
        yield 'memory database' => [['DB_DRIVER' => 'sqlite', 'DB_DATABASE' => ':memory:'], 'database.database'];
        yield 'idle over lifetime' => [['SESSION_IDLE_SECONDS' => '99999999'], 'session.idle_seconds'];
        yield 'no attempts' => [['AUTH_MAX_ATTEMPTS' => '0'], 'auth.max_attempts'];
    }

    /** @param array<string, string> $environment */
    #[DataProvider('brokenConfiguration')]
    public function testABrokenConfigurationAnswersNothingButAnError(array $environment, string $name): void
    {
        $this->server = new PhpServer($environment, migrate: false);

        $response = $this->server->browser()->get('/');

        $this->assertGeneric($response);
        self::assertStringContainsString($name, $this->server->output());
        self::assertStringNotContainsString(ApplicationTestCase::SYNTHETIC_KEY, $this->server->output());
        self::assertStringNotContainsString('synthetic-short', $this->server->output());
    }

    public function testADatabaseWithoutTablesIsUnavailableAndSaysNothing(): void
    {
        $this->server = new PhpServer(['APP_DEBUG' => 'false'], migrate: false);
        $this->server->project->dropServerTables();
        $browser = $this->server->browser();

        $health = $browser->get('/health');
        self::assertSame(503, $health->status);
        self::assertSame('{"status":"unavailable"}', $health->body);

        $response = $browser->signIn('owner@aurora.example.test', 'synthetic-password-42');
        $this->assertGeneric($response);
        self::assertStringNotContainsString('synthetic-password-42', $this->server->output());
    }

    public function testAnUnreachableDatabaseServerDoesNotLeakItsPassword(): void
    {
        if (!extension_loaded('pdo_mysql')) {
            self::fail('pdo_mysql is needed by this test.');
        }
        $this->server = new PhpServer(
            [
                'DB_DRIVER' => 'mysql',
                'DB_DATABASE' => 'synthetic',
                'DB_HOST' => '127.0.0.1',
                'DB_PORT' => '1',
                'DB_USER' => 'synthetic',
                'DB_PASSWORD' => 'synthetic-db-secret',
            ],
            migrate: false,
        );
        $browser = $this->server->browser();

        self::assertSame(503, $browser->get('/health')->status);
        $response = $browser->signIn('owner@aurora.example.test', 'synthetic-password-42');

        $this->assertGeneric($response);
        self::assertStringNotContainsString('synthetic-db-secret', $this->server->output() . $response->body);
        self::assertStringNotContainsString('synthetic-password-42', $this->server->output());
    }

    public function testAFailureInTheCodeIsLoggedAndNotShownEvenWithDebugInProduction(): void
    {
        $this->server = new PhpServer(['APP_ENV' => 'production', 'APP_DEBUG' => 'true']);
        $this->server->project->write('routes/web.php', <<<'PHP'
            <?php

            return static function (\GouveaTech\Http\Routing\Router $router): void {
                $router->get('/', static function (): never {
                    throw new \RuntimeException('synthetic internal detail');
                });
            };
            PHP);

        $response = $this->server->browser()->get('/');

        $this->assertGeneric($response);
        self::assertStringNotContainsString('synthetic internal detail', $response->body);
        self::assertStringContainsString('synthetic internal detail', $this->server->output());
        self::assertNotNull($response->header('X-Request-Id'));
    }

    public function testABrokenAdminQueryIsLogged(): void
    {
        $this->server = new PhpServer();
        $project = \App\Console\Project::open(
            $this->server->project->root,
            new \GouveaTech\Core\Environment\Environment($this->server->project->environment()),
        );
        $accounts = $project->accounts();
        $accounts->createUser(
            $accounts->tenant('aurora', 'Aurora'),
            'Editor',
            'editor@aurora.example.test',
            'synthetic-password-42',
            'editor',
        );
        $browser = $this->server->browser();
        self::assertSame(303, $browser->signIn('editor@aurora.example.test', 'synthetic-password-42')->status);
        $project->database()->connection()->executeStatement('ALTER TABLE projects RENAME TO projects_gone');
        unset($project, $accounts);
        gc_collect_cycles();

        $response = $browser->get('/admin/projects');

        self::assertSame(500, $response->status);
        self::assertStringNotContainsString('projects_gone', $response->body);
        self::assertStringContainsString('Admin persistence failed.', $this->server->output());
    }

    private function assertGeneric(Page $response): void
    {
        self::assertSame(500, $response->status, $response->body);
        self::assertSame('Internal Server Error', $response->body);
        self::assertNotNull($response->header('Content-Security-Policy'));
        self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
    }
}
