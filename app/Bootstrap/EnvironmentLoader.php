<?php

declare(strict_types=1);

namespace App\Bootstrap;

use GouveaTech\Core\Environment\Environment;

/**
 * Reads the declared variables from the process and from an optional .env file.
 *
 * The process wins over the file. Nothing is written back to the process environment, so secrets do not reach
 * child processes or phpinfo().
 */
final class EnvironmentLoader
{
    private const MAX_BYTES = 65536;

    /** @param list<string> $names declared variable names */
    public function __construct(private readonly string $file, private readonly array $names)
    {
    }

    public static function forProject(string $root): self
    {
        return new self($root . '/.env', array_keys(EnvironmentMap::load($root)));
    }

    public function load(?Environment $process = null): Environment
    {
        $process ??= Environment::fromProcess();
        $values = $this->fileValues();
        foreach ($this->names as $name) {
            $value = $process->get($name);
            if ($value !== null) {
                $values[$name] = $value;
            }
        }

        return new Environment($values);
    }

    /** @return array<string, string> */
    private function fileValues(): array
    {
        if (!file_exists($this->file)) {
            return [];
        }
        $contents = is_file($this->file) && is_readable($this->file)
            ? file_get_contents($this->file, false, null, 0, self::MAX_BYTES + 1)
            : false;
        if ($contents === false) {
            throw new BootstrapException('The .env file exists but cannot be read.');
        }
        if (strlen($contents) > self::MAX_BYTES) {
            throw new BootstrapException('The .env file is larger than 64 KiB.');
        }
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        $values = [];
        foreach (explode("\n", str_replace("\r\n", "\n", $contents)) as $index => $rawLine) {
            $line = trim($rawLine, " \t");
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $number = $index + 1;
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)=(.*)$/sD', $line, $match) !== 1) {
                throw new BootstrapException("Line {$number} of the .env file is not NAME=value.");
            }
            $name = $match[1];
            if (!in_array($name, $this->names, true)) {
                throw new BootstrapException(
                    "'{$name}' on line {$number} of the .env file is not declared in bootstrap/environment.php.",
                    "Line {$number} of the .env file sets a name that is not declared in bootstrap/environment.php.",
                );
            }
            if (array_key_exists($name, $values)) {
                throw new BootstrapException("'{$name}' is repeated on line {$number} of the .env file.");
            }
            $values[$name] = $this->value($match[2], $name, $number);
        }

        return $values;
    }

    private function value(string $raw, string $name, int $line): string
    {
        // Quoted values are literal: no escapes and no interpolation. Unquoted ones cannot hold blanks, quotes or #.
        $valid = preg_match('/^(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'#]*))$/D', $raw, $match) === 1
            && preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $raw) !== 1;
        if (!$valid) {
            throw new BootstrapException("The value of '{$name}' on line {$line} of the .env file must be quoted correctly.");
        }

        // Only the alternative that matched has content.
        return implode('', array_slice($match, 1));
    }
}
