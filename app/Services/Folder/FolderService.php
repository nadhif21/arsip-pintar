<?php

declare(strict_types=1);

namespace App\Services\Folder;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Exceptions\HttpException;
use App\Services\Audit\AuditService;

final class FolderService
{
    /** @return list<array<string, mixed>> */
    public function tree(): array
    {
        return Database::connection()->query(
            'SELECT f.*,
                    (SELECT COUNT(*) FROM documents d WHERE d.folder_id = f.id AND d.deleted_at IS NULL AND d.status <> \'trash\') AS document_count,
                    (SELECT COUNT(*) FROM folders c WHERE c.parent_id = f.id AND c.deleted_at IS NULL) AS child_count
             FROM folders f WHERE f.deleted_at IS NULL ORDER BY f.path ASC, f.name ASC'
        )->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function nested(): array
    {
        $byParent = [];
        foreach ($this->tree() as $folder) {
            $parentId = $folder['parent_id'] !== null ? (int) $folder['parent_id'] : 0;
            $byParent[$parentId][] = $folder;
        }

        $build = static function (int $parentId) use (&$build, $byParent): array {
            $nodes = [];
            foreach ($byParent[$parentId] ?? [] as $folder) {
                $folder['children'] = $build((int) $folder['id']);
                $nodes[] = $folder;
            }

            return $nodes;
        };

        return $build(0);
    }

    /** @return list<array<string, mixed>> */
    public function children(?int $parentId): array
    {
        if ($parentId === null) {
            $statement = Database::connection()->query(
                'SELECT f.*,
                        (SELECT COUNT(*) FROM documents d WHERE d.folder_id = f.id AND d.deleted_at IS NULL AND d.status <> \'trash\') AS document_count,
                        (SELECT COUNT(*) FROM folders c WHERE c.parent_id = f.id AND c.deleted_at IS NULL) AS child_count
                 FROM folders f
                 WHERE f.deleted_at IS NULL AND f.parent_id IS NULL
                 ORDER BY f.name ASC'
            );

            return $statement->fetchAll();
        }

        $statement = Database::connection()->prepare(
            'SELECT f.*,
                    (SELECT COUNT(*) FROM documents d WHERE d.folder_id = f.id AND d.deleted_at IS NULL AND d.status <> \'trash\') AS document_count,
                    (SELECT COUNT(*) FROM folders c WHERE c.parent_id = f.id AND c.deleted_at IS NULL) AS child_count
             FROM folders f
             WHERE f.deleted_at IS NULL AND f.parent_id = :parent_id
             ORDER BY f.name ASC'
        );
        $statement->execute(['parent_id' => $parentId]);

        return $statement->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function ancestors(int $id): array
    {
        $chain = [];
        $current = $this->find($id);
        $guard = 0;
        while ($guard < 50) {
            array_unshift($chain, $current);
            if ($current['parent_id'] === null) {
                break;
            }
            $current = $this->find((int) $current['parent_id']);
            $guard++;
        }

        return $chain;
    }

    public function url(?int $id): string
    {
        return $id === null || $id < 1 ? '/folders' : '/folders/' . $id;
    }

    public function create(array $data): int
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new HttpException(422, 'Nama folder wajib diisi.');
        }
        $data['name'] = $name;
        $parentId = !empty($data['parent_id']) ? (int) $data['parent_id'] : null;
        $parentPath = '/';
        if ($parentId !== null) {
            $parent = $this->find($parentId);
            $parentPath = rtrim((string) $parent['path'], '/') . '/';
        }
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string) $data['name']) ?? 'folder');
        Database::connection()->prepare(
            'INSERT INTO folders (parent_id, department_id, owner_id, name, slug, path, description, created_at, updated_at)
             VALUES (:parent_id, :department_id, :owner_id, :name, :slug, :path, :description, :created_at, :updated_at)'
        )->execute([
            'parent_id' => $parentId,
            'department_id' => $data['department_id'] ?? Auth::user()['department_id'] ?? null,
            'owner_id' => Auth::id(),
            'name' => $data['name'],
            'slug' => $slug,
            'path' => $parentPath . $slug,
            'description' => $data['description'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $id = (int) Database::connection()->lastInsertId();
        AuditService::log('folders.create', 'folder', $id);

        return $id;
    }

    public function find(int $id): array
    {
        $statement = Database::connection()->prepare('SELECT * FROM folders WHERE id = :id AND deleted_at IS NULL');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        if ($row === false) {
            throw new HttpException(404, 'Folder tidak ditemukan.');
        }

        return $row;
    }

    public function rename(int $id, string $name): void
    {
        $folder = $this->find($id);
        $name = trim($name);
        if ($name === '') {
            throw new HttpException(422, 'Nama folder wajib diisi.');
        }
        if (($folder['path'] ?? '') === '/') {
            throw new HttpException(422, 'Folder akar tidak dapat diganti namanya.');
        }
        Database::connection()->prepare('UPDATE folders SET name = :name, updated_at = :updated_at WHERE id = :id')
            ->execute(['name' => $name, 'updated_at' => date('Y-m-d H:i:s'), 'id' => $id]);
        AuditService::log('folders.rename', 'folder', $id);
    }

    public function delete(int $id): void
    {
        $folder = $this->find($id);
        if (($folder['path'] ?? '') === '/') {
            throw new HttpException(422, 'Folder akar tidak dapat dihapus.');
        }
        $docs = Database::connection()->prepare('SELECT COUNT(*) FROM documents WHERE folder_id = :id AND deleted_at IS NULL AND status <> \'trash\'');
        $docs->execute(['id' => $id]);
        if ((int) $docs->fetchColumn() > 0) {
            throw new HttpException(422, 'Folder masih berisi dokumen. Pindahkan dokumen terlebih dahulu.');
        }
        $children = Database::connection()->prepare('SELECT COUNT(*) FROM folders WHERE parent_id = :id AND deleted_at IS NULL');
        $children->execute(['id' => $id]);
        if ((int) $children->fetchColumn() > 0) {
            throw new HttpException(422, 'Folder masih memiliki subfolder.');
        }
        Database::connection()->prepare('UPDATE folders SET deleted_at = :deleted_at WHERE id = :id')
            ->execute(['deleted_at' => date('Y-m-d H:i:s'), 'id' => $id]);
        AuditService::log('folders.delete', 'folder', $id);
    }
}
