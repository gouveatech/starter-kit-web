<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\ReportsController;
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
        ->middleware($protect->authenticated(), $protect->csrf());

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
