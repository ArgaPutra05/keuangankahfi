<?php
/**
 * Konfigurasi Koneksi Database PDO (XAMPP MySQL & Supabase PostgreSQL)
 * Sistem Keuangan & Operasional Kahfi Konveksi
 */

declare(strict_types=1);

$databaseUrl = getenv('DATABASE_URL') ?: (getenv('POSTGRES_URL') ?: (getenv('SUPABASE_DB_URL') ?: ''));
$envDriver = getenv('DB_DRIVER') ?: '';

if ($databaseUrl !== '' && str_starts_with($databaseUrl, 'postgres')) {
    $parsed = parse_url($databaseUrl);
    define('DB_DRIVER', 'pgsql');
    define('DB_HOST', $parsed['host'] ?? '127.0.0.1');
    define('DB_PORT', (string)($parsed['port'] ?? '5432'));
    define('DB_NAME', ltrim($parsed['path'] ?? '/postgres', '/'));
    define('DB_USER', urldecode($parsed['user'] ?? 'postgres'));
    define('DB_PASS', urldecode($parsed['pass'] ?? ''));
    define('DB_SSLMODE', 'require');
} else {
    define('DB_DRIVER', $envDriver === 'pgsql' ? 'pgsql' : 'mysql');
    define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
    define('DB_PORT', getenv('DB_PORT') ?: (DB_DRIVER === 'pgsql' ? '5432' : '3306'));
    define('DB_NAME', getenv('DB_NAME') ?: (DB_DRIVER === 'pgsql' ? 'postgres' : 'kahfi_keuangan'));
    define('DB_USER', getenv('DB_USER') ?: (DB_DRIVER === 'pgsql' ? 'postgres' : 'root'));
    define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
    define('DB_SSLMODE', getenv('DB_SSLMODE') ?: 'require');
}
define('DB_CHARSET', 'utf8mb4');

function db_is_pgsql(): bool
{
    return DB_DRIVER === 'pgsql';
}

/**
 * Mengembalikan instance PDO singleton dengan mode error exception
 * dan prepared statement native.
 */
function get_pdo(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (db_is_pgsql()) {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_SSLMODE
        );
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        // Pada deployment serverless (Vercel + PostgreSQL), lewati 9 query migrasi otomatis per request
        // agar waktu loading cepat. Set APP_AUTO_MIGRATE=1 jika perlu menjalankan migrasi otomatis.
        if (!db_is_pgsql() || getenv('APP_AUTO_MIGRATE') === '1') {
            ensure_addon_schema($pdo);
        }
    } catch (PDOException $e) {
        // Jika database MySQL lokal belum ada (1049), buat otomatis dari sql/kahfi_keuangan.sql
        if (!db_is_pgsql() && (str_contains($e->getMessage(), '[1049]') || str_contains($e->getMessage(), 'Unknown database'))) {
            try {
                $initDsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
                $initPdo = new PDO($initDsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => true,
                ]);
                $sqlFile = __DIR__ . '/../sql/kahfi_keuangan.sql';
                if (!file_exists($sqlFile)) {
                    throw new RuntimeException('File sql/kahfi_keuangan.sql tidak ditemukan.');
                }
                $sql = file_get_contents($sqlFile);
                if ($sql === false) {
                    throw new RuntimeException('Gagal membaca file sql/kahfi_keuangan.sql.');
                }
                $initPdo->exec($sql);
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                ensure_addon_schema($pdo);
                return $pdo;
            } catch (Throwable $initErr) {
                http_response_code(500);
                die(
                    'Gagal membuat database "kahfi_keuangan" otomatis.<br><small>Detail: '
                    . htmlspecialchars($initErr->getMessage(), ENT_QUOTES, 'UTF-8')
                    . '</small>'
                );
            }
        }

        http_response_code(500);
        die(
            'Koneksi database gagal. Pastikan konfigurasi database (XAMPP MySQL atau Supabase PostgreSQL) sudah benar.<br><small>Detail: '
            . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
            . '</small>'
        );
    }

    return $pdo;
}

/**
 * Migrasi skema tambahan secara idempoten untuk database eksisting.
 */
function ensure_addon_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    if (db_is_pgsql()) {
        $pdo->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS institution_name VARCHAR(150) DEFAULT NULL");
        $pdo->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS dp_date DATE DEFAULT NULL");
        $pdo->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS settlement_date DATE DEFAULT NULL");
        $pdo->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS settled_amount NUMERIC(14,2) NOT NULL DEFAULT 0.00");
        $pdo->exec("ALTER TABLE invoices ADD COLUMN IF NOT EXISTS reject_note TEXT DEFAULT NULL");
        $pdo->exec("ALTER TABLE invoice_items ADD COLUMN IF NOT EXISTS size_prices_json TEXT DEFAULT NULL");
        $pdo->exec("ALTER TABLE journal_entries ADD COLUMN IF NOT EXISTS receipt_image TEXT DEFAULT NULL");
        $pdo->exec("ALTER TABLE journal_entries ADD COLUMN IF NOT EXISTS is_non_cash SMALLINT NOT NULL DEFAULT 0");
        $pdo->exec("ALTER TABLE journal_entries ADD COLUMN IF NOT EXISTS is_correction SMALLINT NOT NULL DEFAULT 0");
        $pdo->exec("UPDATE accounts SET type = 'expense', normal_balance = 'debit' WHERE name IN ('CASHBACK', 'POIN') AND type <> 'expense'");
        $pdo->exec("INSERT INTO accounts (code, name, type, normal_balance, fiscal_year, is_active) VALUES ('604', 'Biaya Produksi Lanyard', 'expense', 'debit', 2026, 1) ON CONFLICT (code) DO NOTHING");
        return;
    }

    $cols = [
        'institution_name' => "ALTER TABLE `invoices` ADD COLUMN `institution_name` VARCHAR(150) DEFAULT NULL AFTER `customer_name`",
        'dp_date'          => "ALTER TABLE `invoices` ADD COLUMN `dp_date` DATE DEFAULT NULL AFTER `remaining_amount`",
        'settlement_date'  => "ALTER TABLE `invoices` ADD COLUMN `settlement_date` DATE DEFAULT NULL AFTER `dp_date`",
        'settled_amount'   => "ALTER TABLE `invoices` ADD COLUMN `settled_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `settlement_date`",
        'reject_note'      => "ALTER TABLE `invoices` ADD COLUMN `reject_note` TEXT DEFAULT NULL AFTER `settled_amount`",
    ];

    $stmtCol = $pdo->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices' AND COLUMN_NAME = :col"
    );
    foreach ($cols as $colName => $alterSql) {
        $stmtCol->execute([':col' => $colName]);
        if ((int)$stmtCol->fetchColumn() === 0) {
            $pdo->exec($alterSql);
        }
    }

    $journalCols = [
        'receipt_image' => "ALTER TABLE `journal_entries` ADD COLUMN `receipt_image` LONGTEXT DEFAULT NULL AFTER `payment_method`",
        'is_non_cash'   => "ALTER TABLE `journal_entries` ADD COLUMN `is_non_cash` TINYINT(1) NOT NULL DEFAULT 0 AFTER `receipt_image`",
        'is_correction' => "ALTER TABLE `journal_entries` ADD COLUMN `is_correction` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_non_cash`",
    ];
    $stmtJCol = $pdo->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'journal_entries' AND COLUMN_NAME = :col"
    );
    foreach ($journalCols as $colName => $alterSql) {
        $stmtJCol->execute([':col' => $colName]);
        if ((int)$stmtJCol->fetchColumn() === 0) {
            $pdo->exec($alterSql);
        }
    }

    $stmtItemCol = $pdo->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoice_items' AND COLUMN_NAME = 'size_prices_json'"
    );
    $stmtItemCol->execute();
    if ((int)$stmtItemCol->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `invoice_items` ADD COLUMN `size_prices_json` TEXT DEFAULT NULL AFTER `unit_price`");
    }

    $pdo->exec("UPDATE `accounts` SET `type` = 'expense', `normal_balance` = 'debit' WHERE `name` IN ('CASHBACK', 'POIN') AND `type` <> 'expense'");
    $pdo->exec("INSERT INTO `accounts` (`code`, `name`, `type`, `normal_balance`, `fiscal_year`, `is_active`) VALUES ('604', 'Biaya Produksi Lanyard', 'expense', 'debit', 2026, 1) ON DUPLICATE KEY UPDATE `is_active` = 1");

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `order_hpp_costs` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `invoice_id` INT UNSIGNED NOT NULL,
            `belanja_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `jahit_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `bordir_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `jersey_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
            `notes` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_order_hpp_invoice` (`invoice_id`),
            CONSTRAINT `fk_order_hpp_invoice`
                FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `audit_logs` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `actor_name` VARCHAR(100) NOT NULL DEFAULT 'Admin',
            `action` VARCHAR(80) NOT NULL,
            `entity_type` VARCHAR(60) NOT NULL,
            `entity_id` INT UNSIGNED DEFAULT NULL,
            `old_values` LONGTEXT DEFAULT NULL,
            `new_values` LONGTEXT DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_audit_entity` (`entity_type`, `entity_id`),
            KEY `idx_audit_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}
