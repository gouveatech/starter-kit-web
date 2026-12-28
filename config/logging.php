<?php

declare(strict_types=1);

return [
    // file: storage/logs, one file per day. stderr: for containers and process managers.
    'channel' => 'file',
    'level' => 'info',
    'retention_days' => 14,
];
