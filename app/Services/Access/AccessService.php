<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Exceptions\HttpException;

final class AccessService
{
    /** @return list<string> */
    public static function permissionsForUser(int $userId): array
    {
        $statement = Database::connection()->prepare(
            'SELECT DISTINCT p.slug
             FROM permissions p
             INNER JOIN role_permissions rp ON rp.permission_id = p.id
             INNER JOIN user_roles ur ON ur.role_id = rp.role_id
             WHERE ur.user_id = :id'
        );
        $statement->execute(['id' => $userId]);

        return array_map('strval', $statement->fetchAll(\PDO::FETCH_COLUMN) ?: []);
    }

    public static function requirePermission(string $permission): void
    {
        if (!Auth::can($permission)) {
            throw new HttpException(403, 'Anda tidak berwenang melakukan tindakan ini.');
        }
    }

    public static function canAccessDocument(array $document, string $ability = 'documents.read'): bool
    {
        $user = Auth::user();
        if ($user === null) {
            return false;
        }

        if (Auth::hasRole('super-admin') || Auth::can('documents.manage')) {
            return true;
        }

        if (!Auth::can($ability) && $ability !== 'documents.read') {
            return false;
        }

        if ((int) $document['owner_id'] === (int) $user['id']) {
            return true;
        }

        $pdo = Database::connection();
        $share = $pdo->prepare(
            'SELECT id FROM document_shares
             WHERE document_id = :document_id
               AND (shared_with_user_id = :user_id OR shared_with_role_id IN (
                    SELECT role_id FROM user_roles WHERE user_id = :user_id_role
               ))
               AND (expires_at IS NULL OR expires_at > NOW())
             LIMIT 1'
        );
        $share->execute([
            'document_id' => $document['id'],
            'user_id' => $user['id'],
            'user_id_role' => $user['id'],
        ]);
        if ($share->fetch()) {
            return true;
        }

        if (($document['visibility'] ?? '') === 'department'
            && !empty($document['department_id'])
            && (int) $document['department_id'] === (int) ($user['department_id'] ?? 0)
            && Auth::can('documents.read')) {
            return true;
        }

        if (($document['visibility'] ?? '') === 'internal' && Auth::can('documents.read') && Auth::hasRole('viewer') === false) {
            return Auth::can('documents.read');
        }

        if (Auth::hasRole('viewer') && Auth::can('documents.read') && ($document['visibility'] ?? '') !== 'private') {
            return true;
        }

        if (!empty($document['folder_id'])) {
            $folder = $pdo->prepare(
                'SELECT id FROM folder_permissions
                 WHERE folder_id = :folder_id
                   AND can_read = 1
                   AND (user_id = :user_id OR role_id IN (SELECT role_id FROM user_roles WHERE user_id = :user_id_role))
                 LIMIT 1'
            );
            $folder->execute([
                'folder_id' => $document['folder_id'],
                'user_id' => $user['id'],
                'user_id_role' => $user['id'],
            ]);
            if ($folder->fetch()) {
                return true;
            }
        }

        return false;
    }

    public static function requireDocument(array $document, string $ability = 'documents.read'): void
    {
        if (!self::canAccessDocument($document, $ability)) {
            throw new HttpException(403, 'Anda tidak memiliki akses ke dokumen ini.');
        }
    }
}
