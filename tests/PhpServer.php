<?php

declare(strict_types=1);

namespace Tests;

use RuntimeException;

/** A temporary copy of the project served by the built-in web server of PHP, for tests over real HTTP. */
final class PhpServer
{
    public readonly TemporaryProject $project;
    public readonly string $base;
    /** @var resource|null */
    private $process = null;

    /** @param array<string, string> $environment settings over the ones of the temporary project */
    public function __construct(array $environment = [], ?TemporaryProject $project = null, bool $migrate = true)
    {
        $this->project = $project ?? new TemporaryProject();
        if ($migrate) {
            $this->project->migrate();
        }
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        if ($probe === false) {
            throw new RuntimeException('No local port is available.');
        }
        $address = (string) stream_socket_get_name($probe, false);
        fclose($probe);
        $port = (int) substr($address, (int) strrpos($address, ':') + 1);
        $this->base = 'http://127.0.0.1:' . $port;

        // Settings of the machine that runs the tests must not leak into the server.
        $inherited = array_filter(
            getenv(),
            static fn (string $name): bool => preg_match('/\A(?:APP|LOG|DB|AUTH|SESSION|SECURITY)_/', $name) !== 1,
            ARRAY_FILTER_USE_KEY,
        );
        // Files instead of pipes: an unread pipe would block the server on Windows.
        $log = $this->project->root . '/server.log';
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open(
            [
                PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=', '-S', '127.0.0.1:' . $port,
                '-t', $this->project->root . '/public',
            ],
            [0 => ['file', $null, 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
            $this->project->root,
            $environment + $this->project->environment() + ['LOG_LEVEL' => 'debug'] + $inherited,
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            throw new RuntimeException('The PHP test server could not start.');
        }
        $this->process = $process;
        $limit = microtime(true) + 20;
        do {
            $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $code, $message, 1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50000);
        } while (microtime(true) < $limit);
        throw new RuntimeException('The PHP test server did not answer: ' . $this->output());
    }

    public function browser(): Browser
    {
        return new Browser($this->base);
    }

    /** Everything written by the server and by the application logger. */
    public function output(): string
    {
        return (string) file_get_contents($this->project->root . '/server.log') . $this->project->logs();
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }
        $this->project->remove();
    }
}
