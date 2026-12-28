<?php

declare(strict_types=1);

namespace App\Auth;

use UnexpectedValueException;

/** Typed reading of a database row, the same for the three PDO drivers. */
final class Row
{
    /** @param array<array-key, mixed> $row */
    public static function integer(array $row, string $column): int
    {
        $value = $row[$column] ?? null;
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/\A-?[0-9]{1,18}\z/D', $value) === 1) {
            return (int) $value;
        }

        throw new UnexpectedValueException("Column '{$column}' is not an integer.");
    }

    /** @param array<array-key, mixed> $row */
    public static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;
        if (!is_string($value)) {
            throw new UnexpectedValueException("Column '{$column}' is not text.");
        }

        return $value;
    }

    /** @param array<array-key, mixed> $row */
    public static function flag(array $row, string $column): bool
    {
        // Anything unexpected counts as false, so an account is never enabled by accident.
        return in_array($row[$column] ?? null, [true, 1, '1'], true);
    }
}
