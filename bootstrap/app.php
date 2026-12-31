<?php

declare(strict_types=1);

/**
 * Bootstrap aplikasi Arsip Pintar.
 *
 * File ini menjadi titik masuk bersama untuk web, API, CLI, dan cron.
 */

use App\Core\Application;
use App\Core\Env;

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

Env::load(BASE_PATH . '/.env');

$app = Application::boot();

return $app;
