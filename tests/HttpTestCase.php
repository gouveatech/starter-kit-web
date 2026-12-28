<?php

declare(strict_types=1);

namespace Tests;

use App\Auth\Row;
use App\Console\Project;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\DataLayer\Connection;
use PHPUnit\Framework\TestCase;

/** A running application with two synthetic tenants and one account per role in each. */
abstract class HttpTestCase extends TestCase
{
    public const PASSWORD = 'synthetic-password-42';

    protected PhpServer $server;

    /** @var array<string, int> */
    protected array $tenants = [];

    /** @var array<string, int> project id by tenant slug */
    protected array $projects = [];

    private ?Project $application = null;

    /** @return array<string, string> */
    protected function settings(): array
    {
        return [];
    }

    protected function setUp(): void
    {
        $this->server = new PhpServer($this->settings());
        $accounts = $this->application()->accounts();
        foreach (['aurora', 'boreal'] as $slug) {
            $this->tenants[$slug] = $accounts->tenant($slug, ucfirst($slug));
            foreach (['owner', 'editor', 'viewer'] as $role) {
                $accounts->createUser($this->tenants[$slug], ucfirst($role), "{$role}@{$slug}.example.test", self::PASSWORD, $role);
            }
            $this->projects[$slug] = (int) $this->database()->table('projects')->insertGetId([
                'tenant_id' => $this->tenants[$slug],
                'name' => 'Synthetic ' . $slug . ' project',
                'status' => 'active',
            ]);
        }
    }

    protected function tearDown(): void
    {
        // Release the database file before the copy is removed.
        $this->application = null;
        gc_collect_cycles();
        $this->server->stop();
    }

    protected function application(): Project
    {
        return $this->application ??= Project::open(
            $this->server->project->root,
            new Environment($this->settings() + $this->server->project->environment()),
        );
    }

    protected function database(): Connection
    {
        return $this->application()->database()->connection();
    }

    /** @param list<int|string> $parameters */
    protected function total(string $table, string $condition = '1 = 1', array $parameters = []): int
    {
        return Row::integer(
            $this->database()->fetchOne("SELECT COUNT(*) AS total FROM {$table} WHERE {$condition}", $parameters) ?? [],
            'total',
        );
    }

    protected function signedIn(string $email, string $password = self::PASSWORD): Browser
    {
        $browser = $this->server->browser();
        $response = $browser->signIn($email, $password);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/admin', $response->header('Location'));

        return $browser;
    }
}
