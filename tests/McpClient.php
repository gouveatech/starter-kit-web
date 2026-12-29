<?php

declare(strict_types=1);

namespace Tests;

use RuntimeException;

/**
 * An MCP client over stdio, independent of the server library: it writes JSON-RPC lines and reads them back.
 * One call of talk() is one complete session of the DevTools MCP process.
 */
final class McpClient
{
    private const TIMEOUT_SECONDS = 60;

    public int $exitCode = -1;
    public string $stderr = '';
    public string $stdout = '';

    /**
     * @param list<string> $arguments arguments of the server binary
     * @param array<string, string> $environment
     */
    public function __construct(
        private readonly array $arguments,
        private readonly ?string $workingDirectory = null,
        private readonly array $environment = [],
    ) {
    }

    /**
     * @param list<array<string, mixed>|string> $messages a string is sent as it is
     * @return list<array<array-key, mixed>> every line of the standard output, decoded
     */
    public function talk(array $messages): array
    {
        $input = '';
        foreach ($messages as $message) {
            $input .= (is_string($message) ? $message : json_encode($message, JSON_THROW_ON_ERROR)) . "\n";
        }
        $output = (string) tempnam(sys_get_temp_dir(), 'mcp-out-');
        $errors = (string) tempnam(sys_get_temp_dir(), 'mcp-err-');
        $inherited = getenv();
        unset($inherited['GOUVEATECH_MCP_PROJECT_ROOT']);

        try {
            // Files instead of output pipes: an unread pipe would block the server on Windows.
            $process = proc_open(
                [PHP_BINARY, dirname(__DIR__) . '/vendor/bin/gouveatech-mcp', ...$this->arguments],
                [0 => ['pipe', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $errors, 'w']],
                $pipes,
                $this->workingDirectory ?? dirname(__DIR__),
                $this->environment + $inherited,
            );
            if (!is_resource($process)) {
                throw new RuntimeException('The MCP server could not be started.');
            }
            fwrite($pipes[0], $input);
            // The end of the input is how a client ends a stdio session.
            fclose($pipes[0]);
            $deadline = time() + self::TIMEOUT_SECONDS;
            while (($status = proc_get_status($process))['running']) {
                if (time() > $deadline) {
                    proc_terminate($process);
                    proc_close($process);
                    throw new RuntimeException('The MCP server did not end after its input was closed.');
                }
                usleep(20000);
            }
            $this->exitCode = $status['exitcode'];
            proc_close($process);
            $this->stdout = (string) file_get_contents($output);
            $this->stderr = (string) file_get_contents($errors);
        } finally {
            @unlink($output);
            @unlink($errors);
        }

        $replies = [];
        foreach (explode("\n", $this->stdout) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $reply = json_decode($line, true);
            if (!is_array($reply)) {
                throw new RuntimeException('The standard output has a line that is not a JSON-RPC message: ' . $line);
            }
            $replies[] = $reply;
        }

        return $replies;
    }

    /** @return array<string, mixed> */
    public static function initialize(int $id, string $protocolVersion): array
    {
        return self::request($id, 'initialize', [
            'protocolVersion' => $protocolVersion,
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'starter-kit-tests', 'version' => '1'],
        ]);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public static function call(int $id, string $tool, array $arguments = []): array
    {
        return self::request($id, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public static function request(int $id, string $method, array $params = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => (object) $params];
    }
}
