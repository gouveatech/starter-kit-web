<?php

declare(strict_types=1);

return [
    // Scripts, styles, images and forms only from this origin. Inline scripts and styles are blocked.
    'content_security_policy' => "default-src 'self'; base-uri 'self'; object-src 'none'; "
        . "frame-ancestors 'none'; form-action 'self'",
    // 0 does not send Strict-Transport-Security.
    'hsts_max_age' => 0,
    // 32 random bytes in Base64, from APP_ENCRYPTION_KEY. Never write a real key in this file.
    'encryption_key' => '',
    // Only while replacing the key: the old one, which decrypts and no longer encrypts.
    'previous_encryption_key' => '',
];
