<?php

declare(strict_types=1);

namespace App\Auth;

use GouveaTech\Authentication\Contract\AuthenticatableInterface;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Multitenant\TenantId;
use LogicException;

/** One account and the tenant it belongs to, as read from the database in the current request. */
final class User implements AuthenticatableInterface
{
    public const SUBJECT = 'user';

    /** The authentication context. The tenant is never chosen by the client: it comes from the account. */
    public const CONTEXT = 'app';

    public function __construct(
        public readonly int $id,
        public readonly int $tenantId,
        public readonly string $tenantName,
        public readonly string $name,
        public readonly string $email,
        public readonly string $role,
        private readonly string $passwordHash,
        private readonly int $version,
        private readonly bool $enabled,
    ) {
    }

    public function tenant(): TenantReference
    {
        return TenantReference::fromMultitenantId(TenantId::fromInteger($this->tenantId));
    }

    public function authenticationSubject(): string
    {
        return self::SUBJECT;
    }

    public function authenticationIdentifier(): string
    {
        return (string) $this->id;
    }

    public function authenticationContext(): string
    {
        return self::CONTEXT;
    }

    public function authenticationPasswordHash(): string
    {
        return $this->passwordHash;
    }

    public function authenticationVersion(): string
    {
        return (string) $this->version;
    }

    public function authenticationEnabled(): bool
    {
        return $this->enabled;
    }

    /** @return array<string, int|string> */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'tenantId' => $this->tenantId, 'role' => $this->role];
    }

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('A user carries a password hash and cannot be serialized.');
    }
}
