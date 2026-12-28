<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Admin\AdminFactory;
use App\Http\CsrfTokens;
use GouveaTech\Admin\AdminStylesheet;
use GouveaTech\Http\Factory\ResponseFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Hands the Admin addresses to GouveaTech Admin. */
final class AdminController
{
    public function __construct(
        private readonly AdminFactory $admin,
        private readonly ResponseFactory $responses,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function handle(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->admin->kernel(CsrfTokens::for($request))->handle($request);
    }

    /**
     * The address has no file extension, so every web server hands it to the front controller.
     *
     * @param array<string, string> $parameters
     */
    public function stylesheet(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        return $this->responses->text(AdminStylesheet::contents(), 200, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
