<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\ApplicationTestCase;
use Tests\TemporaryProject;

/** Runs public/index.php in real PHP web server processes. */
final class FrontControllerTest extends TestCase
{
    private TemporaryProject $project;
    /** @var resource|null */
    private $server = null;
    private int $port = 0;

    protected function setUp(): void
    {
        $this->project = new TemporaryProject();
        $this->project->migrate();
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        $this->project->remove();
    }

    public function testServesTheApplication(): void
    {
        $response = $this->request('GET / HTTP/1.1');

        self::assertStringContainsString(' 200 ', $response);
        self::assertStringContainsString('A aplicação está no ar.', $response);
        self::assertStringNotContainsStringIgnoringCase('X-Powered-By', $response);
        self::assertSame(1, substr_count(strtolower($response), 'content-security-policy:'));
    }

    public function testRequestRejectedBeforeTheMiddlewareHasSecurityHeaders(): void
    {
        $response = $this->request('GET /?a' . str_repeat('[a]', 20) . '=1 HTTP/1.1');

        self::assertMatchesRegularExpression('#^HTTP/1\.[01] 413 #', $response);
        self::assertStringContainsString("default-src 'self'", $response);
        self::assertStringNotContainsString('vendor', $response);
        self::assertStringNotContainsString('Stack trace', $response);
    }

    public function testInvalidEnvironmentFileAnswersAGenericError(): void
    {
        $this->project->write('.env', "APP_ENV=local\nAPP_DEBUG=true\nSYNTHETIC_SECRET=synthetic-value\n");
        $this->assertGenericError($this->request('GET / HTTP/1.1'));
        self::assertStringContainsString('BootstrapException', $this->serverLog());
        self::assertStringNotContainsString('SYNTHETIC_SECRET', $this->serverLog());
        self::assertStringNotContainsString('synthetic-value', $this->serverLog());
        self::assertStringContainsString('Line 3 of the .env file', $this->serverLog());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function invalidSettings(): iterable
    {
        yield 'environment type' => ['APP_DEBUG=synthetic-banana', 'APP_DEBUG', 'synthetic-banana'];
        yield 'log level' => ['LOG_LEVEL=synthetic-loud', 'logging.level', 'synthetic-loud'];
        yield 'log channel' => ['LOG_CHANNEL=synthetic-pipe', 'logging.channel', 'synthetic-pipe'];
    }

    #[DataProvider('invalidSettings')]
    public function testErrorLogNamesTheWrongSettingWithoutItsValue(string $line, string $name, string $value): void
    {
        $this->project->write('.env', $line . "\n");

        $this->assertGenericError($this->request('GET / HTTP/1.1'));
        self::assertStringContainsString($name, $this->serverLog());
        self::assertStringNotContainsString($value, $this->serverLog());
    }

    public function testBootstrapExceptionMessageIsNotWrittenToThePhpErrorLog(): void
    {
        $this->project->write('bootstrap/app.php', "<?php throw new \\RuntimeException('token=synthetic-secret');\n");

        $this->assertGenericError($this->request('GET / HTTP/1.1'));
        self::assertStringContainsString('RuntimeException', $this->serverLog());
        self::assertStringNotContainsString('synthetic-secret', $this->serverLog());
    }

    /** @return iterable<string, array{string}> */
    public static function fatalErrors(): iterable
    {
        yield 'compile error' => [<<<'PHP'
            require __DIR__ . '/first.php';
            require __DIR__ . '/second.php';
            PHP];
        yield 'memory exhausted' => [<<<'PHP'
            ini_set('memory_limit', (string) (memory_get_usage(true) + 4194304));
            $data = [];
            // Small blocks leave no free memory at all for the emergency answer.
            while (true) {
                $data[] = str_repeat('x', 100);
            }
            PHP];
    }

    #[DataProvider('fatalErrors')]
    public function testFatalErrorOutcomeDoesNotExposeApplicationDetails(string $code): void
    {
        $this->project->write('.env', "APP_ENV=local\nAPP_DEBUG=true\n");
        $this->project->write('routes/first.php', '<?php class SyntheticTwice { public int $a = 1; }');
        $this->project->write('routes/second.php', '<?php class SyntheticTwice { public int $b = 2; }');
        $this->project->write('routes/web.php', <<<PHP
            <?php
            return static function (\GouveaTech\Http\Routing\Router \$router): void {
                \$router->get('/health', static fn (\Psr\Http\Message\ServerRequestInterface \$request, array \$parameters): \Psr\Http\Message\ResponseInterface => new \Nyholm\Psr7\Response(200, [], 'ok'));
                \$router->get('/', static function (): never {
                    ob_start();
                    echo 'synthetic partial output';
                    {$code}
                });
            };
            PHP);

        $response = $this->request('GET / HTTP/1.1');
        // PHP 8.1's built-in server may close without an answer, depending on the build and on the memory in use.
        if (str_contains($code, 'memory_limit') && PHP_VERSION_ID < 80200 && $response === '') {
            self::assertStringContainsString('Allowed memory size', $this->serverLog());
            if (is_resource($this->server) && proc_get_status($this->server)['running']) {
                self::assertMatchesRegularExpression('#^HTTP/1\.[01] 200 #', $this->request('GET /health HTTP/1.1'));
            }

            return;
        }

        $this->assertGenericError($response);
        self::assertStringContainsString('Fatal error', $this->serverLog());
    }

    public function testMissingDependenciesAnswerAGenericError(): void
    {
        unlink($this->project->root . '/vendor/autoload.php');

        $this->assertGenericError($this->request('GET / HTTP/1.1'));
    }

    private function assertGenericError(string $response): void
    {
        [$head, $body] = explode("\r\n\r\n", $response, 2) + [1 => ''];
        self::assertMatchesRegularExpression('#^HTTP/1\.[01] 500 #', $head, $this->serverLog());
        self::assertSame('Internal Server Error', $body, $this->serverLog());
        foreach (['Content-Security-Policy', 'X-Content-Type-Options', 'Referrer-Policy', 'Permissions-Policy'] as $header) {
            self::assertStringContainsStringIgnoringCase($header . ':', $head);
        }
    }

    private function serverLog(): string
    {
        return (string) file_get_contents($this->project->root . '/server.log');
    }

    private function request(string $requestLine): string
    {
        $this->start();
        $socket = stream_socket_client('tcp://127.0.0.1:' . $this->port, $code, $message, 10);
        if ($socket === false) {
            throw new RuntimeException('The test server did not accept the connection: ' . $message);
        }
        stream_set_timeout($socket, 20);
        fwrite($socket, "{$requestLine}\r\nHost: localhost\r\nConnection: close\r\n\r\n");
        $response = (string) stream_get_contents($socket);
        fclose($socket);

        return $response;
    }

    private function start(): void
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        if ($probe === false) {
            throw new RuntimeException('No local port is available.');
        }
        $address = (string) stream_socket_get_name($probe, false);
        fclose($probe);
        $this->port = (int) substr($address, (int) strrpos($address, ':') + 1);

        // Files instead of pipes: an unread pipe would block the server on Windows.
        $log = $this->project->root . '/server.log';
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_log=', '-S', '127.0.0.1:' . $this->port, '-t', $this->project->root . '/public'],
            [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
            $pipes,
            $this->project->root,
            [
                'AUTH_RATE_LIMIT_KEY' => ApplicationTestCase::SYNTHETIC_KEY,
                'APP_ENCRYPTION_KEY' => ApplicationTestCase::SYNTHETIC_ENCRYPTION_KEY,
            ] + array_diff_key(
                getenv(),
                ['APP_ENV' => 1, 'APP_DEBUG' => 1, 'APP_NAME' => 1, 'LOG_CHANNEL' => 1, 'LOG_LEVEL' => 1],
            ),
            ['bypass_shell' => true],
        );
        if (!is_resource($process)) {
            throw new RuntimeException('The PHP test server could not start.');
        }
        $this->server = $process;
        $limit = microtime(true) + 15;
        do {
            $socket = @stream_socket_client('tcp://127.0.0.1:' . $this->port, $code, $message, 1);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50000);
        } while (microtime(true) < $limit);
        throw new RuntimeException('The PHP test server did not answer: ' . $this->serverLog());
    }
}
