CREATE TABLE IF NOT EXISTS documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL,
    folder_id BIGINT UNSIGNED NULL,
    category_id BIGINT UNSIGNED NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NULL,
    current_version_id BIGINT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    document_number VARCHAR(64) NOT NULL,
    description TEXT NULL,
    document_date DATE NULL,
    status ENUM('draft','active','archived','trash') NOT NULL DEFAULT 'active',
    visibility ENUM('private','department','internal') NOT NULL DEFAULT 'internal',
    mime_type VARCHAR(127) NOT NULL,
    extension VARCHAR(16) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    checksum_sha256 CHAR(64) NULL,
    page_count INT UNSIGNED NULL,
    language VARCHAR(16) NULL,
    ocr_status ENUM('none','queued','processing','done','failed','verified') NOT NULL DEFAULT 'none',
    ai_status ENUM('none','queued','processing','done','failed','reviewed') NOT NULL DEFAULT 'none',
    is_favorite TINYINT(1) NOT NULL DEFAULT 0,
    legal_hold TINYINT(1) NOT NULL DEFAULT 0,
    retention_policy_id BIGINT UNSIGNED NULL,
    retention_expires_at DATE NULL,
    archived_at DATETIME NULL,
    trashed_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    deleted_at DATETIME NULL,
    UNIQUE KEY documents_uuid_unique (uuid),
    UNIQUE KEY documents_number_unique (document_number),
    KEY documents_folder_index (folder_id),
    KEY documents_category_index (category_id),
    KEY documents_owner_index (owner_id),
    KEY documents_status_index (status),
    KEY documents_ocr_index (ocr_status),
    KEY documents_ai_index (ai_status),
    CONSTRAINT fk_documents_folder FOREIGN KEY (folder_id) REFERENCES folders(id) ON DELETE SET NULL,
    CONSTRAINT fk_documents_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_documents_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_documents_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    label VARCHAR(32) NOT NULL,
    original_disk_path VARCHAR(500) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(127) NOT NULL,
    extension VARCHAR(16) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    checksum_sha256 CHAR(64) NOT NULL,
    revision_notes TEXT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY document_versions_unique (document_id, version_number),
    CONSTRAINT fk_document_versions_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_versions_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_metadata (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    meta_key VARCHAR(64) NOT NULL,
    meta_value TEXT NULL,
    source ENUM('user','ocr','ai','system') NOT NULL DEFAULT 'user',
    verified TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY document_metadata_unique (document_id, meta_key),
    CONSTRAINT fk_document_metadata_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_tags (
    document_id BIGINT UNSIGNED NOT NULL,
    tag_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (document_id, tag_id),
    CONSTRAINT fk_document_tags_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_tags_tag FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_shares (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    shared_with_user_id BIGINT UNSIGNED NULL,
    shared_with_role_id BIGINT UNSIGNED NULL,
    can_download TINYINT(1) NOT NULL DEFAULT 1,
    expires_at DATETIME NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    KEY document_shares_document_index (document_id),
    CONSTRAINT fk_document_shares_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_shares_user FOREIGN KEY (shared_with_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_shares_role FOREIGN KEY (shared_with_role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_shares_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_access_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(32) NOT NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL,
    KEY document_access_logs_document_index (document_id),
    KEY document_access_logs_created_index (created_at),
    CONSTRAINT fk_document_access_logs_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_document_access_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_search_index (
    document_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    document_number VARCHAR(64) NOT NULL,
    filename VARCHAR(255) NOT NULL,
    body LONGTEXT NULL,
    updated_at DATETIME NOT NULL,
    FULLTEXT KEY document_search_fulltext (title, document_number, filename, body),
    CONSTRAINT fk_document_search_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
