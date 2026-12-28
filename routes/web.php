<?php

declare(strict_types=1);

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
use App\Http\Protection;
use GouveaTech\Http\Routing\ControllerAction;
use GouveaTech\Http\Routing\Router;

return static function (Router $router, Protection $protect): void {
    // Public.
    $router->get('/', new ControllerAction(HomeController::class, 'index'))->name('home');
    $router->get('/health', new ControllerAction(HealthController::class, 'show'))->name('health');
    $router->get('/admin-assets/stylesheet', new ControllerAction(AdminController::class, 'stylesheet'));

    // Sign in and out. Every POST needs csrf().
    $router->get('/login', new ControllerAction(LoginController::class, 'show'))->name('login');
    $router->post('/login', new ControllerAction(LoginController::class, 'store'))->middleware($protect->csrf());
    $router->post('/logout', new ControllerAction(LogoutController::class, 'store'))
        ->middleware($protect->signedIn(), $protect->csrf());

    // Second step of the sign in: public, it only accepts a session that already gave the password.
    $router->get('/login/verify', new ControllerAction(SecondFactorController::class, 'show'));
    $router->post('/login/verify', new ControllerAction(SecondFactorController::class, 'store'))
        ->middleware($protect->csrf());

    // Password recovery: public.
    $router->get('/password/forgot', new ControllerAction(PasswordController::class, 'forgot'));
    $router->post('/password/forgot', new ControllerAction(PasswordController::class, 'send'))
        ->middleware($protect->csrf());
    $router->get('/password/reset', new ControllerAction(PasswordController::class, 'reset'));
    $router->post('/password/reset', new ControllerAction(PasswordController::class, 'update'))
        ->middleware($protect->csrf());

    // Account security. signedIn(): reachable while a required second factor is still missing.
    $router->get('/account/security', new ControllerAction(SecurityController::class, 'show'))
        ->middleware($protect->signedIn());
    foreach ([
        '/account/security/2fa/start' => 'start',
        '/account/security/2fa/confirm' => 'confirm',
        '/account/security/2fa/cancel' => 'cancel',
        '/account/security/2fa/disable' => 'disable',
        '/account/security/recovery-codes' => 'regenerateCodes',
        '/account/security/sessions' => 'endOtherSessions',
    ] as $path => $method) {
        $router->post($path, new ControllerAction(SecurityController::class, $method))
            ->middleware($protect->signedIn(), $protect->csrf());
    }

    // Private: authenticated() sends visitors to /login.
    $router->get('/account', new ControllerAction(AccountController::class, 'show'))
        ->middleware($protect->authenticated())
        ->name('account');
    $router->post('/account/password', new ControllerAction(AccountController::class, 'updatePassword'))
        ->middleware($protect->authenticated(), $protect->csrf());

    // Private and restricted to the roles that grant the permission.
    $router->get('/reports', new ControllerAction(ReportsController::class, 'index'))
        ->middleware($protect->authenticated(), $protect->can('reports.view'))
        ->name('reports');

    // GouveaTech Admin reads the rest of the path itself, and checks CSRF and each permission.
    foreach (['/admin', '/admin/{first}', '/admin/{first}/{second}', '/admin/{first}/{second}/{third}'] as $path) {
        $router->get($path, new ControllerAction(AdminController::class, 'handle'))
            ->middleware($protect->authenticated());
        $router->post($path, new ControllerAction(AdminController::class, 'handle'))
            ->middleware($protect->authenticated());
    }
};
