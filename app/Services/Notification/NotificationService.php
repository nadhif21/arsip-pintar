<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Core\Database;

final class NotificationService
{
    public static function send(int $userId, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        if ($userId <= 0) {
            return;
        }
        $statement = Database::connection()->prepare(
            'INSERT INTO notifications (user_id, type, title, body, link, created_at)
             VALUES (:user_id, :type, :title, :body, :link, :created_at)'
        );
        $statement->execute([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public static function latest(int $userId, int $limit = 20): array
    {
        $limit = max(1, min($limit, 50));
        $statement = Database::connection()->prepare(
            "SELECT * FROM notifications WHERE user_id = :user_id ORDER BY id DESC LIMIT {$limit}"
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }

    public static function unreadCount(int $userId): int
    {
        $statement = Database::connection()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND read_at IS NULL'
        );
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    public static function markRead(int $userId, int $id): void
    {
        $statement = Database::connection()->prepare(
            'UPDATE notifications SET read_at = :read_at WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute([
            'read_at' => date('Y-m-d H:i:s'),
            'id' => $id,
            'user_id' => $userId,
        ]);
    }
}
