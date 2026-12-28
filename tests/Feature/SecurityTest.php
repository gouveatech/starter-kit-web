<?php

declare(strict_types=1);

namespace Tests\Feature;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\ApplicationTestCase;

final class SecurityTest extends ApplicationTestCase
{
    /** @return iterable<string, array{string, string, int}> */
    public static function responses(): iterable
    {
        yield 'page' => ['GET', '/', 200];
        yield 'json' => ['GET', '/health', 200];
        yield 'not found' => ['GET', '/missing', 404];
        yield 'method' => ['DELETE', '/', 405];
    }

    #[DataProvider('responses')]
    public function testEveryResponseHasTheSecurityHeaders(string $method, string $uri, int $status): void
    {
        $response = $this->client()->request($method, $uri)->assertStatus($status);

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderContains('Content-Security-Policy', "frame-ancestors 'none'")
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function testHstsIsSentWhenConfigured(): void
    {
        $this->client(['SECURITY_HSTS_MAX_AGE' => '86400'])->get('/')
            ->assertHeader('Strict-Transport-Security', 'max-age=86400');
    }

    public function testPageHasNoInlineCodeBlockedByThePolicy(): void
    {
        $body = $this->client()->get('/')->body();

        self::assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)|<style|\sstyle=|\son[a-z]+=/i', $body);
    }

    public function testPublicDirectoryHasOneScriptAndNoConfiguration(): void
    {
        $scripts = [];
        foreach ($this->files(dirname(__DIR__, 2) . '/public') as $file) {
            if (preg_match('/\.(php\d?|phtml|phar|env|ini|lock|json|sql|log)$/i', $file) === 1) {
                $scripts[] = basename($file);
            }
        }

        self::assertSame(['index.php'], $scripts);
    }

    public function testServicesDoNotDependOnTheFramework(): void
    {
        $files = $this->files(dirname(__DIR__, 2) . '/app/Services');

        self::assertNotSame([], $files);
        foreach ($files as $file) {
            self::assertStringNotContainsString('GouveaTech\\', (string) file_get_contents($file), $file);
        }
    }

    /** @return list<string> */
    private function files(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
