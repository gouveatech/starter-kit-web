<?php

declare(strict_types=1);

namespace App\Mail;

use GouveaTech\Mailer\Envelope;
use GouveaTech\Mailer\Mime\RenderedMessage;
use GouveaTech\Mailer\Transport\InMemoryTransport;
use GouveaTech\Mailer\Transport\Transport;
use GouveaTech\Mailer\SendResult;
use RuntimeException;

/** The development transport: each message becomes a file in storage/mail, readable by its owner only. */
final class FileTransport implements Transport
{
    public function __construct(private readonly string $directory)
    {
    }

    public function deliver(Envelope $envelope, RenderedMessage $message): SendResult
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('The mail directory could not be created.');
        }
        $previous = umask(0077);
        try {
            $path = $this->directory . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.eml';
            if (file_put_contents($path, $message->toString(), LOCK_EX) === false) {
                throw new RuntimeException('The message could not be written.');
            }
        } finally {
            umask($previous);
        }

        // The library builds the result of an accepted message.
        return (new InMemoryTransport())->deliver($envelope, $message);
    }
}
