<?php

declare(strict_types=1);

namespace App\Bootstrap;

use Closure;
use ErrorException;
use GouveaTech\Core\Exception\BootstrapException as ProviderBootstrapException;
use GouveaTech\Core\Exception\EnvironmentException;
use Throwable;

/**
 * Runs one web request and emits a safe last-resort answer for failures handled by userland.
 * PHP 8.1's built-in server can close a request on native memory exhaustion before an HTTP answer is sent.
 * Failures inside the application are answered by the HTTP error handler, not here.
 */
final class FrontController
{
    private const FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;
    private ?string $emergencyMemory = null;

    /** @param Closure(): WebApplication $bootstrap */
    public function __construct(private readonly Closure $bootstrap)
    {
    }

    public static function forProject(string $root): self
    {
        return new self(static function () use ($root): WebApplication {
            $bootstrap = require $root . '/bootstrap/app.php';
            $application = $bootstrap instanceof Closure ? $bootstrap() : null;
            if (!$application instanceof WebApplication) {
                throw new BootstrapException('bootstrap/app.php must return a closure that builds the web application.');
            }

            return $application;
        });
    }

    public function run(): void
    {
        header_remove('X-Powered-By');
        set_error_handler(self::handleError(...));
        register_shutdown_function(function (): void {
            $error = error_get_last();
            if ($error !== null && ($error['type'] & self::FATAL) !== 0) {
                // PHP already wrote the details to the error log.
                if ($this->emergencyMemory !== null) {
                    $this->emergencyMemory = null;
                }
                self::answerServerError();
            }
        });
        // Keep enough memory to discard partial output and emit the generic 500 after an allocation failure.
        $this->emergencyMemory = str_repeat('x', 262144);

        $application = null;
        try {
            $application = ($this->bootstrap)();
            $application->handleGlobals();
        } catch (Throwable $failure) {
            self::log($failure);
            self::answerServerError();
        } finally {
            try {
                $application?->shutdown();
            } catch (Throwable $failure) {
                self::log($failure);
            }
        }
    }

    /** Warnings and notices become exceptions; deprecations are only logged; the @ operator is respected. */
    public static function handleError(int $severity, string $message, string $file, int $line): bool
    {
        if ((error_reporting() & $severity) === 0) {
            return true;
        }
        if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
            error_log(sprintf('PHP deprecation (severity %d) in %s:%d.', $severity, basename($file), $line));

            return true;
        }

        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    private static function log(Throwable $failure): void
    {
        for ($current = $failure; $current !== null; $current = $current->getPrevious()) {
            // Only messages made of names chosen by the code are written; any other may quote a secret.
            $detail = match (true) {
                $current instanceof BootstrapException => $current->logMessage(),
                $current instanceof EnvironmentException, $current instanceof ProviderBootstrapException
                    => $current->getMessage(),
                default => null,
            };
            error_log('Unhandled application failure: ' . $current::class . ($detail === null ? '' : ' - ' . $detail));
        }
    }

    private static function answerServerError(): void
    {
        while (ob_get_level() > 0 && ob_end_clean()) {
            // Drop partial output.
        }
        if (headers_sent()) {
            return;
        }
        header_remove();
        // After a fatal error http_response_code() warns and has no effect; the third argument always applies.
        header('Content-Type: text/plain; charset=utf-8', true, 500);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        header('Referrer-Policy: no-referrer');
        header('Permissions-Policy: camera=(), geolocation=(), microphone=()');
        header('Cache-Control: no-store');
        echo 'Internal Server Error';
    }
}
