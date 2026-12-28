<?php

declare(strict_types=1);

return [
    // Forced to true outside APP_ENV=local. false is only for plain HTTP on a developer machine.
    'secure' => true,
    'idle_seconds' => 1800,
    'lifetime_seconds' => 43200,
];
