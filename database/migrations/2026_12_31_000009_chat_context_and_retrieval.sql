ALTER TABLE ai_conversations
    ADD COLUMN context_mode VARCHAR(16) NOT NULL DEFAULT 'archive' AFTER summary,
    ADD COLUMN active_document_id BIGINT UNSIGNED NULL AFTER context_mode,
    ADD KEY ai_conversations_active_document_index (active_document_id);

ALTER TABLE document_pages
    ADD FULLTEXT KEY document_pages_text_fulltext (text);

CREATE TABLE IF NOT EXISTS chat_retrieval_cache (
    cache_key CHAR(64) NOT NULL PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    payload_json LONGTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    KEY chat_retrieval_cache_user_index (user_id),
    KEY chat_retrieval_cache_expires_index (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
