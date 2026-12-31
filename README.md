# Arsip Pintar

Intelligent Document Management System (IDMS) untuk pengelolaan arsip digital, OCR, pencarian, dan asisten AI.

## Teknologi

- PHP native 8.2+
- Arsitektur modular MVC-inspired
- PDO + MySQL
- HTML5, CSS3, JavaScript modular
- Gemini Flash di sisi server
- Tesseract OCR dengan fallback peramban
- PDF.js untuk pratinjau PDF
- Antrian MySQL + cron CLI

## Kebutuhan sistem

- PHP >= 8.2
- MySQL / MariaDB
- Composer
- Ekstensi: `pdo_mysql`, `mbstring`, `json`, `openssl`, `fileinfo`
- Apache `mod_rewrite` atau PHP built-in server

Opsional tetapi dipakai di lingkungan lokal saat ini:
- Tesseract OCR
- `GEMINI_API_KEY` di `.env`

## Instalasi

Salin `.env.example` menjadi `.env`, lalu isi database, `APP_URL`, dan `GEMINI_API_KEY`.

```bash
composer dump-autoload
php scripts/install.php
php scripts/seed.php
php scripts/health-check.php
```

Document root harus mengarah ke folder `public/`.

Akun bootstrap dibuat oleh seeder. Ganti kata sandi default sebelum dipakai di hosting.

## Perintah berguna

```bash
php scripts/migrate.php
php scripts/seed.php
php scripts/health-check.php
php cron/process-queue.php
php cron/backup.php
```

## Keamanan

- Secret hanya di `.env`
- Dokumen disimpan di `storage/` dan tidak dilayani sebagai file statis
- Unduhan melalui controller berwenang
- Query memakai prepared statement
- Form state-changing dilindungi CSRF
- Permission diperiksa di backend

Jangan unggah `.env`, `storage/` berisi dokumen, atau cadangan lokal ke repositori.
