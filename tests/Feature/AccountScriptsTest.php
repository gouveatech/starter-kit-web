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
        self::assertSame('/login', $session->get('/admin')->header('Location'));
        self::assertSame(
            '/account/security',
            $this->server->browser()->signIn('owner@aurora.example.test', self::PASSWORD)->header('Location'),
        );
        self::assertSame(1, $this->total('user_two_factor', 'secret IS NOT NULL'));

        self::assertSame(1, $this->script($this->server->project, 'reset-two-factor.php', ['--email=nobody@example.test'])[0]);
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

    /**
     * @param list<string> $arguments
     * @return array{int, string}
     */
    private function script(TemporaryProject $project, string $script, array $arguments, bool $withSettings = true): array
    {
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
