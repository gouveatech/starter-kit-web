<?php

declare(strict_types=1);

namespace App\Console;

use App\Accounts\Accounts;
use App\Auth\TwoFactor\TwoFactor;
use App\Auth\UserRepository;
use App\Bootstrap\EnvironmentLoader;
use App\Bootstrap\Settings;
use App\Database\Database;
use App\Database\DatabaseConfiguration;
use App\Mail\MailSettings;
use App\Mail\Outbox;
use App\Providers\AppServiceProvider;
use App\Security\SecretBox;
use GouveaTech\Authentication\Credential\SecurityPasswordCredentialVerifier;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\Persistence\Connection\ConnectionRegistry;
use GouveaTech\Persistence\Migration\MigrationRunner;
use GouveaTech\Security\Password\PasswordHasher;
use GouveaTech\Security\Token\TokenGenerator;
use RuntimeException;

/** What the command line scripts need from a project: its configuration, database, migrations and accounts. */
final class Project
{
    private function __construct(
        private readonly string $root,
        public readonly ConfigRepository $configuration,
        private readonly ConnectionRegistry $connections,
    ) {
    }

    public static function open(string $root, ?Environment $environment = null): self
    {
        $configuration = Settings::load($root, $environment ?? EnvironmentLoader::forProject($root)->load());

        return new self($root, $configuration, DatabaseConfiguration::registry($configuration));
    }

    /** @return list<string> identifiers of the migrations applied now */
    public function migrate(): array
    {
        $this->createSqliteDirectory();

        return $this->runner()->migrate();
    }

    /** @return list<string> identifiers of the migrations undone now */
    public function rollback(): array
    {
        return $this->runner()->rollbackBatch();
    }

    public function database(): Database
    {
        return new Database($this->connections);
    }

    public function accounts(): Accounts
    {
        $database = $this->database();

        return new Accounts(
            $database,
            new UserRepository($database),
            new SecurityPasswordCredentialVerifier(new PasswordHasher(), new TokenGenerator()),
            array_keys(AppServiceProvider::roles($this->configuration)),
            Settings::requireInteger($this->configuration, 'auth.minimum_password_length', 8, 64),
        );
    }

    public function twoFactor(): TwoFactor
    {
        return new TwoFactor($this->database(), SecretBox::from($this->configuration));
    }

    /** Removes the second factor of an account and ends its sessions. False when there is no such account. */
    public function resetSecondFactor(string $email): bool
    {
        $database = $this->database();
        $users = new UserRepository($database);
        $user = $users->retrieveByCredentials($email, \App\Auth\User::CONTEXT);
        if ($user === null) {
            return false;
        }
        $id = (int) $user->authenticationIdentifier();
        $this->twoFactor()->disable($id);
        $users->advanceVersion($id);

        return true;
    }

    public function outbox(): Outbox
    {
        return new Outbox($this->database(), SecretBox::from($this->configuration));
    }

    public function mail(): MailSettings
    {
        return MailSettings::from($this->configuration);
    }

    private function runner(): MigrationRunner
    {
        return new MigrationRunner($this->connections, $this->root . '/database/migrations');
    }

    private function createSqliteDirectory(): void
    {
        $config = DatabaseConfiguration::from($this->configuration);
        if ($config->driver() !== 'sqlite') {
            return;
        }
        $directory = dirname(substr($config->dsn(), strlen('sqlite:')));
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('The database directory could not be created.');
        }
    }
}
