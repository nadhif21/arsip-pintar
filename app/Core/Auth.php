<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\Access\AccessService;

final class Auth
{
    /** @var array<string, mixed>|null */
    private static ?array $user = null;

    private static bool $resolved = false;

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }

        self::$resolved = true;
        $id = Session::get('auth_user_id');
        if ($id === null || $id === '') {
            return self::$user = null;
        }

        $row = Database::connection()->prepare(
            'SELECT u.*, d.name AS department_name
             FROM users u
             LEFT JOIN departments d ON d.id = u.department_id
             WHERE u.id = :id AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $row->execute(['id' => $id]);
        $user = $row->fetch();

        if ($user === false || ($user['status'] ?? '') !== 'active') {
            Session::forget('auth_user_id');
            return self::$user = null;
        }

        $roles = Database::connection()->prepare(
            'SELECT r.slug, r.name FROM roles r
             INNER JOIN user_roles ur ON ur.role_id = r.id
             WHERE ur.user_id = :id'
        );
        $roles->execute(['id' => $id]);
        $user['roles'] = $roles->fetchAll();
        $user['role_slugs'] = array_column($user['roles'], 'slug');
        $user['permissions'] = AccessService::permissionsForUser((int) $user['id']);

        return self::$user = $user;
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user === null ? null : (int) $user['id'];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function hasRole(string $slug): bool
    {
        $user = self::user();

        return $user !== null && in_array($slug, $user['role_slugs'] ?? [], true);
    }

    public static function can(string $permission): bool
    {
        if (self::hasRole('super-admin')) {
            return true;
        }

        $user = self::user();

        return $user !== null && in_array($permission, $user['permissions'] ?? [], true);
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        Session::set('auth_user_id', (int) $user['id']);
        self::$resolved = false;
        self::$user = null;
    }

    public static function logout(): void
    {
        Session::forget('auth_user_id');
        Session::regenerate();
        self::$resolved = false;
        self::$user = null;
    }

    public static function reset(): void
    {
        self::$resolved = false;
        self::$user = null;
    }
}
