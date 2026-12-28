<?php

declare(strict_types=1);

namespace App\Auth\TwoFactor;

use App\Bootstrap\BootstrapException;

/** Which roles must have the second factor. The administrator role always must. */
final class Policy
{
    public const ADMINISTRATOR = 'owner';

    /** @param list<string> $requiredRoles */
    private function __construct(private readonly array $requiredRoles)
    {
    }

    /** @param list<string> $declaredRoles */
    public static function from(string $configured, array $declaredRoles): self
    {
        $roles = [self::ADMINISTRATOR];
        foreach (explode(',', $configured) as $role) {
            $role = trim($role);
            if ($role === '') {
                continue;
            }
            // A misspelled role would silently leave accounts without the requirement.
            if (!in_array($role, $declaredRoles, true)) {
                throw new BootstrapException(
                    'AUTH_2FA_REQUIRED_ROLES names a role that config/authorization.php does not declare.',
                );
            }
            $roles[] = $role;
        }

        return new self(array_values(array_unique($roles)));
    }

    public function requires(string $role): bool
    {
        return in_array($role, $this->requiredRoles, true);
    }
}
