<?php

declare(strict_types=1);

namespace Tests\Feature;

use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Application\ApplicationState;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Exception\BootstrapException;
use GouveaTech\Core\Exception\InvalidApplicationStateException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Container\ContainerInterface;
use Tests\ApplicationTestCase;
use Tests\TemporaryProject;

final class FrameworkIntegrationTest extends ApplicationTestCase
{
    public function testFrameworkRegistersTheApplicationConfigurationAndContainerAsOneSet(): void
    {
        $application = $this->application(['APP_NAME' => 'Synthetic framework app']);
        $container = $application->container();
        $core = $container->get(Application::class);

        self::assertInstanceOf(Application::class, $core);
        self::assertSame($application->configuration(), $container->get(ConfigRepository::class));
        self::assertSame($container, $container->get(Container::class));
        self::assertSame($container, $container->get(ContainerInterface::class));
        self::assertSame($container, $core->container());
        self::assertSame($application->configuration(), $core->configuration());
        self::assertSame('Synthetic framework app', $core->configuration()->string('app.name'));
        self::assertSame(ApplicationState::RUNNING, $core->state());
    }

    public function testApplicationsDoNotShareFrameworkState(): void
    {
        $first = $this->application(['APP_NAME' => 'Synthetic first app']);
        $second = $this->application(['APP_NAME' => 'Synthetic second app']);

        self::assertNotSame($first->container(), $second->container());
        self::assertNotSame($first->configuration(), $second->configuration());
        self::assertNotSame($first->container()->get(Application::class), $second->container()->get(Application::class));
        self::assertSame('Synthetic first app', $first->configuration()->string('app.name'));
        self::assertSame('Synthetic second app', $second->configuration()->string('app.name'));
    }

    public function testShutdownClosesTheFrameworkKernelAndCanBeRepeated(): void
    {
        $application = $this->application();
        $core = $application->container()->get(Application::class);
        self::assertInstanceOf(Application::class, $core);

        $application->shutdown();
        self::assertSame(ApplicationState::STOPPED, $core->state());
        $application->shutdown();

        $this->expectException(InvalidApplicationStateException::class);
        $application->handle((new Psr17Factory())->createServerRequest('GET', '/'));
    }

    public function testGlobalRequestsAreRefusedAfterShutdownLikeAnyOtherRequest(): void
    {
        $application = $this->application();
        $application->shutdown();

        $this->expectException(InvalidApplicationStateException::class);
        $application->handleGlobals();
    }

    public function testBootFailureReleasesBootedProvidersAndLeavesOtherApplicationsRunning(): void
    {
        $healthy = $this->application();
        $project = new TemporaryProject();
        $project->write('bootstrap/providers.php', <<<'PHP'
            <?php

            $provider = static fn (string $id, array $after, bool $fails) => new class ($id, $after, $fails) implements \GouveaTech\Core\Provider\ServiceProvider {
                public function __construct(private string $name, private array $after, private bool $fails) {}
                public function id(): string { return $this->name; }
                public function dependencies(): array { return $this->after; }
                public function register(\GouveaTech\Core\Container\Container $container, \GouveaTech\Core\Config\ConfigRepository $configuration): void {}
                public function boot(\GouveaTech\Core\Application\Application $application): void
                {
                    $GLOBALS['starter_events'][] = 'boot:' . $this->name;
                    if ($this->fails) {
                        throw new \RuntimeException('synthetic failure');
                    }
                }
                public function shutdown(\GouveaTech\Core\Application\Application $application): void
                {
                    $GLOBALS['starter_events'][] = 'shutdown:' . $this->name;
                }
            };

            return [
                $provider('synthetic.first', [], false),
                $provider('synthetic.second', ['synthetic.first'], true),
                $provider('synthetic.third', ['synthetic.second'], false),
            ];
            PHP);
        $GLOBALS['starter_events'] = [];

        try {
            $project->application();
            self::fail('The boot failure should stop the application.');
        } catch (BootstrapException $failure) {
            self::assertSame('synthetic.second', $failure->providerId);
            self::assertSame(
                ['boot:synthetic.first', 'boot:synthetic.second', 'shutdown:synthetic.second', 'shutdown:synthetic.first'],
                $GLOBALS['starter_events'],
            );
        } finally {
            unset($GLOBALS['starter_events']);
            $project->remove();
        }

        $response = $healthy->handle((new Psr17Factory())->createServerRequest('GET', '/health'));
        self::assertSame(200, $response->getStatusCode());
    }

    public function testProviderBootFailureIsReportedWithSanitizedProviderContext(): void
    {
        $project = new TemporaryProject();
        $project->write('bootstrap/providers.php', <<<'PHP'
            <?php

            return [new class implements \GouveaTech\Core\Provider\ServiceProvider {
                public function id(): string { return 'synthetic.failure'; }
                public function dependencies(): array { return []; }
                public function register(\GouveaTech\Core\Container\Container $container, \GouveaTech\Core\Config\ConfigRepository $configuration): void {}
                public function boot(\GouveaTech\Core\Application\Application $application): void
                {
                    throw new \RuntimeException('synthetic provider boot failure');
                }
                public function shutdown(\GouveaTech\Core\Application\Application $application): void {}
            }];
            PHP);

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage("Application bootstrap failed during 'provider boot' for provider 'synthetic.failure'.");
            $project->application();
        } finally {
            $project->remove();
        }
    }
}
