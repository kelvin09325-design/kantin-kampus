-- ============================================================
-- Migrasi v2 (untuk database yang SUDAH diimpor dari versi sebelumnya)
-- Jalankan SEKALI saja. Database baru cukup impor db_kantin_kampus.sql terbaru.
--   mysql -u root db_kantin_kampus < migrasi_v2.sql
-- ============================================================
SET NAMES utf8mb4;
USE db_kantin_kampus;

ALTER TABLE orders
  ADD COLUMN service_type ENUM('dine_in','takeaway') NOT NULL DEFAULT 'takeaway' AFTER payment_method,
  ADD COLUMN table_no SMALLINT UNSIGNED NULL AFTER service_type;

INSERT INTO settings (`key`,`value`) VALUES ('table_count','20'), ('public_base_url','')
  ON DUPLICATE KEY UPDATE `value` = `value`;
