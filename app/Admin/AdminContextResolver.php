<?php

declare(strict_types=1);

namespace App\Admin;

use App\Auth\User;
use App\Auth\UserRepository;
use GouveaTech\Admin\AdminContextResolverInterface;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use Psr\Http\Message\ServerRequestInterface;

/** Identity from the authentication middleware, tenant and name from the database. */
final class AdminContextResolver implements AdminContextResolverInterface
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function resolve(ServerRequestInterface $request): ?AdminRequestContext
    {
        $identity = $request->getAttribute(AuthenticatedIdentity::REQUEST_ATTRIBUTE);
        if (!$identity instanceof AuthenticatedIdentity) {
            return null;
        }
        $user = $this->users->retrieveByIdentity($identity);
        if (!$user instanceof User || !$user->authenticationEnabled()) {
            return null;
        }

        return new AdminRequestContext(
            AuthorizationPrincipal::fromAuthenticatedIdentity($identity),
            new AuthorizationContext($user->tenant()),
            preg_match('/\A[^\x00-\x1f\x7f]{1,160}\z/', $user->name) === 1 ? $user->name : 'Conta',
            '/account',
        );
    }
}
