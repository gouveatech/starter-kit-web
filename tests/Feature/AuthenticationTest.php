<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\HttpTestCase;

/** Sign in, sign out, sessions and passwords, over real HTTP. */
final class AuthenticationTest extends HttpTestCase
{
    public function testPrivatePagesSendVisitorsToSignIn(): void
    {
        $visitor = $this->server->browser();
        foreach (['/account', '/reports', '/admin', '/admin/projects', '/admin/projects/' . $this->projects['aurora']] as $path) {
            $response = $visitor->get($path);
            self::assertContains($response->status, [302, 303], $path);
            self::assertSame('/login', $response->header('Location'), $path);
            self::assertStringNotContainsString('Synthetic', $response->body);
        }
        foreach (['/logout', '/account/password', '/admin/projects/new'] as $path) {
            self::assertSame('/login', $visitor->post($path, [])->header('Location'), $path);
        }
    }

    public function testSigningInRenewsTheSessionAndOpensTheAdminArea(): void
    {
        $browser = $this->server->browser();
        $form = $browser->get('/login');
        $before = $browser->cookie('gtsession');
        $response = $browser->submit($form, '/login', ['email' => ' Editor@Aurora.example.test ', 'password' => self::PASSWORD]);

        self::assertSame(303, $response->status);
        self::assertNotNull($before);
        self::assertNotSame($before, $browser->cookie('gtsession'));
        $cookie = (string) $response->header('Set-Cookie');
        self::assertStringContainsString('HttpOnly', $cookie);
        self::assertStringContainsString('SameSite=Lax', $cookie);

        $admin = $browser->get('/admin');
        self::assertSame(200, $admin->status);
        self::assertStringContainsString('Visão geral', $admin->body);
        self::assertStringContainsString('no-store', (string) $admin->header('Cache-Control'));
    }

    public function testRefusalsDoNotRevealWhetherTheAccountExists(): void
    {
        $browser = $this->server->browser();
        $wrong = $browser->signIn('owner@aurora.example.test', 'synthetic-wrong-password');
        $unknown = $browser->signIn('nobody@aurora.example.test', 'synthetic-wrong-password');

        self::assertSame(422, $wrong->status);
        self::assertSame(422, $unknown->status);
        $message = 'E-mail ou senha inválidos, ou muitas tentativas';
        self::assertStringContainsString($message, $wrong->body);
        self::assertStringContainsString($message, $unknown->body);
        self::assertSame('/login', $browser->get('/admin')->header('Location'));
    }

    public function testSignInWithoutTheCsrfTokenIsRefused(): void
    {
        $browser = $this->server->browser();
        $browser->get('/login');
        $fields = ['email' => 'owner@aurora.example.test', 'password' => self::PASSWORD];

        self::assertSame(403, $browser->post('/login', $fields)->status);
        self::assertSame(403, $browser->post('/login', $fields + ['_token' => str_repeat('A', 43)])->status);
        $valid = $browser->token($browser->get('/login'), '/login');
        self::assertSame(403, $browser->post('/login', $fields + ['_token' => $valid], ['Sec-Fetch-Site: cross-site'])->status);
        self::assertSame('/login', $browser->get('/admin')->header('Location'));
    }

    public function testATokenIssuedBeforeSigningInStopsWorking(): void
    {
        $browser = $this->server->browser();
        $old = $browser->token($browser->get('/login'), '/login');
        $browser->signIn('editor@aurora.example.test', self::PASSWORD);

        self::assertSame(403, $browser->post('/logout', ['_token' => $old])->status);
        self::assertSame(200, $browser->get('/admin')->status);
    }

    public function testRepeatedFailuresLockTheAccountForAWhile(): void
    {
        $browser = $this->server->browser();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $browser->signIn('owner@aurora.example.test', 'synthetic-wrong-password');
        }

        self::assertSame(422, $browser->signIn('owner@aurora.example.test', self::PASSWORD)->status);
        // Another account of the same address is still served.
        self::assertSame(303, $browser->signIn('editor@aurora.example.test', self::PASSWORD)->status);
    }

    public function testSigningOutEndsTheSessionEvenForACopiedCookie(): void
    {
        $browser = $this->signedIn('owner@aurora.example.test');
        $copied = (string) $browser->cookie('gtsession');

        $response = $browser->submit($browser->get('/account'), '/logout');

        self::assertSame(303, $response->status);
        self::assertStringContainsString('Max-Age=0', (string) $response->header('Set-Cookie'));
        self::assertSame('/login', $browser->get('/admin')->header('Location'));
        $thief = $this->server->browser();
        self::assertSame('/login', $thief->get('/admin', ['Cookie: gtsession=' . $copied])->header('Location'));
    }

    public function testChangingThePasswordEndsEverySessionOfTheAccount(): void
    {
        $first = $this->signedIn('editor@aurora.example.test');
        $second = $this->signedIn('editor@aurora.example.test');
        $new = 'synthetic-new-password-77';
        $fields = ['current_password' => self::PASSWORD, 'new_password' => $new, 'new_password_confirmation' => $new];

        $wrong = $first->submit($first->get('/account'), '/account/password', ['current_password' => 'synthetic-wrong'] + $fields);
        self::assertSame(422, $wrong->status);
        $short = $first->submit(
            $first->get('/account'),
            '/account/password',
            ['new_password' => 'short', 'new_password_confirmation' => 'short'] + $fields,
        );
        self::assertSame(422, $short->status);
        self::assertSame(303, $first->submit($first->get('/account'), '/account/password', $fields)->status);

        self::assertSame('/login', $first->get('/admin')->header('Location'));
        self::assertSame('/login', $second->get('/admin')->header('Location'));
        self::assertSame(422, $this->server->browser()->signIn('editor@aurora.example.test', self::PASSWORD)->status);
        $this->signedIn('editor@aurora.example.test', $new);
    }

    public function testGuessingTheCurrentPasswordIsLimited(): void
    {
        $browser = $this->signedIn('editor@aurora.example.test');
        $fields = [
            'current_password' => 'synthetic-wrong',
            'new_password' => 'synthetic-new-password-77',
            'new_password_confirmation' => 'synthetic-new-password-77',
        ];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            self::assertSame(422, $browser->submit($browser->get('/account'), '/account/password', $fields)->status);
        }

        $locked = ['current_password' => self::PASSWORD] + $fields;
        self::assertSame(429, $browser->submit($browser->get('/account'), '/account/password', $locked)->status);
    }

    public function testADisabledAccountAndADisabledTenantLoseAccessAtOnce(): void
    {
        $account = $this->signedIn('owner@aurora.example.test');
        $tenant = $this->signedIn('owner@boreal.example.test');
        $this->database()->executeStatement("UPDATE users SET active = ? WHERE email = 'owner@aurora.example.test'", [0]);
        $this->database()->executeStatement('UPDATE tenants SET active = ? WHERE id = ?', [0, $this->tenants['boreal']]);

        self::assertSame('/login', $account->get('/admin')->header('Location'));
        self::assertSame('/login', $tenant->get('/admin')->header('Location'));
        self::assertSame(422, $this->server->browser()->signIn('editor@boreal.example.test', self::PASSWORD)->status);
    }
}
