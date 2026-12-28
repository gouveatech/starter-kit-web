<?php

declare(strict_types=1);

/*
 * php scripts/upgrade.php
 *
 * Brings an installation made with an earlier version up to date: adds APP_ENCRYPTION_KEY to .env when it has
 * none, then applies the pending migrations. Nothing already in .env is changed.
 */
require __DIR__ . '/bootstrap.php';

$root = dirname(__DIR__);
$path = $root . '/.env';
if (is_link($path)) {
    throw new InvalidArgumentException('Refusing to use a symbolic link as .env.');
}
if (is_file($path) && getenv('APP_ENCRYPTION_KEY') === false) {
    $contents = (string) file_get_contents($path);
    if (preg_match('/^APP_ENCRYPTION_KEY=[^\r\n]+/m', $contents) !== 1) {
        $line = 'APP_ENCRYPTION_KEY=' . base64_encode(random_bytes(32));
        $contents = preg_match('/^APP_ENCRYPTION_KEY=\r?$/m', $contents) === 1
            ? (string) preg_replace('/^APP_ENCRYPTION_KEY=(?=\r?$)/m', $line, $contents, 1)
            : rtrim($contents, "\r\n") . "\n" . $line . "\n";
        if (file_put_contents($path, $contents, LOCK_EX) !== strlen($contents)) {
            throw new RuntimeException('The .env file could not be written.');
        }
        fwrite(STDOUT, "Added APP_ENCRYPTION_KEY to .env.\n");
    }
}
foreach (App\Console\Project::open($root)->migrate() as $id) {
    fwrite(STDOUT, "Applied {$id}\n");
}
fwrite(STDOUT, "Done.\n");
