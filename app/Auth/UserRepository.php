<?php

declare(strict_types=1);

namespace App\Auth;

use App\Database\Database;
use GouveaTech\Authentication\Contract\AuthenticatableInterface;
use GouveaTech\Authentication\Contract\UserProviderInterface;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;

/** Reads accounts together with their tenant. An account of a disabled tenant is a disabled account. */
final class UserRepository implements UserProviderInterface, UserLookup
{
    private const SELECT = 'SELECT u.id, u.tenant_id, u.name, u.email, u.role, u.password_hash, u.version, u.active, '
        . 't.name AS tenant_name, t.active AS tenant_active FROM users u INNER JOIN tenants t ON t.id = u.tenant_id ';

    public function __construct(private readonly Database $database)
    {
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public function find(string $id): ?User
    {
        if (preg_match('/\A[1-9][0-9]{0,17}\z/D', $id) !== 1) {
            return null;
        }

        return $this->user($this->database->connection()->fetchOne(self::SELECT . 'WHERE u.id = ?', [(int) $id]));
    }

    public function retrieveByCredentials(
        #[\SensitiveParameter] string $identifier,
        #[\SensitiveParameter] string $context,
    ): ?AuthenticatableInterface {
        $email = self::normalizeEmail($identifier);
        if ($context !== User::CONTEXT || $email === '' || strlen($email) > 190 || preg_match('//u', $email) !== 1) {
            return null;
        }

        return $this->user($this->database->connection()->fetchOne(self::SELECT . 'WHERE u.email = ?', [$email]));
    }

    public function retrieveByIdentity(#[\SensitiveParameter] AuthenticatedIdentity $identity): ?AuthenticatableInterface
    {
        return $identity->subject === User::SUBJECT && $identity->context === User::CONTEXT
            ? $this->find($identity->identifier)
            : null;
    }

    public function updatePasswordHash(
        #[\SensitiveParameter] AuthenticatableInterface $user,
        #[\SensitiveParameter] string $passwordHash,
        #[\SensitiveParameter] string $expectedVersion,
    ): bool {
        return $this->database->connection()->executeStatement(
            'UPDATE users SET password_hash = ? WHERE id = ? AND version = ?',
            [$passwordHash, (int) $user->authenticationIdentifier(), (int) $expectedVersion],
        ) === 1;
    }

    public function replacePassword(
        #[\SensitiveParameter] AuthenticatableInterface $user,
        #[\SensitiveParameter] string $passwordHash,
        #[\SensitiveParameter] string $expectedVersion,
    ): bool {
        return $this->database->connection()->executeStatement(
            'UPDATE users SET password_hash = ?, version = version + 1 WHERE id = ? AND version = ?',
            [$passwordHash, (int) $user->authenticationIdentifier(), (int) $expectedVersion],
        ) === 1;
    }

    /** Ends every session of the account, and any password reset link, by moving to a new credential version. */
    public function advanceVersion(int $id): void
    {
        $this->database->connection()->executeStatement('UPDATE users SET version = version + 1 WHERE id = ?', [$id]);
    }

    /** @param array<array-key, mixed>|null $row */
    private function user(?array $row): ?User
    {
        if ($row === null) {
            return null;
        }

        return new User(
            Row::integer($row, 'id'),
            Row::integer($row, 'tenant_id'),
            Row::string($row, 'tenant_name'),
            Row::string($row, 'name'),
            Row::string($row, 'email'),
            Row::string($row, 'role'),
            Row::string($row, 'password_hash'),
            Row::integer($row, 'version'),
            Row::flag($row, 'active') && Row::flag($row, 'tenant_active'),
        );
    }
}
