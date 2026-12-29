<?php

declare(strict_types=1);

namespace App\Auth\TwoFactor;

use App\Auth\Row;
use App\Database\Database;
use App\Security\SecretBox;
use App\Security\Totp;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\Exception\QueryException;

/**
 * The second factor of the accounts. Every change that decides whether a code is accepted is one conditional
 * statement, so two requests with the same code cannot both succeed.
 *
 * The account id always comes from the authenticated session, never from the request.
 */
final class TwoFactor
{
    public const ENROLLMENT_SECONDS = 900;
    private const PURPOSE = 'totp-secret';

    public function __construct(private readonly Database $database, private readonly SecretBox $box)
    {
    }

    public function isEnabled(int $userId): bool
    {
        return $this->secret($userId) !== null;
    }

    /** Creates a secret that only counts after confirm(). The one in use, if any, stays until then. */
    public function begin(int $userId, #[\SensitiveParameter] ?string $sessionToken = null): string
    {
        $secret = Totp::newSecret();
        $sealed = $this->box->seal($secret, self::PURPOSE, (string) $userId);
        $sessionHash = $sessionToken !== null && $sessionToken !== '' ? hash('sha256', $sessionToken) : null;
        $this->ensureRow($userId);
        $this->database->connection()->executeStatement(
            'UPDATE user_two_factor SET pending_secret = ?, pending_at = ?, pending_session_hash = ? WHERE user_id = ?',
            [$sealed, time(), $sessionHash, $userId],
        );

        return $secret;
    }

    /** Generates or stores a one-time setup code digest for the first authenticator enrollment. */
    public function issueEnrollmentCode(int $userId, #[\SensitiveParameter] ?string $plainCode = null): string
    {
        $code = $plainCode !== null ? trim($plainCode) : RecoveryCodes::generate()[0];
        $digest = self::enrollmentDigest($code);
        if ($digest === null) {
            throw new \InvalidArgumentException('The two-factor setup code must contain at least 12 characters.');
        }
        $this->ensureRow($userId);
        $this->database->connection()->executeStatement(
            'UPDATE user_two_factor SET enrollment_code_hash = ? WHERE user_id = ?',
            [$digest, $userId],
        );

        return $code;
    }

    public static function acceptsEnrollmentCode(#[\SensitiveParameter] string $code): bool
    {
        return self::enrollmentDigest($code) !== null;
    }

    public function hasEnrollmentCode(int $userId): bool
    {
        return $this->enrollmentHash($userId) !== null;
    }

    public function verifyEnrollmentCode(int $userId, #[\SensitiveParameter] string $code): bool
    {
        $stored = $this->enrollmentHash($userId);
        $candidate = self::enrollmentDigest($code);

        return $stored !== null && $candidate !== null && hash_equals($stored, $candidate);
    }

    /** The secret being configured, to show it again after a mistyped code. Never the one in use. */
    public function pendingSecret(int $userId, #[\SensitiveParameter] ?string $sessionToken = null): ?string
    {
        $sealed = $this->pending($userId, $sessionToken);

        return $sealed === null ? null : $this->box->open($sealed, self::PURPOSE, (string) $userId);
    }

    public function cancel(int $userId, #[\SensitiveParameter] ?string $sessionToken = null): void
    {
        $row = $this->pendingRow($userId);
        if ($row === null || !$this->matchesPendingSession($row, $sessionToken)) {
            return;
        }
        $this->database->connection()->executeStatement(
            'UPDATE user_two_factor SET pending_secret = NULL, pending_at = NULL, pending_session_hash = NULL WHERE user_id = ?',
            [$userId],
        );
    }

    /**
     * Puts the pending secret in use when the code proves the authenticator has it, and replaces the recovery codes.
     *
     * @return list<string>|null the new recovery codes, or null when the code is wrong or the enrollment expired
     */
    public function confirm(int $userId, #[\SensitiveParameter] string $code, #[\SensitiveParameter] ?string $sessionToken = null): ?array
    {
        $sealed = $this->pending($userId, $sessionToken);
        if ($sealed === null) {
            return null;
        }
        $step = Totp::matchingStep(
            $this->box->open($sealed, self::PURPOSE, (string) $userId),
            str_replace(' ', '', trim($code)),
            time(),
        );
        if ($step === null) {
            return null;
        }

        return $this->database->transactions()->transaction(
            function (Connection $db) use ($userId, $sealed, $step, $sessionToken): ?array {
                $sessionHash = $sessionToken !== null && $sessionToken !== '' ? hash('sha256', $sessionToken) : null;
                $changed = $sessionHash === null
                    ? $db->executeStatement(
                        'UPDATE user_two_factor SET secret = pending_secret, pending_secret = NULL, pending_at = NULL, '
                        . 'pending_session_hash = NULL, enrollment_code_hash = NULL, last_step = ?, enabled_at = ? '
                        . 'WHERE user_id = ? AND pending_secret = ? AND pending_session_hash IS NULL',
                        [$step, time(), $userId, $sealed],
                    )
                    : $db->executeStatement(
                        'UPDATE user_two_factor SET secret = pending_secret, pending_secret = NULL, pending_at = NULL, '
                        . 'pending_session_hash = NULL, enrollment_code_hash = NULL, last_step = ?, enabled_at = ? '
                        . 'WHERE user_id = ? AND pending_secret = ? AND pending_session_hash = ?',
                        [$step, time(), $userId, $sealed, $sessionHash],
                    );

                return $changed === 1 ? $this->replaceCodes($db, $userId) : null;
            },
        );
    }

    /** An authenticator code (accepted once) or a recovery code (consumed). */
    public function verify(int $userId, #[\SensitiveParameter] string $code): ?SecondFactorKind
    {
        $code = trim($code);
        if ($this->verifyTotp($userId, $code)) {
            return SecondFactorKind::Authenticator;
        }

        return $this->consumeRecoveryCode($userId, $code) ? SecondFactorKind::RecoveryCode : null;
    }

    public function verifyTotp(int $userId, #[\SensitiveParameter] string $code): bool
    {
        $sealed = $this->secret($userId);
        if ($sealed === null) {
            return false;
        }
        $secret = $this->box->open($sealed, self::PURPOSE, (string) $userId);
        $step = Totp::matchingStep($secret, str_replace(' ', '', $code), time());
        if ($step === null) {
            return false;
        }
        // Only a step newer than the last accepted one: the same code never works twice.
        $accepted = $this->database->connection()->executeStatement(
            'UPDATE user_two_factor SET last_step = ? WHERE user_id = ? AND secret = ? AND last_step < ?',
            [$step, $userId, $sealed, $step],
        ) === 1;
        if ($accepted && $this->box->needsRotation($sealed)) {
            $this->database->connection()->executeStatement(
                'UPDATE user_two_factor SET secret = ? WHERE user_id = ? AND secret = ?',
                [$this->box->seal($secret, self::PURPOSE, (string) $userId), $userId, $sealed],
            );
        }

        return $accepted;
    }

    /** @return list<string> the new codes; the previous ones stop working */
    public function regenerateCodes(int $userId): array
    {
        return $this->database->transactions()->transaction(
            fn (Connection $db): array => $this->replaceCodes($db, $userId),
        );
    }

    public function remainingCodes(int $userId): int
    {
        return Row::integer($this->database->connection()->fetchOne(
            'SELECT COUNT(*) AS total FROM recovery_codes WHERE user_id = ? AND used_at IS NULL',
            [$userId],
        ) ?? [], 'total');
    }

    public function disable(int $userId): void
    {
        $this->database->transactions()->transaction(static function (Connection $db) use ($userId): bool {
            $db->executeStatement('DELETE FROM recovery_codes WHERE user_id = ?', [$userId]);
            $db->executeStatement('DELETE FROM user_two_factor WHERE user_id = ?', [$userId]);

            return true;
        });
    }

    private function consumeRecoveryCode(int $userId, #[\SensitiveParameter] string $typed): bool
    {
        $digest = RecoveryCodes::digest($typed);

        return $digest !== null && $this->database->connection()->executeStatement(
            'UPDATE recovery_codes SET used_at = ? WHERE user_id = ? AND code_hash = ? AND used_at IS NULL',
            [time(), $userId, $digest],
        ) === 1;
    }

    /** @return list<string> */
    private function replaceCodes(Connection $db, int $userId): array
    {
        $codes = RecoveryCodes::generate();
        $db->executeStatement('DELETE FROM recovery_codes WHERE user_id = ?', [$userId]);
        foreach ($codes as $code) {
            $db->table('recovery_codes')->insert(['user_id' => $userId, 'code_hash' => RecoveryCodes::digest($code)]);
        }

        return $codes;
    }

    private function ensureRow(int $userId): void
    {
        $connection = $this->database->connection();
        if ($this->hasRow($connection, $userId)) {
            return;
        }
        try {
            $connection->table('user_two_factor')->insert(['user_id' => $userId, 'last_step' => 0]);
        } catch (QueryException $failure) {
            // Another request of the same account created it first.
            if (!$this->hasRow($connection, $userId)) {
                throw $failure;
            }
        }
    }

    /** @phpstan-impure another request may create the row between two calls */
    private function hasRow(Connection $connection, int $userId): bool
    {
        return $connection->fetchOne('SELECT user_id FROM user_two_factor WHERE user_id = ?', [$userId]) !== null;
    }

    private function secret(int $userId): ?string
    {
        $row = $this->database->connection()->fetchOne('SELECT secret FROM user_two_factor WHERE user_id = ?', [$userId]);

        return $row !== null && is_string($row['secret'] ?? null) ? $row['secret'] : null;
    }

    private function pending(int $userId, #[\SensitiveParameter] ?string $sessionToken = null): ?string
    {
        $row = $this->pendingRow($userId);
        if ($row === null || !$this->matchesPendingSession($row, $sessionToken)) {
            return null;
        }

        return is_string($row['pending_secret'] ?? null) ? $row['pending_secret'] : null;
    }

    /** @return array<array-key, mixed>|null */
    private function pendingRow(int $userId): ?array
    {
        return $this->database->connection()->fetchOne(
            'SELECT pending_secret, pending_session_hash FROM user_two_factor WHERE user_id = ? AND pending_at > ?',
            [$userId, time() - self::ENROLLMENT_SECONDS],
        );
    }

    /** @param array<array-key, mixed> $row */
    private function matchesPendingSession(array $row, #[\SensitiveParameter] ?string $sessionToken): bool
    {
        $stored = $row['pending_session_hash'] ?? null;
        if (!is_string($stored)) {
            return true;
        }
        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }

        return hash_equals($stored, hash('sha256', $sessionToken));
    }

    private function enrollmentHash(int $userId): ?string
    {
        $row = $this->database->connection()->fetchOne(
            'SELECT enrollment_code_hash FROM user_two_factor WHERE user_id = ?',
            [$userId],
        );

        return $row !== null && is_string($row['enrollment_code_hash'] ?? null) ? $row['enrollment_code_hash'] : null;
    }

    private static function enrollmentDigest(#[\SensitiveParameter] string $code): ?string
    {
        $normalized = strtoupper(str_replace([' ', '-'], '', trim($code)));
        if (strlen($normalized) < 12 || preg_match('/[\x00-\x1F\x7F]/', $normalized) === 1) {
            return null;
        }

        return hash('sha256', $normalized);
    }
}
