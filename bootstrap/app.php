<?php

declare(strict_types=1);

use App\Bootstrap\EnvironmentLoader;
use App\Bootstrap\WebApplication;
use GouveaTech\Core\Environment\Environment;

/*
 * Builds the application. The front controller calls it without arguments; tests pass their own environment.
 */
return static function (?Environment $environment = null): WebApplication {
    $root = dirname(__DIR__);

    return WebApplication::create($root, $environment ?? EnvironmentLoader::forProject($root)->load());
};
