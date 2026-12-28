<?php

declare(strict_types=1);

namespace App\Auth;

use App\Database\Database;
use GouveaTech\Authentication\Contract\AuthenticationRateLimiterInterface;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\Exception\QueryException;

/**
 * A fixed window of attempts per bucket, shared by every server that uses the same database.
 *
 * Each call updates the row first, so concurrent callers queue on its lock and none of them is counted twice or
 * missed. A database failure is not caught: authentication then fails closed.
 */
final class DatabaseRateLimiter implements AuthenticationRateLimiterInterface
{
    public function __construct(
        private readonly Database $database,
        private readonly int $maximumAttempts,
        private readonly int $decaySeconds,
    ) {
    }

    public function acquire(#[\SensitiveParameter] string $bucket): bool
    {
        try {
            return $this->count($bucket);
        } catch (QueryException) {
            // Two first attempts of one bucket can race on the insert; the second one then finds the row.
            return $this->count($bucket);
        }
    }

    public function reset(#[\SensitiveParameter] string $bucket): void
    {
        $this->database->connection()->executeStatement(
            'DELETE FROM auth_attempts WHERE bucket = ?',
            [self::key($bucket)],
        );
    }

    private function count(#[\SensitiveParameter] string $bucket): bool
    {
        $key = self::key($bucket);
        $now = time();
        $oldest = $now - $this->decaySeconds;

        return $this->database->transactions()->transaction(function (Connection $db) use ($key, $now, $oldest): bool {
            $updated = $db->executeStatement(
                'UPDATE auth_attempts SET attempts = attempts + 1 WHERE bucket = ? AND window_start > ?',
                [$key, $oldest],
            );
            if ($updated === 1) {
                $row = $db->fetchOne('SELECT attempts FROM auth_attempts WHERE bucket = ?', [$key]);

                return $row !== null && Row::integer($row, 'attempts') <= $this->maximumAttempts;
            }
            $db->executeStatement('DELETE FROM auth_attempts WHERE window_start <= ?', [$oldest]);
            $db->table('auth_attempts')->insert(['bucket' => $key, 'attempts' => 1, 'window_start' => $now]);

            return true;
        });
    }

    private static function key(#[\SensitiveParameter] string $bucket): string
    {
        return hash('sha256', $bucket);
    }
}
