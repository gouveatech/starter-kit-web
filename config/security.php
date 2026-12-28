<?php

declare(strict_types=1);

return [
    // Scripts, styles, images and forms only from this origin. Inline scripts and styles are blocked.
    'content_security_policy' => "default-src 'self'; base-uri 'self'; object-src 'none'; "
        . "frame-ancestors 'none'; form-action 'self'",
    // 0 does not send Strict-Transport-Security.
    'hsts_max_age' => 0,
];
