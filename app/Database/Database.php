<?php

declare(strict_types=1);

namespace App\Database;

use GouveaTech\DataLayer\Connection;
use GouveaTech\Persistence\Connection\ConnectionRegistry;
use GouveaTech\Persistence\Transaction\TransactionManager;

/**
 * The default connection of one unit of work (a request or a command).
 *
 * SQLite needs two settings on every connection: foreign keys are off by default, and a writer must wait for
 * another one instead of failing at once.
 */
final class Database
{
    private ?Connection $connection = null;

    public function __construct(private readonly ConnectionRegistry $registry)
    {
    }

    public function connection(): Connection
    {
        if ($this->connection === null) {
            $connection = $this->registry->connection();
            if ($connection->driver() === 'sqlite') {
                $connection->executeStatement('PRAGMA foreign_keys = ON');
                $connection->executeStatement('PRAGMA busy_timeout = 5000');
            }
            $this->connection = $connection;
        }

        return $this->connection;
    }

    public function transactions(): TransactionManager
    {
        $this->connection();

        return $this->registry->transactions();
    }
}
