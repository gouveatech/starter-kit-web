<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\DatabaseRateLimiter;
use App\Auth\LoginState;
use App\Auth\TwoFactor\SecondFactorKind;
use App\Auth\TwoFactor\TwoFactor;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Http\CsrfTokens;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Mvc\Controller\ControllerResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/** The second step of the sign in: an authenticator code or a recovery code for the pending account. */
final class SecondFactorController
{
    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly ResponseFactory $responses,
        private readonly UserRepository $users,
        private readonly TwoFactor $twoFactor,
        private readonly LoginState $state,
        private readonly DatabaseRateLimiter $limiter,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function show(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->pendingUser($request) === null
            ? $this->responses->redirect('/login', 303)
            : $this->form($request, null, 200);
    }

    /** @param array<string, string> $parameters */
    public function store(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->responses->redirect('/login', 303);
        }
        $body = $request->getParsedBody();
        $code = is_array($body) ? ($body['code'] ?? null) : null;
        if (!is_string($code) || strlen($code) > 64) {
            return $this->form($request, 'Informe o código.', 422);
        }
        // Counted per account: signing in again does not give new attempts.
        $bucket = 'second-factor|' . $user->id;
        if (!$this->limiter->acquire($bucket)) {
            $this->logger->notice('Second factor limit reached.', ['user_id' => $user->id]);

            return $this->form($request, 'Muitas tentativas. Tente mais tarde.', 429);
        }
        $kind = $this->twoFactor->verify($user->id, $code);
        if ($kind === null) {
            $this->logger->notice('Second factor refused.', ['user_id' => $user->id]);

            return $this->form($request, 'Código inválido ou já utilizado.', 422);
        }
        $this->limiter->reset($bucket);
        $this->state->signIn(CsrfTokens::session($request), $user, true);
        CsrfTokens::for($request)->invalidate();
        $this->logger->info('Signed in.', ['user_id' => $user->id, 'recovery_code' => $kind === SecondFactorKind::RecoveryCode]);

        // A used recovery code usually means a lost authenticator: show where to replace it.
        return $this->responses->redirect($kind === SecondFactorKind::RecoveryCode ? '/account/security' : '/admin', 303);
    }

    /** The account that gave the right password, if it has not changed or been disabled since. */
    private function pendingUser(ServerRequestInterface $request): ?User
    {
        $identity = $this->state->pending(CsrfTokens::session($request));
        $user = $identity === null ? null : $this->users->retrieveByIdentity($identity);

        return $identity !== null && $user instanceof User && $user->authenticationEnabled() && $identity->matches($user)
            ? $user
            : null;
    }

    private function form(ServerRequestInterface $request, ?string $error, int $status): ResponseInterface
    {
        return $this->responder->view('pages.second-factor', [
            'token' => CsrfTokens::for($request)->issueToken(),
            'error' => $error,
        ], $status)->withHeader('Cache-Control', 'no-store');
    }
}
