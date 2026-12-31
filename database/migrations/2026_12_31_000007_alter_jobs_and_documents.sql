ALTER TABLE jobs
    ADD COLUMN status VARCHAR(32) NOT NULL DEFAULT 'pending' AFTER max_attempts,
    ADD COLUMN error_message TEXT NULL AFTER status,
    ADD COLUMN started_at DATETIME NULL AFTER reserved_at,
    ADD COLUMN completed_at DATETIME NULL AFTER started_at;

ALTER TABLE documents
    ADD CONSTRAINT fk_documents_retention_policy FOREIGN KEY (retention_policy_id) REFERENCES retention_policies(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_documents_current_version FOREIGN KEY (current_version_id) REFERENCES document_versions(id) ON DELETE SET NULL;
