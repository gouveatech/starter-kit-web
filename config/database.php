<?php

declare(strict_types=1);

return [
    // sqlite, mysql or pgsql.
    'driver' => 'sqlite',
    // SQLite: a file path, relative to the project root unless absolute. Others: the database name.
    'database' => 'storage/database/app.sqlite',
    'host' => '127.0.0.1',
    // 0 uses the default port of the driver.
    'port' => 0,
    'user' => '',
    'password' => '',
];
