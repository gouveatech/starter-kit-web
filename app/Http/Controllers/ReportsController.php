<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\ProjectRepository;
use App\Auth\User;
use App\Auth\UserRepository;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\Mvc\Controller\ControllerResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/** An example of a private route that also requires a permission; see routes/web.php. */
final class ReportsController
{
    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly UserRepository $users,
        private readonly ProjectRepository $projects,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function index(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $identity = $request->getAttribute(AuthenticatedIdentity::REQUEST_ATTRIBUTE);
        $user = $identity instanceof AuthenticatedIdentity ? $this->users->retrieveByIdentity($identity) : null;
        if (!$user instanceof User) {
            throw new RuntimeException('This page needs the authentication middleware.');
        }
        $counts = $this->projects->counts($user->tenant());

        return $this->responder->view('pages.reports', [
            'tenant' => $user->tenantName,
            'total' => (string) $counts['total'],
            'active' => (string) $counts['active'],
        ]);
    }
}
