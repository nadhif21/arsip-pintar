<?php

declare(strict_types=1);

namespace App\Services\Category;

use App\Core\Database;
use App\Core\Exceptions\HttpException;

final class CategoryService
{
    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return Database::connection()->query(
            'SELECT c.*, p.name AS parent_name,
                    (SELECT COUNT(*) FROM documents d WHERE d.category_id = c.id AND d.deleted_at IS NULL AND d.status <> \'trash\') AS document_count
             FROM categories c
             LEFT JOIN categories p ON p.id = c.parent_id
             WHERE c.deleted_at IS NULL
             ORDER BY c.name ASC'
        )->fetchAll();
    }

    public function save(?int $id, array $data): int
    {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string) $data['name']) ?? 'kategori');
        if ($id === null) {
            Database::connection()->prepare(
                'INSERT INTO categories (parent_id, name, slug, color, icon, description, created_at, updated_at)
                 VALUES (:parent_id, :name, :slug, :color, :icon, :description, :created_at, :updated_at)'
            )->execute([
                'parent_id' => $data['parent_id'] ?: null,
                'name' => $data['name'],
                'slug' => $slug . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                'color' => $data['color'] ?? '#004AC6',
                'icon' => $data['icon'] ?? 'label',
                'description' => $data['description'] ?? null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            return (int) Database::connection()->lastInsertId();
        }

        Database::connection()->prepare(
            'UPDATE categories SET parent_id = :parent_id, name = :name, color = :color, icon = :icon, description = :description, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'parent_id' => $data['parent_id'] ?: null,
            'name' => $data['name'],
            'color' => $data['color'] ?? '#005A71',
            'icon' => $data['icon'] ?? 'folder',
            'description' => $data['description'] ?? null,
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);

        return $id;
    }

    public function delete(int $id): void
    {
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM documents WHERE category_id = :id AND deleted_at IS NULL');
        $count->execute(['id' => $id]);
        if ((int) $count->fetchColumn() > 0) {
            throw new HttpException(422, 'Kategori masih digunakan dokumen.');
        }
        Database::connection()->prepare('UPDATE categories SET deleted_at = :deleted_at WHERE id = :id')
            ->execute(['deleted_at' => date('Y-m-d H:i:s'), 'id' => $id]);
    }
}
