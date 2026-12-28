<?php

declare(strict_types=1);

namespace App\Bootstrap;

use GouveaTech\Core\Config\ConfigFileLoader;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Environment\Environment;

/** Builds the configuration: config/*.php first, then the declared environment variables over them. */
final class Settings
{
    public static function load(string $root, Environment $environment): ConfigRepository
    {
        $configuration = new ConfigRepository();
        $loader = new ConfigFileLoader();
        $files = glob($root . '/config/*.php');
        if ($files === false || $files === []) {
            throw new BootstrapException('The config directory has no configuration files.');
        }
        foreach ($files as $file) {
            $section = basename($file, '.php');
            $configuration->addSource(
                'file:' . $section,
                [$section => $loader->php($root . '/config', $section . '.php')],
                50,
            );
        }

        foreach (EnvironmentMap::load($root) as $name => [$key, $type]) {
            if ($environment->has($name)) {
                $configuration->addSource('environment:' . $name, self::nested($key, match ($type) {
                    'boolean' => $environment->boolean($name),
                    'integer' => $environment->integer($name),
                    'environment' => $environment->applicationName($name),
                    default => $environment->get($name),
                }), 100);
            }
        }

        // Debug output and a session cookie over plain HTTP are local tools: every other environment, known or
        // not, runs without them.
        if ($configuration->string('app.environment') !== 'local') {
            $configuration->addSource('safety', ['app' => ['debug' => false], 'session' => ['secure' => true]], 1000);
        }
        $configuration->addSource('paths', ['paths' => ['root' => $root, 'storage' => $root . '/storage']], 1000);

        return $configuration;
    }

    public static function requireString(ConfigRepository $configuration, string $key): string
    {
        $value = $configuration->string($key);
        if ($value === null || trim($value) === '') {
            throw new BootstrapException("Configuration key '{$key}' must be a non-empty string.");
        }

        return $value;
    }

    public static function requireInteger(ConfigRepository $configuration, string $key, int $minimum, int $maximum): int
    {
        $value = $configuration->integer($key);
        if ($value === null || $value < $minimum || $value > $maximum) {
            throw new BootstrapException("Configuration key '{$key}' must be an integer from {$minimum} to {$maximum}.");
        }

        return $value;
    }

    /** @return array<string, mixed> */
    private static function nested(string $key, mixed $value): array
    {
        $segments = explode('.', $key);
        $first = array_shift($segments);
        foreach (array_reverse($segments) as $segment) {
            $value = [$segment => $value];
        }

        return [$first => $value];
    }
}
