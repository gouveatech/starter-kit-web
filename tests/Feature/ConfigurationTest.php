<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Bootstrap\WebApplication;
use App\Bootstrap\BootstrapException;
use App\Bootstrap\EnvironmentLoader;
use App\Bootstrap\EnvironmentMap;
use GouveaTech\Core\Environment\Environment;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\ApplicationTestCase;
use Tests\TemporaryProject;
use Throwable;

final class ConfigurationTest extends ApplicationTestCase
{
    private ?TemporaryProject $project = null;

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->project?->remove();
        $this->project = null;
    }

    public function testDefaultsAreSafeWithoutAnyVariable(): void
    {
        $this->project = new TemporaryProject();
        // Nothing but the two secrets, which have no default on purpose.
        $application = WebApplication::create(
            $this->project->root,
            new Environment([
                'AUTH_RATE_LIMIT_KEY' => ApplicationTestCase::SYNTHETIC_KEY,
                'APP_ENCRYPTION_KEY' => ApplicationTestCase::SYNTHETIC_ENCRYPTION_KEY,
            ]),
        );
        $configuration = $application->configuration();

        self::assertTrue($configuration->boolean('session.secure'));
        self::assertSame('production', $configuration->get('app.environment'));
        self::assertFalse($configuration->get('app.debug'));
        self::assertSame(0, $configuration->get('security.hsts_max_age'));
        self::assertTrue($configuration->isFrozen());
        $application->shutdown();
    }

    public function testVariablesOverrideFiles(): void
    {
        $configuration = $this->application([
            'APP_NAME' => 'Synthetic',
            'APP_ENV' => 'staging',
            'LOG_RETENTION_DAYS' => '3',
        ])->configuration();

        self::assertSame('Synthetic', $configuration->get('app.name'));
        self::assertSame('staging', $configuration->get('app.environment'));
        self::assertSame(3, $configuration->get('logging.retention_days'));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function environments(): iterable
    {
        yield 'local' => ['local', true];
        yield 'production' => ['production', false];
        yield 'staging' => ['staging', false];
        yield 'typo' => ['locall', false];
    }

    #[DataProvider('environments')]
    public function testDebugExistsOnlyInLocal(string $environment, bool $expected): void
    {
        $configuration = $this->application(['APP_ENV' => $environment, 'APP_DEBUG' => 'true'])->configuration();

        self::assertSame($expected, $configuration->get('app.debug'));
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalidEnvironments(): iterable
    {
        yield 'boolean' => [['APP_DEBUG' => 'synthetic'], 'APP_DEBUG'];
        yield 'integer' => [['LOG_RETENTION_DAYS' => 'synthetic'], 'LOG_RETENTION_DAYS'];
        yield 'environment name' => [['APP_ENV' => 'synthetic name'], 'APP_ENV'];
        yield 'empty name' => [['APP_NAME' => ' '], 'app.name'];
        yield 'retention range' => [['LOG_CHANNEL' => 'file', 'LOG_RETENTION_DAYS' => '0'], 'logging.retention_days'];
        yield 'hsts range' => [['SECURITY_HSTS_MAX_AGE' => '-1'], 'security.hsts_max_age'];
        yield 'log channel' => [['LOG_CHANNEL' => 'synthetic'], 'logging.channel'];
        yield 'log level' => [['LOG_LEVEL' => 'synthetic'], 'log level'];
    }

    /** @param array<string, string> $environment */
    #[DataProvider('invalidEnvironments')]
    public function testInvalidValuesStopTheBootWithoutRevealingThem(array $environment, string $expected): void
    {
        try {
            $this->application($environment);
        } catch (Throwable $failure) {
            self::assertStringContainsString($expected, $failure->getMessage());
            self::assertStringNotContainsString('synthetic', $failure->getMessage());

            return;
        }
        self::fail('The application should not have started.');
    }

    public function testEnvironmentExampleDeclaresExactlyTheKnownVariablesAndIsValid(): void
    {
        $root = dirname(__DIR__, 2);
        $names = array_keys(EnvironmentMap::load($root));
        $example = (new EnvironmentLoader($root . '/.env.example', $names))->load(new Environment([]));
        foreach ($names as $name) {
            self::assertTrue($example->has($name), $name . ' is missing from .env.example.');
        }
        self::assertFalse($example->boolean('APP_DEBUG'));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function brokenProjectFiles(): iterable
    {
        yield 'environment map' => ['bootstrap/environment.php', '<?php return 1;', 'bootstrap/environment.php'];
        yield 'environment name' => ['bootstrap/environment.php', "<?php return ['a b' => ['x.y', 'string']];", 'variable name'];
        yield 'environment type' => ['bootstrap/environment.php', "<?php return ['A' => ['x.y', 'float']];", "'A'"];
        yield 'environment key' => ['bootstrap/environment.php', "<?php return ['A' => ['x', 'string']];", "'A'"];
        yield 'providers' => ['bootstrap/providers.php', '<?php return 1;', 'bootstrap/providers.php'];
        yield 'provider item' => ['bootstrap/providers.php', '<?php return [1];', 'bootstrap/providers.php'];
        yield 'routes' => ['routes/web.php', '<?php return 1;', 'routes/web.php'];
    }

    #[DataProvider('brokenProjectFiles')]
    public function testBrokenProjectFilesAreNamed(string $file, string $contents, string $expected): void
    {
        $this->project = new TemporaryProject();
        $this->project->write($file, $contents);

        $this->expectException(BootstrapException::class);
        $this->expectExceptionMessage($expected);
        $this->project->application();
    }
}
