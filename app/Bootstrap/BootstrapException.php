<?php

declare(strict_types=1);

namespace App\Bootstrap;

use RuntimeException;
use Throwable;

/** The project files or its environment are not valid. Messages carry names, never values. */
final class BootstrapException extends RuntimeException
{
    /** @param string|null $logMessage used in the PHP error log when the message holds text this code did not choose */
    public function __construct(string $message, private readonly ?string $logMessage = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function logMessage(): string
    {
        return $this->logMessage ?? $this->getMessage();
    }
}
