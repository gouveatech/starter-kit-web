<?php

declare(strict_types=1);

namespace App\Database;

use App\Bootstrap\BootstrapException;
use App\Bootstrap\Settings;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\Persistence\Connection\ConnectionFactory;
use GouveaTech\Persistence\Connection\ConnectionRegistry;

/** Turns config/database.php into the DataLayer connection configuration. */
final class DatabaseConfiguration
{
    public static function from(ConfigRepository $configuration): ConnectionConfig
    {
        $driver = Settings::requireString($configuration, 'database.driver');
        $database = Settings::requireString($configuration, 'database.database');
        if ($driver === 'sqlite') {
            return ConnectionConfig::sqlite(self::sqlitePath($configuration, $database));
        }
        if ($driver !== 'mysql' && $driver !== 'pgsql') {
            throw new BootstrapException("Configuration key 'database.driver' must be sqlite, mysql or pgsql.");
        }
        $host = Settings::requireString($configuration, 'database.host');
        $port = Settings::requireInteger($configuration, 'database.port', 0, 65535);
        $user = $configuration->string('database.user');
        $password = $configuration->string('database.password');
        $user = $user === '' ? null : $user;

        return $driver === 'mysql'
            ? ConnectionConfig::mysql($host, $database, $user, $password, $port === 0 ? 3306 : $port)
            : ConnectionConfig::pgsql($host, $database, $user, $password, $port === 0 ? 5432 : $port);
    }

    /** For command line tools, which run outside an HTTP request. */
    public static function registry(ConfigRepository $configuration): ConnectionRegistry
    {
        return new ConnectionRegistry(new ConnectionFactory(['default' => self::from($configuration)], 'default'));
    }

    private static function sqlitePath(ConfigRepository $configuration, string $path): string
    {
        // An in-memory database would be empty again on every request.
        if ($path === ':memory:') {
            throw new BootstrapException("Configuration key 'database.database' must be a file for SQLite.");
        }
        if (preg_match('#\A(?:/|\\\\|[A-Za-z]:[\\\\/])#', $path) === 1) {
            return $path;
        }

        return Settings::requireString($configuration, 'paths.root') . '/' . $path;
    }
}
