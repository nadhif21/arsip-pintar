<?php

declare(strict_types=1);

namespace App\Services\Retention;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Exceptions\HttpException;
use App\Services\Audit\AuditService;
use App\Services\Notification\NotificationService;

final class RetentionService implements RetentionServiceInterface
{
    public function dueForReview(): array
    {
        return Database::connection()->query(
            'SELECT r.*, d.title, d.document_number, p.name AS policy_name
             FROM retention_records r
             INNER JOIN documents d ON d.id = r.document_id
             INNER JOIN retention_policies p ON p.id = r.policy_id
             WHERE r.status IN (\'active\',\'expiring\') AND r.expires_at IS NOT NULL AND r.expires_at <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
             ORDER BY r.expires_at ASC'
        )->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function policies(): array
    {
        return Database::connection()->query('SELECT * FROM retention_policies ORDER BY id ASC')->fetchAll();
    }

    public function savePolicy(?int $id, array $data): void
    {
        if ($id === null) {
            Database::connection()->prepare(
                'INSERT INTO retention_policies (name, description, period_days, action_on_expiry, is_active, created_at, updated_at)
                 VALUES (:name, :description, :period_days, :action_on_expiry, 1, :created_at, :updated_at)'
            )->execute([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'period_days' => (int) $data['period_days'],
                'action_on_expiry' => $data['action_on_expiry'] ?? 'review',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            return;
        }
        Database::connection()->prepare(
            'UPDATE retention_policies SET name = :name, description = :description, period_days = :period_days, action_on_expiry = :action_on_expiry, updated_at = :updated_at WHERE id = :id'
        )->execute([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'period_days' => (int) $data['period_days'],
            'action_on_expiry' => $data['action_on_expiry'] ?? 'review',
            'updated_at' => date('Y-m-d H:i:s'),
            'id' => $id,
        ]);
    }

    public function assign(int $documentId, int $policyId): void
    {
        $policy = Database::connection()->prepare('SELECT * FROM retention_policies WHERE id = :id');
        $policy->execute(['id' => $policyId]);
        $row = $policy->fetch();
        if ($row === false) {
            throw new HttpException(404, 'Kebijakan retensi tidak ditemukan.');
        }
        $expires = date('Y-m-d', strtotime('+' . (int) $row['period_days'] . ' days'));
        Database::connection()->prepare(
            'INSERT INTO retention_records (document_id, policy_id, status, expires_at, created_at, updated_at)
             VALUES (:document_id, :policy_id, \'active\', :expires_at, :created_at, :updated_at)'
        )->execute([
            'document_id' => $documentId,
            'policy_id' => $policyId,
            'expires_at' => $expires,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        Database::connection()->prepare('UPDATE documents SET retention_policy_id = :policy_id, retention_expires_at = :expires WHERE id = :id')
            ->execute(['policy_id' => $policyId, 'expires' => $expires, 'id' => $documentId]);
    }

    public function setLegalHold(int $documentId, bool $hold): void
    {
        Database::connection()->prepare('UPDATE documents SET legal_hold = :legal_hold, updated_at = :updated_at WHERE id = :id')
            ->execute(['legal_hold' => $hold ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s'), 'id' => $documentId]);
        Database::connection()->prepare('UPDATE retention_records SET status = :status, updated_at = :updated_at WHERE document_id = :document_id')
            ->execute(['status' => $hold ? 'legal_hold' : 'active', 'updated_at' => date('Y-m-d H:i:s'), 'document_id' => $documentId]);
        AuditService::log('retention.legal_hold', 'document', $documentId, ['hold' => $hold]);
    }

    public function proposeDisposal(int $documentId, string $reason): void
    {
        $doc = Database::connection()->prepare('SELECT legal_hold FROM documents WHERE id = :id');
        $doc->execute(['id' => $documentId]);
        if ((int) $doc->fetchColumn() === 1) {
            throw new HttpException(423, 'Dokumen dalam legal hold tidak dapat diusulkan untuk pemusnahan.');
        }
        Database::connection()->prepare(
            'INSERT INTO disposal_proposals (document_id, proposed_by, status, reason, created_at)
             VALUES (:document_id, :proposed_by, \'pending\', :reason, :created_at)'
        )->execute([
            'document_id' => $documentId,
            'proposed_by' => Auth::id(),
            'reason' => $reason,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        AuditService::log('retention.propose', 'document', $documentId);
    }

    public function reviewProposal(int $proposalId, string $decision): void
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new HttpException(422, 'Keputusan tidak valid.');
        }
        $statement = Database::connection()->prepare('SELECT * FROM disposal_proposals WHERE id = :id');
        $statement->execute(['id' => $proposalId]);
        $proposal = $statement->fetch();
        if ($proposal === false) {
            throw new HttpException(404, 'Usulan tidak ditemukan.');
        }
        Database::connection()->prepare(
            'UPDATE disposal_proposals SET status = :status, reviewed_by = :reviewed_by, reviewed_at = :reviewed_at WHERE id = :id'
        )->execute([
            'status' => $decision,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => date('Y-m-d H:i:s'),
            'id' => $proposalId,
        ]);
        if ($decision === 'approved') {
            Database::connection()->prepare('UPDATE documents SET status = \'trash\', trashed_at = :trashed_at WHERE id = :id')
                ->execute(['trashed_at' => date('Y-m-d H:i:s'), 'id' => $proposal['document_id']]);
            Database::connection()->prepare('UPDATE retention_records SET status = \'disposed\', updated_at = :updated_at WHERE document_id = :document_id')
                ->execute(['updated_at' => date('Y-m-d H:i:s'), 'document_id' => $proposal['document_id']]);
        }
        NotificationService::send((int) $proposal['proposed_by'], 'retention', 'Usulan pemusnahan ' . $decision, null, '/retention');
    }

    public function checkDue(): int
    {
        $updated = Database::connection()->exec(
            'UPDATE retention_records SET status = \'expiring\', updated_at = NOW()
             WHERE status = \'active\' AND expires_at IS NOT NULL AND expires_at <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)'
        );

        return (int) $updated;
    }
}
