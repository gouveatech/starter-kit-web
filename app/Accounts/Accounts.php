<?php

declare(strict_types=1);

namespace App\Accounts;

use App\Auth\Row;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Database\Database;
use GouveaTech\Authentication\Contract\CredentialVerifierInterface;
use GouveaTech\DataLayer\Connection;
use InvalidArgumentException;

/** The rules for creating tenants and accounts and for changing passwords. */
final class Accounts
{
    /** @param list<string> $roles */
    public function __construct(
        private readonly Database $database,
        private readonly UserRepository $users,
        private readonly CredentialVerifierInterface $credentials,
        private readonly array $roles,
        private readonly int $minimumPasswordLength,
    ) {
    }

    /** Returns the tenant with this slug, creating it when it does not exist. */
    public function tenant(string $slug, string $name): int
    {
        if (preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?\z/D', $slug) !== 1) {
            throw new InvalidArgumentException('The tenant slug takes lowercase letters, digits and hyphens.');
        }
        $this->assertName($name);

        return $this->database->transactions()->transaction(function (Connection $db) use ($slug, $name): int {
            $row = $db->fetchOne('SELECT id FROM tenants WHERE slug = ?', [$slug]);

            return $row !== null
                ? Row::integer($row, 'id')
                : (int) $db->table('tenants')->insertGetId(['slug' => $slug, 'name' => $name]);
        });
    }

    public function createUser(
        int $tenantId,
        string $name,
        string $email,
        #[\SensitiveParameter] string $password,
        string $role,
    ): int {
        $this->assertName($name);
        $email = UserRepository::normalizeEmail($email);
        if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('The e-mail address is invalid.');
        }
        if (!in_array($role, $this->roles, true)) {
            throw new InvalidArgumentException('The role is not declared in config/authorization.php.');
        }
        $this->assertPassword($password);
        if ($this->users->retrieveByCredentials($email, User::CONTEXT) !== null) {
            throw new InvalidArgumentException('An account with this e-mail address already exists.');
        }

        return (int) $this->database->connection()->table('users')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => $name,
            'email' => $email,
            'password_hash' => $this->credentials->hash($password),
            'role' => $role,
        ]);
    }

    public function validateNewPassword(#[\SensitiveParameter] string $new): void
    {
        $this->assertPassword($new);
    }

    public function verifyCurrentPassword(User $user, #[\SensitiveParameter] string $current): bool
    {
        return $this->credentials->verify($current, $user->authenticationPasswordHash());
    }

    public function replaceValidatedPassword(User $user, #[\SensitiveParameter] string $new): bool
    {
        $this->assertPassword($new);

        return $this->users->replacePassword($user, $this->credentials->hash($new), $user->authenticationVersion());
    }

    /**
     * Replaces the password when the current one is right. The credential version advances, which ends every
     * session of this account.
     */
    public function changePassword(
        User $user,
        #[\SensitiveParameter] string $current,
        #[\SensitiveParameter] string $new,
    ): bool {
        $this->assertPassword($new);

        return $this->verifyCurrentPassword($user, $current)
            && $this->replaceValidatedPassword($user, $new);
    }

    private function assertName(string $name): void
    {
        if (trim($name) === '' || strlen($name) > 160 || preg_match('//u', $name) !== 1
            || preg_match('/[\x00-\x1f\x7f]/', $name) === 1
        ) {
            throw new InvalidArgumentException('The name must have 1 to 160 bytes of text.');
        }
    }

    private function assertPassword(#[\SensitiveParameter] string $password): void
    {
        if (strlen($password) < $this->minimumPasswordLength || !$this->credentials->isValidPassword($password)) {
            throw new InvalidArgumentException(
                "The password needs at least {$this->minimumPasswordLength} characters and at most 72 bytes.",
            );
        }
    }
}
