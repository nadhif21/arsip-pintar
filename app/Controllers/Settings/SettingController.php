<?php

declare(strict_types=1);

namespace App\Controllers\Settings;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Access\AccessService;
use App\Services\AI\GeminiClient;
use App\Services\Backup\BackupService;
use App\Services\Notification\NotificationService;
use App\Services\OCR\OcrService;

final class SettingController extends Controller
{
    public function index(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('settings.manage');
        $settings = [];
        foreach (Database::connection()->query('SELECT * FROM system_settings')->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        return $this->view('settings/index', [
            'title' => 'Pengaturan',
            'activeNav' => 'settings',
            'breadcrumb' => 'Arsip Pintar / Pengaturan',
            'settings' => $settings,
            'gemini' => (new GeminiClient())->isConfigured(),
            'ocr' => (new OcrService())->capabilities(),
            'jobs' => Database::connection()->query('SELECT * FROM jobs ORDER BY id DESC LIMIT 20')->fetchAll(),
            'failed' => Database::connection()->query('SELECT * FROM failed_jobs ORDER BY id DESC LIMIT 20')->fetchAll(),
            'runs' => Database::connection()->query('SELECT * FROM job_runs ORDER BY id DESC LIMIT 20')->fetchAll(),
            'backups' => (new BackupService())->history(),
            'health' => [
                'php' => PHP_VERSION,
                'database' => \App\Core\Database::isAvailable(),
                'storage' => is_writable(storage_path()),
            ],
        ]);
    }

    public function save(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('settings.manage');
        $allowed = ['app.timezone', 'upload.max_size_mb', 'ocr.language', 'queue.batch_size', 'storage.alert_percent'];
        foreach ($allowed as $key) {
            if ($request->input($key) !== null) {
                Database::connection()->prepare(
                    'INSERT INTO system_settings (setting_key, setting_value, updated_at) VALUES (:setting_key, :setting_value, :updated_at)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)'
                )->execute([
                    'setting_key' => $key,
                    'setting_value' => (string) $request->input($key),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }
        Session::flash('success', 'Pengaturan disimpan. Kunci API tetap hanya di .env.');

        return $this->redirect('/settings');
    }

    public function backup(Request $request, array $params = []): Response
    {
        AccessService::requirePermission('backup.manage');
        $result = (new BackupService())->create((int) Auth::id());
        Session::flash('success', 'Cadangan dibuat: ' . $result['filename'] . ($result['verified'] ? ' (terverifikasi)' : ''));

        return $this->redirect('/settings');
    }

    public function help(Request $request, array $params = []): Response
    {
        return $this->view('settings/help', [
            'title' => 'Bantuan',
            'activeNav' => 'help',
            'breadcrumb' => 'Arsip Pintar > Bantuan',
        ]);
    }

    public function notifications(Request $request, array $params = []): Response
    {
        return $this->view('settings/notifications', [
            'title' => 'Notifikasi',
            'activeNav' => '',
            'breadcrumb' => 'Arsip Pintar / Notifikasi',
            'items' => NotificationService::latest((int) Auth::id(), 50),
        ]);
    }
}
