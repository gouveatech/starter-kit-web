<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\TemporaryProject;

final class CreateEnvTest extends TestCase
{
    public function testCreatesTheExampleAndNeverReplacesAnExistingEnvironmentFile(): void
    {
        $project = new TemporaryProject();
        try {
            $project->write('.env.example', "APP_ENV=production\nAUTH_RATE_LIMIT_KEY=\nAPP_ENCRYPTION_KEY=\n");

            self::assertSame(0, $this->runScript($project));
            self::assertMatchesRegularExpression(
                '#\\AAPP_ENV=production\nAUTH_RATE_LIMIT_KEY=[a-f0-9]{64}\nAPP_ENCRYPTION_KEY=[A-Za-z0-9+/]{43}=\n\\z#',
                (string) file_get_contents($project->root . '/.env'),
            );

            $project->write('.env', "APP_ENV=local\nAPP_DEBUG=true\n");
            self::assertSame(0, $this->runScript($project));
            self::assertSame("APP_ENV=local\nAPP_DEBUG=true\n", file_get_contents($project->root . '/.env'));
        } finally {
            $project->remove();
        }
    }

    public function testRefusesAnExampleWithoutAnEmptySecretLine(): void
    {
        $project = new TemporaryProject();
        try {
            $project->write('.env.example', "AUTH_RATE_LIMIT_KEY=copied-value\n");

            self::assertSame(1, $this->runScript($project));
            self::assertFileDoesNotExist($project->root . '/.env');
        } finally {
            $project->remove();
        }
    }

    private function runScript(TemporaryProject $project): int
    {
        $log = $project->root . '/create-env.log';
        $process = proc_open(
            [PHP_BINARY, 'scripts/create-env.php'],
            [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
            $project->root,
            null,
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            throw new RuntimeException('The environment creation script could not start.');
        }

        return proc_close($process);
    }
}
