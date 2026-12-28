<?php

declare(strict_types=1);

use App\Bootstrap\FrontController;

// Errors go to the log, never to the visitor, whatever php.ini says.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$root = dirname(__DIR__);
if (!is_file($root . '/vendor/autoload.php')) {
    error_log('The Composer dependencies are not installed. Run "composer install" in the project directory.');
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), geolocation=(), microphone=()');
    header('Cache-Control: no-store');
    echo 'Internal Server Error';
    exit;
}

require $root . '/vendor/autoload.php';

// Session files stay inside this project, so two applications on one server never read each other's sessions.
// Distribution packages disable the cleanup of the default directory only, so it is enabled for this one.
ini_set('session.save_path', $root . '/storage/sessions');
ini_set('session.gc_probability', '1');
ini_set('session.gc_divisor', '100');

FrontController::forProject($root)->run();
