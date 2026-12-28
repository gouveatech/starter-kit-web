<?php

declare(strict_types=1);

namespace App\Auth;

use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\Session\Contract\SessionManagerInterface;

/**
 * The session given to GouveaTech Authentication while the password is checked. It keeps the identity in memory
 * instead of writing it, so a correct password alone never produces an authenticated session, not even for the
 * rest of the request. The caller decides what to store after looking at the second factor.
 */
final class CapturingSession implements SessionManagerInterface
{
    private ?AuthenticatedIdentity $identity = null;

    public function __construct(
        private readonly SessionManagerInterface $session,
        private readonly string $identityKey,
    ) {
    }

    public function captured(): ?AuthenticatedIdentity
    {
        return $this->identity;
    }

    public function set(string $key, mixed $value): void
    {
        if ($key === $this->identityKey) {
            $this->identity = AuthenticatedIdentity::fromSessionValue($value);

            return;
        }
        $this->session->set($key, $value);
    }

    public function start(?string $requestedSessionId = null): void
    {
        $this->session->start($requestedSessionId);
    }

    public function isStarted(): bool
    {
        return $this->session->isStarted();
    }

    public function isInvalidated(): bool
    {
        return $this->session->isInvalidated();
    }

    public function id(): string
    {
        return $this->session->id();
    }

    public function has(string $key): bool
    {
        return $this->session->has($key);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->session->get($key, $default);
    }

    public function remove(string $key): void
    {
        $this->session->remove($key);
    }

    public function regenerate(): void
    {
        $this->session->regenerate();
    }

    public function invalidate(): void
    {
        $this->session->invalidate();
    }

    public function abort(): void
    {
        $this->session->abort();
    }

    public function close(): void
    {
        $this->session->close();
    }
}
