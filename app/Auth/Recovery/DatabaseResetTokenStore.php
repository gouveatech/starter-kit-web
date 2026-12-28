<?php

declare(strict_types=1);

namespace App\Auth\Recovery;

use App\Auth\Row;
use App\Database\Database;
use GouveaTech\Authentication\Contract\PasswordResetTokenStoreInterface;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\Exception\QueryException;

/** Password reset tokens: one per account, only the SHA-256 digest, consumed by deleting the row. */
final class DatabaseResetTokenStore implements PasswordResetTokenStoreInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function issue(
        #[\SensitiveParameter] AuthenticatedIdentity $identity,
        #[\SensitiveParameter] string $tokenDigest,
        int $expiresAt,
    ): void {
        $write = static function (Connection $db) use ($identity, $tokenDigest, $expiresAt): bool {
            // Deleting first takes the write lock, so concurrent requests leave one token.
            $db->executeStatement('DELETE FROM password_resets WHERE user_id = ?', [(int) $identity->identifier]);
            $db->table('password_resets')->insert([
                'user_id' => (int) $identity->identifier,
                'token_digest' => $tokenDigest,
                'context' => $identity->context,
                'credential_version' => $identity->version,
                'expires_at' => $expiresAt,
            ]);

            return true;
        };
        try {
            $this->database->transactions()->transaction($write);
        } catch (QueryException) {
            $this->database->transactions()->transaction($write);
        }
    }

    public function findValid(
        #[\SensitiveParameter] string $tokenDigest,
        int $now,
        #[\SensitiveParameter] string $expectedContext,
    ): ?AuthenticatedIdentity {
        $row = $this->database->connection()->fetchOne(
            'SELECT user_id, context, credential_version FROM password_resets '
            . 'WHERE token_digest = ? AND context = ? AND expires_at > ?',
            [$tokenDigest, $expectedContext, $now],
        );

        return $row === null ? null : new AuthenticatedIdentity(
            \App\Auth\User::SUBJECT,
            (string) Row::integer($row, 'user_id'),
            Row::string($row, 'context'),
            Row::string($row, 'credential_version'),
        );
    }

    public function consume(
        #[\SensitiveParameter] string $tokenDigest,
        int $now,
        #[\SensitiveParameter] string $expectedContext,
    ): ?AuthenticatedIdentity {
        $identity = $this->findValid($tokenDigest, $now, $expectedContext);
        if ($identity === null) {
            return null;
        }
        // Of two requests with the same token, only the one that deletes the row receives the identity.
        $deleted = $this->database->connection()->executeStatement(
            'DELETE FROM password_resets WHERE token_digest = ? AND context = ? AND expires_at > ?',
            [$tokenDigest, $expectedContext, $now],
        );

        return $deleted === 1 ? $identity : null;
    }

    public function revokeToken(#[\SensitiveParameter] string $tokenDigest): void
    {
        $this->database->connection()->executeStatement(
            'DELETE FROM password_resets WHERE token_digest = ?',
            [$tokenDigest],
        );
    }

    public function revokeFor(#[\SensitiveParameter] AuthenticatedIdentity $identity): void
    {
        $this->database->connection()->executeStatement(
            'DELETE FROM password_resets WHERE user_id = ? AND credential_version = ?',
            [(int) $identity->identifier, $identity->version],
        );
    }
}
