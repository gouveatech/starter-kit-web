<?php

declare(strict_types=1);

namespace App\Auth;

use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Contract\PermissionAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\RoleAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\TenantMembershipProviderInterface;
use GouveaTech\Authorization\Decision\AuthorizationVote;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Role\RoleName;

/**
 * Answers GouveaTech Authorization from the database and config/authorization.php.
 *
 * The account is read again for every decision, so a changed role or a disabled account takes effect at once.
 */
final class AccessProvider implements
    PermissionAssignmentProviderInterface,
    RoleAssignmentProviderInterface,
    TenantMembershipProviderInterface
{
    /** @param array<string, list<string>> $roles */
    public function __construct(private readonly UserRepository $users, private readonly array $roles)
    {
    }

    public function directVotesFor(
        AuthorizationPrincipal $principal,
        PermissionName $permission,
        AuthorizationContext $context,
    ): iterable {
        return [];
    }

    public function rolesFor(AuthorizationPrincipal $principal, AuthorizationContext $context): iterable
    {
        $user = $context->tenant === null ? null : $this->member($principal, $context->tenant);

        return $user !== null && isset($this->roles[$user->role]) ? [new RoleName($user->role)] : [];
    }

    public function roleVotesFor(
        RoleName $role,
        AuthorizationPrincipal $principal,
        PermissionName $permission,
        AuthorizationContext $context,
    ): iterable {
        return in_array($permission->value, $this->roles[$role->value] ?? [], true) ? [AuthorizationVote::GRANT] : [];
    }

    public function belongsTo(AuthorizationPrincipal $principal, TenantReference $tenant): bool
    {
        return $this->member($principal, $tenant) !== null;
    }

    private function member(AuthorizationPrincipal $principal, TenantReference $tenant): ?User
    {
        if ($principal->subject !== User::SUBJECT || $principal->context !== User::CONTEXT) {
            return null;
        }
        $user = $this->users->find($principal->identifier);

        return $user !== null
            && $user->authenticationEnabled()
            && $user->authenticationVersion() === $principal->version
            && $user->tenant()->equals($tenant)
            ? $user
            : null;
    }
}
