<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\DatabaseRateLimiter;
use App\Console\Project;
use GouveaTech\Core\Environment\Environment;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\TemporaryProject;

/** Accounts, migrations and the rate limiter against a real database. */
final class AccountsTest extends TestCase
{
    private TemporaryProject $copy;
    private ?Project $project = null;

    protected function setUp(): void
    {
        $this->copy = new TemporaryProject();
        $this->copy->migrate();
        $this->project = Project::open($this->copy->root, new Environment($this->copy->environment()));
    }

    protected function tearDown(): void
    {
        $this->project = null;
        gc_collect_cycles();
        $this->copy->remove();
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function invalidAccounts(): iterable
    {
        yield 'e-mail' => ['Name', 'not-an-address', 'synthetic-password-42', 'owner'];
        yield 'short password' => ['Name', 'a@example.test', 'short', 'owner'];
        yield 'long password' => ['Name', 'a@example.test', str_repeat('x', 73), 'owner'];
        yield 'role' => ['Name', 'a@example.test', 'synthetic-password-42', 'root'];
        yield 'name' => ["\n", 'a@example.test', 'synthetic-password-42', 'owner'];
    }

    #[DataProvider('invalidAccounts')]
    public function testInvalidAccountsAreRefused(string $name, string $email, string $password, string $role): void
    {
        $accounts = $this->project()->accounts();
        $tenant = $accounts->tenant('aurora', 'Aurora');

        $this->expectException(InvalidArgumentException::class);
        $accounts->createUser($tenant, $name, $email, $password, $role);
    }

    public function testEmailIsUniqueAcrossTenantsAndTheTenantIsReused(): void
    {
        $accounts = $this->project()->accounts();
        $first = $accounts->tenant('aurora', 'Aurora');
        self::assertSame($first, $accounts->tenant('aurora', 'Another name'));
        $accounts->createUser($first, 'Name', 'a@example.test', 'synthetic-password-42', 'owner');

        $this->expectException(InvalidArgumentException::class);
        $accounts->createUser(
            $accounts->tenant('boreal', 'Boreal'),
            'Name',
            'A@Example.test',
            'synthetic-password-42',
            'owner',
        );
    }

    public function testATenantSlugIsRestricted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->project()->accounts()->tenant('../Aurora', 'Aurora');
    }

    public function testTheLimiterCountsPerBucketAndForgetsAfterTheWindow(): void
    {
        $database = $this->project()->database();
        $limiter = new DatabaseRateLimiter($database, 2, 60);

        self::assertTrue($limiter->acquire('first'));
        self::assertTrue($limiter->acquire('first'));
        self::assertFalse($limiter->acquire('first'));
        self::assertTrue($limiter->acquire('second'));

        $limiter->reset('first');
        self::assertTrue($limiter->acquire('first'));

        $database->connection()->executeStatement('UPDATE auth_attempts SET attempts = 99, window_start = ?', [time() - 61]);
        self::assertTrue($limiter->acquire('second'));
        self::assertCount(1, $database->connection()->select('SELECT bucket FROM auth_attempts'));
    }

    public function testMigrationsCanBeUndoneAndAppliedAgain(): void
    {
        self::assertSame([], $this->project()->migrate());
        self::assertCount(4, $this->project()->rollback());
        self::assertCount(4, $this->project()->migrate());
    }

    private function project(): Project
    {
        return $this->project ?? self::fail('The project is not open.');
    }
}
