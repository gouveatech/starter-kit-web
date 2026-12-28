<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Mvc\Controller\ControllerResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class HomeController
{
    public function __construct(
        private readonly ControllerResponder $responder,
        private readonly ConfigRepository $configuration,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function index(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->responder->view('pages.home', [
            'applicationName' => $this->configuration->string('app.name'),
        ]);
    }
}
