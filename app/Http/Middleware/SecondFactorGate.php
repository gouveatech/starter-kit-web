<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\LoginState;
use App\Auth\TwoFactor\Policy;
use App\Auth\TwoFactor\TwoFactor;
use App\Auth\UserLookup;
use App\Http\CsrfTokens;
use GouveaTech\Authentication\Http\AuthenticationMiddleware;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\Core\Container\Container;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

/**
 * Authentication followed by the second factor rules, in one middleware, so no route can have the first without
 * the second.
 *
 * An account with a second factor needs a session that passed it. An account whose role requires one and has none
 * only reaches the pages that configure it (routes built with enforceEnrollment false).
 */
final class SecondFactorGate implements MiddlewareInterface
{
    public function __construct(
        private readonly AuthenticationMiddleware $authentication,
        private readonly Container $container,
        private readonly ResponseFactoryInterface $responses,
        private readonly bool $enforceEnrollment,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $this->authentication->process($request, new CallbackHandler(
            fn (ServerRequestInterface $authenticated): ResponseInterface => $this->check($authenticated, $handler),
        ));
    }

    private function check(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $identity = $request->getAttribute(AuthenticatedIdentity::REQUEST_ATTRIBUTE);
        $users = $this->container->get(UserLookup::class);
        $twoFactor = $this->container->get(TwoFactor::class);
        $state = $this->container->get(LoginState::class);
        $policy = $this->container->get(Policy::class);
        if (!$identity instanceof AuthenticatedIdentity || !$users instanceof UserLookup
            || !$twoFactor instanceof TwoFactor || !$state instanceof LoginState || !$policy instanceof Policy
        ) {
            throw new RuntimeException('The second factor services are not registered.');
        }
        $user = $users->find($identity->identifier);
        if ($user === null) {
            return $this->redirect('/login');
        }
        if ($twoFactor->isEnabled($user->id)) {
            $session = CsrfTokens::session($request);
            if (!$state->secondFactorGiven($session, $identity)) {
                $session->invalidate();

                return $this->redirect('/login');
            }
        } elseif ($this->enforceEnrollment && $policy->requires($user->role)) {
            return $this->redirect('/account/security');
        }

        return $handler->handle($request);
    }

    private function redirect(string $path): ResponseInterface
    {
        return $this->responses->createResponse(303)
            ->withHeader('Location', $path)
            ->withHeader('Cache-Control', 'no-store');
    }
}
