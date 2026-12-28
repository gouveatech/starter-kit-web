<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\CsrfTokens;
use GouveaTech\Authentication\Contract\AuthenticationServiceInterface;
use GouveaTech\Http\Factory\ResponseFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class LogoutController
{
    public function __construct(
        private readonly ResponseFactory $responses,
        private readonly AuthenticationServiceInterface $authentication,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function store(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $this->authentication->logout(CsrfTokens::session($request));

        return $this->responses->redirect('/login', 303);
    }
}
