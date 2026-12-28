<?php

declare(strict_types=1);

namespace App\Providers;

use App\Accounts\Accounts;
use App\Admin\AdminContextResolver;
use App\Admin\AdminFactory;
use App\Admin\ProjectRepository;
use App\Auth\AccessProvider;
use App\Auth\DatabaseRateLimiter;
use App\Auth\LoginState;
use App\Auth\Recovery\DatabaseResetTokenStore;
use App\Auth\Recovery\OutboxDelivery;
use App\Auth\TwoFactor\Policy;
use App\Auth\TwoFactor\Reauthentication;
use App\Auth\TwoFactor\TwoFactor;
use App\Auth\UserLookup;
use App\Auth\UserRepository;
use App\Bootstrap\BootstrapException;
use App\Bootstrap\Settings;
use App\Database\Database;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SecondFactorController;
use App\Http\Controllers\SecurityController;
use App\Mail\MailSettings;
use App\Mail\Outbox;
use App\Security\SecretBox;
use App\Services\HealthCheck;
use GouveaTech\Authentication\Contract\AuthenticationContextResolverInterface;
use GouveaTech\Authentication\Contract\AuthenticationRateLimiterInterface;
use GouveaTech\Authentication\Contract\CredentialVerifierInterface;
use GouveaTech\Authentication\Contract\PasswordRecoveryDeliveryInterface;
use GouveaTech\Authentication\Contract\PasswordRecoveryServiceInterface;
use GouveaTech\Authentication\Contract\PasswordResetTokenStoreInterface;
use GouveaTech\Authentication\Contract\UserProviderInterface;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Core\Application\Application;
use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Core\Container\Container;
use GouveaTech\Core\Container\Lifetime;
use GouveaTech\Core\Provider\ServiceProvider;
use GouveaTech\Persistence\Connection\ConnectionRegistry;
use Psr\Log\LoggerInterface;

/** Registers the controllers and services of this application. Request data lives in SCOPED services only. */
final class AppServiceProvider implements ServiceProvider
{
    public function id(): string
    {
        return 'app';
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return [
            'gouveatech.http',
            'gouveatech.mvc',
            'gouveatech.session',
            'gouveatech.authentication',
            'gouveatech.persistence',
        ];
    }

    public function register(Container $container, ConfigRepository $configuration): void
    {
        $roles = self::roles($configuration);
        $maximum = Settings::requireInteger($configuration, 'auth.max_attempts', 1, 1000);
        $perAddress = Settings::requireInteger($configuration, 'auth.max_attempts_per_address', 1, 100000);
        $decay = Settings::requireInteger($configuration, 'auth.decay_seconds', 1, 86400);
        $passwordLength = Settings::requireInteger($configuration, 'auth.minimum_password_length', 8, 64);

        $container->factory(
            Database::class,
            static fn (Container $c): Database => new Database(self::service($c, ConnectionRegistry::class)),
            Lifetime::SCOPED,
        );
        $container->factory(
            UserRepository::class,
            static fn (Container $c): UserRepository => new UserRepository(self::service($c, Database::class)),
            Lifetime::SCOPED,
        );
        $container->factory(
            UserProviderInterface::class,
            static fn (Container $c): UserProviderInterface => self::service($c, UserRepository::class),
            Lifetime::SCOPED,
        );
        $container->factory(
            AuthenticationRateLimiterInterface::class,
            static fn (Container $c): AuthenticationRateLimiterInterface
                => new DatabaseRateLimiter(self::service($c, Database::class), $maximum, $decay),
            Lifetime::SCOPED,
        );
        $container->factory(
            AccessProvider::class,
            static fn (Container $c): AccessProvider => new AccessProvider(self::service($c, UserRepository::class), $roles),
            Lifetime::SCOPED,
        );
        $container->factory(
            AuthorizationManagerInterface::class,
            static function (Container $c): AuthorizationManagerInterface {
                $access = self::service($c, AccessProvider::class);

                return new AuthorizationManager($access, $access, AuthorizationTenantMode::STRICT_MULTITENANT, $access);
            },
            Lifetime::SCOPED,
        );
        $container->factory(
            Accounts::class,
            static fn (Container $c): Accounts => new Accounts(
                self::service($c, Database::class),
                self::service($c, UserRepository::class),
                self::service($c, CredentialVerifierInterface::class),
                array_keys($roles),
                $passwordLength,
            ),
            Lifetime::SCOPED,
        );

        $policy = Policy::from($configuration->string('auth.two_factor_required_roles') ?? '', array_keys($roles));
        $challenge = Settings::requireInteger($configuration, 'auth.challenge_seconds', 30, 3600);
        $secrets = SecretBox::from($configuration);
        $mail = MailSettings::from($configuration);
        $name = $configuration->string('app.name') ?? 'Application';

        $container->instance(Policy::class, $policy);
        $container->instance(SecretBox::class, $secrets);
        $container->instance(MailSettings::class, $mail);
        $container->instance(LoginState::class, new LoginState($challenge));
        $container->factory(
            UserLookup::class,
            static fn (Container $c): UserLookup => self::service($c, UserRepository::class),
            Lifetime::SCOPED,
        );
        $container->factory(
            TwoFactor::class,
            static fn (Container $c): TwoFactor => new TwoFactor(self::service($c, Database::class), $secrets),
            Lifetime::SCOPED,
        );
        $container->factory(
            Reauthentication::class,
            static fn (Container $c): Reauthentication => new Reauthentication(
                self::service($c, CredentialVerifierInterface::class),
                self::service($c, TwoFactor::class),
                self::service($c, DatabaseRateLimiter::class),
            ),
            Lifetime::SCOPED,
        );
        // The ports of GouveaTech Authentication password recovery.
        $container->factory(
            PasswordResetTokenStoreInterface::class,
            static fn (Container $c): PasswordResetTokenStoreInterface
                => new DatabaseResetTokenStore(self::service($c, Database::class)),
            Lifetime::SCOPED,
        );
        $container->factory(
            PasswordRecoveryDeliveryInterface::class,
            static fn (Container $c): PasswordRecoveryDeliveryInterface
                => new OutboxDelivery(new Outbox(self::service($c, Database::class), $secrets), $mail, $name),
            Lifetime::SCOPED,
        );
        // Requests for a reset link are limited per client address as well as per account.
        $container->factory(
            PasswordController::class,
            static fn (Container $c): PasswordController => new PasswordController(
                self::service($c, \GouveaTech\Mvc\Controller\ControllerResponder::class),
                self::service($c, \GouveaTech\Http\Factory\ResponseFactory::class),
                self::service($c, PasswordRecoveryServiceInterface::class),
                $mail,
                new DatabaseRateLimiter(self::service($c, Database::class), $perAddress, $decay),
                $configuration,
                self::service($c, LoggerInterface::class),
            ),
            Lifetime::SCOPED,
        );

        $container->bind(SecondFactorController::class);
        $container->bind(SecurityController::class);
        $container->bind(ProjectRepository::class);
        $container->bind(AdminContextResolver::class);
        $container->bind(AdminFactory::class);
        $container->bind(HomeController::class);
        $container->bind(HealthController::class);
        $container->bind(LogoutController::class);
        $container->bind(AccountController::class);
        $container->bind(ReportsController::class);
        $container->bind(AdminController::class);
        // The sign in form limits each client address more loosely than each account.
        $container->factory(
            LoginController::class,
            static fn (Container $c): LoginController => new LoginController(
                self::service($c, \GouveaTech\Mvc\Controller\ControllerResponder::class),
                self::service($c, \GouveaTech\Http\Factory\ResponseFactory::class),
                self::service($c, \GouveaTech\Authentication\Contract\AuthenticationServiceInterface::class),
                new DatabaseRateLimiter(self::service($c, Database::class), $perAddress, $decay),
                self::service($c, UserRepository::class),
                self::service($c, TwoFactor::class),
                self::service($c, Policy::class),
                self::service($c, LoginState::class),
                self::service($c, LoggerInterface::class),
            ),
            Lifetime::SCOPED,
        );
        $container->factory(
            DatabaseRateLimiter::class,
            static fn (Container $c): DatabaseRateLimiter
                => new DatabaseRateLimiter(self::service($c, Database::class), $maximum, $decay),
            Lifetime::SCOPED,
        );

        $container->factory(
            HealthCheck::class,
            static fn (Container $c): HealthCheck => new HealthCheck(self::checks($c, $configuration)),
            Lifetime::SCOPED,
        );
    }

    public function boot(Application $application): void
    {
    }

    public function shutdown(Application $application): void
    {
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    private static function service(Container $container, string $id): object
    {
        $service = $container->get($id);
        if (!$service instanceof $id) {
            throw new BootstrapException("The service {$id} is not registered.");
        }

        return $service;
    }

    /** @return list<\Closure(): bool> */
    private static function checks(Container $container, ConfigRepository $configuration): array
    {
        $checks = [
            static function () use ($container): bool {
                self::service($container, Database::class)->connection()->fetchOne('SELECT id FROM users LIMIT 1');

                return true;
            },
            static fn (): bool => is_writable($configuration->string('paths.storage') . '/sessions'),
        ];
        if ($configuration->string('logging.channel') === 'file') {
            $checks[] = static fn (): bool => is_writable($configuration->string('paths.storage') . '/logs');
        }

        return $checks;
    }

    /** @return array<string, list<string>> */
    public static function roles(ConfigRepository $configuration): array
    {
        $declared = $configuration->get('authorization.roles');
        if (!is_array($declared) || $declared === []) {
            throw new BootstrapException("Configuration key 'authorization.roles' must list the roles.");
        }
        $roles = [];
        foreach ($declared as $role => $permissions) {
            if (!is_string($role) || !is_array($permissions)) {
                throw new BootstrapException("Configuration key 'authorization.roles' must map each role to permissions.");
            }
            $roles[$role] = [];
            foreach ($permissions as $permission) {
                if (!is_string($permission)) {
                    throw new BootstrapException("Configuration key 'authorization.roles' has a permission that is not text.");
                }
                $roles[$role][] = $permission;
            }
        }

        return $roles;
    }
}
