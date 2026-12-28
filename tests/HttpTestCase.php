<?php

declare(strict_types=1);

namespace Tests;

use App\Auth\Row;
use App\Console\Project;
use App\Security\SecretBox;
use App\Security\Totp;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\DataLayer\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

/** A running application with two synthetic tenants and one account per role in each. */
abstract class HttpTestCase extends TestCase
{
    public const PASSWORD = 'synthetic-password-42';

    /** The authenticator secret of the synthetic owners, whose role requires a second factor. */
    public const TOTP_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected PhpServer $server;

    /** @var array<string, int> */
    protected array $tenants = [];

    /** @var array<string, int> project id by tenant slug */
    protected array $projects = [];

    private ?Project $application = null;

    private string $lastServerOutput = '';

    /** @return array<string, string> */
    protected function settings(): array
    {
        return [];
    }

    protected function setUp(): void
    {
        $this->lastServerOutput = '';
        $this->server = new PhpServer($this->settings());
        $accounts = $this->application()->accounts();
        foreach (['aurora', 'boreal'] as $slug) {
            $this->tenants[$slug] = $accounts->tenant($slug, ucfirst($slug));
            foreach (['owner', 'editor', 'viewer'] as $role) {
                $accounts->createUser($this->tenants[$slug], ucfirst($role), "{$role}@{$slug}.example.test", self::PASSWORD, $role);
            }
            $this->enableSecondFactor("owner@{$slug}.example.test");
            $this->projects[$slug] = (int) $this->database()->table('projects')->insertGetId([
                'tenant_id' => $this->tenants[$slug],
                'name' => 'Synthetic ' . $slug . ' project',
                'status' => 'active',
            ]);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            $this->lastServerOutput = $this->server->output();
        }
        // Release the database file before the copy is removed.
        $this->application = null;
        gc_collect_cycles();
        if (isset($this->server)) {
            $this->server->stop();
        }
    }

    protected function onNotSuccessfulTest(Throwable $t): never
    {
        if ($this->lastServerOutput !== '') {
            $lines = array_values(array_filter(
                explode("\n", str_replace("\r", '', $this->lastServerOutput)),
                static fn (string $line): bool => $line !== '' && preg_match(
                    '/Unhandled|Exception|Error|Warning|Notice|"level":"error"|"status":5\d\d/i',
                    $line,
                ) === 1,
            ));
            if ($lines !== []) {
                fwrite(
                    STDERR,
                    "\n--- Server diagnostic (" . $this->name() . ") ---\n"
                    . implode("\n", array_slice($lines, -20))
                    . "\n--- End server diagnostic ---\n",
                );
            }
        }

        throw $t;
    }

    protected function userId(string $email): int
    {
        return Row::integer($this->database()->fetchOne('SELECT id FROM users WHERE email = ?', [$email]) ?? [], 'id');
    }

    protected function enableSecondFactor(string $email, string $secret = self::TOTP_SECRET): void
    {
        $id = $this->userId($email);
        $box = SecretBox::from($this->application()->configuration);
        $this->database()->table('user_two_factor')->insert([
            'user_id' => $id,
            'secret' => $box->seal($secret, 'totp-secret', (string) $id),
            'enabled_at' => time(),
            'last_step' => 0,
        ]);
    }

    /**
     * The current code of the account. The record of the last accepted step is cleared first, because a test
     * signs in more than once inside the 30 seconds of one code; the replay rule has its own tests.
     */
    protected function authenticatorCode(string $email, string $secret = self::TOTP_SECRET): string
    {
        $this->database()->executeStatement(
            'UPDATE user_two_factor SET last_step = 0 WHERE user_id = ?',
            [$this->userId($email)],
        );

        return Totp::code($secret, Totp::step(time()));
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

    /**
     * @param list<int|string> $parameters
     * @phpstan-impure
     */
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
        if ($response->header('Location') === '/login/verify') {
            $response = $browser->submit(
                $browser->get('/login/verify'),
                '/login/verify',
                ['code' => $this->authenticatorCode($email)],
            );
            self::assertSame(303, $response->status, $response->body);
        }
        self::assertSame('/admin', $response->header('Location'));

        return $browser;
    }
}
