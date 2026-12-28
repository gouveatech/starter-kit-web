<?php

declare(strict_types=1);

namespace App\Auth\Recovery;

use App\Auth\User;
use App\Mail\MailSettings;
use App\Mail\Outbox;
use GouveaTech\Authentication\Contract\AuthenticatableInterface;
use GouveaTech\Authentication\Contract\PasswordRecoveryDeliveryInterface;
use RuntimeException;

/** Writes the password reset message to the outbox. */
final class OutboxDelivery implements PasswordRecoveryDeliveryInterface
{
    public function __construct(
        private readonly Outbox $outbox,
        private readonly MailSettings $mail,
        private readonly string $applicationName,
    ) {
    }

    public function enqueue(
        #[\SensitiveParameter] AuthenticatableInterface $user,
        #[\SensitiveParameter] string $token,
        int $expiresAt,
    ): void {
        if (!$user instanceof User || !$this->mail->enabled()) {
            throw new RuntimeException('Password recovery cannot deliver this message.');
        }
        $minutes = max(1, (int) ceil(($expiresAt - time()) / 60));
        $this->outbox->add(
            $user->email,
            'Redefinição de senha - ' . $this->applicationName,
            "Olá, {$user->name}.\n\n"
            . "Recebemos um pedido para redefinir a sua senha. O link abaixo vale por {$minutes} minutos e só pode "
            . "ser usado uma vez:\n\n{$this->mail->applicationUrl}/password/reset?token={$token}\n\n"
            . "Se você não pediu, ignore esta mensagem: sua senha continua a mesma.\n"
            . "A verificação em duas etapas, se ativada, continua sendo exigida.\n",
            $expiresAt,
        );
    }
}
