<?php

declare(strict_types=1);

namespace App\Http;

use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Session\Contract\SessionManagerInterface;
use GouveaTech\Session\Csrf\SessionCsrfTokenStore;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/** The session of a request and the CSRF protector that keeps its tokens there. */
final class CsrfTokens
{
    public static function session(ServerRequestInterface $request): SessionManagerInterface
    {
        $session = $request->getAttribute(SessionManagerInterface::REQUEST_ATTRIBUTE);
        if (!$session instanceof SessionManagerInterface) {
            throw new RuntimeException('The session middleware is not configured.');
        }

        return $session;
    }

    public static function for(ServerRequestInterface $request): CsrfProtector
    {
        return new CsrfProtector(new SessionCsrfTokenStore(self::session($request)));
    }
}
