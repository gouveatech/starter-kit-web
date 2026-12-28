<?php

declare(strict_types=1);

namespace App\Bootstrap;

/** Validates bootstrap/environment.php. */
final class EnvironmentMap
{
    private const TYPES = ['string', 'boolean', 'integer', 'environment'];

    /** @return array<string, array{string, string}> variable name to configuration key and type */
    public static function load(string $root): array
    {
        $declared = require $root . '/bootstrap/environment.php';
        if (!is_array($declared)) {
            throw new BootstrapException('bootstrap/environment.php must return an array.');
        }
        $map = [];
        foreach ($declared as $name => $definition) {
            if (!is_string($name) || preg_match('/^[A-Z][A-Z0-9_]*$/D', $name) !== 1) {
                throw new BootstrapException('bootstrap/environment.php has an invalid variable name.');
            }
            $key = is_array($definition) ? ($definition[0] ?? null) : null;
            $type = is_array($definition) ? ($definition[1] ?? null) : null;
            if (
                !is_string($key)
                || preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/D', $key) !== 1
                || !is_string($type)
                || !in_array($type, self::TYPES, true)
            ) {
                throw new BootstrapException("'{$name}' in bootstrap/environment.php needs a configuration key and a known type.");
            }
            $map[$name] = [$key, $type];
        }

        return $map;
    }
}
