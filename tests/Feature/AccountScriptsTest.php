<?php

declare(strict_types=1);

namespace Tests\Feature;

use RuntimeException;
use Tests\HttpTestCase;
use Tests\TemporaryProject;

/** The command line procedures: losing every factor, and upgrading an installation of an earlier version. */
final class AccountScriptsTest extends HttpTestCase
{
    public function testAnOperatorCanRemoveALostSecondFactor(): void
    {
        $session = $this->signedIn('owner@aurora.example.test');

        [$status, $output] = $this->script($this->server->project, 'reset-two-factor.php', ['--email=Owner@aurora.example.test']);

        self::assertSame(0, $status, $output);
        self::assertSame(1, preg_match('/^Two-factor setup code \(shown only now\): ([A-Z2-7-]+)$/m', $output, $match), $output);
        $setupCode = $match[1] ?? '';
        self::assertSame('/login', $session->get('/admin')->header('Location'));

        $browser = $this->server->browser();
        self::assertSame('/account/security', $browser->signIn('owner@aurora.example.test', self::PASSWORD)->header('Location'));
        self::assertSame(1, $this->total('user_two_factor', 'secret IS NOT NULL'));

        // Password alone cannot re-bind the authenticator after operator reset.
        $page = $browser->get('/account/security');
        self::assertSame(422, $browser->submit($page, '/account/security/2fa/start', ['password' => self::PASSWORD, 'setup_code' => 'AAAA-AAAA-AAAA-AAAA'])->status);

        $setup = $browser->submit($page, '/account/security/2fa/start', ['password' => self::PASSWORD, 'setup_code' => $setupCode]);
        self::assertSame(200, $setup->status);
        self::assertStringContainsString('<svg', $setup->body);

        self::assertSame(1, $this->script($this->server->project, 'reset-two-factor.php', ['--email=nobody@example.test'])[0]);
    }

    public function testCreateUserForRequiredRoleIssuesASetupCode(): void
    {
        [$status, $output] = $this->script($this->server->project, 'create-user.php', [
            '--tenant=acme',
            '--email=new-owner@acme.example.test',
            '--name=New Owner',
            '--role=owner',
        ]);
        self::assertSame(0, $status, $output);
        self::assertMatchesRegularExpression('/^Password \(shown only now\): [a-f0-9]{24}$/m', $output);
        self::assertMatchesRegularExpression('/^Two-factor setup code \(shown only now\): [A-Z2-7-]+$/m', $output);
    }

    public function testAnUnusableSetupCodeCreatesNoAccount(): void
    {
        $arguments = ['--tenant=acme', '--email=new-owner@acme.example.test', '--name=New Owner', '--role=owner'];
        [$status, $output] = $this->script($this->server->project, 'create-user.php', $arguments, true, [
            'APP_2FA_SETUP_CODE' => 'abc',
        ]);
        self::assertNotSame(0, $status, $output);
        self::assertSame(0, $this->total('users', 'email = ?', ['new-owner@acme.example.test']));
        self::assertSame(0, $this->total('tenants', 'slug = ?', ['acme']));
    }

    public function testUpgradingAddsTheKeyOnceAndKeepsTheRest(): void
    {
        $project = new TemporaryProject();
        try {
            $project->write('.env', "APP_ENV=local\nAUTH_RATE_LIMIT_KEY=synthetic-test-key-0123456789abcdef\n");

            [$status, $output] = $this->script($project, 'upgrade.php', [], false);
            self::assertSame(0, $status, $output);
            $upgraded = (string) file_get_contents($project->root . '/.env');
            self::assertStringStartsWith("APP_ENV=local\nAUTH_RATE_LIMIT_KEY=synthetic-test-key-0123456789abcdef\n", $upgraded);
            self::assertMatchesRegularExpression('#\nAPP_ENCRYPTION_KEY=[A-Za-z0-9+/]{43}=\n\z#', $upgraded);
            preg_match('/^APP_ENCRYPTION_KEY=(.+)$/m', $upgraded, $match);
            self::assertStringNotContainsString($match[1] ?? '', $output);

            self::assertSame(0, $this->script($project, 'upgrade.php', [], false)[0]);
            self::assertSame($upgraded, file_get_contents($project->root . '/.env'));
        } finally {
            $project->remove();
        }
    }

    public function testUpgradingFillsQuotedEmptyKeyAndIssuesSetupCodesForOwners(): void
    {
        $project = new TemporaryProject();
        try {
            $lines = [
                'APP_ENV=local',
                'AUTH_RATE_LIMIT_KEY=synthetic-test-key-0123456789abcdef',
                'APP_ENCRYPTION_KEY=""',
            ];
            foreach ($project->environment() as $name => $value) {
                if (str_starts_with($name, 'DB_')) {
                    $lines[] = $name . '="' . $value . '"';
                }
            }
            $project->write('.env', implode("\n", $lines) . "\n");
            $project->migrate();
            $opened = \App\Console\Project::open(
                $project->root,
                new \GouveaTech\Core\Environment\Environment($project->environment()),
            );
            $accounts = $opened->accounts();
            $tenant = $accounts->tenant('legacy', 'Legacy');
            $accounts->createUser($tenant, 'Legacy Owner', 'legacy@example.test', self::PASSWORD, 'owner');
            $accounts->createUser($tenant, 'Legacy Editor', 'editor@example.test', self::PASSWORD, 'editor');
            $accounts = null;
            $opened = null;
            gc_collect_cycles();

            [$status, $output] = $this->script($project, 'upgrade.php', [], false);
            self::assertSame(0, $status, $output);
            self::assertMatchesRegularExpression('/^APP_ENCRYPTION_KEY=[A-Za-z0-9+\/]{43}=$/m', (string) file_get_contents($project->root . '/.env'));
            self::assertMatchesRegularExpression('/^Two-factor setup code for legacy@example\.test \(shown only now\): [A-Z2-7-]+$/m', $output);
            self::assertStringNotContainsString('editor@example.test', $output);

            // Second run does not reissue codes or touch the key.
            [$secondStatus, $secondOutput] = $this->script($project, 'upgrade.php', [], false);
            self::assertSame(0, $secondStatus, $secondOutput);
            self::assertStringNotContainsString('legacy@example.test', $secondOutput);
        } finally {
            $project->remove();
        }
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $extra
     *
     * @return array{int, string}
     */
    private function script(
        TemporaryProject $project,
        string $script,
        array $arguments,
        bool $withSettings = true,
        array $extra = [],
    ): array {
        $log = $project->root . '/script.log';
        // Without settings, the script reads only the .env of the copy.
        $environment = array_filter(
            getenv(),
            static fn (string $name): bool => preg_match('/\A(?:APP|LOG|DB|AUTH|SESSION|SECURITY|MAIL|SMTP)_/', $name) !== 1,
            ARRAY_FILTER_USE_KEY,
        );
        if ($withSettings) {
            $environment = $project->environment() + $environment;
        }
        $environment = $extra + $environment;
        $process = proc_open(
            [PHP_BINARY, 'scripts/' . $script, ...$arguments],
            [1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
            $pipes,
            $project->root,
            $environment,
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            throw new RuntimeException('The script could not start.');
        }
        $status = proc_close($process);

        return [$status, (string) file_get_contents($log)];
    }
}
