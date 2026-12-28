<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Bootstrap\BootstrapException;
use App\Bootstrap\EnvironmentLoader;
use GouveaTech\Core\Environment\Environment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EnvironmentLoaderTest extends TestCase
{
    private string $file = '';

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/starter-kit-env-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testReadsSupportedForms(): void
    {
        $environment = $this->load("\xEF\xBB\xBF# comment\r\n\r\nA=plain\r\nB=\"with # and \$A 'x'\"\r\nC='single \"q\" \\n'\r\nD=\r\nE=\"\"\r\nF=a=b\r\n");

        self::assertSame('plain', $environment->get('A'));
        self::assertSame("with # and \$A 'x'", $environment->get('B'));
        self::assertSame('single "q" \n', $environment->get('C'));
        self::assertSame('', $environment->get('D'));
        self::assertSame('', $environment->get('E'));
        self::assertSame('a=b', $environment->get('F'));
    }

    public function testMissingFileMeansNoValues(): void
    {
        self::assertFalse((new EnvironmentLoader($this->file, ['A']))->load(new Environment([]))->has('A'));
    }

    public function testProcessWinsAndUndeclaredProcessVariablesAreIgnored(): void
    {
        $environment = $this->load("A=file\nB=file\n", new Environment(['A' => 'process', 'PATH' => '/bin']));

        self::assertSame('process', $environment->get('A'));
        self::assertSame('file', $environment->get('B'));
        self::assertFalse($environment->has('PATH'));
    }

    public function testValuesDoNotReachTheProcess(): void
    {
        $this->load("A=synthetic\n");

        self::assertFalse(getenv('A'));
        self::assertArrayNotHasKey('A', $_ENV);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidFiles(): iterable
    {
        yield 'no equals sign' => ["A=1\nsynthetic-secret\n", 'Line 2'];
        yield 'space around name' => ["A = synthetic-secret\n", 'Line 1'];
        yield 'export prefix' => ["export A=synthetic-secret\n", 'Line 1'];
        yield 'undeclared' => ["OTHER=synthetic-secret\n", "'OTHER' on line 1"];
        yield 'repeated' => ["A=1\nA=synthetic-secret\n", "'A' is repeated on line 2"];
        yield 'open quote' => ["A=\"synthetic-secret\n", "'A' on line 1"];
        yield 'text after quote' => ["A=\"synthetic-secret\" x\n", "'A' on line 1"];
        yield 'unquoted blank' => ["A=synthetic secret\n", "'A' on line 1"];
        yield 'inline comment' => ["A=synthetic-secret#x\n", "'A' on line 1"];
        yield 'null byte' => ["A=\"synthetic-secret\0\"\n", "'A' on line 1"];
        yield 'lone carriage return' => ["A=\"synthetic-secret\rB\"\n", "'A' on line 1"];
        yield 'too large' => ['#' . str_repeat('synthetic-secret', 5000), '64 KiB'];
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidFilesFailWithoutRevealingValues(string $contents, string $expected): void
    {
        try {
            $this->load($contents);
            self::fail('The file should have been rejected.');
        } catch (BootstrapException $failure) {
            self::assertStringContainsString($expected, $failure->getMessage());
            self::assertStringNotContainsString('synthetic', $failure->getMessage());
        }
    }

    public function testDirectoryInPlaceOfTheFileFails(): void
    {
        $this->expectException(BootstrapException::class);
        (new EnvironmentLoader(sys_get_temp_dir(), ['A']))->load(new Environment([]));
    }

    private function load(string $contents, ?Environment $process = null): Environment
    {
        file_put_contents($this->file, $contents);

        return (new EnvironmentLoader($this->file, ['A', 'B', 'C', 'D', 'E', 'F']))->load($process ?? new Environment([]));
    }
}
