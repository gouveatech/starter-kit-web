<?php

declare(strict_types=1);

/*
 * Environment variables this application reads, and the configuration key each one overrides.
 * This is also the allowlist: other process variables are ignored, other names in .env are an error.
 *
 * Types: string, boolean, integer, environment.
 */
return [
    'APP_NAME' => ['app.name', 'string'],
    'APP_ENV' => ['app.environment', 'environment'],
    'APP_DEBUG' => ['app.debug', 'boolean'],
    'LOG_CHANNEL' => ['logging.channel', 'string'],
    'LOG_LEVEL' => ['logging.level', 'string'],
    'LOG_RETENTION_DAYS' => ['logging.retention_days', 'integer'],
    'SECURITY_HSTS_MAX_AGE' => ['security.hsts_max_age', 'integer'],
    'DB_DRIVER' => ['database.driver', 'string'],
    'DB_DATABASE' => ['database.database', 'string'],
    'DB_HOST' => ['database.host', 'string'],
    'DB_PORT' => ['database.port', 'integer'],
    'DB_USER' => ['database.user', 'string'],
    'DB_PASSWORD' => ['database.password', 'string'],
    'AUTH_RATE_LIMIT_KEY' => ['auth.rate_limit_key', 'string'],
    'AUTH_MAX_ATTEMPTS' => ['auth.max_attempts', 'integer'],
    'AUTH_MAX_ATTEMPTS_PER_ADDRESS' => ['auth.max_attempts_per_address', 'integer'],
    'AUTH_DECAY_SECONDS' => ['auth.decay_seconds', 'integer'],
    'SESSION_SECURE_COOKIE' => ['session.secure', 'boolean'],
    'SESSION_IDLE_SECONDS' => ['session.idle_seconds', 'integer'],
    'SESSION_LIFETIME_SECONDS' => ['session.lifetime_seconds', 'integer'],
];
