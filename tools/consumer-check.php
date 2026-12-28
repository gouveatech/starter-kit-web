<?php

declare(strict_types=1);

/*
 * Installs the committed files as a production consumer would (no development dependencies, authoritative
 * autoloader, packages from Packagist), starts the application and signs in over HTTP.
 *
 *     php tools/consumer-check.php [composer.phar]
 *
 * Works on a new directory under the system temporary directory, which it removes at the end.
 */
$source = dirname(__DIR__);
$composer = $argv[1] ?? getenv('COMPOSER_BINARY');
if (!is_string($composer) || !is_file($composer)) {
    fwrite(STDERR, "Give the path of composer.phar: php tools/consumer-check.php /path/to/composer.phar\n");
    exit(2);
}
$work = str_replace('\\', '/', (string) realpath(sys_get_temp_dir())) . '/starter-kit-consumer-' . bin2hex(random_bytes(8));
if (!mkdir($work, 0700)) {
    fwrite(STDERR, "The working directory could not be created.\n");
    exit(2);
}
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
// The settings of this machine must not reach the installation under test.
$environment = array_filter(
    getenv(),
    static fn (string $name): bool => preg_match('/\A(?:APP|LOG|DB|AUTH|SESSION|SECURITY)_/', $name) !== 1,
    ARRAY_FILTER_USE_KEY,
);

function check(bool $condition, string $what): void
{
    if (!$condition) {
        throw new RuntimeException($what);
    }
    fwrite(STDOUT, "ok - {$what}\n");
}

/**
 * Runs a command with its output in a file, and returns that output.
 *
 * @param list<string> $command
 * @param array<string, string> $environment
 */
function run(array $command, string $directory, string $log, array $environment): string
{
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $process = proc_open(
        $command,
        [0 => ['file', $null, 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']],
        $pipes,
        $directory,
        $environment,
        ['bypass_shell' => true],
    );
    if (!is_resource($process)) {
        throw new RuntimeException('A command could not start.');
    }
    $status = proc_close($process);
    $output = (string) file_get_contents($log);
    if ($status !== 0) {
        throw new RuntimeException(implode(' ', $command) . " failed with {$status}:\n" . $output);
    }

    return $output;
}

$log = $work . '/command.log';

$server = null;
$status = 0;
try {
    $app = $work . '/app';
    // What a distribution archive carries: committed files only, honouring .gitattributes.
    run(['git', 'archive', '--format=zip', '--output=' . $work . '/dist.zip', 'HEAD'], $source, $log, $environment);
    $zip = new ZipArchive();
    check($zip->open($work . '/dist.zip') === true && $zip->extractTo($app) && $zip->close(), 'distribution extracted');
    check(!file_exists($app . '/.env') && !is_dir($app . '/vendor'), 'distribution has no .env and no dependencies');

    run(
        [PHP_BINARY, $composer, 'install', '--no-dev', '--classmap-authoritative', '--no-interaction', '--no-progress'],
        $app,
        $log,
        $environment,
    );
    check(!is_dir($app . '/vendor/phpunit') && is_dir($app . '/vendor/gouveatech/admin'), 'production dependencies only');
    $installed = json_decode((string) file_get_contents($app . '/vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
    $packages = is_array($installed) && is_array($installed['packages'] ?? null) ? $installed['packages'] : [];
    check($packages !== [], 'installed packages listed');
    $foreign = [];
    foreach ($packages as $package) {
        $dist = is_array($package) && is_array($package['dist'] ?? null) ? $package['dist'] : [];
        $version = is_array($package) && is_string($package['version'] ?? null) ? $package['version'] : 'dev-unknown';
        if (($dist['type'] ?? '') !== 'zip' || str_starts_with($version, 'dev-')) {
            $foreign[] = $version;
        }
    }
    check($foreign === [], 'no path or development versions');

    run([PHP_BINARY, 'scripts/create-env.php'], $app, $log, $environment);
    $settings = (string) file_get_contents($app . '/.env');
    check(preg_match('/^AUTH_RATE_LIMIT_KEY=[a-f0-9]{64}$/m', $settings) === 1, '.env created with its own secret');
    run([PHP_BINARY, 'scripts/migrate.php'], $app, $log, $environment);
    $password = bin2hex(random_bytes(12));
    run(
        [PHP_BINARY, 'scripts/create-user.php', '--tenant=acme', '--email=owner@acme.example.test', '--name=Owner', '--role=owner'],
        $app,
        $log,
        ['APP_USER_PASSWORD' => $password] + $environment,
    );
    check(true, 'database migrated and account created');

    $probe = stream_socket_server('tcp://127.0.0.1:0');
    if ($probe === false) {
        throw new RuntimeException('No local port is available.');
    }
    $address = (string) stream_socket_get_name($probe, false);
    fclose($probe);
    $server = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-S', $address, '-t', $app . '/public'],
        [0 => ['file', $null, 'r'], 1 => ['file', $work . '/server.log', 'a'], 2 => ['file', $work . '/server.log', 'a']],
        $pipes,
        $app,
        $environment,
        ['bypass_shell' => true],
    );
    for ($attempt = 0; $attempt < 200; $attempt++) {
        $socket = @stream_socket_client('tcp://' . $address, $code, $message, 1);
        if ($socket !== false) {
            fclose($socket);
            break;
        }
        usleep(50000);
    }

    $curl = curl_init();
    curl_setopt_array($curl, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
    $request = static function (string $path, ?array $post = null) use ($curl, $address): array {
        curl_setopt($curl, CURLOPT_URL, 'http://' . $address . $path);
        if ($post === null) {
            curl_setopt($curl, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $body = curl_exec($curl);

        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), (string) $body];
    };

    check($request('/')[0] === 200, 'GET / answers 200');
    check($request('/health') === [200, '{"status":"ok"}'], 'GET /health answers ok');
    check($request('/missing')[0] === 404, 'unknown address answers 404');
    [$code, $form] = $request('/login');
    $found = preg_match('/name="_token" value="([^"]+)"/', $form, $match);
    check($code === 200 && $found === 1, 'sign in form');
    $token = $match[1] ?? '';
    check($request('/admin')[0] === 302 || $request('/admin')[0] === 303, 'admin needs a session');
    $signIn = $request('/login', ['_token' => $token, 'email' => 'owner@acme.example.test', 'password' => $password]);
    check($signIn[0] === 303, 'sign in accepted');
    [$code, $admin] = $request('/admin');
    check($code === 200 && str_contains($admin, 'Visão geral'), 'admin area opens');
    check($request('/admin/projects')[0] === 200, 'tenant resource lists');
    check($request('/admin-assets/stylesheet')[0] === 200, 'admin stylesheet served');
    check($request('/.env')[0] === 404, '.env is not served');

    $logs = (string) file_get_contents($work . '/server.log');
    foreach (glob($app . '/storage/logs/*.log') ?: [] as $file) {
        $logs .= (string) file_get_contents($file);
    }
    check(!str_contains($logs, $password), 'password not logged');
    fwrite(STDOUT, "Consumer check passed.\n");
} catch (Throwable $failure) {
    fwrite(STDERR, 'FAILED: ' . $failure->getMessage() . "\n");
    $status = 1;
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    // Only the directory created by this run; git and Composer mark some files read only on Windows.
    if (preg_match('#/starter-kit-consumer-[a-f0-9]{16}\z#', $work) === 1 && is_dir($work)) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            $path = $file->getPathname();
            if ($file->isDir() && !$file->isLink()) {
                @rmdir($path);
            } elseif (!@unlink($path)) {
                fwrite(STDERR, "Left behind: {$path}\n");
            }
        }
        @rmdir($work);
    }
}
exit($status);
