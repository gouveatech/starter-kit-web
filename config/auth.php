<?php

declare(strict_types=1);

return [
    // At least 32 characters, from AUTH_RATE_LIMIT_KEY. Never write a real key in this file.
    'rate_limit_key' => '',
    // Attempts per account, and per client address, inside one window of decay_seconds.
    'max_attempts' => 5,
    'max_attempts_per_address' => 30,
    'decay_seconds' => 900,
    'minimum_password_length' => 12,
    // Roles that must use two step verification, separated by commas. "owner" is always included.
    'two_factor_required_roles' => '',
    // How long the second step of the sign in waits after the password.
    'challenge_seconds' => 300,
    // How long a password reset link works.
    'recovery_token_seconds' => 3600,
];
