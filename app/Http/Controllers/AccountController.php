<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Accounts\Accounts;
use App\Auth\DatabaseRateLimiter;
use App\Auth\TwoFactor\TwoFactor;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Http\CsrfTokens;
use GouveaTech\Authentication\Contract\AuthenticationServiceInterface;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Mvc\Controller\ControllerResponder;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/** The profile of the signed in account and the change of its password. */
final class AccountController
{
    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly ResponseFactory $responses,
        private readonly UserRepository $users,
        private readonly Accounts $accounts,
        private readonly AuthenticationServiceInterface $authentication,
        private readonly DatabaseRateLimiter $limiter,
        private readonly TwoFactor $twoFactor,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function show(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->page($request, $this->user($request), null, 200);
    }

    /** @param array<string, string> $parameters */
    public function updatePassword(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $user = $this->user($request);
        $body = $request->getParsedBody();
        $current = is_array($body) ? ($body['current_password'] ?? null) : null;
        $new = is_array($body) ? ($body['new_password'] ?? null) : null;
        $confirmation = is_array($body) ? ($body['new_password_confirmation'] ?? null) : null;
        if (!is_string($current) || !is_string($new) || $new !== $confirmation
            || strlen($current) > 4096 || strlen($new) > 4096
        ) {
            return $this->page($request, $user, 'Preencha os três campos e repita a nova senha.', 422);
        }
        try {
            $this->accounts->validateNewPassword($new);
        } catch (InvalidArgumentException) {
            return $this->page($request, $user, 'A nova senha não atende à política de senhas.', 422);
        }
        // A stolen session must not be enough to guess the current password.
        $bucket = 'password|' . $user->id;
        if (!$this->limiter->acquire($bucket)) {
            return $this->page($request, $user, 'Muitas tentativas. Tente mais tarde.', 429);
        }
        if (!$this->accounts->verifyCurrentPassword($user, $current)) {
            return $this->page($request, $user, 'A senha atual não confere.', 422);
        }
        $code = $body['code'] ?? null;
        if ($this->twoFactor->isEnabled($user->id)
            && (!is_string($code) || strlen($code) > 64 || $this->twoFactor->verify($user->id, $code) === null)
        ) {
            return $this->page($request, $user, 'Código inválido ou já utilizado.', 422);
        }
        if (!$this->accounts->replaceValidatedPassword($user, $new)) {
            return $this->page($request, $user, 'A conta foi atualizada em outra sessão. Entre novamente.', 422);
        }
        $this->limiter->reset($bucket);
        $this->authentication->logout(CsrfTokens::session($request));
        $this->logger->info('Password changed.', ['user_id' => $user->id]);

        return $this->responses->redirect('/login', 303);
    }

    private function user(ServerRequestInterface $request): User
    {
        $identity = $request->getAttribute(AuthenticatedIdentity::REQUEST_ATTRIBUTE);
        $user = $identity instanceof AuthenticatedIdentity ? $this->users->retrieveByIdentity($identity) : null;
        if (!$user instanceof User) {
            throw new RuntimeException('This page needs the authentication middleware.');
        }

        return $user;
    }

    private function page(ServerRequestInterface $request, User $user, ?string $error, int $status): ResponseInterface
    {
        return $this->responder->view('pages.account', [
            'token' => CsrfTokens::for($request)->issueToken(),
            'name' => $user->name,
            'email' => $user->email,
            'tenant' => $user->tenantName,
            'role' => $user->role,
            'twoFactor' => $this->twoFactor->isEnabled($user->id),
            'error' => $error,
        ], $status)->withHeader('Cache-Control', 'no-store');
    }
}
