<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\DatabaseRateLimiter;
use App\Auth\User;
use App\Http\CsrfTokens;
use GouveaTech\Authentication\Contract\AuthenticationServiceInterface;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Mvc\Controller\ControllerResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/** Sign in. Wrong credentials, an unknown or disabled account and too many attempts give the same answer. */
final class LoginController
{
    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly ResponseFactory $responses,
        private readonly AuthenticationServiceInterface $authentication,
        private readonly DatabaseRateLimiter $addressLimiter,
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
        $identity = $this->addressLimiter->acquire('address|' . (is_string($address) ? $address : ''))
            ? $this->authentication->authenticate($email, $password, $session, User::CONTEXT)
            : null;
        if ($identity === null) {
            $this->logger->notice('Sign in refused.');

            return $this->form($request, 'E-mail ou senha inválidos, ou muitas tentativas. Tente mais tarde.', 422);
        }
        // Tokens issued before the sign in must not be accepted after it.
        CsrfTokens::for($request)->invalidate();
        $this->logger->info('Signed in.', ['user_id' => $identity->identifier]);

        return $this->responses->redirect('/admin', 303);
    }

    private function form(ServerRequestInterface $request, ?string $error, int $status): ResponseInterface
    {
        return $this->responder->view('pages.login', [
            'token' => CsrfTokens::for($request)->issueToken(),
            'error' => $error,
        ], $status);
    }
}
