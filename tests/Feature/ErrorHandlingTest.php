<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Bootstrap\WebApplication;
use GouveaTech\Testing\Http\TestClient;
use PHPUnit\Framework\TestCase;
use Tests\TemporaryProject;

/** Failures inside a request, in a disposable project with a route that fails. */
final class ErrorHandlingTest extends TestCase
{
    private const FAILING_ROUTES = <<<'PHP'
        <?php
        return static function (\GouveaTech\Http\Routing\Router $router): void {
            $router->get('/fail', static function (): never {
                throw new RuntimeException('synthetic detail token=synthetic-secret');
            });
        };
        PHP;

    private TemporaryProject $project;
    private ?WebApplication $application = null;

    protected function setUp(): void
    {
        $this->project = new TemporaryProject();
        $this->project->write('routes/web.php', self::FAILING_ROUTES);
    }

    protected function tearDown(): void
    {
        $this->application?->shutdown();
        $this->project->remove();
    }

    public function testProductionHidesTheFailureAndLogsIt(): void
    {
        $this->client(['APP_ENV' => 'production', 'APP_DEBUG' => 'true'])->get('/fail')
            ->assertStatus(500)
            ->assertBodySame('Internal Server Error')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeaderContains('Content-Security-Policy', "default-src 'self'");

        $logs = $this->project->logs();
        self::assertStringContainsString('synthetic detail', $logs);
        self::assertStringNotContainsString('synthetic-secret', $logs);
        self::assertSame(1, substr_count($logs, 'Unhandled exception.'));
    }

    public function testLocalDebugShowsTheMessageWithoutPathsOrTrace(): void
    {
        $body = $this->client(['APP_ENV' => 'local', 'APP_DEBUG' => 'true'])->get('/fail')->assertStatus(500)->body();

        self::assertSame('synthetic detail token=synthetic-secret', $body);
    }

    public function testLocalWithoutDebugHidesTheFailure(): void
    {
        $this->client(['APP_ENV' => 'local'])->get('/fail')->assertStatus(500)->assertDontSee('synthetic');
    }

    public function testHealthIsUnavailableWhenLogsCannotBeWrittenAndDoesNotSayWhy(): void
    {
        $this->project->write('routes/web.php', (string) file_get_contents(dirname(__DIR__, 2) . '/routes/web.php'));
        $this->project->migrate();
        $client = $this->client([]);
        // The directory disappears after the application started and before it wrote anything: an open log file
        // would keep the directory in place on Windows.
        foreach (array_diff(scandir($this->project->root . '/storage/logs') ?: [], ['.', '..']) as $file) {
            unlink($this->project->root . '/storage/logs/' . $file);
        }
        self::assertTrue(rmdir($this->project->root . '/storage/logs'));

        $client->get('/health')->assertStatus(503)->assertExactJson(['status' => 'unavailable']);
    }

    /** @param array<string, string> $environment */
    private function client(array $environment): TestClient
    {
        $this->application = $this->project->application($environment);

        return new TestClient($this->application);
    }
}
