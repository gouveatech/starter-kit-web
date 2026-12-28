<?php

declare(strict_types=1);

namespace App\Auth\TwoFactor;

use App\Security\Totp;

/** Single-use codes for a lost authenticator: 80 random bits each, stored only as SHA-256 digests. */
final class RecoveryCodes
{
    public const COUNT = 10;

    /** @return list<string> as shown to the person: XXXX-XXXX-XXXX-XXXX */
    public static function generate(): array
    {
        $codes = [];
        for ($index = 0; $index < self::COUNT; $index++) {
            $codes[] = implode('-', str_split(Totp::base32(random_bytes(10)), 4));
        }

        return $codes;
    }

    /** The digest of what was typed, or null when it cannot be a recovery code. */
    public static function digest(#[\SensitiveParameter] string $typed): ?string
    {
        $code = strtoupper(str_replace(['-', ' '], '', $typed));

        return preg_match('/\A[A-Z2-7]{16}\z/D', $code) === 1 ? hash('sha256', $code) : null;
    }
}
