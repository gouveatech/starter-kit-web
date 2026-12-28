<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\CapturingSession;
use App\Auth\DatabaseRateLimiter;
use App\Auth\LoginState;
use App\Auth\TwoFactor\Policy;
use App\Auth\TwoFactor\TwoFactor;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Http\CsrfTokens;
use GouveaTech\Authentication\Config\AuthenticationConfiguration;
use GouveaTech\Authentication\Contract\AuthenticationServiceInterface;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Mvc\Controller\ControllerResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * The first step of the sign in. Wrong credentials, an unknown or disabled account and too many attempts give the
 * same answer. An account with a second factor receives no identity here, only a pending challenge.
 */
final class LoginController
{
    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly ResponseFactory $responses,
        private readonly AuthenticationServiceInterface $authentication,
        private readonly DatabaseRateLimiter $addressLimiter,
        private readonly UserRepository $users,
        private readonly TwoFactor $twoFactor,
        private readonly Policy $policy,
        private readonly LoginState $state,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function show(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->form($request, null, 200);
    }

    /** @param array<string, string> $parameters */
    public function store(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $body = $request->getParsedBody();
        $email = is_array($body) ? ($body['email'] ?? null) : null;
        $password = is_array($body) ? ($body['password'] ?? null) : null;
        if (!is_string($email) || !is_string($password) || strlen($email) > 190 || strlen($password) > 4096) {
            return $this->form($request, 'Informe o e-mail e a senha.', 422);
        }

        // Only the address of the connection; forwarding headers are chosen by the client.
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $session = CsrfTokens::session($request);
        $capture = new CapturingSession($session, AuthenticationConfiguration::IDENTITY_SESSION_KEY);
        $identity = $this->addressLimiter->acquire('address|' . (is_string($address) ? $address : ''))
            ? $this->authentication->authenticate($email, $password, $capture, User::CONTEXT)
            : null;
        $user = $identity === null ? null : $this->users->retrieveByIdentity($identity);
        if ($identity === null || !$user instanceof User) {
            $this->logger->notice('Sign in refused.');

            return $this->form($request, 'E-mail ou senha inválidos, ou muitas tentativas. Tente mais tarde.', 422);
        }
        // Tokens issued before the sign in must not be accepted after it.
        CsrfTokens::for($request)->invalidate();
        if ($this->twoFactor->isEnabled($user->id)) {
            $this->state->beginChallenge($session, $identity);

            return $this->responses->redirect('/login/verify', 303);
        }
        $this->state->signIn($session, $user, false);
        $this->logger->info('Signed in.', ['user_id' => $user->id]);

        return $this->responses->redirect($this->policy->requires($user->role) ? '/account/security' : '/admin', 303);
    }

    private function form(ServerRequestInterface $request, ?string $error, int $status): ResponseInterface
    {
        return $this->responder->view('pages.login', [
            'token' => CsrfTokens::for($request)->issueToken(),
            'error' => $error,
        ], $status)->withHeader('Cache-Control', 'no-store');
    }
}
