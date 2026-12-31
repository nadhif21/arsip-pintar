ALTER TABLE documents
    ADD COLUMN processing_status VARCHAR(32) NOT NULL DEFAULT 'uploaded' AFTER ai_status,
    ADD COLUMN processing_message VARCHAR(255) NULL AFTER processing_status,
    ADD COLUMN needs_review TINYINT(1) NOT NULL DEFAULT 0 AFTER processing_message,
    ADD COLUMN document_type VARCHAR(64) NULL AFTER needs_review,
    ADD COLUMN issuer VARCHAR(191) NULL AFTER document_type,
    ADD COLUMN archive_year SMALLINT UNSIGNED NULL AFTER issuer,
    ADD COLUMN confidentiality VARCHAR(32) NULL AFTER archive_year,
    ADD COLUMN text_kind VARCHAR(16) NULL AFTER confidentiality,
    ADD COLUMN metadata_manual_json TEXT NULL AFTER text_kind,
    ADD COLUMN duplicate_of_id BIGINT UNSIGNED NULL AFTER metadata_manual_json,
    ADD KEY documents_processing_index (processing_status),
    ADD KEY documents_checksum_index (checksum_sha256),
    ADD KEY documents_type_index (document_type),
    ADD CONSTRAINT fk_documents_duplicate FOREIGN KEY (duplicate_of_id) REFERENCES documents(id) ON DELETE SET NULL;

ALTER TABLE document_metadata
    ADD COLUMN confidence DECIMAL(5,2) NULL AFTER verified,
    ADD COLUMN source_page INT UNSIGNED NULL AFTER confidence,
    ADD COLUMN origin ENUM('found','inferred','missing','user') NOT NULL DEFAULT 'user' AFTER source_page,
    ADD COLUMN is_manual TINYINT(1) NOT NULL DEFAULT 0 AFTER origin;

CREATE TABLE IF NOT EXISTS document_pages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    version_id BIGINT UNSIGNED NULL,
    page_number INT UNSIGNED NOT NULL,
    source ENUM('native','ocr','office','system') NOT NULL DEFAULT 'native',
    text LONGTEXT NULL,
    confidence DECIMAL(5,2) NULL,
    quality_notes VARCHAR(255) NULL,
    char_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY document_pages_unique (document_id, page_number),
    KEY document_pages_document_index (document_id),
    CONSTRAINT fk_document_pages_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_pages_version FOREIGN KEY (version_id) REFERENCES document_versions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_processing (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'uploaded',
    current_stage VARCHAR(32) NOT NULL DEFAULT 'uploaded',
    message VARCHAR(255) NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    started_at DATETIME NULL,
    completed_at DATETIME NULL,
    error_message VARCHAR(500) NULL,
    result_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY document_processing_document_unique (document_id),
    KEY document_processing_status_index (status),
    CONSTRAINT fk_document_processing_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_processing_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    stage VARCHAR(32) NOT NULL,
    status VARCHAR(32) NOT NULL,
    message VARCHAR(255) NULL,
    attempt INT UNSIGNED NOT NULL DEFAULT 1,
    started_at DATETIME NULL,
    completed_at DATETIME NULL,
    error_message VARCHAR(500) NULL,
    result_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    KEY document_processing_logs_document_index (document_id, stage),
    CONSTRAINT fk_document_processing_logs_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE ai_conversations
    ADD COLUMN summary TEXT NULL AFTER title;

ALTER TABLE ai_messages
    ADD COLUMN status VARCHAR(32) NOT NULL DEFAULT 'complete' AFTER content,
    ADD COLUMN feedback VARCHAR(16) NULL AFTER status;

ALTER TABLE jobs
    ADD COLUMN cancelled_at DATETIME NULL AFTER completed_at;
