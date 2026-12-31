<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\Env;
use App\Services\AI\GeminiClient;
use App\Services\OCR\OcrService;

Env::load($root . '/.env');
Config::load($root . '/config');

$requiredExtensions = ['pdo', 'pdo_mysql', 'json', 'mbstring', 'openssl', 'fileinfo', 'session'];
$optionalExtensions = ['gd', 'zip', 'curl', 'intl'];

$results = [];
$failed = false;

$check = static function (string $name, bool $ok, string $detail = '') use (&$results, &$failed): void {
    $results[] = [$name, $ok, $detail];
    if (!$ok) {
        $failed = true;
    }
};

$check('php_version', version_compare(PHP_VERSION, '8.2.0', '>='), PHP_VERSION);
$check('env_file', is_file($root . '/.env'), $root . '/.env');
$check('composer_autoload', is_file($root . '/vendor/autoload.php'));
$check('app_key', (string) env('APP_KEY', '') !== '', 'APP_KEY harus diisi');

foreach ($requiredExtensions as $extension) {
    $check('ext_' . $extension, extension_loaded($extension));
}

foreach ($optionalExtensions as $extension) {
    $results[] = ['ext_optional_' . $extension, extension_loaded($extension), 'opsional'];
}

$storageDirs = ['documents', 'originals', 'processed', 'thumbnails', 'previews', 'ocr', 'temporary', 'exports', 'backups', 'logs'];
foreach ($storageDirs as $dir) {
    $path = $root . '/storage/' . $dir;
    $check('storage_' . $dir, is_dir($path) && is_writable($path), $path);
}

$secretsInConfig = false;
foreach (glob($root . '/config/*.php') ?: [] as $file) {
    $contents = (string) file_get_contents($file);
    if (preg_match('/AIza[0-9A-Za-z\-_]{20,}/', $contents) === 1) {
        $secretsInConfig = true;
    }
}
$check('no_hardcoded_api_key', !$secretsInConfig);

try {
    $dbOk = Database::isAvailable();
} catch (Throwable) {
    $dbOk = false;
}
$results[] = ['database', $dbOk, $dbOk ? 'terhubung' : 'belum terhubung'];

$ocr = (new OcrService())->capabilities();
$results[] = ['ocr_tesseract', $ocr['tesseract'], $ocr['tesseract'] ? 'tersedia' : 'tidak tersedia'];
$results[] = ['ocr_browser_fallback', $ocr['browser_fallback'], 'konfigurasi'];
$results[] = ['gemini_configured', (new GeminiClient())->isConfigured(), 'kunci hanya dari environment'];

foreach ($results as [$name, $ok, $detail]) {
    $flag = $ok ? 'OK' : 'FAIL';
    if (str_starts_with($name, 'ext_optional_') || in_array($name, ['database', 'ocr_tesseract', 'gemini_configured'], true)) {
        $flag = $ok ? 'OK' : 'WARN';
    }
    echo str_pad($flag, 5) . ' ' . $name . ($detail !== '' ? ' — ' . $detail : '') . PHP_EOL;
}

exit($failed ? 1 : 0);
