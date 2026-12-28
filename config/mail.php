<?php

declare(strict_types=1);

return [
    // none, file (only APP_ENV=local) or smtp. none turns password recovery off.
    'transport' => 'none',
    'from' => '',
    'smtp' => [
        'host' => '',
        'port' => 0,
        // starttls or tls. Messages are never sent without encryption.
        'encryption' => 'starttls',
        'username' => '',
        'password' => '',
    ],
];
