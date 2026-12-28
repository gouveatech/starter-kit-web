<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Bootstrap\BootstrapException;
use App\Bootstrap\WebApplication;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\Core\Exception\BootstrapException as ProviderBootstrapException;
use GouveaTech\Mailer\Envelope;
use GouveaTech\Mailer\Exception\ConnectionException;
use GouveaTech\Mailer\Mailer;
use GouveaTech\Mailer\Mime\RenderedMessage;
use GouveaTech\Mailer\Outcome;
use GouveaTech\Mailer\SendResult;
use GouveaTech\Mailer\Smtp\Stage;
use GouveaTech\Mailer\Transport\Transport;
use Psr\Log\NullLogger;
use Tests\Browser;
use Tests\HttpTestCase;
use Tests\TemporaryProject;
use Throwable;

/** "Esqueci minha senha" over real HTTP, with the file transport and synthetic accounts. */
final class PasswordRecoveryTest extends HttpTestCase
{
    private const EDITOR = 'editor@aurora.example.test';
    private const NEW_PASSWORD = 'synthetic-recovered-password-9';
    private const ADDRESS = 'https://app.example.test';

    protected function settings(): array
    {
        return ['MAIL_TRANSPORT' => 'file', 'MAIL_FROM' => 'no-reply@example.test', 'APP_URL' => self::ADDRESS];
    }

    public function testTheAnswerDoesNotTellWhetherTheAccountExists(): void
    {
        $existing = $this->request(self::EDITOR);
        $unknown = $this->request('nobody@aurora.example.test');

        self::assertSame($existing[0], $unknown[0]);
        self::assertSame($existing[1], $unknown[1]);
        self::assertStringContainsString('Se houver uma conta', $existing[1]);
        self::assertSame(1, $this->total('password_resets'));
        self::assertSame(1, $this->total('mail_outbox'));
    }

    public function testTheLinkIsSentByTheWorkerAndOnlyItsDigestIsKept(): void
    {
        $this->request(self::EDITOR);
        $queued = json_encode($this->database()->select('SELECT * FROM mail_outbox'), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString(self::EDITOR, $queued);
        self::assertStringNotContainsString('password/reset', $queued);
        self::assertSame([], glob($this->server->project->root . '/storage/mail/*.eml') ?: []);

        $token = $this->deliveredToken();

        $row = $this->database()->fetchOne('SELECT token_digest, expires_at FROM password_resets');
        self::assertSame(hash('sha256', $token), $row['token_digest'] ?? null);
        self::assertIsNumeric($row['expires_at'] ?? null);
        self::assertEqualsWithDelta(time() + 3600, $row['expires_at'], 30);
        self::assertSame(0, $this->total('mail_outbox'));
        self::assertStringNotContainsString($token, $this->server->project->logs());
    }

    public function testTheLinkUsesTheConfiguredAddressWhateverTheHostHeaderSays(): void
    {
        $browser = $this->server->browser();
        // cURL keeps cookies by the name in the Host header, so both requests use the forged one.
        $forged = ['Host: attacker.example.test'];
        $token = $browser->token($browser->get('/password/forgot', $forged), '/password/forgot');
        $page = $browser->post('/password/forgot', ['_token' => $token, 'email' => self::EDITOR], $forged);
        self::assertSame(200, $page->status);

        $message = $this->deliver();

        self::assertStringContainsString(self::ADDRESS . '/password/reset?token=', $message);
        self::assertStringNotContainsString('attacker', $message);
    }

    public function testANewPasswordEndsSessionsAndTheLinkWorksOnce(): void
    {
        $session = $this->signedIn(self::EDITOR);
        $this->request(self::EDITOR);
        $token = $this->deliveredToken();

        $browser = $this->open($token);
        $form = $browser->get('/password/reset');
        self::assertSame(200, $form->status);
        self::assertStringNotContainsString($token, $form->body);
        $short = $browser->submit($form, '/password/reset', ['new_password' => 'short', 'new_password_confirmation' => 'short']);
        self::assertSame(422, $short->status);
        $done = $this->choose($browser, self::NEW_PASSWORD);

        self::assertSame('/login', $done);
        self::assertSame('/login', $session->get('/admin')->header('Location'));
        self::assertSame(422, $this->server->browser()->signIn(self::EDITOR, self::PASSWORD)->status);
        $this->signedIn(self::EDITOR, self::NEW_PASSWORD);

        $again = $this->open($token);
        $reused = $again->submit(
            $again->get('/password/reset'),
            '/password/reset',
            ['new_password' => 'synthetic-second-attempt-1', 'new_password_confirmation' => 'synthetic-second-attempt-1'],
        );
        self::assertSame(422, $reused->status);
        self::assertStringContainsString('inválido, expirou ou já foi usado', $reused->body);
        $this->signedIn(self::EDITOR, self::NEW_PASSWORD);
    }

    public function testRecoveringThePasswordDoesNotTurnOffTheSecondFactor(): void
    {
        $this->request('owner@aurora.example.test');
        $browser = $this->open($this->deliveredToken());
        self::assertSame('/login', $this->choose($browser, self::NEW_PASSWORD));

        $visitor = $this->server->browser();
        self::assertSame('/login/verify', $visitor->signIn('owner@aurora.example.test', self::NEW_PASSWORD)->header('Location'));
        self::assertSame('/login', $visitor->get('/admin')->header('Location'));
        self::assertSame(1, $this->total('user_two_factor', 'secret IS NOT NULL AND user_id = ?', [$this->userId('owner@aurora.example.test')]));
    }

    public function testExpiredReplacedAndInventedLinksAreRefused(): void
    {
        $this->request(self::EDITOR);
        $first = $this->deliveredToken();
        $this->request(self::EDITOR);
        $second = $this->deliveredToken();
        self::assertNotSame($first, $second);
        self::assertSame(1, $this->total('password_resets'));

        foreach (['replaced' => $first, 'invented' => str_repeat('a', 43)] as $case => $token) {
            $browser = $this->open($token);
            self::assertSame(422, $this->attempt($browser), $case);
        }
        $this->database()->executeStatement('UPDATE password_resets SET expires_at = ?', [time() - 1]);
        self::assertSame(422, $this->attempt($this->open($second)));
        $this->signedIn(self::EDITOR);

        $visitor = $this->server->browser();
        self::assertStringContainsString('inválido', $visitor->get('/password/reset?token=short')->body);
    }

    public function testALinkStopsWorkingWhenThePasswordAlreadyChanged(): void
    {
        $this->request(self::EDITOR);
        $token = $this->deliveredToken();
        $this->database()->executeStatement('UPDATE users SET version = version + 1 WHERE email = ?', [self::EDITOR]);

        self::assertSame(422, $this->attempt($this->open($token)));
    }

    public function testRequestsAreLimitedAndDisabledAccountsReceiveNothing(): void
    {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $this->request(self::EDITOR);
        }
        self::assertSame(5, $this->total('mail_outbox'));

        $this->database()->executeStatement("UPDATE users SET active = ? WHERE email = 'viewer@aurora.example.test'", [0]);
        $this->request('viewer@aurora.example.test');
        self::assertSame(5, $this->total('mail_outbox'));
    }

    public function testAFailedDeliveryIsRetriedAndThenDropped(): void
    {
        $this->request(self::EDITOR);
        $refusing = new Mailer(new class () implements Transport {
            public function deliver(Envelope $envelope, RenderedMessage $message): SendResult
            {
                throw new ConnectionException('synthetic refusal', Stage::Connect, Outcome::NotSent, true);
            }
        });
        $outbox = $this->application()->outbox();
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $result = $outbox->send($refusing, 'no-reply@example.test', new NullLogger());
            self::assertSame(['sent' => 0, 'failed' => 1], $result, "attempt {$attempt}");
        }

        self::assertSame(['sent' => 0, 'failed' => 0], $outbox->send($refusing, 'no-reply@example.test', new NullLogger()));
        self::assertSame(0, $this->total('mail_outbox'));
    }

    public function testExpiredMessagesAreNeverSent(): void
    {
        $this->request(self::EDITOR);
        $this->database()->executeStatement('UPDATE mail_outbox SET expires_at = ?', [time() - 1]);

        self::assertSame('', $this->deliver());
        self::assertSame(0, $this->total('mail_outbox'));
    }

    public function testInsecureMailSettingsStopTheApplication(): void
    {
        $smtp = ['MAIL_TRANSPORT' => 'smtp', 'MAIL_FROM' => 'no-reply@example.test', 'SMTP_HOST' => 'smtp.example.test'];
        $cases = [
            'file outside local' => ['APP_ENV' => 'production', 'MAIL_TRANSPORT' => 'file', 'MAIL_FROM' => 'a@example.test', 'APP_URL' => self::ADDRESS],
            'http link outside local' => $smtp + ['APP_ENV' => 'production', 'APP_URL' => 'http://app.example.test'],
            'no address' => $smtp,
            'unencrypted smtp' => $smtp + ['APP_URL' => self::ADDRESS, 'SMTP_ENCRYPTION' => 'none'],
            'unknown transport' => ['MAIL_TRANSPORT' => 'synthetic'],
        ];
        $project = new TemporaryProject();
        try {
            foreach ($cases as $case => $environment) {
                try {
                    WebApplication::create($project->root, new Environment($environment + $project->environment()));
                    self::fail("The application started with: {$case}");
                } catch (ProviderBootstrapException | BootstrapException $failure) {
                    self::assertInstanceOf(Throwable::class, $failure);
                }
            }
            WebApplication::create($project->root, new Environment($smtp + ['APP_URL' => self::ADDRESS] + $project->environment()))
                ->shutdown();
        } finally {
            gc_collect_cycles();
            $project->remove();
        }
    }

    /** @return array{int, string} status and page without the CSRF token */
    private function request(string $email): array
    {
        $browser = $this->server->browser();
        $page = $browser->submit($browser->get('/password/forgot'), '/password/forgot', ['email' => $email]);

        return [$page->status, (string) preg_replace('/name="_token" value="[^"]*"/', '', $page->body)];
    }

    /** Runs the worker script and returns the text of the messages it wrote, removing them. */
    private function deliver(): string
    {
        $project = $this->application();
        $project->outbox()->send(new Mailer($project->mail()->createTransport()), 'no-reply@example.test', new NullLogger());
        $text = '';
        foreach (glob($this->server->project->root . '/storage/mail/*.eml') ?: [] as $file) {
            $text .= quoted_printable_decode((string) file_get_contents($file));
            unlink($file);
        }

        return $text;
    }

    private function deliveredToken(): string
    {
        $message = $this->deliver();
        self::assertSame(1, preg_match('#/password/reset\?token=([A-Za-z0-9_-]{43})#', $message, $match), $message);

        return $match[1] ?? '';
    }

    /** Follows the link of the message. */
    private function open(string $token): Browser
    {
        $browser = $this->server->browser();
        $response = $browser->get('/password/reset?token=' . $token);
        self::assertSame(303, $response->status);
        self::assertSame('/password/reset', $response->header('Location'));

        return $browser;
    }

    private function choose(Browser $browser, string $password): ?string
    {
        return $browser->submit(
            $browser->get('/password/reset'),
            '/password/reset',
            ['new_password' => $password, 'new_password_confirmation' => $password],
        )->header('Location');
    }

    private function attempt(Browser $browser): int
    {
        return $browser->submit(
            $browser->get('/password/reset'),
            '/password/reset',
            ['new_password' => self::NEW_PASSWORD, 'new_password_confirmation' => self::NEW_PASSWORD],
        )->status;
    }
}
