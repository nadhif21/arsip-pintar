<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Core\Database;
use App\Core\Exceptions\HttpException;
use App\Services\Audit\AuditService;

final class UserService
{
    /** @return list<array<string, mixed>> */
    public function list(?string $search = null): array
    {
        $sql = 'SELECT u.*, d.name AS department_name,
                       GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR \', \') AS role_names
                FROM users u
                LEFT JOIN departments d ON d.id = u.department_id
                LEFT JOIN user_roles ur ON ur.user_id = u.id
                LEFT JOIN roles r ON r.id = ur.role_id
                WHERE u.deleted_at IS NULL';
        $params = [];
        if ($search !== null && $search !== '') {
            $sql .= ' AND (u.full_name LIKE :q_name OR u.username LIKE :q_username OR u.email LIKE :q_email)';
            $like = '%' . $search . '%';
            $params['q_name'] = $like;
            $params['q_username'] = $like;
            $params['q_email'] = $like;
        }
        $sql .= ' GROUP BY u.id ORDER BY u.full_name ASC';
        $statement = Database::connection()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public function find(int $id): ?array
    {
        $statement = Database::connection()->prepare(
            'SELECT * FROM users WHERE id = :id AND deleted_at IS NULL LIMIT 1'
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch();
        if ($user === false) {
            return null;
        }
        $roles = Database::connection()->prepare('SELECT role_id FROM user_roles WHERE user_id = :id');
        $roles->execute(['id' => $id]);
        $user['role_ids'] = array_map('intval', $roles->fetchAll(\PDO::FETCH_COLUMN) ?: []);

        return $user;
    }

    public function create(array $data): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO users (uuid, department_id, username, email, password_hash, full_name, phone, status, must_change_password, created_at, updated_at)
                 VALUES (:uuid, :department_id, :username, :email, :password_hash, :full_name, :phone, :status, 1, :created_at, :updated_at)'
            )->execute([
                'uuid' => $this->uuid(),
                'department_id' => $data['department_id'] ?: null,
                'username' => $data['username'],
                'email' => $data['email'],
                'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
                'full_name' => $data['full_name'],
                'phone' => $data['phone'] ?? null,
                'status' => $data['status'] ?? 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $id = (int) $pdo->lastInsertId();
            $this->syncRoles($id, $data['role_ids'] ?? []);
            $pdo->commit();
            AuditService::log('users.create', 'user', $id);

            return $id;
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public function update(int $id, array $data): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE users SET department_id = :department_id, username = :username, email = :email, full_name = :full_name, phone = :phone, status = :status, updated_at = :updated_at
                 WHERE id = :id AND deleted_at IS NULL'
            )->execute([
                'department_id' => $data['department_id'] ?: null,
                'username' => $data['username'],
                'email' => $data['email'],
                'full_name' => $data['full_name'],
                'phone' => $data['phone'] ?? null,
                'status' => $data['status'] ?? 'active',
                'updated_at' => date('Y-m-d H:i:s'),
                'id' => $id,
            ]);
            if (array_key_exists('role_ids', $data)) {
                $this->syncRoles($id, $data['role_ids'] ?? []);
            }
            $pdo->commit();
            AuditService::log('users.update', 'user', $id);
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public function setStatus(int $id, string $status): void
    {
        if (!in_array($status, ['active', 'inactive', 'locked'], true)) {
            throw new HttpException(422, 'Status akun tidak valid.');
        }
        Database::connection()->prepare(
            'UPDATE users SET status = :status, locked_until = NULL, failed_login_count = 0, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);
        AuditService::log('users.status', 'user', $id, ['status' => $status]);
    }

    public function resetPassword(int $id, string $password): void
    {
        Database::connection()->prepare(
            'UPDATE users SET password_hash = :password_hash, must_change_password = 1, password_changed_at = :password_changed_at, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'password_changed_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);
        AuditService::log('users.password_reset', 'user', $id);
    }

    public function updateProfile(int $id, array $data): void
    {
        Database::connection()->prepare(
            'UPDATE users SET full_name = :full_name, phone = :phone, email = :email, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'full_name' => $data['full_name'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'],
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);
        AuditService::log('users.profile', 'user', $id);
    }

    /** @return list<array<string, mixed>> */
    public function roles(): array
    {
        return Database::connection()->query('SELECT * FROM roles ORDER BY id ASC')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function departments(): array
    {
        return Database::connection()->query('SELECT * FROM departments ORDER BY name ASC')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function loginHistory(?int $userId = null, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));
        if ($userId !== null) {
            $statement = Database::connection()->prepare(
                "SELECT * FROM login_histories WHERE user_id = :user_id ORDER BY id DESC LIMIT {$limit}"
            );
            $statement->execute(['user_id' => $userId]);

            return $statement->fetchAll();
        }

        return Database::connection()->query("SELECT * FROM login_histories ORDER BY id DESC LIMIT {$limit}")->fetchAll();
    }

    /** @param list<int|string> $roleIds */
    private function syncRoles(int $userId, array $roleIds): void
    {
        $pdo = Database::connection();
        $pdo->prepare('DELETE FROM user_roles WHERE user_id = :id')->execute(['id' => $userId]);
        $insert = $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)');
        foreach ($roleIds as $roleId) {
            $insert->execute(['user_id' => $userId, 'role_id' => (int) $roleId]);
        }
    }

    private function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
