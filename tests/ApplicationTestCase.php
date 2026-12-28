<?php

declare(strict_types=1);

namespace Tests;

use App\Bootstrap\WebApplication;
use Closure;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\Testing\Http\TestClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Boots the real application, through bootstrap/app.php, with an environment controlled by the test. */
abstract class ApplicationTestCase extends TestCase
{
    public const SYNTHETIC_KEY = 'synthetic-test-key-0123456789abcdef';

    /** @var list<WebApplication> */
    private array $applications = [];

    /** 32 synthetic bytes, never a real key. */
    public const SYNTHETIC_ENCRYPTION_KEY = 'c3ludGhldGljLWVuY3J5cHRpb24ta2V5LTAxMjM0NSE=';

    private static ?TemporaryProject $migrated = null;

    public static function tearDownAfterClass(): void
    {
        self::$migrated?->remove();
        self::$migrated = null;
        parent::tearDownAfterClass();
    }

    /** An empty migrated SQLite file, outside the project under test. */
    private static function database(): string
    {
        if (self::$migrated === null) {
            self::$migrated = new TemporaryProject();
            $project = \App\Console\Project::open(self::$migrated->root, new Environment([
                'AUTH_RATE_LIMIT_KEY' => self::SYNTHETIC_KEY,
                'APP_ENCRYPTION_KEY' => self::SYNTHETIC_ENCRYPTION_KEY,
            ]));
            $project->migrate();
        }

        return self::$migrated->root . '/storage/database/app.sqlite';
    }

    /** @param array<string, string> $environment */
    protected function application(array $environment = []): WebApplication
    {
        $bootstrap = require dirname(__DIR__) . '/bootstrap/app.php';
        if (!$bootstrap instanceof Closure) {
            throw new RuntimeException('bootstrap/app.php must return a closure.');
        }
        // Tests log to stderr only from "critical" up, so expected failures do not fill storage/logs.
        $application = $bootstrap(new Environment($environment + [
            'AUTH_RATE_LIMIT_KEY' => self::SYNTHETIC_KEY,
            'APP_ENCRYPTION_KEY' => self::SYNTHETIC_ENCRYPTION_KEY,
            'DB_DATABASE' => self::database(),
            'LOG_CHANNEL' => 'stderr',
            'LOG_LEVEL' => 'critical',
        ]));
        if (!$application instanceof WebApplication) {
            throw new RuntimeException('bootstrap/app.php must build a WebApplication.');
        }
        $this->applications[] = $application;

        return $application;
    }

    /** @param array<string, string> $environment */
    protected function client(array $environment = []): TestClient
    {
        return new TestClient($this->application($environment));
    }

    protected function tearDown(): void
    {
        foreach ($this->applications as $application) {
            $application->shutdown();
        }
        $this->applications = [];
        parent::tearDown();
    }
}
