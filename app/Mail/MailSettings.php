<?php

declare(strict_types=1);

namespace App\Mail;

use App\Bootstrap\BootstrapException;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Mailer\Smtp\Security;
use GouveaTech\Mailer\Smtp\SmtpConfig;
use GouveaTech\Mailer\Smtp\SmtpTransport;
use GouveaTech\Mailer\Transport\Transport;

/**
 * The validated e-mail configuration. Transports: none (password recovery is off), file (messages are written to
 * storage/mail, only with APP_ENV=local) and smtp (always over TLS).
 */
final class MailSettings
{
    private function __construct(
        public readonly string $transport,
        public readonly string $from,
        public readonly string $applicationUrl,
        private readonly ConfigRepository $configuration,
    ) {
    }

    public static function from(ConfigRepository $configuration): self
    {
        $transport = $configuration->string('mail.transport') ?? 'none';
        if (!in_array($transport, ['none', 'file', 'smtp'], true)) {
            throw new BootstrapException('MAIL_TRANSPORT must be none, file or smtp.');
        }
        $local = $configuration->string('app.environment') === 'local';
        if ($transport === 'file' && !$local) {
            throw new BootstrapException('MAIL_TRANSPORT=file is for APP_ENV=local only.');
        }
        $from = $configuration->string('mail.from') ?? '';
        $url = rtrim($configuration->string('app.url') ?? '', '/');
        if ($transport !== 'none') {
            if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
                throw new BootstrapException('MAIL_FROM must be an e-mail address when MAIL_TRANSPORT is on.');
            }
            // Links in e-mail come from this setting, never from the Host header of a request.
            if (preg_match($local ? '#\Ahttps?://[^\s/?\#@]+(/[^\s?\#]*)?\z#D' : '#\Ahttps://[^\s/?\#@]+(/[^\s?\#]*)?\z#D', $url) !== 1) {
                throw new BootstrapException('APP_URL must be the https address of the application when MAIL_TRANSPORT is on.');
            }
        }
        $settings = new self($transport, $from, $url, $configuration);
        if ($transport === 'smtp') {
            $settings->smtp();
        }

        return $settings;
    }

    public function enabled(): bool
    {
        return $this->transport !== 'none';
    }

    public function createTransport(): Transport
    {
        return match ($this->transport) {
            'smtp' => new SmtpTransport($this->smtp()),
            'file' => new FileTransport(($this->configuration->string('paths.storage') ?? '') . '/mail'),
            default => throw new BootstrapException('E-mail is turned off (MAIL_TRANSPORT=none).'),
        };
    }

    private function smtp(): SmtpConfig
    {
        $security = match ($this->configuration->string('mail.smtp.encryption')) {
            'starttls' => Security::StartTls,
            'tls' => Security::Tls,
            default => throw new BootstrapException('SMTP_ENCRYPTION must be starttls or tls.'),
        };
        $port = $this->configuration->integer('mail.smtp.port') ?? 0;
        $username = $this->configuration->string('mail.smtp.username') ?? '';
        $password = $this->configuration->string('mail.smtp.password') ?? '';
        try {
            return new SmtpConfig(
                host: $this->configuration->string('mail.smtp.host') ?? '',
                port: $port === 0 ? null : $port,
                security: $security,
                username: $username === '' ? null : $username,
                password: $password === '' ? null : $password,
            );
        } catch (\Throwable) {
            throw new BootstrapException('The SMTP_* settings are invalid.');
        }
    }
}
