-- ============================================================================
-- Sistem Keuangan & Operasional Kahfi Konveksi
-- Database: PostgreSQL (Supabase.com)
-- Jalankan isi file ini di Supabase -> SQL Editor -> Run
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Tabel Master Akun / Rekening (Rek) - TAHUN 2026
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS accounts (
  id SERIAL PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL UNIQUE,
  type VARCHAR(20) NOT NULL CHECK (type IN ('asset','liability','equity','revenue','expense')),
  normal_balance VARCHAR(10) NOT NULL CHECK (normal_balance IN ('debit','credit')),
  fiscal_year SMALLINT NOT NULL DEFAULT 2026,
  is_active SMALLINT NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ----------------------------------------------------------------------------
-- 2. Tabel Nota / Invoice
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS invoices (
  id SERIAL PRIMARY KEY,
  invoice_no VARCHAR(32) NOT NULL UNIQUE,
  invoice_date DATE NOT NULL,
  due_date DATE DEFAULT NULL,
  customer_name VARCHAR(150) NOT NULL,
  institution_name VARCHAR(150) DEFAULT NULL,
  customer_phone VARCHAR(40) DEFAULT NULL,
  customer_address TEXT DEFAULT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Penjualan',
  notes TEXT DEFAULT NULL,
  subtotal NUMERIC(15,2) NOT NULL DEFAULT 0.00,
  discount NUMERIC(15,2) NOT NULL DEFAULT 0.00,
  grand_total NUMERIC(15,2) NOT NULL DEFAULT 0.00,
  paid_amount NUMERIC(15,2) NOT NULL DEFAULT 0.00,
  remaining_amount NUMERIC(15,2) NOT NULL DEFAULT 0.00,
  dp_date DATE DEFAULT NULL,
  settlement_date DATE DEFAULT NULL,
  settled_amount NUMERIC(14,2) NOT NULL DEFAULT 0.00,
  reject_note TEXT DEFAULT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'DP' CHECK (status IN ('DP','Cicilan','Lunas')),
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_invoices_date ON invoices (invoice_date);
CREATE INDEX IF NOT EXISTS idx_invoices_status ON invoices (status);

-- ----------------------------------------------------------------------------
-- 3. Tabel Detail Item Nota (Ukuran S - XXXXL)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS invoice_items (
  id SERIAL PRIMARY KEY,
  invoice_id INTEGER NOT NULL REFERENCES invoices(id) ON DELETE CASCADE ON UPDATE CASCADE,
  product_name VARCHAR(150) NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Penjualan',
  material_note VARCHAR(150) DEFAULT NULL,
  qty_s INTEGER NOT NULL DEFAULT 0,
  qty_m INTEGER NOT NULL DEFAULT 0,
  qty_l INTEGER NOT NULL DEFAULT 0,
  qty_xl INTEGER NOT NULL DEFAULT 0,
  qty_xxl INTEGER NOT NULL DEFAULT 0,
  qty_xxxl INTEGER NOT NULL DEFAULT 0,
  qty_xxxxl INTEGER NOT NULL DEFAULT 0,
  total_qty INTEGER NOT NULL DEFAULT 0,
  unit_price NUMERIC(15,2) NOT NULL DEFAULT 0.00,
  size_prices_json TEXT DEFAULT NULL,
  line_total NUMERIC(15,2) NOT NULL DEFAULT 0.00
);
CREATE INDEX IF NOT EXISTS idx_invoice_items_invoice ON invoice_items (invoice_id);

-- ----------------------------------------------------------------------------
-- 4. Tabel Pembayaran Nota (DP, Cicilan, Pelunasan)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS invoice_payments (
  id SERIAL PRIMARY KEY,
  invoice_id INTEGER NOT NULL REFERENCES invoices(id) ON DELETE CASCADE ON UPDATE CASCADE,
  payment_date DATE NOT NULL,
  amount NUMERIC(15,2) NOT NULL,
  payment_method VARCHAR(50) NOT NULL DEFAULT 'Transfer Bank',
  payment_type VARCHAR(20) NOT NULL DEFAULT 'DP' CHECK (payment_type IN ('DP','Cicilan','Pelunasan')),
  notes VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_invoice_payments_invoice ON invoice_payments (invoice_id);
CREATE INDEX IF NOT EXISTS idx_invoice_payments_date ON invoice_payments (payment_date);

-- ----------------------------------------------------------------------------
-- 5. Tabel Buku Kas / Jurnal Umum
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS journal_entries (
  id SERIAL PRIMARY KEY,
  entry_date DATE NOT NULL,
  ref_no VARCHAR(40) DEFAULT NULL,
  invoice_id INTEGER DEFAULT NULL REFERENCES invoices(id) ON DELETE SET NULL ON UPDATE CASCADE,
  account_id INTEGER NOT NULL REFERENCES accounts(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  category VARCHAR(80) NOT NULL DEFAULT 'Operasional & Umum',
  description VARCHAR(255) NOT NULL,
  debit NUMERIC(15,2) NOT NULL DEFAULT 0.00,
  credit NUMERIC(15,2) NOT NULL DEFAULT 0.00,
  payment_method VARCHAR(50) NOT NULL DEFAULT 'Tunai',
  receipt_image TEXT DEFAULT NULL,
  is_non_cash SMALLINT NOT NULL DEFAULT 0,
  is_correction SMALLINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_journal_date ON journal_entries (entry_date);
CREATE INDEX IF NOT EXISTS idx_journal_account ON journal_entries (account_id);
CREATE INDEX IF NOT EXISTS idx_journal_invoice ON journal_entries (invoice_id);

-- ----------------------------------------------------------------------------
-- 6. Tabel HPP Produksi per Pesanan / Invoice
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_hpp_costs (
  id SERIAL PRIMARY KEY,
  invoice_id INTEGER NOT NULL UNIQUE REFERENCES invoices(id) ON DELETE CASCADE ON UPDATE CASCADE,
  belanja_amount NUMERIC(14,2) NOT NULL DEFAULT 0.00,
  jahit_amount NUMERIC(14,2) NOT NULL DEFAULT 0.00,
  bordir_amount NUMERIC(14,2) NOT NULL DEFAULT 0.00,
  jersey_amount NUMERIC(14,2) NOT NULL DEFAULT 0.00,
  notes VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ----------------------------------------------------------------------------
-- 7. Tabel Audit Log (User, Aksi, Waktu, Nilai Lama & Baru)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGSERIAL PRIMARY KEY,
  actor_name VARCHAR(100) NOT NULL DEFAULT 'Admin',
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(60) NOT NULL,
  entity_id INTEGER DEFAULT NULL,
  old_values TEXT DEFAULT NULL,
  new_values TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_audit_entity ON audit_logs (entity_type, entity_id);
CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_logs (created_at);

-- ----------------------------------------------------------------------------
-- Seed Master Akun / Rekening (Rek) - TAHUN 2026
-- ----------------------------------------------------------------------------
INSERT INTO accounts (code, name, type, normal_balance, fiscal_year, is_active) VALUES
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
ON CONFLICT (code) DO UPDATE SET
  type = EXCLUDED.type,
  normal_balance = EXCLUDED.normal_balance,
  fiscal_year = EXCLUDED.fiscal_year,
  is_active = EXCLUDED.is_active;
