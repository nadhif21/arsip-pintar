<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Core\Auth;
use App\Core\Database;

final class AuditService
{
    public static function log(string $action, ?string $entityType = null, ?int $entityId = null, array $details = []): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details_json, ip_address, created_at)
             VALUES (:user_id, :action, :entity_type, :entity_id, :details_json, :ip_address, :created_at)'
        );
        $statement->execute([
            'user_id' => Auth::id(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'details_json' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
