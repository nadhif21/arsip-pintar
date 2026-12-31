<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Exceptions\HttpException;
use App\Core\Session;
use App\Services\Audit\AuditService;

final class AuthService
{
    public function attempt(string $login, string $password, string $ip, string $userAgent): array
    {
        $pdo = Database::connection();
        $statement = $pdo->prepare(
            'SELECT * FROM users
             WHERE deleted_at IS NULL AND username = :username
             LIMIT 1'
        );
        $statement->execute([
            'username' => $login,
        ]);
        $user = $statement->fetch();

        if ($user === false) {
            $this->recordLogin(null, $login, $ip, $userAgent, false, ' Pengguna tidak ditemukan');
            throw new HttpException(401, 'Nama pengguna atau kata sandi salah.');
        }

        if (($user['status'] ?? '') !== 'active') {
            $this->recordLogin((int) $user['id'], $login, $ip, $userAgent, false, 'Akun tidak aktif');
            throw new HttpException(403, 'Akun tidak aktif.');
        }

        if (!empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time()) {
            $this->recordLogin((int) $user['id'], $login, $ip, $userAgent, false, 'Akun terkunci');
            throw new HttpException(423, 'Akun terkunci sementara karena percobaan masuk yang gagal.');
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $fails = (int) $user['failed_login_count'] + 1;
            $lockedUntil = $fails >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
            $update = $pdo->prepare(
                'UPDATE users SET failed_login_count = :fails, locked_until = :locked_until, status = :status, updated_at = :updated_at WHERE id = :id'
            );
            $update->execute([
                'fails' => $fails,
                'locked_until' => $lockedUntil,
                'status' => $fails >= 5 ? 'locked' : $user['status'],
                'updated_at' => date('Y-m-d H:i:s'),
                'id' => $user['id'],
            ]);
            $this->recordLogin((int) $user['id'], $login, $ip, $userAgent, false, 'Kata sandi salah');
            throw new HttpException(401, 'Nama pengguna atau kata sandi salah.');
        }

        $pdo->prepare(
            'UPDATE users SET failed_login_count = 0, locked_until = NULL, status = \'active\', last_login_at = :last_login_at, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'last_login_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $user['id'],
        ]);

        Auth::login($user);
        $this->recordLogin((int) $user['id'], $login, $ip, $userAgent, true, null);
        $pdo->prepare(
            'INSERT INTO user_sessions (user_id, session_id, ip_address, user_agent, last_activity_at, created_at)
             VALUES (:user_id, :session_id, :ip_address, :user_agent, :last_activity_at, :created_at)
             ON DUPLICATE KEY UPDATE last_activity_at = VALUES(last_activity_at), revoked_at = NULL'
        )->execute([
            'user_id' => $user['id'],
            'session_id' => Session::id(),
            'ip_address' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 255),
            'last_activity_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        AuditService::log('auth.login', 'user', (int) $user['id']);

        return $user;
    }

    public function logout(): void
    {
        $userId = Auth::id();
        if ($userId !== null) {
            Database::connection()->prepare(
                'UPDATE user_sessions SET revoked_at = :revoked_at WHERE session_id = :session_id'
            )->execute([
                'revoked_at' => date('Y-m-d H:i:s'),
                'session_id' => Session::id(),
            ]);
            AuditService::log('auth.logout', 'user', $userId);
        }
        Auth::logout();
    }

    public function changePassword(int $userId, string $current, string $next): void
    {
        $statement = Database::connection()->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $hash = $statement->fetchColumn();
        if ($hash === false || !password_verify($current, (string) $hash)) {
            throw new HttpException(422, 'Kata sandi saat ini tidak sesuai.');
        }

        Database::connection()->prepare(
            'UPDATE users SET password_hash = :password_hash, password_changed_at = :password_changed_at, must_change_password = 0, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'password_hash' => password_hash($next, PASSWORD_DEFAULT),
            'password_changed_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $userId,
        ]);
        AuditService::log('auth.password_change', 'user', $userId);
    }

    private function recordLogin(?int $userId, string $login, string $ip, string $userAgent, bool $success, ?string $reason): void
    {
        Database::connection()->prepare(
            'INSERT INTO login_histories (user_id, username_attempt, ip_address, user_agent, success, failure_reason, created_at)
             VALUES (:user_id, :username_attempt, :ip_address, :user_agent, :success, :failure_reason, :created_at)'
        )->execute([
            'user_id' => $userId,
            'username_attempt' => mb_substr($login, 0, 191),
            'ip_address' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 255),
            'success' => $success ? 1 : 0,
            'failure_reason' => $reason,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
