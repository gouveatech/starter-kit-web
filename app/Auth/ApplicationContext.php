<?php

declare(strict_types=1);

namespace App\Auth;

use GouveaTech\Authentication\Contract\AuthenticationContextResolverInterface;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Contract\AuthorizationContextResolverInterface;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The trusted context of a request. Nothing is read from the request itself: the authentication context is
 * fixed, and the tenant comes from the account stored in the database.
 */
final class ApplicationContext implements AuthenticationContextResolverInterface, AuthorizationContextResolverInterface
{
    public function __construct(private readonly UserLookup $users)
    {
    }

    public function resolveContext(ServerRequestInterface $request): string
    {
        return User::CONTEXT;
    }

    public function resolve(ServerRequestInterface $request, AuthorizationPrincipal $principal): AuthorizationContext
    {
        return new AuthorizationContext($this->users->find($principal->identifier)?->tenant());
    }
}
