<?php

declare(strict_types=1);

namespace App\Bootstrap;

use App\Database\DatabaseConfiguration;
use App\Http\Middleware\RequestLogMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Protection;
use Closure;
use GouveaTech\Authentication\Config\AuthenticationConfiguration;
use GouveaTech\Authentication\Provider\AuthenticationServiceProvider;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Environment\Environment;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Framework\FrameworkApplication;
use GouveaTech\Framework\FrameworkPreset;
use GouveaTech\Http\Emitter\SapiResponseEmitter;
use GouveaTech\Http\Exception\HttpException;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Factory\SapiRequestFactory;
use GouveaTech\Http\Middleware\ErrorHandlingMiddleware;
use GouveaTech\Http\Routing\Router;
use GouveaTech\Logging\Core\LoggingServiceProvider;
use GouveaTech\Logging\LogManager;
use GouveaTech\Mvc\Provider\MvcServiceProvider;
use GouveaTech\Mvc\View\MvcConfiguration;
use GouveaTech\Persistence\Provider\PersistenceServiceProvider;
use GouveaTech\Security\Http\SecurityHeaders;
use GouveaTech\Session\Config\SessionConfiguration;
use GouveaTech\Session\Http\SessionMiddleware;
use GouveaTech\Session\Provider\SessionServiceProvider;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Composes the published GouveaTech libraries into one web application.
 *
 * Settings, logging, views, session, authentication, persistence, error answers and security headers are decided
 * here; FrameworkPreset composes Core and HTTP.
 * There is no kernel, container or application lifecycle of its own.
 */
final class WebApplication implements RequestHandlerInterface
{
    private function __construct(
        private readonly FrameworkApplication $framework,
        private readonly ErrorHandlingMiddleware $errors,
        private readonly SecurityHeadersMiddleware $headers,
    ) {
    }

    public static function create(string $root, Environment $environment): self
    {
        $configuration = Settings::load($root, $environment);
        Settings::requireString($configuration, 'app.name');
        $debug = $configuration->boolean('app.debug') === true;
        $logs = LogFactory::create($configuration);
        $reporter = self::reporter($logs);

        $factory = new Psr17Factory();
        $headers = new SecurityHeadersMiddleware(self::securityHeaders($configuration));
        // The HTTP provider keeps its own error handler outermost. This one runs inside the header middleware,
        // so error responses carry the security headers too.
        $errors = new ErrorHandlingMiddleware(new ResponseFactory($factory, $factory), $debug, $reporter);

        $container = new Container();
        $session = self::session($configuration);
        $authentication = self::authentication($configuration);
        $database = DatabaseConfiguration::from($configuration);
        $protect = new Protection($container, $session, $factory, $factory);

        $framework = FrameworkPreset::create(
            configuration: $configuration,
            container: $container,
            environment: $environment,
            providers: [
                new LoggingServiceProvider($logs),
                new MvcServiceProvider(new MvcConfiguration(
                    [$root . '/resources/views'],
                    defaultLayout: 'layouts.app',
                    notFoundView: 'errors.404',
                )),
                new SessionServiceProvider($session),
                new AuthenticationServiceProvider($authentication),
                new PersistenceServiceProvider(['default' => $database]),
                ...self::providers($root),
            ],
            configureRoutes: self::routes($root, $protect),
            httpMiddleware: [
                $headers,
                new RequestLogMiddleware($logs->channel()),
                $errors,
                new SessionMiddleware($container),
            ],
            debug: $debug,
            reporter: $reporter,
            psr17Factory: $factory,
        );
        // Keep boot outside a finally block: Core has already released the application after a failed boot.
        $framework->boot();

        return new self($framework, $errors, $headers);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->framework->httpKernel()->handle($request);
    }

    /** Answers the current web server request. */
    public function handleGlobals(): void
    {
        // Refused outside RUNNING with the same exception as handle(), before any service is taken from the container.
        $kernel = $this->framework->httpKernel();
        $requests = $this->container()->get(SapiRequestFactory::class);
        $emitter = $this->container()->get(SapiResponseEmitter::class);
        if (!$requests instanceof SapiRequestFactory || !$emitter instanceof SapiResponseEmitter) {
            throw new BootstrapException('The HTTP services are not registered.');
        }

        try {
            $request = $requests->fromGlobals();
        } catch (Throwable $failure) {
            // A request too malformed to become a PSR-7 message never reaches the middleware.
            $method = $_SERVER['REQUEST_METHOD'] ?? null;
            $emitter->emit(
                $this->headers->apply($this->errors->responseFor($failure)),
                is_string($method) ? $method : 'GET',
            );

            return;
        }
        $kernel->handleAndEmit($request, $emitter);
    }

    public function configuration(): ConfigRepository
    {
        return $this->framework->core()->configuration();
    }

    public function container(): Container
    {
        return $this->framework->core()->container();
    }

    public function shutdown(): void
    {
        $this->framework->shutdown();
    }

    /** @return Closure(Throwable): void */
    private static function reporter(LogManager $logs): Closure
    {
        return static function (Throwable $failure) use ($logs): void {
            if ($failure instanceof HttpException && $failure->statusCode < 500) {
                $logs->info('Request rejected.', ['status' => $failure->statusCode]);

                return;
            }
            $logs->error('Unhandled exception.', ['exception' => $failure]);
        };
    }

    private static function securityHeaders(ConfigRepository $configuration): SecurityHeaders
    {
        $headers = SecurityHeaders::strictSameOrigin()->withContentSecurityPolicy(
            Settings::requireString($configuration, 'security.content_security_policy'),
        );
        $maxAge = Settings::requireInteger($configuration, 'security.hsts_max_age', 0, 63072000);

        return $maxAge === 0 ? $headers : $headers->withStrictTransportSecurity($maxAge);
    }

    private static function session(ConfigRepository $configuration): SessionConfiguration
    {
        $secure = $configuration->boolean('session.secure') !== false;
        $lifetime = Settings::requireInteger($configuration, 'session.lifetime_seconds', 1, 2592000);
        $idle = Settings::requireInteger($configuration, 'session.idle_seconds', 1, $lifetime);

        // The __Host- prefix makes the browser refuse the cookie unless it is secure, host only and for "/".
        return new SessionConfiguration(
            name: $secure ? '__Host-gtsession' : 'gtsession',
            secure: $secure,
            idleTimeoutSeconds: $idle,
            absoluteLifetimeSeconds: $lifetime,
        );
    }

    private static function authentication(ConfigRepository $configuration): AuthenticationConfiguration
    {
        $key = $configuration->string('auth.rate_limit_key');
        if ($key === null || strlen($key) < 32) {
            // The value itself never reaches a message.
            throw new BootstrapException(
                'AUTH_RATE_LIMIT_KEY must have at least 32 characters. Run "php scripts/create-env.php".',
            );
        }

        return new AuthenticationConfiguration(
            $key,
            Settings::requireInteger($configuration, 'auth.recovery_token_seconds', 60, 86400),
        );
    }

    /** @return Closure(Router, Container, ConfigRepository): void */
    private static function routes(string $root, Protection $protect): Closure
    {
        $routes = require $root . '/routes/web.php';
        if (!$routes instanceof Closure) {
            throw new BootstrapException('routes/web.php must return a closure that receives the router.');
        }

        return static function (
            Router $router,
            Container $container,
            ConfigRepository $configuration,
        ) use (
            $routes,
            $protect,
        ): void {
            $routes($router, $protect);
        };
    }

    /** @return list<ServiceProvider> */
    private static function providers(string $root): array
    {
        $declared = require $root . '/bootstrap/providers.php';
        if (!is_array($declared)) {
            throw new BootstrapException('bootstrap/providers.php must return a list of service providers.');
        }
        $providers = [];
        foreach ($declared as $provider) {
            if (!$provider instanceof ServiceProvider) {
                throw new BootstrapException('bootstrap/providers.php must contain only service providers.');
            }
            $providers[] = $provider;
        }

        return $providers;
    }
}
