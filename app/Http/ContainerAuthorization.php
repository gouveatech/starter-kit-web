<?php

declare(strict_types=1);

namespace App\Http;

use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Authorization\Decision\AuthorizationDecision;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\Core\Container\Container;
use RuntimeException;

/** Takes the authorization manager of the running request from the container; see ContainerUsers. */
final class ContainerAuthorization implements AuthorizationManagerInterface
{
    public function __construct(private readonly Container $container)
    {
    }

    public function decide(AuthorizationRequest $request): AuthorizationDecision
    {
        return $this->manager()->decide($request);
    }

    public function allows(AuthorizationRequest $request): bool
    {
        return $this->manager()->allows($request);
    }

    private function manager(): AuthorizationManagerInterface
    {
        $manager = $this->container->get(AuthorizationManagerInterface::class);
        if (!$manager instanceof AuthorizationManagerInterface) {
            throw new RuntimeException('The authorization manager is not registered.');
        }

        return $manager;
    }
}
