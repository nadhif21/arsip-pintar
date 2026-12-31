<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * Data acuan sistem: peran, izin, departemen, folder akar, kebijakan retensi, dan akun bootstrap lokal.
 * Tidak membuat dokumen atau arsip contoh.
 */
final class DatabaseSeeder
{
    public function run(): void
    {
        $pdo = Database::connection();
        $now = date('Y-m-d H:i:s');

        $this->upsertDepartment($pdo, 'UMUM', 'Umum', $now);

        $roles = [
            'super-admin' => 'Super Admin',
            'administrator' => 'Administrator',
            'archivist' => 'Archivist',
            'staff' => 'Staff',
            'viewer' => 'Viewer',
        ];
        foreach ($roles as $slug => $name) {
            $this->upsertRole($pdo, $slug, $name, $now);
        }

        $permissions = [
            'documents.create' => ['Membuat dokumen', 'documents'],
            'documents.read' => ['Membaca dokumen', 'documents'],
            'documents.update' => ['Mengubah dokumen', 'documents'],
            'documents.delete' => ['Menghapus dokumen', 'documents'],
            'documents.download' => ['Mengunduh dokumen', 'documents'],
            'documents.upload' => ['Mengunggah dokumen', 'documents'],
            'documents.approve' => ['Menyetujui dokumen', 'documents'],
            'documents.manage' => ['Mengelola semua dokumen', 'documents'],
            'folders.manage' => ['Mengelola folder', 'folders'],
            'categories.manage' => ['Mengelola kategori', 'categories'],
            'ocr.process' => ['Menjalankan OCR', 'ocr'],
            'ai.process' => ['Menjalankan AI', 'ai'],
            'search.use' => ['Menggunakan pencarian', 'search'],
            'reports.view' => ['Melihat laporan', 'reports'],
            'retention.manage' => ['Mengelola retensi', 'retention'],
            'users.manage' => ['Mengelola pengguna', 'users'],
            'settings.manage' => ['Mengelola pengaturan', 'settings'],
            'backup.manage' => ['Mengelola cadangan', 'backup'],
            'jobs.manage' => ['Mengelola antrian', 'jobs'],
        ];
        foreach ($permissions as $slug => [$name, $module]) {
            $this->upsertPermission($pdo, $slug, $name, $module, $now);
        }

        $map = [
            'super-admin' => array_keys($permissions),
            'administrator' => array_keys($permissions),
            'archivist' => [
                'documents.create', 'documents.read', 'documents.update', 'documents.delete', 'documents.download',
                'documents.upload', 'documents.approve', 'folders.manage', 'categories.manage', 'ocr.process',
                'ai.process', 'search.use', 'reports.view', 'retention.manage',
            ],
            'staff' => [
                'documents.create', 'documents.read', 'documents.update', 'documents.download', 'documents.upload',
                'search.use', 'ocr.process', 'ai.process',
            ],
            'viewer' => ['documents.read', 'documents.download', 'search.use', 'reports.view'],
        ];

        foreach ($map as $roleSlug => $permissionSlugs) {
            $roleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = " . $pdo->quote($roleSlug))->fetchColumn();
            foreach ($permissionSlugs as $permissionSlug) {
                $permissionId = (int) $pdo->query("SELECT id FROM permissions WHERE slug = " . $pdo->quote($permissionSlug))->fetchColumn();
                $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (:role_id, :permission_id)')
                    ->execute(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }

        $adminId = $this->ensureAdmin($pdo, $now);
        $root = $pdo->query("SELECT id FROM folders WHERE path = '/' LIMIT 1")->fetchColumn();
        if ($root === false) {
            $pdo->prepare(
                'INSERT INTO folders (parent_id, owner_id, name, slug, path, description, created_at, updated_at)
                 VALUES (NULL, :owner_id, :name, :slug, :path, :description, :created_at, :updated_at)'
            )->execute([
                'owner_id' => $adminId,
                'name' => 'Arsip',
                'slug' => 'arsip',
                'path' => '/',
                'description' => 'Folder akar',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $policy = $pdo->query('SELECT id FROM retention_policies LIMIT 1')->fetchColumn();
        if ($policy === false) {
            $pdo->prepare(
                'INSERT INTO retention_policies (name, description, period_days, action_on_expiry, is_active, created_at, updated_at)
                 VALUES (:name, :description, :period_days, :action_on_expiry, 1, :created_at, :updated_at)'
            )->execute([
                'name' => 'Retensi standar 5 tahun',
                'description' => 'Kebijakan awal untuk tinjauan retensi',
                'period_days' => 1825,
                'action_on_expiry' => 'review',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $defaults = [
            'app.timezone' => 'Asia/Jakarta',
            'upload.max_size_mb' => '20',
            'ocr.language' => 'ind+eng',
            'queue.batch_size' => '5',
            'storage.alert_percent' => '85',
        ];
        foreach ($defaults as $key => $value) {
            $pdo->prepare(
                'INSERT INTO system_settings (setting_key, setting_value, updated_at)
                 VALUES (:setting_key, :setting_value, :updated_at)
                 ON DUPLICATE KEY UPDATE setting_key = setting_key'
            )->execute([
                'setting_key' => $key,
                'setting_value' => $value,
                'updated_at' => $now,
            ]);
        }
    }

    private function upsertDepartment(\PDO $pdo, string $code, string $name, string $now): void
    {
        $pdo->prepare(
            'INSERT INTO departments (code, name, created_at, updated_at)
             VALUES (:code, :name, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE name = VALUES(name), updated_at = VALUES(updated_at)'
        )->execute(['code' => $code, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function upsertRole(\PDO $pdo, string $slug, string $name, string $now): void
    {
        $pdo->prepare(
            'INSERT INTO roles (slug, name, is_system, created_at, updated_at)
             VALUES (:slug, :name, 1, :created_at, :updated_at)
             ON DUPLICATE KEY UPDATE name = VALUES(name), updated_at = VALUES(updated_at)'
        )->execute(['slug' => $slug, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function upsertPermission(\PDO $pdo, string $slug, string $name, string $module, string $now): void
    {
        $pdo->prepare(
            'INSERT INTO permissions (slug, name, module, created_at)
             VALUES (:slug, :name, :module, :created_at)
             ON DUPLICATE KEY UPDATE name = VALUES(name), module = VALUES(module)'
        )->execute(['slug' => $slug, 'name' => $name, 'module' => $module, 'created_at' => $now]);
    }

    private function ensureAdmin(\PDO $pdo, string $now): int
    {
        $existing = $pdo->query("SELECT id FROM users WHERE username = 'admin' LIMIT 1")->fetchColumn();
        if ($existing !== false) {
            return (int) $existing;
        }

        $password = (string) (getenv('SEED_ADMIN_PASSWORD') ?: 'password');
        $departmentId = (int) $pdo->query("SELECT id FROM departments WHERE code = 'UMUM'")->fetchColumn();
        $pdo->prepare(
            'INSERT INTO users (uuid, department_id, username, email, password_hash, full_name, status, password_changed_at, created_at, updated_at)
             VALUES (:uuid, :department_id, :username, :email, :password_hash, :full_name, \'active\', :password_changed_at, :created_at, :updated_at)'
        )->execute([
            'uuid' => $this->uuid(),
            'department_id' => $departmentId ?: null,
            'username' => 'admin',
            'email' => 'ivan.p@example.net',
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'full_name' => 'Administrator Sistem',
            'password_changed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $pdo->lastInsertId();
        $roleId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'super-admin'")->fetchColumn();
        $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)')
            ->execute(['user_id' => $id, 'role_id' => $roleId]);

        echo "Akun bootstrap lokal dibuat: username=admin" . PHP_EOL;

        return $id;
    }

    private function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
