<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\ApplicationContext;
use GouveaTech\Authentication\Http\AuthenticationMiddleware;
use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Authorization\Http\AuthenticationAuthorizationRequestResolver;
use GouveaTech\Authorization\Http\AuthorizationMiddleware;
use GouveaTech\Authorization\Http\SessionLoginRedirectResponder;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Core\Container\Container;
use GouveaTech\Security\Http\Csrf\CsrfMiddleware;
use GouveaTech\Session\Config\SessionConfiguration;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * The route middleware of this application, built from the GouveaTech libraries.
 *
 *     $router->get('/path', $action)->middleware($protect->authenticated(), $protect->can('reports.view'));
 *     $router->post('/path', $action)->middleware($protect->authenticated(), $protect->csrf());
 *
 * The order matters: authenticate first, then authorize. Every POST route needs csrf().
 */
final class Protection
{
    public function __construct(
        private readonly Container $container,
        private readonly SessionConfiguration $session,
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    /** Sends visitors without a valid session to /login. */
    public function authenticated(): AuthenticationMiddleware
    {
        return new AuthenticationMiddleware(
            $this->container,
            $this->responses,
            $this->streams,
            $this->session,
            new ApplicationContext(new ContainerUsers($this->container)),
        );
    }

    /** Answers 403 unless the role of the account grants the permission. */
    public function can(string $permission): AuthorizationMiddleware
    {
        return new AuthorizationMiddleware(
            new ContainerAuthorization($this->container),
            new AuthenticationAuthorizationRequestResolver(
                new ApplicationContext(new ContainerUsers($this->container)),
            ),
            new PermissionName($permission),
            $this->responses,
            $this->streams,
            new SessionLoginRedirectResponder($this->responses, '/login'),
        );
    }

    public function csrf(): CsrfMiddleware
    {
        return new CsrfMiddleware(CsrfTokens::for(...), $this->responses);
    }
}
