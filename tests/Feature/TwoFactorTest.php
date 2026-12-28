<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Security\Totp;
use Tests\Browser;
use Tests\HttpTestCase;
use Tests\Page;

/** Two step verification over real HTTP: enrollment, the second step, recovery codes and attempts to go around it. */
final class TwoFactorTest extends HttpTestCase
{
    private const EDITOR = 'editor@aurora.example.test';
    private const OWNER = 'owner@aurora.example.test';

    public function testEnrollmentNeedsThePasswordAndAValidCodeAndShowsTheSecretOnlyThen(): void
    {
        $browser = $this->signedIn(self::EDITOR);
        $page = $browser->get('/account/security');
        self::assertStringContainsString('desativada', $page->body);

        $wrong = $browser->submit($page, '/account/security/2fa/start', ['password' => 'synthetic-wrong']);
        self::assertSame(422, $wrong->status);
        self::assertStringNotContainsString('<svg', $wrong->body);

        $setup = $browser->submit($browser->get('/account/security'), '/account/security/2fa/start', ['password' => self::PASSWORD]);
        self::assertSame(200, $setup->status);
        self::assertStringContainsString('<svg', $setup->body);
        self::assertStringContainsString('no-store', (string) $setup->header('Cache-Control'));
        $secret = $this->secretOn($setup);

        // Nothing is on until a code proves the authenticator has the secret.
        $refused = $browser->submit($setup, '/account/security/2fa/confirm', ['code' => $this->wrongCode($secret)]);
        self::assertSame(422, $refused->status);
        self::assertSame($secret, $this->secretOn($refused));
        self::assertSame(0, $this->total('user_two_factor', 'user_id = ? AND secret IS NOT NULL', [$this->userId(self::EDITOR)]));

        $done = $browser->submit($refused, '/account/security/2fa/confirm', ['code' => Totp::code($secret, Totp::step(time()))]);
        self::assertSame(200, $done->status, $done->body);
        self::assertStringContainsString('no-store', (string) $done->header('Cache-Control'));
        self::assertCount(10, $this->codesOn($done));

        $overview = $browser->get('/account/security');
        self::assertStringContainsString('ativada', $overview->body);
        self::assertStringNotContainsString($secret, str_replace(' ', '', $overview->body));
        self::assertStringNotContainsString($this->codesOn($done)[0], $overview->body);
        // Neither the secret nor a recovery code is stored or logged in clear text.
        $stored = json_encode([
            $this->database()->select('SELECT * FROM user_two_factor'),
            $this->database()->select('SELECT * FROM recovery_codes'),
        ], JSON_THROW_ON_ERROR);
        $logs = $this->server->output();
        foreach ([$secret, $this->codesOn($done)[0], str_replace('-', '', $this->codesOn($done)[0])] as $sensitive) {
            self::assertStringNotContainsString($sensitive, $stored);
            self::assertStringNotContainsString($sensitive, $logs);
        }
    }

    public function testThePasswordAloneOpensNothing(): void
    {
        $this->enableSecondFactor(self::EDITOR);
        $browser = $this->server->browser();
        $form = $browser->get('/login');
        $before = $browser->cookie('gtsession');
        $response = $browser->submit($form, '/login', ['email' => self::EDITOR, 'password' => self::PASSWORD]);

        self::assertSame('/login/verify', $response->header('Location'));
        self::assertNotSame($before, $browser->cookie('gtsession'));
        foreach (['/admin', '/admin/projects', '/account', '/reports', '/account/security'] as $path) {
            self::assertSame('/login', $browser->get($path)->header('Location'), $path);
        }
        $token = $browser->token($browser->get('/login/verify'), '/login/verify');
        foreach ([
            '/account/password', '/admin/projects/new', '/account/security/2fa/start',
            '/account/security/2fa/disable', '/account/security/recovery-codes', '/account/security/sessions',
        ] as $path) {
            $answer = $browser->post($path, ['_token' => $token, 'password' => self::PASSWORD, 'name' => 'Intruder', 'status' => 'active']);
            self::assertSame('/login', $answer->header('Location'), $path);
        }
        self::assertSame(0, $this->total('projects', 'name = ?', ['Intruder']));
    }

    public function testTheSecondStepRenewsTheSessionAndACodeWorksOnlyOnce(): void
    {
        $this->enableSecondFactor(self::EDITOR);
        $first = $this->pending(self::EDITOR);
        $pending = $first->cookie('gtsession');
        $code = $this->authenticatorCode(self::EDITOR);

        $accepted = $first->submit($first->get('/login/verify'), '/login/verify', ['code' => $code]);
        self::assertSame('/admin', $accepted->header('Location'));
        self::assertNotSame($pending, $first->cookie('gtsession'));
        self::assertSame(200, $first->get('/admin')->status);

        $second = $this->pending(self::EDITOR);
        $replay = $second->submit($second->get('/login/verify'), '/login/verify', ['code' => $code]);
        self::assertSame(422, $replay->status);
        self::assertSame('/login', $second->get('/admin')->header('Location'));
    }

    public function testARecoveryCodeIsAcceptedOnce(): void
    {
        [$browser, $codes] = $this->enrolled(self::EDITOR);
        $browser->submit($browser->get('/account'), '/logout');

        $first = $this->pending(self::EDITOR);
        $typed = strtolower(str_replace('-', ' ', $codes[0]));
        $accepted = $first->submit($first->get('/login/verify'), '/login/verify', ['code' => $typed]);
        self::assertSame('/account/security', $accepted->header('Location'));
        self::assertStringContainsString('disponíveis: 9', $first->get('/account/security')->body);

        $second = $this->pending(self::EDITOR);
        self::assertSame(422, $second->submit($second->get('/login/verify'), '/login/verify', ['code' => $codes[0]])->status);
    }

    public function testNewRecoveryCodesReplaceTheOldOnes(): void
    {
        [$browser, $old] = $this->enrolled(self::EDITOR);
        $page = $browser->get('/account/security');
        $refused = $browser->submit($page, '/account/security/recovery-codes', ['password' => self::PASSWORD, 'code' => '000000x']);
        self::assertSame(422, $refused->status);

        $done = $browser->submit(
            $browser->get('/account/security'),
            '/account/security/recovery-codes',
            ['password' => self::PASSWORD, 'code' => $old[0]],
        );
        self::assertSame(200, $done->status, $done->body);
        $new = $this->codesOn($done);
        self::assertSame([], array_intersect($old, $new));

        $visitor = $this->pending(self::EDITOR);
        self::assertSame(422, $visitor->submit($visitor->get('/login/verify'), '/login/verify', ['code' => $old[1]])->status);
        self::assertSame(303, $visitor->submit($visitor->get('/login/verify'), '/login/verify', ['code' => $new[1]])->status);
    }

    public function testGuessingTheSecondFactorIsLimitedPerAccountAcrossSessions(): void
    {
        $this->enableSecondFactor(self::EDITOR);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $browser = $this->pending(self::EDITOR);
            $response = $browser->submit(
                $browser->get('/login/verify'),
                '/login/verify',
                ['code' => $this->wrongCode(self::TOTP_SECRET)],
            );
            self::assertSame(422, $response->status);
        }

        $browser = $this->pending(self::EDITOR);
        $locked = $browser->submit($browser->get('/login/verify'), '/login/verify', ['code' => $this->authenticatorCode(self::EDITOR)]);
        self::assertSame(429, $locked->status);
        self::assertSame('/login', $browser->get('/admin')->header('Location'));
    }

    public function testAPendingSignInEndsWhenTheAccountChanges(): void
    {
        $this->enableSecondFactor(self::EDITOR);
        $browser = $this->pending(self::EDITOR);
        $page = $browser->get('/login/verify');
        $this->database()->executeStatement('UPDATE users SET version = version + 1 WHERE email = ?', [self::EDITOR]);

        $response = $browser->submit($page, '/login/verify', ['code' => $this->authenticatorCode(self::EDITOR)]);

        self::assertSame('/login', $response->header('Location'));
        self::assertSame('/login', $browser->get('/admin')->header('Location'));
    }

    public function testASessionThatNeverGaveTheSecondFactorStopsWorkingOnceItExists(): void
    {
        $browser = $this->signedIn(self::EDITOR);
        // The factor appears without the credential version changing: the session must still be refused.
        $this->enableSecondFactor(self::EDITOR);

        self::assertSame('/login', $browser->get('/admin')->header('Location'));
        self::assertSame('/login', $browser->get('/account')->header('Location'));
    }

    public function testAnOwnerWithoutASecondFactorReachesOnlyItsConfiguration(): void
    {
        $this->database()->executeStatement('DELETE FROM user_two_factor WHERE user_id = ?', [$this->userId(self::OWNER)]);
        $browser = $this->server->browser();
        self::assertSame('/account/security', $browser->signIn(self::OWNER, self::PASSWORD)->header('Location'));

        foreach (['/admin', '/admin/projects', '/admin/projects/' . $this->projects['aurora'], '/account', '/reports'] as $path) {
            $response = $browser->get($path);
            self::assertSame('/account/security', $response->header('Location'), $path);
            self::assertStringNotContainsString('Synthetic', $response->body);
        }
        $page = $browser->get('/account/security');
        self::assertSame(200, $page->status);
        $token = $browser->token($page, '/logout');
        $posted = $browser->post('/admin/projects/new', ['_token' => $token, 'name' => 'Too early', 'status' => 'active']);
        self::assertSame('/account/security', $posted->header('Location'));
        self::assertSame(0, $this->total('projects', 'name = ?', ['Too early']));

        // Without an issued setup code, password alone must be refused.
        self::assertSame(422, $browser->post('/account/security/2fa/start', ['_token' => $token, 'password' => self::PASSWORD])->status);

        $setupCode = $this->application()->twoFactor()->issueEnrollmentCode($this->userId(self::OWNER));
        $page = $browser->get('/account/security');
        self::assertStringContainsString('name="setup_code"', $page->body);

        // Canceling keeps the setup code valid so the legitimate owner can start again.
        $firstSetup = $browser->submit($page, '/account/security/2fa/start', ['password' => self::PASSWORD, 'setup_code' => $setupCode]);
        self::assertSame(200, $firstSetup->status);
        self::assertSame(303, $browser->submit($firstSetup, '/account/security/2fa/cancel')->status);

        $setup = $browser->submit(
            $browser->get('/account/security'),
            '/account/security/2fa/start',
            ['password' => self::PASSWORD, 'setup_code' => $setupCode],
        );
        $secret = $this->secretOn($setup);
        $browser->submit($setup, '/account/security/2fa/confirm', ['code' => Totp::code($secret, Totp::step(time()))]);
        self::assertSame(200, $browser->get('/admin')->status);
        self::assertSame(0, $this->total('user_two_factor', 'enrollment_code_hash IS NOT NULL AND user_id = ?', [$this->userId(self::OWNER)]));
    }

    public function testFirstOwnerEnrollmentRejectsPasswordAloneAndLimitsSetupCodeAttempts(): void
    {
        $ownerId = $this->userId(self::OWNER);
        $this->database()->executeStatement('DELETE FROM user_two_factor WHERE user_id = ?', [$ownerId]);
        $setupCode = $this->application()->twoFactor()->issueEnrollmentCode($ownerId);

        $attacker = $this->server->browser();
        self::assertSame('/account/security', $attacker->signIn(self::OWNER, self::PASSWORD)->header('Location'));
        $page = $attacker->get('/account/security');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $refused = $attacker->submit($page, '/account/security/2fa/start', [
                'password' => self::PASSWORD,
                'setup_code' => 'AAAA-AAAA-AAAA-AAA' . (string) $attempt,
            ]);
            self::assertSame(422, $refused->status);
            self::assertStringNotContainsString('<svg', $refused->body);
        }

        // After repeated failed attempts, even the real setup code is temporarily blocked.
        $locked = $attacker->submit($attacker->get('/account/security'), '/account/security/2fa/start', [
            'password' => self::PASSWORD,
            'setup_code' => $setupCode,
        ]);
        self::assertSame(422, $locked->status);
        self::assertStringContainsString('Muitas tentativas', $locked->body);
        self::assertStringNotContainsString('<svg', $locked->body);
    }

    public function testAnotherSessionCannotConfirmOrCancelPendingEnrollment(): void
    {
        $sessionA = $this->signedIn(self::EDITOR);
        $sessionB = $this->signedIn(self::EDITOR);

        $setup = $sessionA->submit($sessionA->get('/account/security'), '/account/security/2fa/start', ['password' => self::PASSWORD]);
        $secret = $this->secretOn($setup);

        // Session B tries to cancel and confirm Session A's pending setup.
        $sessionBPage = $sessionB->get('/account/security');
        self::assertSame(303, $sessionB->post('/account/security/2fa/cancel', ['_token' => $sessionB->token($sessionBPage, '/logout')])->status);
        $foreignConfirm = $sessionB->post('/account/security/2fa/confirm', [
            '_token' => $sessionB->token($sessionBPage, '/logout'),
            'code' => Totp::code($secret, Totp::step(time())),
        ]);
        self::assertSame(422, $foreignConfirm->status);
        self::assertSame(0, $this->total('user_two_factor', 'user_id = ? AND secret IS NOT NULL', [$this->userId(self::EDITOR)]));

        // Session A finishes its own setup normally.
        $done = $sessionA->submit($setup, '/account/security/2fa/confirm', ['code' => Totp::code($secret, Totp::step(time()))]);
        self::assertSame(200, $done->status, $done->body);
    }

    public function testAnOwnerCannotDisableTheSecondFactor(): void
    {
        $browser = $this->signedIn(self::OWNER);
        $page = $browser->get('/account/security');
        self::assertStringNotContainsString('/account/security/2fa/disable', $page->body);

        $response = $browser->post('/account/security/2fa/disable', [
            '_token' => $browser->token($page, '/logout'),
            'password' => self::PASSWORD,
            'code' => $this->authenticatorCode(self::OWNER),
        ]);

        self::assertSame(403, $response->status);
        self::assertSame(1, $this->total('user_two_factor', 'user_id = ? AND secret IS NOT NULL', [$this->userId(self::OWNER)]));
    }

    public function testDisablingNeedsThePasswordAndTheSecondFactor(): void
    {
        [$browser] = $this->enrolled(self::EDITOR);
        foreach ([['password' => self::PASSWORD], ['password' => 'synthetic-wrong', 'code' => $this->authenticatorCode(self::EDITOR, $this->enrolledSecret)]] as $fields) {
            $page = $browser->get('/account/security');
            self::assertSame(422, $browser->submit($page, '/account/security/2fa/disable', $fields)->status);
        }
        $done = $browser->submit(
            $browser->get('/account/security'),
            '/account/security/2fa/disable',
            ['password' => self::PASSWORD, 'code' => $this->authenticatorCode(self::EDITOR, $this->enrolledSecret)],
        );

        self::assertSame(303, $done->status, $done->body);
        self::assertSame(0, $this->total('user_two_factor', 'user_id = ?', [$this->userId(self::EDITOR)]));
        self::assertSame(0, $this->total('recovery_codes', 'user_id = ?', [$this->userId(self::EDITOR)]));
        self::assertSame(200, $browser->get('/admin')->status);
        self::assertSame('/admin', $this->server->browser()->signIn(self::EDITOR, self::PASSWORD)->header('Location'));
    }

    public function testReplacingTheAuthenticatorKeepsTheOldOneUntilTheNewOneIsConfirmed(): void
    {
        $browser = $this->signedIn(self::OWNER);
        $setup = $browser->submit(
            $browser->get('/account/security'),
            '/account/security/2fa/start',
            ['password' => self::PASSWORD, 'code' => $this->authenticatorCode(self::OWNER)],
        );
        $new = $this->secretOn($setup);
        $this->signedIn(self::OWNER);

        $browser->submit($setup, '/account/security/2fa/confirm', ['code' => Totp::code($new, Totp::step(time()))]);

        $visitor = $this->pending(self::OWNER);
        $old = $visitor->submit($visitor->get('/login/verify'), '/login/verify', ['code' => $this->authenticatorCode(self::OWNER)]);
        self::assertSame(422, $old->status);
        $replaced = $visitor->submit($visitor->get('/login/verify'), '/login/verify', ['code' => $this->authenticatorCode(self::OWNER, $new)]);
        self::assertSame(303, $replaced->status);
    }

    public function testEnablingAndEndingSessionsRemovesTheOtherSessions(): void
    {
        $other = $this->signedIn(self::EDITOR);
        [$browser] = $this->enrolled(self::EDITOR);
        self::assertSame('/login', $other->get('/admin')->header('Location'));
        self::assertSame(200, $browser->get('/admin')->status);

        $stolen = $this->pending(self::EDITOR);
        $stolen->submit($stolen->get('/login/verify'), '/login/verify', ['code' => $this->authenticatorCode(self::EDITOR, $this->enrolledSecret)]);
        self::assertSame(200, $stolen->get('/admin')->status);

        $done = $browser->submit(
            $browser->get('/account/security'),
            '/account/security/sessions',
            ['password' => self::PASSWORD, 'code' => $this->authenticatorCode(self::EDITOR, $this->enrolledSecret)],
        );
        self::assertSame(303, $done->status, $done->body);
        self::assertSame('/login', $stolen->get('/admin')->header('Location'));
        self::assertSame(200, $browser->get('/admin')->status);
    }

    public function testChangingThePasswordAlsoNeedsTheSecondFactor(): void
    {
        $browser = $this->signedIn(self::OWNER);
        $fields = [
            'current_password' => self::PASSWORD,
            'new_password' => 'synthetic-new-password-77',
            'new_password_confirmation' => 'synthetic-new-password-77',
        ];
        self::assertSame(422, $browser->submit($browser->get('/account'), '/account/password', $fields)->status);
        $done = $browser->submit($browser->get('/account'), '/account/password', $fields + ['code' => $this->authenticatorCode(self::OWNER)]);
        self::assertSame(303, $done->status, $done->body);
    }

    public function testFailedPasswordChangeDoesNotConsumeARecoveryCode(): void
    {
        $ownerId = $this->userId(self::OWNER);
        $codes = $this->application()->twoFactor()->regenerateCodes($ownerId);
        $browser = $this->signedIn(self::OWNER);
        $new = 'synthetic-new-password-88';

        // Wrong current password: the single-use recovery code must stay unused.
        $wrongPassword = $browser->submit($browser->get('/account'), '/account/password', [
            'current_password' => 'synthetic-wrong-password',
            'new_password' => $new,
            'new_password_confirmation' => $new,
            'code' => $codes[0],
        ]);
        self::assertSame(422, $wrongPassword->status);
        self::assertSame(0, $this->total('recovery_codes', 'user_id = ? AND used_at IS NOT NULL', [$ownerId]));

        // Policy-failing new password: the recovery code must also stay unused.
        $weakNew = $browser->submit($browser->get('/account'), '/account/password', [
            'current_password' => self::PASSWORD,
            'new_password' => 'short',
            'new_password_confirmation' => 'short',
            'code' => $codes[0],
        ]);
        self::assertSame(422, $weakNew->status);
        self::assertSame(0, $this->total('recovery_codes', 'user_id = ? AND used_at IS NOT NULL', [$ownerId]));

        // Valid attempt with that exact same recovery code succeeds and consumes it once.
        $done = $browser->submit($browser->get('/account'), '/account/password', [
            'current_password' => self::PASSWORD,
            'new_password' => $new,
            'new_password_confirmation' => $new,
            'code' => $codes[0],
        ]);
        self::assertSame(303, $done->status, $done->body);
        self::assertSame(1, $this->total('recovery_codes', 'user_id = ? AND used_at IS NOT NULL', [$ownerId]));
    }

    public function testAuthenticationAndAccountFormsSendNoStore(): void
    {
        $visitor = $this->server->browser();
        self::assertStringContainsString('no-store', (string) $visitor->get('/login')->header('Cache-Control'));

        $pending = $this->pending(self::OWNER);
        self::assertStringContainsString('no-store', (string) $pending->get('/login/verify')->header('Cache-Control'));

        $signedIn = $this->signedIn(self::OWNER);
        self::assertStringContainsString('no-store', (string) $signedIn->get('/account')->header('Cache-Control'));
    }

    public function testEverySecurityFormNeedsTheCsrfToken(): void
    {
        $browser = $this->signedIn(self::OWNER);
        foreach ([
            '/account/security/2fa/start', '/account/security/2fa/confirm', '/account/security/2fa/cancel',
            '/account/security/2fa/disable', '/account/security/recovery-codes', '/account/security/sessions',
        ] as $path) {
            self::assertSame(403, $browser->post($path, ['password' => self::PASSWORD])->status, $path);
        }
        $visitor = $this->server->browser();
        foreach (['/login/verify', '/password/forgot', '/password/reset'] as $path) {
            self::assertSame(403, $visitor->post($path, [])->status, $path);
        }
    }

    public function testAccountAndTenantSentByTheClientAreIgnored(): void
    {
        $browser = $this->signedIn(self::EDITOR);
        $victim = $this->userId('owner@boreal.example.test');
        $setup = $browser->submit(
            $browser->get('/account/security'),
            '/account/security/2fa/start',
            ['password' => self::PASSWORD, 'user_id' => $victim, 'tenant_id' => $this->tenants['boreal']],
        );
        $secret = $this->secretOn($setup);
        $browser->submit($setup, '/account/security/2fa/confirm', [
            'code' => Totp::code($secret, Totp::step(time())),
            'user_id' => $victim,
        ]);

        self::assertSame(1, $this->total('user_two_factor', 'user_id = ? AND secret IS NOT NULL', [$this->userId(self::EDITOR)]));
        self::assertSame(0, $this->total('recovery_codes', 'user_id = ?', [$victim]));
        // The other tenant's owner still signs in with the factor it had.
        $this->signedIn('owner@boreal.example.test');
    }

    public function testASecretCopiedToAnotherAccountDoesNotOpen(): void
    {
        $sealed = $this->database()->fetchOne('SELECT secret FROM user_two_factor WHERE user_id = ?', [$this->userId(self::OWNER)]);
        $this->enableSecondFactor(self::EDITOR);
        $this->database()->executeStatement(
            'UPDATE user_two_factor SET secret = ? WHERE user_id = ?',
            [$sealed['secret'] ?? '', $this->userId(self::EDITOR)],
        );
        $browser = $this->pending(self::EDITOR);
        $response = $browser->submit($browser->get('/login/verify'), '/login/verify', ['code' => $this->authenticatorCode(self::EDITOR)]);

        self::assertSame(500, $response->status);
        self::assertSame('/login', $browser->get('/admin')->header('Location'));
    }

    private string $enrolledSecret = '';

    /**
     * Signs in and turns two step verification on through the pages.
     *
     * @return array{Browser, list<string>} the signed in browser and the recovery codes
     */
    private function enrolled(string $email): array
    {
        $browser = $this->signedIn($email);
        $setup = $browser->submit($browser->get('/account/security'), '/account/security/2fa/start', ['password' => self::PASSWORD]);
        $this->enrolledSecret = $this->secretOn($setup);
        $done = $browser->submit(
            $setup,
            '/account/security/2fa/confirm',
            ['code' => Totp::code($this->enrolledSecret, Totp::step(time()))],
        );
        self::assertSame(200, $done->status, $done->body);

        return [$browser, $this->codesOn($done)];
    }

    /** A browser that gave the right password and waits at the second step. */
    private function pending(string $email): Browser
    {
        $browser = $this->server->browser();
        self::assertSame('/login/verify', $browser->signIn($email, self::PASSWORD)->header('Location'));

        return $browser;
    }

    private function secretOn(Page $page): string
    {
        self::assertSame(1, preg_match('#<code class="secret">([A-Z2-7 ]+)</code>#', $page->body, $match), $page->body);

        return str_replace(' ', '', $match[1] ?? '');
    }

    /** @return list<string> */
    private function codesOn(Page $page): array
    {
        self::assertSame(1, preg_match('#<textarea[^>]*>([^<]+)</textarea>#', $page->body, $match), $page->body);

        return array_values(array_filter(explode("\n", str_replace("\r", '', $match[1] ?? ''))));
    }

    /** Six digits that no step near now produces. */
    private function wrongCode(string $secret): string
    {
        $step = Totp::step(time());
        $valid = [];
        for ($near = $step - 2; $near <= $step + 3; $near++) {
            $valid[] = Totp::code($secret, $near);
        }
        $code = 0;
        while (in_array(sprintf('%06d', $code), $valid, true)) {
            $code++;
        }

        return sprintf('%06d', $code);
    }
}
