-- ============================================================================
-- Sistem Keuangan & Operasional Kahfi Konveksi
-- Database: kahfi_keuangan (MySQL 5.7+ / MariaDB 10.4+ XAMPP)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `kahfi_keuangan`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `kahfi_keuangan`;

-- ----------------------------------------------------------------------------
-- 1. Tabel Master Akun / Rekening (Rek) - TAHUN 2026
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `accounts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `type` ENUM('asset','liability','equity','revenue','expense') NOT NULL,
  `normal_balance` ENUM('debit','credit') NOT NULL,
  `fiscal_year` SMALLINT UNSIGNED NOT NULL DEFAULT 2026,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_accounts_code` (`code`),
  UNIQUE KEY `uq_accounts_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel Nota / Invoice
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_no` VARCHAR(32) NOT NULL,
  `invoice_date` DATE NOT NULL,
  `due_date` DATE DEFAULT NULL,
  `customer_name` VARCHAR(150) NOT NULL,
  `institution_name` VARCHAR(150) DEFAULT NULL,
  `customer_phone` VARCHAR(40) DEFAULT NULL,
  `customer_address` TEXT DEFAULT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT 'Penjualan',
  `notes` TEXT DEFAULT NULL,
  `subtotal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `discount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `grand_total` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `remaining_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `dp_date` DATE DEFAULT NULL,
  `settlement_date` DATE DEFAULT NULL,
  `settled_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `reject_note` TEXT DEFAULT NULL,
  `status` ENUM('DP','Cicilan','Lunas') NOT NULL DEFAULT 'DP',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoices_no` (`invoice_no`),
  KEY `idx_invoices_date` (`invoice_date`),
  KEY `idx_invoices_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel Detail Item Nota (Ukuran S - XXXXL)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id` INT UNSIGNED NOT NULL,
  `product_name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT 'Penjualan',
  `material_note` VARCHAR(150) DEFAULT NULL,
  `qty_s` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_m` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_l` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_xl` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_xxl` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_xxxl` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_xxxxl` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `unit_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `size_prices_json` TEXT DEFAULT NULL,
  `line_total` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_items_invoice` (`invoice_id`),
  CONSTRAINT `fk_invoice_items_invoice`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel Pembayaran Nota (DP, Cicilan, Pelunasan)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `invoice_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id` INT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `payment_method` VARCHAR(50) NOT NULL DEFAULT 'Transfer Bank',
  `payment_type` ENUM('DP','Cicilan','Pelunasan') NOT NULL DEFAULT 'DP',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_invoice_payments_invoice` (`invoice_id`),
  KEY `idx_invoice_payments_date` (`payment_date`),
  CONSTRAINT `fk_invoice_payments_invoice`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel Buku Kas / Jurnal Umum
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `journal_entries` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entry_date` DATE NOT NULL,
  `ref_no` VARCHAR(40) DEFAULT NULL,
  `invoice_id` INT UNSIGNED DEFAULT NULL,
  `account_id` INT UNSIGNED NOT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT 'Operasional & Umum',
  `description` VARCHAR(255) NOT NULL,
  `debit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `credit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(50) NOT NULL DEFAULT 'Tunai',
  `receipt_image` LONGTEXT DEFAULT NULL,
  `is_non_cash` TINYINT(1) NOT NULL DEFAULT 0,
  `is_correction` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_journal_date` (`entry_date`),
  KEY `idx_journal_account` (`account_id`),
  KEY `idx_journal_invoice` (`invoice_id`),
  CONSTRAINT `fk_journal_account`
    FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_journal_invoice`
    FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabel HPP Produksi per Pesanan / Invoice
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_hpp_costs` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabel Audit Log (User, Aksi, Waktu, Nilai Lama & Baru)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Seed Master Akun / Rekening (Rek) - TAHUN 2026
-- ----------------------------------------------------------------------------
INSERT INTO `accounts` (`code`, `name`, `type`, `normal_balance`, `fiscal_year`, `is_active`) VALUES
  ('301', 'Modal', 'equity', 'credit', 2026, 1),
  ('401', 'Penjualan', 'revenue', 'credit', 2026, 1),
  ('102', 'Piutang', 'asset', 'debit', 2026, 1),
  ('201', 'Hutang', 'liability', 'credit', 2026, 1),
  ('402', 'Pendapatan Lain - Lain', 'revenue', 'credit', 2026, 1),
  ('403', 'CASHBACK', 'expense', 'debit', 2026, 1),
  ('404', 'POIN', 'expense', 'debit', 2026, 1),
  ('501', 'Biaya Gaji', 'expense', 'debit', 2026, 1),
  ('502', 'Biaya Wifi', 'expense', 'debit', 2026, 1),
  ('503', 'Biaya Listrik', 'expense', 'debit', 2026, 1),
  ('504', 'Biaya Admin', 'expense', 'debit', 2026, 1),
  ('505', 'Biaya Iklan', 'expense', 'debit', 2026, 1),
  ('506', 'Biaya Operasional', 'expense', 'debit', 2026, 1),
  ('507', 'Biaya Marketing', 'expense', 'debit', 2026, 1),
  ('508', 'Biaya Belanja', 'expense', 'debit', 2026, 1),
  ('509', 'Biaya Lain - Lain', 'expense', 'debit', 2026, 1),
  ('510', 'Biaya Media', 'expense', 'debit', 2026, 1),
  ('511', 'Rapat Koordinasi', 'expense', 'debit', 2026, 1),
  ('512', 'Infaq / Sponsorship / Donatur', 'expense', 'debit', 2026, 1),
  ('601', 'Biaya Produksi Jahit', 'expense', 'debit', 2026, 1),
  ('602', 'Biaya Produksi Bordir', 'expense', 'debit', 2026, 1),
  ('603', 'Biaya Produksi Sablon / Jersey / Kaos / Cetak Batik', 'expense', 'debit', 2026, 1),
  ('604', 'Biaya Produksi Lanyard', 'expense', 'debit', 2026, 1)
ON DUPLICATE KEY UPDATE
  `type` = VALUES(`type`),
  `normal_balance` = VALUES(`normal_balance`),
  `fiscal_year` = VALUES(`fiscal_year`),
  `is_active` = VALUES(`is_active`);
