<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\HealthCheck;
use GouveaTech\Mvc\Controller\ControllerResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Public health endpoint: one word, without versions, paths, names of checks or reasons. */
final class HealthController
{
    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly HealthCheck $health,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function show(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $healthy = $this->health->passes();

        return $this->responder->json(
            ['status' => $healthy ? 'ok' : 'unavailable'],
            $healthy ? 200 : 503,
            ['Cache-Control' => 'no-store'],
        );
    }
}
