<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Throwable;

/**
 * Answers whether the application can do its work. Register the checks in AppServiceProvider.
 *
 * Services hold application rules in plain PHP: they receive what they need and do not use framework classes.
 */
final class HealthCheck
{
    /** @param list<Closure(): bool> $checks */
    public function __construct(private readonly array $checks)
    {
    }

    public function passes(): bool
    {
        foreach ($this->checks as $check) {
            try {
                if (!$check()) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }
}
