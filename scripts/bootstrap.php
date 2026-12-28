<?php

declare(strict_types=1);

/* Shared start of the command line scripts. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

// Only names chosen by this code are printed: a driver message can carry connection details.
set_exception_handler(static function (Throwable $failure): void {
    $detail = $failure instanceof InvalidArgumentException || $failure instanceof App\Bootstrap\BootstrapException
        ? ' - ' . $failure->getMessage()
        : '';
    fwrite(STDERR, 'Failed: ' . $failure::class . $detail . "\n");
    exit(1);
});
