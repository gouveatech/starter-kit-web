<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\User;
use App\Auth\UserLookup;
use App\Auth\UserRepository;
use GouveaTech\Core\Container\Container;
use RuntimeException;

/**
 * Takes the account repository of the running request from the container. Route middleware is created while the
 * application is still registering its services, before there is anything to take.
 */
final class ContainerUsers implements UserLookup
{
    public function __construct(private readonly Container $container)
    {
    }

    public function find(string $id): ?User
    {
        $users = $this->container->get(UserRepository::class);
        if (!$users instanceof UserRepository) {
            throw new RuntimeException('The account repository is not registered.');
        }

        return $users->find($id);
    }
}
