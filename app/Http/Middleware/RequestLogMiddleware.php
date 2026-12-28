<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * One log line per answered request: identifier, method, path, status and duration. The query string, headers,
 * cookies and body are never written. The identifier is returned in X-Request-Id and is never taken from the client.
 */
final class RequestLogMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = bin2hex(random_bytes(8));
        $started = hrtime(true);
        $response = $handler->handle($request);
        $status = $response->getStatusCode();
        $this->logger->log($status >= 500 ? 'error' : 'info', 'Request answered.', [
            'request_id' => $id,
            'method' => $request->getMethod(),
            'path' => substr($request->getUri()->getPath(), 0, 200),
            'status' => $status,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);

        return $response->withHeader('X-Request-Id', $id);
    }
}
