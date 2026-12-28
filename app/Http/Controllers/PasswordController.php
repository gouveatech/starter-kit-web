<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\DatabaseRateLimiter;
use App\Auth\User;
use App\Http\CsrfTokens;
use App\Mail\MailSettings;
use GouveaTech\Authentication\Contract\PasswordRecoveryServiceInterface;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Mvc\Controller\ControllerResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Password recovery, on GouveaTech Authentication. The request form always answers the same. A new password ends
 * every session and does not touch the second factor, which the next sign in still asks for.
 */
final class PasswordController
{
    private const TOKEN = 'app.password_reset.token';

    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly ResponseFactory $responses,
        private readonly PasswordRecoveryServiceInterface $recovery,
        private readonly MailSettings $mail,
        private readonly DatabaseRateLimiter $addressLimiter,
        private readonly ConfigRepository $configuration,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function forgot(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->forgotPage($request, null, false, 200);
    }

    /** @param array<string, string> $parameters */
    public function send(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $body = $request->getParsedBody();
        $email = is_array($body) ? ($body['email'] ?? null) : null;
        if (!is_string($email) || trim($email) === '' || strlen($email) > 190) {
            return $this->forgotPage($request, 'Informe o e-mail.', false, 422);
        }
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        if ($this->mail->enabled()
            && $this->addressLimiter->acquire('recovery-address|' . (is_string($address) ? $address : ''))
        ) {
            $this->recovery->request($email, User::CONTEXT);
        }

        return $this->forgotPage($request, null, true, 200);
    }

    /** @param array<string, string> $parameters */
    public function reset(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $session = CsrfTokens::session($request);
        $token = $request->getQueryParams()['token'] ?? null;
        if (is_string($token) && preg_match('/\A[A-Za-z0-9_-]{43}\z/D', $token) === 1) {
            // Out of the address bar, the history and the Referer header before any form is shown.
            $session->set(self::TOKEN, $token);

            return $this->responses->redirect('/password/reset', 303)->withHeader('Cache-Control', 'no-store');
        }

        return $this->resetPage($request, is_string($session->get(self::TOKEN)), null, 200);
    }

    /** @param array<string, string> $parameters */
    public function update(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $session = CsrfTokens::session($request);
        $token = $session->get(self::TOKEN);
        if (!is_string($token)) {
            return $this->resetPage($request, false, null, 422);
        }
        $body = $request->getParsedBody();
        $new = is_array($body) ? ($body['new_password'] ?? null) : null;
        $confirmation = is_array($body) ? ($body['new_password_confirmation'] ?? null) : null;
        $minimum = $this->configuration->integer('auth.minimum_password_length') ?? 12;
        if (!is_string($new) || $new !== $confirmation || strlen($new) < $minimum || strlen($new) > 72
            || str_contains($new, "\0")
        ) {
            return $this->resetPage($request, true, "Repita a mesma senha, com {$minimum} a 72 caracteres.", 422);
        }
        $changed = $this->recovery->complete($token, $new, User::CONTEXT);
        $session->remove(self::TOKEN);
        if (!$changed) {
            return $this->resetPage($request, false, null, 422);
        }
        $this->logger->info('Password reset.');
        $session->invalidate();

        return $this->responses->redirect('/login', 303);
    }

    private function forgotPage(ServerRequestInterface $request, ?string $error, bool $sent, int $status): ResponseInterface
    {
        return $this->responder->view('pages.password-forgot', [
            'token' => CsrfTokens::for($request)->issueToken(),
            'available' => $this->mail->enabled(),
            'sent' => $sent,
            'error' => $error,
        ], $status)->withHeader('Cache-Control', 'no-store');
    }

    private function resetPage(ServerRequestInterface $request, bool $usable, ?string $error, int $status): ResponseInterface
    {
        return $this->responder->view('pages.password-reset', [
            'token' => CsrfTokens::for($request)->issueToken(),
            'usable' => $usable,
            'error' => $error,
        ], $status)->withHeader('Cache-Control', 'no-store');
    }
}
