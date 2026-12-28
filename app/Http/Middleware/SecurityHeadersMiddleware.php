<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use GouveaTech\Security\Http\SecurityHeaders;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Adds the configured security headers. A header already set by the response is kept. */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly SecurityHeaders $headers)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $this->apply($handler->handle($request));
    }

    public function apply(ResponseInterface $response): ResponseInterface
    {
        foreach ($this->headers->toArray() as $name => $value) {
            if (!$response->hasHeader($name)) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }
}
