CREATE TABLE IF NOT EXISTS ocr_results (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    version_id BIGINT UNSIGNED NULL,
    engine VARCHAR(32) NOT NULL,
    language VARCHAR(32) NOT NULL,
    status ENUM('queued','processing','done','failed','verified') NOT NULL DEFAULT 'queued',
    page_count INT UNSIGNED NULL,
    confidence DECIMAL(5,2) NULL,
    raw_text LONGTEXT NULL,
    corrected_text LONGTEXT NULL,
    verified_by BIGINT UNSIGNED NULL,
    verified_at DATETIME NULL,
    error_message VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY ocr_results_document_index (document_id),
    CONSTRAINT fk_ocr_results_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_ocr_results_version FOREIGN KEY (version_id) REFERENCES document_versions(id) ON DELETE SET NULL,
    CONSTRAINT fk_ocr_results_verifier FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ocr_pages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ocr_result_id BIGINT UNSIGNED NOT NULL,
    page_number INT UNSIGNED NOT NULL,
    text LONGTEXT NULL,
    confidence DECIMAL(5,2) NULL,
    UNIQUE KEY ocr_pages_unique (ocr_result_id, page_number),
    CONSTRAINT fk_ocr_pages_result FOREIGN KEY (ocr_result_id) REFERENCES ocr_results(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_analysis_results (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    model VARCHAR(64) NOT NULL,
    status ENUM('queued','processing','done','failed','reviewed') NOT NULL DEFAULT 'queued',
    classification VARCHAR(191) NULL,
    suggested_title VARCHAR(255) NULL,
    summary TEXT NULL,
    entities_json LONGTEXT NULL,
    keywords_json LONGTEXT NULL,
    dates_json LONGTEXT NULL,
    numbers_json LONGTEXT NULL,
    structured_json LONGTEXT NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    error_message VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY ai_analysis_document_index (document_id),
    CONSTRAINT fk_ai_analysis_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_analysis_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_usage_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    document_id BIGINT UNSIGNED NULL,
    feature VARCHAR(64) NOT NULL,
    model VARCHAR(64) NOT NULL,
    input_chars INT UNSIGNED NOT NULL DEFAULT 0,
    output_chars INT UNSIGNED NOT NULL DEFAULT 0,
    success TINYINT(1) NOT NULL DEFAULT 0,
    error_message VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    KEY ai_usage_created_index (created_at),
    CONSTRAINT fk_ai_usage_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_ai_usage_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_conversations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(191) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    deleted_at DATETIME NULL,
    KEY ai_conversations_user_index (user_id),
    CONSTRAINT fk_ai_conversations_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_messages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id BIGINT UNSIGNED NOT NULL,
    role ENUM('user','assistant','system') NOT NULL,
    content LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    KEY ai_messages_conversation_index (conversation_id),
    CONSTRAINT fk_ai_messages_conversation FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_message_sources (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_id BIGINT UNSIGNED NOT NULL,
    document_id BIGINT UNSIGNED NOT NULL,
    page_number INT UNSIGNED NULL,
    excerpt TEXT NULL,
    score DECIMAL(8,4) NULL,
    CONSTRAINT fk_ai_message_sources_message FOREIGN KEY (message_id) REFERENCES ai_messages(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_message_sources_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_conversation_documents (
    conversation_id BIGINT UNSIGNED NOT NULL,
    document_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (conversation_id, document_id),
    CONSTRAINT fk_ai_conversation_documents_conversation FOREIGN KEY (conversation_id) REFERENCES ai_conversations(id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_conversation_documents_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_embeddings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    document_id BIGINT UNSIGNED NOT NULL,
    chunk_index INT UNSIGNED NOT NULL DEFAULT 0,
    model VARCHAR(64) NOT NULL,
    content TEXT NOT NULL,
    embedding_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY document_embeddings_unique (document_id, chunk_index, model),
    CONSTRAINT fk_document_embeddings_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS search_histories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    query VARCHAR(255) NOT NULL,
    filters_json TEXT NULL,
    created_at DATETIME NOT NULL,
    KEY search_histories_user_index (user_id),
    CONSTRAINT fk_search_histories_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS saved_searches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(191) NOT NULL,
    query VARCHAR(255) NOT NULL,
    filters_json TEXT NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_saved_searches_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
