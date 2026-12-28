<?php

declare(strict_types=1);

namespace App\Auth;

/** Finds an account by its identifier. */
interface UserLookup
{
    public function find(string $id): ?User;
}
