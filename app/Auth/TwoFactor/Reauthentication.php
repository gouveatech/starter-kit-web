<?php

declare(strict_types=1);

namespace App\Auth\TwoFactor;

use App\Auth\DatabaseRateLimiter;
use App\Auth\User;
use GouveaTech\Authentication\Contract\CredentialVerifierInterface;

/**
 * Asks again for the credentials before a sensitive change, so an open session alone is not enough: the password,
 * and the second factor when the account has one.
 */
final class Reauthentication
{
    public function __construct(
        private readonly CredentialVerifierInterface $credentials,
        private readonly TwoFactor $twoFactor,
        private readonly DatabaseRateLimiter $limiter,
    ) {
    }

    /** @return string|null null when confirmed, otherwise the message to show */
    public function check(
        User $user,
        mixed $password,
        mixed $code,
        bool $requireEnrollmentCode = false,
        mixed $enrollmentCode = null,
    ): ?string {
        if (!is_string($password) || $password === '' || strlen($password) > 4096) {
            return 'Informe a sua senha.';
        }
        $bucket = 'reauthentication|' . $user->id;
        if (!$this->limiter->acquire($bucket)) {
            return 'Muitas tentativas. Tente mais tarde.';
        }
        if (!$this->credentials->verify($password, $user->authenticationPasswordHash())) {
            return 'A senha não confere.';
        }
        if ($this->twoFactor->isEnabled($user->id)) {
            if (!is_string($code) || strlen($code) > 64 || $this->twoFactor->verify($user->id, $code) === null) {
                return 'Código inválido ou já utilizado. Cada código vale uma vez: aguarde o próximo.';
            }
        } elseif ($requireEnrollmentCode) {
            if (!$this->twoFactor->hasEnrollmentCode($user->id)) {
                return 'Esta conta exige um código de ativação inicial emitido pelo administrador.';
            }
            if (!is_string($enrollmentCode) || strlen($enrollmentCode) > 64
                || !$this->twoFactor->verifyEnrollmentCode($user->id, $enrollmentCode)
            ) {
                return 'Código de ativação inicial inválido.';
            }
        }
        $this->limiter->reset($bucket);

        return null;
    }
}
