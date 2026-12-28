<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Auth\Recovery\DatabaseResetTokenStore;
use App\Security\Totp;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use RuntimeException;
use Tests\HttpTestCase;

/** Single use secrets presented by several processes at once, each with its own database connection. */
final class ConcurrencyTest extends HttpTestCase
{
    private const PROCESSES = 6;

    public function testARecoveryCodeIsConsumedByOneRequestOnly(): void
    {
        $id = $this->userId('owner@aurora.example.test');
        $codes = $this->application()->twoFactor()->regenerateCodes($id);

        self::assertSame(1, $this->race('code', $codes[0], $id));
        self::assertSame(1, $this->total('recovery_codes', 'used_at IS NOT NULL'));
    }

    public function testAnAuthenticatorCodeIsAcceptedByOneRequestOnly(): void
    {
        $id = $this->userId('owner@aurora.example.test');

        self::assertSame(1, $this->race('code', Totp::code(self::TOTP_SECRET, Totp::step(time())), $id));
    }

    public function testAResetTokenIsConsumedByOneRequestOnly(): void
    {
        $id = $this->userId('owner@aurora.example.test');
        $digest = hash('sha256', 'synthetic-token');
        (new DatabaseResetTokenStore($this->application()->database()))
            ->issue(new AuthenticatedIdentity('user', (string) $id, 'app', '1'), $digest, time() + 600);

        self::assertSame(1, $this->race('reset', $digest, $id));
        self::assertSame(0, $this->total('password_resets'));
    }

    public function testTheAttemptLimitHoldsUnderConcurrency(): void
    {
        self::assertSame(3, $this->race('limit', 'synthetic-bucket', 0));
    }

    public function testAnExpiredAttemptWindowResetsCleanlyUnderConcurrency(): void
    {
        $expired = hash('sha256', 'synthetic-expired-bucket');
        $otherExpired = hash('sha256', 'synthetic-other-expired');
        $this->database()->table('auth_attempts')->insert([
            'bucket' => $expired,
            'attempts' => 99,
            'window_start' => time() - 1000,
        ]);
        $this->database()->table('auth_attempts')->insert([
            'bucket' => $otherExpired,
            'attempts' => 50,
            'window_start' => time() - 1000,
        ]);

        self::assertSame(3, $this->race('limit', 'synthetic-expired-bucket', 0));
        self::assertSame(1, $this->total('auth_attempts'));
        self::assertSame(1, $this->total('auth_attempts', 'bucket = ? AND attempts = 6', [$expired]));
    }

    /** How many of the competing processes succeeded. */
    private function race(string $operation, string $argument, int $userId): int
    {
        $root = $this->server->project->root;
        $start = (string) (microtime(true) + 2.0);
        $environment = $this->server->project->environment() + getenv();
        $processes = [];
        for ($index = 0; $index < self::PROCESSES; $index++) {
            $output = $root . "/race-{$index}.log";
            $process = proc_open(
                [PHP_BINARY, dirname(__DIR__) . '/concurrency-worker.php', $root, $operation, $argument, (string) $userId, $start],
                [1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']],
                $pipes,
                $root,
                $environment,
                ['bypass_shell' => true],
            );
            if (!is_resource($process)) {
                throw new RuntimeException('A competing process could not start.');
            }
            $processes[$output] = $process;
        }
        $won = 0;
        foreach ($processes as $output => $process) {
            proc_close($process);
            $answer = (string) file_get_contents($output);
            self::assertSame(1, preg_match('/won=([01])\z/', $answer, $match), $answer);
            $won += (int) ($match[1] ?? 0);
        }

        return $won;
    }
}
