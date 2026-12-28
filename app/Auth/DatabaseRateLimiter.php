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
 * Active buckets are incremented inside a short transaction so concurrent callers serialize on the row lock.
 * Creating or resetting a bucket happens outside that transaction so InnoDB never holds an X gap lock while
 * inserting a new row. A database failure is not caught past the retry budget: authentication fails closed.
 */
final class DatabaseRateLimiter implements AuthenticationRateLimiterInterface
{
    private const MAX_RACE_ATTEMPTS = 8;

    public function __construct(
        private readonly Database $database,
        private readonly int $maximumAttempts,
        private readonly int $decaySeconds,
    ) {
    }

    public function acquire(#[\SensitiveParameter] string $bucket): bool
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->count($bucket);
            } catch (QueryException $failure) {
                if ($attempt >= self::MAX_RACE_ATTEMPTS) {
                    throw $failure;
                }
                usleep(random_int(1_000, 5_000) * $attempt);
            }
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

        // Step 1: atomic increment on an active bucket. Commit/release at once when absent or expired so no gap
        // lock is held across the reset or insert below.
        $allowed = $this->database->transactions()->transaction(function (Connection $db) use ($key, $oldest): ?bool {
            $updated = $db->executeStatement(
                'UPDATE auth_attempts SET attempts = attempts + 1 WHERE bucket = ? AND window_start > ?',
                [$key, $oldest],
            );
            if ($updated !== 1) {
                return null;
            }
            $row = $db->fetchOne('SELECT attempts FROM auth_attempts WHERE bucket = ?', [$key]);

            return $row !== null && Row::integer($row, 'attempts') <= $this->maximumAttempts;
        }, attempts: 5);
        if ($allowed !== null) {
            return $allowed;
        }

        // Step 2: atomic in-place reset for an expired bucket (avoids DELETE + INSERT locking races).
        $connection = $this->database->connection();
        $reset = $connection->executeStatement(
            'UPDATE auth_attempts SET attempts = 1, window_start = ? WHERE bucket = ? AND window_start <= ?',
            [$now, $key, $oldest],
        );
        if ($reset === 1) {
            $this->pruneExpired($oldest);

            return 1 <= $this->maximumAttempts;
        }

        // Step 3: isolated insert for a new bucket. Under contention only one caller inserts; the others hit the
        // unique constraint and retry into Step 1 without deadlocking.
        $connection->table('auth_attempts')->insert(['bucket' => $key, 'attempts' => 1, 'window_start' => $now]);
        $this->pruneExpired($oldest);

        return 1 <= $this->maximumAttempts;
    }

    private function pruneExpired(int $oldest): void
    {
        try {
            $this->database->connection()->executeStatement(
                'DELETE FROM auth_attempts WHERE window_start <= ?',
                [$oldest],
            );
        } catch (QueryException) {
            // Opportunistic cleanup must never turn an already-counted attempt into a failure or deadlock.
        }
    }

    private static function key(#[\SensitiveParameter] string $bucket): string
    {
        return hash('sha256', $bucket);
    }
}
