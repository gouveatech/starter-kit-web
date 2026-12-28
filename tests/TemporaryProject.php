<?php

declare(strict_types=1);

namespace Tests;

use App\Bootstrap\WebApplication;
use App\Console\Project;
use FilesystemIterator;
use GouveaTech\Core\Environment\Environment;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/** A disposable copy of the editable project files, so tests can break them without touching the project. */
final class TemporaryProject
{
    public readonly string $root;
    private readonly string $marker;

    public function __construct()
    {
        $base = realpath(sys_get_temp_dir());
        if ($base === false) {
            throw new RuntimeException('The system temporary directory could not be resolved.');
        }
        $this->marker = bin2hex(random_bytes(16));
        $this->root = rtrim(str_replace('\\', '/', $base), '/') . '/starter-kit-test-' . $this->marker;
        if (!mkdir($this->root, 0700)) {
            throw new RuntimeException('A temporary project directory could not be created.');
        }
        if (file_put_contents($this->root . '/.starter-kit-test-owner', $this->marker, LOCK_EX) !== strlen($this->marker)) {
            @unlink($this->root . '/.starter-kit-test-owner');
            rmdir($this->root);
            throw new RuntimeException('The temporary project marker could not be written.');
        }
        $source = dirname(__DIR__);
        foreach (['bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'scripts'] as $directory) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($source . '/' . $directory, FilesystemIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if ($file instanceof SplFileInfo && $file->isFile()) {
                    $contents = file_get_contents($file->getPathname());
                    if ($contents === false) {
                        throw new RuntimeException('A project file could not be copied.');
                    }
                    $this->write(substr($file->getPathname(), strlen($source) + 1), $contents);
                }
            }
        }
        foreach (['logs', 'sessions', 'database'] as $directory) {
            if (!mkdir($this->root . '/storage/' . $directory, 0700, true)) {
                throw new RuntimeException('The temporary storage directory could not be created.');
            }
        }
        // The copy runs the application classes and dependencies of the project under test.
        $this->write(
            'vendor/autoload.php',
            '<?php return require ' . var_export($source . '/vendor/autoload.php', true) . ';',
        );
    }

    public function write(string $relativePath, string $contents): void
    {
        $relativePath = str_replace('\\', '/', $relativePath);
        if ($relativePath === '' || str_starts_with($relativePath, '/') || preg_match('#(?:^|/)\.\.?(/|$)|:#', $relativePath) === 1) {
            throw new RuntimeException('A temporary project path must stay inside its root.');
        }
        $path = $this->root . '/' . $relativePath;
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0777, true)) {
            throw new RuntimeException('A temporary directory could not be created.');
        }
        $base = realpath($this->root);
        $parent = realpath(dirname($path));
        if ($base === false || $parent === false
            || !str_starts_with(strtolower($parent . DIRECTORY_SEPARATOR), strtolower(rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR))
            || is_link($path)) {
            throw new RuntimeException('A temporary project path resolved outside its root or through a symbolic link.');
        }
        if (file_put_contents($path, $contents) === false) {
            throw new RuntimeException('A temporary file could not be written.');
        }
    }

    /** @param array<string, string> $environment */
    public function application(array $environment = []): WebApplication
    {
        return WebApplication::create($this->root, new Environment($environment + $this->environment()));
    }

    /**
     * The synthetic settings of a copy. The database is the SQLite file of the copy, unless the run selects a
     * server with STARTER_TEST_DB_DRIVER and the STARTER_TEST_DB_* variables (see docs/TESTING.md).
     *
     * @return array<string, string>
     */
    public function environment(): array
    {
        $environment = [
            'AUTH_RATE_LIMIT_KEY' => ApplicationTestCase::SYNTHETIC_KEY,
            'APP_ENCRYPTION_KEY' => ApplicationTestCase::SYNTHETIC_ENCRYPTION_KEY,
            'APP_ENV' => 'local',
            'SESSION_SECURE_COOKIE' => 'false',
        ];
        $driver = getenv('STARTER_TEST_DB_DRIVER');
        if (is_string($driver) && $driver !== '') {
            $environment['DB_DRIVER'] = $driver;
            foreach (['DATABASE', 'HOST', 'PORT', 'USER', 'PASSWORD'] as $name) {
                $value = getenv('STARTER_TEST_DB_' . $name);
                if (is_string($value) && $value !== '') {
                    $environment['DB_' . $name] = $value;
                }
            }
        }

        return $environment;
    }

    /** Creates the tables, empty. */
    public function migrate(): void
    {
        $this->dropServerTables();
        Project::open($this->root, new Environment($this->environment()))->migrate();
    }

    /** A server database is shared by the whole run. A SQLite file is already new in every copy. */
    public function dropServerTables(): void
    {
        if (($this->environment()['DB_DRIVER'] ?? 'sqlite') === 'sqlite') {
            return;
        }
        $connection = Project::open($this->root, new Environment($this->environment()))->database()->connection();
        foreach (['mail_outbox', 'password_resets', 'recovery_codes', 'user_two_factor', 'auth_attempts', 'projects_gone', 'projects', 'users', 'tenants', 'gouveatech_schema_migrations'] as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS ' . $table);
        }
    }

    /** Everything the application logged to storage/logs. */
    public function logs(): string
    {
        $contents = '';
        foreach (glob($this->root . '/storage/logs/*.log') ?: [] as $file) {
            $contents .= (string) file_get_contents($file);
        }

        return $contents;
    }

    public function remove(): void
    {
        $base = realpath(sys_get_temp_dir());
        $resolved = realpath($this->root);
        $markerPath = $this->root . '/.starter-kit-test-owner';
        if ($base === false || $resolved === false || is_link($this->root)
            || strtolower(dirname($resolved)) !== strtolower($base)
            || preg_match('/^starter-kit-test-[a-f0-9]{32}$/D', basename($resolved)) !== 1
            || is_link($markerPath) || file_get_contents($markerPath) !== $this->marker) {
            throw new RuntimeException('Refusing to remove an unmarked or unexpected temporary project.');
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($resolved, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            if ($file instanceof SplFileInfo) {
                if ($file->isLink() || !$file->isDir()) {
                    if (!unlink($file->getPathname())) {
                        throw new RuntimeException('A temporary project file or symbolic link could not be removed.');
                    }
                } elseif (!rmdir($file->getPathname())) {
                    throw new RuntimeException('A temporary project directory could not be removed.');
                }
            }
        }
        if (!rmdir($resolved)) {
            throw new RuntimeException('The temporary project root could not be removed.');
        }
    }
}
