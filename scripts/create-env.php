<?php

declare(strict_types=1);

// Runs once after "composer create-project". An existing .env is never replaced.
$root = dirname(__DIR__);
$path = $root . '/.env';
if (is_link($path)) {
    fwrite(STDERR, "Refusing to use a symbolic link as .env.\n");
    exit(1);
}
if (file_exists($path)) {
    exit(0);
}
$contents = file_get_contents($root . '/.env.example');
if ($contents === false) {
    fwrite(STDERR, "The .env.example file could not be read.\n");
    exit(1);
}
// Every installation gets its own secret; the example file carries none.
$contents = preg_replace('/^AUTH_RATE_LIMIT_KEY=\r?$/m', 'AUTH_RATE_LIMIT_KEY=' . bin2hex(random_bytes(32)), $contents, 1, $count);
if ($contents === null || $count !== 1) {
    fwrite(STDERR, "The .env.example file must declare an empty AUTH_RATE_LIMIT_KEY.\n");
    exit(1);
}
$contents = preg_replace('/^APP_ENCRYPTION_KEY=\r?$/m', 'APP_ENCRYPTION_KEY=' . base64_encode(random_bytes(32)), $contents, 1, $count);
if ($contents === null || $count !== 1) {
    fwrite(STDERR, "The .env.example file must declare an empty APP_ENCRYPTION_KEY.\n");
    exit(1);
}
// The file holds a secret, so it is created readable by its owner only.
umask(0077);
$file = @fopen($path, 'x');
if ($file === false) {
    // Another process may have created a regular .env after the first check. Never follow a link.
    $existing = @lstat($path);
    if (is_array($existing) && (($existing['mode'] & 0170000) === 0100000)) {
        exit(0);
    }
    fwrite(STDERR, "The .env file could not be created. Copy .env.example to .env by hand.\n");
    exit(1);
}
try {
    $offset = 0;
    $length = strlen($contents);
    while ($offset < $length) {
        $written = fwrite($file, substr($contents, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('The .env file could not be written completely.');
        }
        $offset += $written;
    }
    if (!fflush($file)) {
        throw new RuntimeException('The .env file could not be flushed.');
    }
} catch (RuntimeException $failure) {
    fclose($file);
    $created = @lstat($path);
    if (is_array($created) && (($created['mode'] & 0170000) === 0100000)) {
        unlink($path);
    }
    fwrite(STDERR, $failure->getMessage() . "\n");
    exit(1);
}
fclose($file);
fwrite(STDOUT, "Created .env from .env.example.\n");
