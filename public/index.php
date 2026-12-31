<?php

declare(strict_types=1);

/**
 * Front controller HTTP.
 * Semua request web dan API melewati file ini.
 */

$app = require dirname(__DIR__) . '/bootstrap/app.php';

$app->run();
