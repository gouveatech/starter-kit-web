<?php

declare(strict_types=1);

namespace App\Auth;

use GouveaTech\Authentication\Config\AuthenticationConfiguration;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\Session\Contract\SessionManagerInterface;

/**
 * The two states of a session during sign in.
 *
 * Pending: the password was right and the second factor is missing. No identity is stored, so every protected
 * route treats the visitor as anonymous.
 *
 * Signed in: the identity is stored; when the account has a second factor, so is the mark that it was given for
 * the current credential version.
 */
final class LoginState
{
    private const PENDING = 'app.second_factor.pending';
    private const PASSED = 'app.second_factor.passed';

    public function __construct(private readonly int $challengeSeconds)
    {
    }

    public function beginChallenge(SessionManagerInterface $session, AuthenticatedIdentity $identity): void
    {
        $session->regenerate();
        $session->remove(AuthenticationConfiguration::IDENTITY_SESSION_KEY);
        $session->remove(self::PASSED);
        $session->set(self::PENDING, ['identity' => $identity->toSessionValue(), 'started_at' => time()]);
    }

    /** The account waiting for its second factor, or null when there is none or it waited too long. */
    public function pending(SessionManagerInterface $session): ?AuthenticatedIdentity
    {
        $pending = $session->get(self::PENDING);
        if (!is_array($pending)) {
            return null;
        }
        $startedAt = $pending['started_at'] ?? null;
        if (!is_int($startedAt) || time() - $startedAt >= $this->challengeSeconds) {
            $session->remove(self::PENDING);

            return null;
        }

        return AuthenticatedIdentity::fromSessionValue($pending['identity'] ?? null);
    }

    public function signIn(SessionManagerInterface $session, User $user, bool $secondFactorGiven): void
    {
        $session->regenerate();
        $session->remove(self::PENDING);
        $session->set(
            AuthenticationConfiguration::IDENTITY_SESSION_KEY,
            AuthenticatedIdentity::fromUser($user)->toSessionValue(),
        );
        if ($secondFactorGiven) {
            $session->set(self::PASSED, $user->authenticationVersion());

            return;
        }
        $session->remove(self::PASSED);
    }

    public function secondFactorGiven(SessionManagerInterface $session, AuthenticatedIdentity $identity): bool
    {
        return $session->get(self::PASSED) === $identity->version;
    }
}
