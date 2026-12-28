<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\CapturingSession;
use App\Auth\LoginState;
use App\Auth\TwoFactor\Policy;
use App\Bootstrap\BootstrapException;
use App\Security\SecretBox;
use GouveaTech\Authentication\Config\AuthenticationConfiguration;
use GouveaTech\Authentication\Identity\AuthenticatedIdentity;
use GouveaTech\Core\Config\ConfigRepository;
use PHPUnit\Framework\TestCase;
use Tests\ApplicationTestCase;
use Tests\ArraySession;
use Throwable;

final class AccountSecurityTest extends TestCase
{
    public function testThePasswordStepNeverWritesTheIdentity(): void
    {
        $session = new ArraySession();
        $capture = new CapturingSession($session, AuthenticationConfiguration::IDENTITY_SESSION_KEY);
        $identity = new AuthenticatedIdentity('user', '1', 'app', '1');

        $capture->set(AuthenticationConfiguration::IDENTITY_SESSION_KEY, $identity->toSessionValue());
        $capture->set('other', 'value');

        self::assertSame(['other' => 'value'], $session->values);
        self::assertSame('1', $capture->captured()?->identifier);
    }

    public function testThePendingChallengeExpires(): void
    {
        $state = new LoginState(300);
        $session = new ArraySession();
        $identity = new AuthenticatedIdentity('user', '7', 'app', '3');
        $state->beginChallenge($session, $identity);
        self::assertSame(1, $session->regenerated);
        self::assertArrayNotHasKey(AuthenticationConfiguration::IDENTITY_SESSION_KEY, $session->values);
        self::assertSame('7', $state->pending($session)?->identifier);

        $session->values['app.second_factor.pending'] = ['identity' => $identity->toSessionValue(), 'started_at' => time() - 300];
        self::assertNull($state->pending($session));
        self::assertSame([], $session->values);
    }

    public function testOwnersAlwaysRequireTheSecondFactorAndOtherRolesCanBeAdded(): void
    {
        $roles = ['owner', 'editor', 'viewer'];
        $default = Policy::from('', $roles);
        self::assertTrue($default->requires('owner'));
        self::assertFalse($default->requires('editor'));
        self::assertTrue(Policy::from(' editor , viewer', $roles)->requires('viewer'));
        self::assertTrue(Policy::from('editor', $roles)->requires('owner'));

        $this->expectException(BootstrapException::class);
        Policy::from('editr', $roles);
    }

    public function testASealedSecretOpensOnlyForItsRecordAndPurpose(): void
    {
        $box = self::box(ApplicationTestCase::SYNTHETIC_ENCRYPTION_KEY);
        $sealed = $box->seal('synthetic-secret', 'totp-secret', '1');
        self::assertStringNotContainsString('synthetic-secret', $sealed);
        self::assertSame('synthetic-secret', $box->open($sealed, 'totp-secret', '1'));
        foreach ([['totp-secret', '2'], ['mail-outbox', '1']] as [$purpose, $record]) {
            try {
                $box->open($sealed, $purpose, $record);
                self::fail('The value opened in another context.');
            } catch (Throwable $failure) {
                self::assertStringNotContainsString('synthetic-secret', $failure->getMessage());
            }
        }
    }

    public function testTheKeyCanBeReplaced(): void
    {
        $old = ApplicationTestCase::SYNTHETIC_ENCRYPTION_KEY;
        $new = base64_encode('another-synthetic-key-9876543210');
        $sealed = self::box($old)->seal('synthetic-secret', 'totp-secret', '1');

        $rotating = self::box($new, $old);
        self::assertSame('synthetic-secret', $rotating->open($sealed, 'totp-secret', '1'));
        self::assertTrue($rotating->needsRotation($sealed));
        self::assertFalse($rotating->needsRotation($rotating->seal('x', 'totp-secret', '1')));

        $this->expectException(Throwable::class);
        self::box($new)->open($sealed, 'totp-secret', '1');
    }

    public function testAKeyOfTheWrongSizeIsRefusedWithoutShowingIt(): void
    {
        try {
            self::box(base64_encode('synthetic-short'));
            self::fail('A short key was accepted.');
        } catch (BootstrapException $failure) {
            self::assertStringContainsString('APP_ENCRYPTION_KEY', $failure->getMessage());
            self::assertStringNotContainsString(base64_encode('synthetic-short'), $failure->getMessage());
        }
    }

    private static function box(string $key, string $previous = ''): SecretBox
    {
        $configuration = new ConfigRepository();
        $configuration->addSource('test', ['security' => ['encryption_key' => $key, 'previous_encryption_key' => $previous]], 1);

        return SecretBox::from($configuration);
    }

    public function testEnrollmentCodeHashesAreVerifiedSafely(): void
    {
        $project = new \Tests\TemporaryProject();
        $opened = null;
        $twoFactor = null;
        try {
            $opened = \App\Console\Project::open($project->root, new \GouveaTech\Core\Environment\Environment($project->environment()));
            $opened->migrate();
            $accounts = $opened->accounts();
            $tenant = $accounts->tenant('unit', 'Unit');
            $userId = $accounts->createUser($tenant, 'Unit Owner', 'unit-owner@example.test', 'synthetic-password-42', 'owner');

            $twoFactor = $opened->twoFactor();
            $code = $twoFactor->issueEnrollmentCode($userId);
            self::assertTrue($twoFactor->hasEnrollmentCode($userId));
            self::assertTrue($twoFactor->verifyEnrollmentCode($userId, strtolower(str_replace('-', ' ', $code))));
            self::assertFalse($twoFactor->verifyEnrollmentCode($userId, 'AAAA-AAAA-AAAA-AAAA'));

            $this->expectException(\InvalidArgumentException::class);
            $twoFactor->issueEnrollmentCode($userId, 'too-short');
        } finally {
            $twoFactor = null;
            $accounts = null;
            $opened = null;
            gc_collect_cycles();
            $project->remove();
        }
    }
}
