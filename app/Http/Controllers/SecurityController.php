<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\DatabaseRateLimiter;
use App\Auth\LoginState;
use App\Auth\TwoFactor\Policy;
use App\Auth\TwoFactor\Reauthentication;
use App\Auth\TwoFactor\TwoFactor;
use App\Auth\User;
use App\Auth\UserRepository;
use App\Http\CsrfTokens;
use App\Security\Totp;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Mvc\Controller\ControllerResponder;
use GouveaTech\QrCode\QrCode;
use GouveaTech\QrCode\Renderer\SvgRenderer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * "Segurança da conta": the second factor, the recovery codes and the other sessions of the signed in account.
 * The account always comes from the session, never from the request.
 */
final class SecurityController
{
    private const SETUP_SESSION = 'app.two_factor.setup_session';

    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly ResponseFactory $responses,
        private readonly UserRepository $users,
        private readonly TwoFactor $twoFactor,
        private readonly Policy $policy,
        private readonly LoginState $state,
        private readonly Reauthentication $reauthentication,
        private readonly DatabaseRateLimiter $limiter,
        private readonly ConfigRepository $configuration,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function show(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->overview($request, $this->user($request), null, 200);
    }

    /** @param array<string, string> $parameters */
    public function start(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $user = $this->user($request);
        $requireEnrollmentCode = !$this->twoFactor->isEnabled($user->id)
            && ($this->policy->requires($user->role) || $this->twoFactor->hasEnrollmentCode($user->id));
        $error = $this->reauthentication->check(
            $user,
            $this->field($request, 'password'),
            $this->field($request, 'code'),
            $requireEnrollmentCode,
            $this->field($request, 'setup_code'),
        );
        if ($error !== null) {
            return $this->overview($request, $user, $error, 422);
        }

        $setupSession = bin2hex(random_bytes(16));
        CsrfTokens::session($request)->set(self::SETUP_SESSION, $setupSession);

        return $this->setup($request, $user, $this->twoFactor->begin($user->id, $setupSession), null, 200);
    }

    /** @param array<string, string> $parameters */
    public function confirm(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $user = $this->user($request);
        $bucket = 'second-factor-enrollment|' . $user->id;
        if (!$this->limiter->acquire($bucket)) {
            return $this->overview($request, $user, 'Muitas tentativas. Tente mais tarde.', 429);
        }
        $session = CsrfTokens::session($request);
        $rawSetupSession = $session->get(self::SETUP_SESSION);
        $setupSession = is_string($rawSetupSession) ? $rawSetupSession : '';
        $code = $this->field($request, 'code');
        $codes = is_string($code) ? $this->twoFactor->confirm($user->id, trim($code), $setupSession) : null;
        if ($codes === null) {
            $secret = $this->twoFactor->pendingSecret($user->id, $setupSession);
            if ($secret === null) {
                $session->remove(self::SETUP_SESSION);

                return $this->overview($request, $user, 'A configuração expirou. Comece de novo.', 422);
            }

            return $this->setup($request, $user, $secret, 'Código inválido. Confira o horário do aparelho.', 422);
        }
        $session->remove(self::SETUP_SESSION);
        $this->limiter->reset($bucket);
        $this->renewSession($request, $user, true);
        $this->logger->info('Second factor enabled.', ['user_id' => $user->id]);

        return $this->codes($codes);
    }

    /** @param array<string, string> $parameters */
    public function cancel(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $session = CsrfTokens::session($request);
        $rawSetupSession = $session->get(self::SETUP_SESSION);
        $setupSession = is_string($rawSetupSession) ? $rawSetupSession : '';
        $this->twoFactor->cancel($this->user($request)->id, $setupSession);
        $session->remove(self::SETUP_SESSION);

        return $this->responses->redirect('/account/security', 303);
    }

    /** @param array<string, string> $parameters */
    public function disable(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $user = $this->user($request);
        if ($this->policy->requires($user->role)) {
            return $this->overview($request, $user, 'O seu papel exige a verificação em duas etapas.', 403);
        }
        $error = $this->reauthentication->check($user, $this->field($request, 'password'), $this->field($request, 'code'));
        if ($error !== null) {
            return $this->overview($request, $user, $error, 422);
        }
        $this->twoFactor->disable($user->id);
        $this->renewSession($request, $user, false);
        $this->logger->info('Second factor disabled.', ['user_id' => $user->id]);

        return $this->responses->redirect('/account/security', 303);
    }

    /** @param array<string, string> $parameters */
    public function regenerateCodes(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $user = $this->user($request);
        if (!$this->twoFactor->isEnabled($user->id)) {
            return $this->overview($request, $user, 'Ative a verificação em duas etapas primeiro.', 422);
        }
        $error = $this->reauthentication->check($user, $this->field($request, 'password'), $this->field($request, 'code'));
        if ($error !== null) {
            return $this->overview($request, $user, $error, 422);
        }
        $codes = $this->twoFactor->regenerateCodes($user->id);
        $this->logger->info('Recovery codes replaced.', ['user_id' => $user->id]);

        return $this->codes($codes);
    }

    /** @param array<string, string> $parameters */
    public function endOtherSessions(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $user = $this->user($request);
        $error = $this->reauthentication->check($user, $this->field($request, 'password'), $this->field($request, 'code'));
        if ($error !== null) {
            return $this->overview($request, $user, $error, 422);
        }
        $this->renewSession($request, $user, $this->twoFactor->isEnabled($user->id));
        $this->logger->info('Other sessions ended.', ['user_id' => $user->id]);

        return $this->responses->redirect('/account/security', 303);
    }

    /** A new credential version ends every other session; this one continues with it. */
    private function renewSession(ServerRequestInterface $request, User $user, bool $secondFactorGiven): void
    {
        $this->users->advanceVersion($user->id);
        $fresh = $this->users->find((string) $user->id) ?? throw new RuntimeException('The account no longer exists.');
        $this->state->signIn(CsrfTokens::session($request), $fresh, $secondFactorGiven);
        CsrfTokens::for($request)->invalidate();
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

    private function field(ServerRequestInterface $request, string $name): mixed
    {
        $body = $request->getParsedBody();

        return is_array($body) ? ($body[$name] ?? null) : null;
    }

    private function overview(ServerRequestInterface $request, User $user, ?string $error, int $status): ResponseInterface
    {
        $enabled = $this->twoFactor->isEnabled($user->id);
        $required = $this->policy->requires($user->role);
        $hasSetupCode = $this->twoFactor->hasEnrollmentCode($user->id);

        return $this->page('pages.security', [
            'token' => CsrfTokens::for($request)->issueToken(),
            'enabled' => $enabled,
            'required' => $required,
            'needsSetupCode' => !$enabled && ($required || $hasSetupCode),
            'hasSetupCode' => $hasSetupCode,
            'remaining' => $this->twoFactor->remainingCodes($user->id),
            'error' => $error,
        ], $status);
    }

    private function setup(
        ServerRequestInterface $request,
        User $user,
        #[\SensitiveParameter] string $secret,
        ?string $error,
        int $status,
    ): ResponseInterface {
        $issuer = $this->configuration->string('app.name') ?? 'Application';

        return $this->page('pages.security-setup', [
            'token' => CsrfTokens::for($request)->issueToken(),
            // Drawn here: the secret is never sent to another service.
            'qrCode' => QrCode::encode(Totp::provisioningUri($issuer, $user->email, $secret))->toSvg(new SvgRenderer(scale: 5)),
            'secret' => implode(' ', str_split($secret, 4)),
            'error' => $error,
        ], $status);
    }

    /** @param list<string> $codes */
    private function codes(array $codes): ResponseInterface
    {
        return $this->page('pages.recovery-codes', ['codes' => implode("\n", $codes)], 200);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data, int $status): ResponseInterface
    {
        return $this->responder->view($view, $data, $status)->withHeader('Cache-Control', 'no-store');
    }
}
