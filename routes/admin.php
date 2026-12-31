<?php

declare(strict_types=1);

use App\Controllers\Settings\SettingController;
use App\Controllers\Users\UserController;
use App\Core\Router;

return static function (Router $router): void {
    $router->group(['prefix' => 'admin', 'middleware' => ['headers', 'auth']], static function (Router $router): void {
        $router->get('/users', [UserController::class, 'index']);
        $router->get('/settings', [SettingController::class, 'index']);
    });
};
