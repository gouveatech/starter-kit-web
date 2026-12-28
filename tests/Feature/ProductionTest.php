<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Auth\Row;
use Tests\ApplicationTestCase;
use Tests\HttpTestCase;

/** What a production installation sends to the browser and keeps on disk. */
final class ProductionTest extends HttpTestCase
{
    protected function settings(): array
    {
        return ['APP_ENV' => 'production', 'APP_DEBUG' => 'true', 'SESSION_SECURE_COOKIE' => 'false'];
    }

    public function testTheSessionCookieIsSecureWhateverTheSettingSays(): void
    {
        $response = $this->server->browser()->get('/login');

        $cookie = (string) $response->header('Set-Cookie');
        self::assertStringStartsWith('__Host-gtsession=', $cookie);
        foreach (['; Secure', '; HttpOnly', '; SameSite=Lax', '; Path=/'] as $attribute) {
            self::assertStringContainsString($attribute, $cookie);
        }
        self::assertStringNotContainsString('Domain=', $cookie);
        self::assertStringContainsString("default-src 'self'", (string) $response->header('Content-Security-Policy'));
        self::assertNull($response->header('X-Powered-By'));
    }

    public function testInternalFilesAreNotServed(): void
    {
        $this->server->project->write('.env', "APP_ENV=production\n");
        $browser = $this->server->browser();

        foreach ([
            '/.env', '/../.env', '/%2e%2e/.env', '/composer.json', '/composer.lock', '/config/auth.php',
            '/storage/database/app.sqlite', '/storage/logs', '/vendor/autoload.php', '/database/migrations',
            '/scripts/create-env.php',
        ] as $path) {
            $response = $browser->get($path);
            self::assertContains($response->status, [400, 404], $path);
            self::assertStringNotContainsString('APP_ENV', $response->body, $path);
            self::assertStringNotContainsString('<?php', $response->body, $path);
            self::assertStringNotContainsString('SQLite format', $response->body, $path);
        }
    }

    public function testNothingSecretReachesTheLogs(): void
    {
        // Secure cookies are not returned over plain HTTP, so the refused and accepted attempts are what matter.
        $browser = $this->server->browser();
        $browser->signIn('owner@aurora.example.test', 'synthetic-wrong-password');
        $browser->get('/login?token=synthetic-query-value', ['Authorization: Bearer synthetic-header-value']);

        // The application log and PHP errors. The access lines of the development server are not the application's.
        $logged = (string) preg_replace('/^\[[^\]]+\] 127\.0\.0\.1:\d+ .*$/m', '', $this->server->output());
        self::assertStringContainsString('Request answered.', $logged);
        foreach ([
            'synthetic-wrong-password', self::PASSWORD, 'owner@aurora.example.test', 'synthetic-query-value',
            'synthetic-header-value', ApplicationTestCase::SYNTHETIC_KEY,
        ] as $secret) {
            self::assertStringNotContainsString($secret, $logged);
        }
    }

    public function testStoredPasswordsAndLimiterKeysAreHashes(): void
    {
        $this->server->browser()->signIn('owner@aurora.example.test', 'synthetic-wrong-password');

        foreach ($this->database()->select('SELECT password_hash FROM users') as $row) {
            self::assertMatchesRegularExpression('/\A\$(2y|argon2)/', Row::string($row, 'password_hash'));
        }
        $buckets = $this->database()->select('SELECT bucket FROM auth_attempts');
        self::assertNotSame([], $buckets);
        foreach ($buckets as $row) {
            self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', Row::string($row, 'bucket'));
        }
    }
}
