-- Fondasi antrian untuk cron di shared hosting.
-- Tabel fitur lain akan ditambahkan melalui migrasi modul masing-masing.

CREATE TABLE IF NOT EXISTS jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(64) NOT NULL DEFAULT 'default',
    job_class VARCHAR(191) NOT NULL,
    payload LONGTEXT NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
    reserved_at DATETIME NULL,
    available_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    INDEX jobs_queue_available_index (queue, reserved_at, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS failed_jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(64) NOT NULL,
    job_class VARCHAR(191) NOT NULL,
    payload LONGTEXT NOT NULL,
    error TEXT NOT NULL,
    failed_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
