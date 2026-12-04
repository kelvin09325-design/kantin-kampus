-- ============================================================
-- Smart Campus Canteen - db_kantin_kampus.sql
-- MySQL 5.7+ / MariaDB 10.3+  (utf8mb4)
-- Import: phpMyAdmin > Import, atau  mysql -u root < db_kantin_kampus.sql
-- ============================================================
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS db_kantin_kampus
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_kantin_kampus;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS login_attempts, banners, settings, daily_reports, order_items, orders, menus, tenants, users;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- USERS: Admin & Tenant (data pribadi tenant disimpan di sini)
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role          ENUM('admin','tenant') NOT NULL,
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(120) NOT NULL UNIQUE,
  phone         VARCHAR(25)  NOT NULL DEFAULT '',
  address_ktp   VARCHAR(255) NOT NULL DEFAULT '',   -- NIK / alamat sesuai KTP
  password_hash VARCHAR(255) NOT NULL,
  status        ENUM('pending','active','suspended') NOT NULL DEFAULT 'pending',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_role_status (role, status)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- TENANTS: stan kantin (1 user tenant = 1 stan)
-- ------------------------------------------------------------
CREATE TABLE tenants (
  id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id            INT UNSIGNED NOT NULL UNIQUE,
  name               VARCHAR(100) NOT NULL,
  description        VARCHAR(200) NOT NULL DEFAULT '',
  emoji              VARCHAR(8)   NOT NULL DEFAULT '🍽️',
  commission_percent DECIMAL(5,2) NOT NULL DEFAULT 5.00,  -- potongan kantin utk hitung pendapatan bersih
  created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tenant_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- MENUS
-- ------------------------------------------------------------
CREATE TABLE menus (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id    INT UNSIGNED NOT NULL,
  name         VARCHAR(120) NOT NULL,
  category     ENUM('Makanan Berat','Minuman','Snack','Paket Hemat') NOT NULL,
  description  VARCHAR(255) NOT NULL DEFAULT '',
  price        INT UNSIGNED NOT NULL,
  promo_price  INT UNSIGNED NULL,
  is_hit       TINYINT(1) NOT NULL DEFAULT 0,
  is_promo     TINYINT(1) NOT NULL DEFAULT 0,
  stock        INT UNSIGNED NOT NULL DEFAULT 0,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  image        VARCHAR(255) NOT NULL DEFAULT '',  -- URL penuh atau nama file di uploads/menus/
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_menu_tenant (tenant_id),
  INDEX idx_menu_flags (is_hit, is_promo),
  CONSTRAINT fk_menu_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- ORDERS: satu pesanan per tenant (keranjang multi-tenant dipecah)
-- ------------------------------------------------------------
CREATE TABLE orders (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_code     VARCHAR(24) NOT NULL UNIQUE,              -- ORD-YYYYMMDD-001
  tenant_id      INT UNSIGNED NOT NULL,
  customer_name  VARCHAR(80) NOT NULL,
  payment_method ENUM('tunai','qris','ewallet') NOT NULL DEFAULT 'tunai',
  service_type   ENUM('dine_in','takeaway') NOT NULL DEFAULT 'takeaway',  -- makan di tempat / bawa pulang
  table_no       SMALLINT UNSIGNED NULL,                                  -- nomor meja (hanya dine_in), dari scan QR
  notes          VARCHAR(255) NOT NULL DEFAULT '',
  total          INT UNSIGNED NOT NULL,
  is_paid        TINYINT(1) NOT NULL DEFAULT 0,
  status         ENUM('pending','processing','ready','completed','cancelled') NOT NULL DEFAULT 'pending',
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_order_tenant_date (tenant_id, created_at),
  INDEX idx_order_status (status),
  CONSTRAINT fk_order_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id  INT UNSIGNED NOT NULL,
  menu_id   INT UNSIGNED NULL,
  menu_name VARCHAR(120) NOT NULL,        -- snapshot nama saat transaksi
  price     INT UNSIGNED NOT NULL,        -- snapshot harga satuan (sudah promo bila ada)
  qty       INT UNSIGNED NOT NULL,
  subtotal  INT UNSIGNED NOT NULL,
  INDEX idx_item_order (order_id),
  CONSTRAINT fk_item_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_item_menu  FOREIGN KEY (menu_id)  REFERENCES menus(id)  ON DELETE SET NULL
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- DAILY REPORTS: laporan tutup kasir harian per tenant
-- ------------------------------------------------------------
CREATE TABLE daily_reports (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id       INT UNSIGNED NOT NULL,
  report_date     DATE NOT NULL,
  total_orders    INT UNSIGNED NOT NULL DEFAULT 0,
  total_gross     BIGINT UNSIGNED NOT NULL DEFAULT 0,
  total_net       BIGINT UNSIGNED NOT NULL DEFAULT 0,
  cash_total      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  qris_total      BIGINT UNSIGNED NOT NULL DEFAULT 0,
  ewallet_total   BIGINT UNSIGNED NOT NULL DEFAULT 0,
  top_products    TEXT NOT NULL,          -- JSON: [{name,qty,revenue,percent}]
  innovation_note TEXT NULL,              -- saran inovasi tenant untuk Admin
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tenant_date (tenant_id, report_date),
  CONSTRAINT fk_report_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- BANNERS (slider promo halaman utama), SETTINGS, LOGIN THROTTLE
-- ------------------------------------------------------------
CREATE TABLE banners (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  badge      VARCHAR(40)  NOT NULL DEFAULT '',
  title      VARCHAR(100) NOT NULL,
  subtitle   VARCHAR(200) NOT NULL DEFAULT '',
  image      VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active  TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE settings (
  `key`   VARCHAR(50) PRIMARY KEY,
  `value` VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip         VARCHAR(45) NOT NULL,
  email      VARCHAR(120) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempt_ip (ip, created_at)
) ENGINE=InnoDB;

-- ============================================================
-- DATA DUMMY
-- Password demo:  Admin -> Admin123!   |  Tenant -> Tenant123!
-- ============================================================
INSERT INTO settings (`key`,`value`) VALUES ('tenant_auto_approve','0'), ('canteen_name','Smart Campus Canteen'), ('table_count','20'), ('public_base_url','');

INSERT INTO users (id, role, full_name, email, phone, address_ktp, password_hash, status) VALUES
(1,'admin', 'Bos Kantin',        'admin@kantin.test',  '081200000001', 'Kantor Pengelola Kantin Kampus', '$2y$10$2lCXMQiBmkLY6VVjrFkG1eJN7rTR7iFQm4Gd8c47wSQy89bgk9ofu', 'active'),
(2,'tenant','Sri Wahyuni',       'sri@kantin.test',    '081234560001', 'NIK 3201xxxxxxxxxxxx - Jl. Melati No. 4, Bogor',    '$2y$10$uA2.li9JJ.NnAACjKR6PruttTCHwDhPT5ToSQ4IK//vab/K9FFA96', 'active'),
(3,'tenant','Rangga Pratama',    'rangga@kantin.test', '081234560002', 'NIK 3273xxxxxxxxxxxx - Jl. Cemara No. 12, Bandung', '$2y$10$uA2.li9JJ.NnAACjKR6PruttTCHwDhPT5ToSQ4IK//vab/K9FFA96', 'active'),
(4,'tenant','Dimas Aditya',      'dimas@kantin.test',  '081234560003', 'NIK 3171xxxxxxxxxxxx - Jl. Kenanga No. 7, Jakarta', '$2y$10$uA2.li9JJ.NnAACjKR6PruttTCHwDhPT5ToSQ4IK//vab/K9FFA96', 'active');

INSERT INTO tenants (id, user_id, name, description, emoji, commission_percent) VALUES
(1, 2, 'Warung Bu Sri',        'Masakan rumahan Nusantara',    '🍛', 5.00),
(2, 3, 'Kopi & Roti Senja',    'Kopi, teh, dan camilan manis', '☕', 5.00),
(3, 4, 'Burger & Bowl Corner', 'Burger, rice bowl, gorengan',  '🍔', 5.00);

INSERT INTO menus (tenant_id, name, category, description, price, promo_price, is_hit, is_promo, stock, is_available, image) VALUES
(1,'Nasi Goreng Spesial','Makanan Berat','Nasi goreng kampung dengan telur mata sapi, ayam suwir, dan kerupuk.',15000,NULL,1,0,40,1,'https://images.unsplash.com/photo-1512058564366-18510be2db19?auto=format&fit=crop&w=800&q=70'),
(1,'Ayam Geprek Sambal Matah','Makanan Berat','Ayam crispy digeprek dengan sambal matah segar, nasi hangat.',18000,15000,1,1,30,1,'https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?auto=format&fit=crop&w=800&q=70'),
(1,'Soto Ayam Lamongan','Makanan Berat','Kuah kuning gurih, koya, telur rebus, dan soun.',14000,NULL,0,0,25,1,'https://images.unsplash.com/photo-1547592166-23ac45744acd?auto=format&fit=crop&w=800&q=70'),
(1,'Paket Kenyang Mahasiswa','Paket Hemat','Nasi + ayam goreng + tahu tempe + es teh manis. Hemat Rp 5.000!',25000,20000,1,1,20,1,'https://images.unsplash.com/photo-1504674900247-0877df9cc836?auto=format&fit=crop&w=800&q=70'),
(2,'Es Kopi Susu Gula Aren','Minuman','Espresso, susu segar, dan gula aren asli. Best seller tiap pagi.',15000,NULL,1,0,50,1,'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=800&q=70'),
(2,'Matcha Latte Dingin','Minuman','Matcha creamy dengan susu oat, manis pas.',18000,NULL,0,0,25,1,'https://images.unsplash.com/photo-1515823064-d6e0c04616a7?auto=format&fit=crop&w=800&q=70'),
(2,'Es Teh Lemon','Minuman','Teh dingin segar dengan perasan lemon asli.',6000,NULL,0,0,60,1,'https://images.unsplash.com/photo-1556679343-c7306c1976bc?auto=format&fit=crop&w=800&q=70'),
(2,'Roti Bakar Cokelat Keju','Snack','Roti tebal empuk, cokelat leleh, parutan keju.',12000,NULL,0,0,30,1,'https://images.unsplash.com/photo-1484723091739-30a097e8f929?auto=format&fit=crop&w=800&q=70'),
(2,'Kentang Goreng Crispy','Snack','Kentang goreng renyah dengan saus sambal & mayo.',10000,8000,0,1,35,1,'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=800&q=70'),
(3,'Beef Burger Klasik','Makanan Berat','Patty sapi juicy, keju leleh, selada, tomat, saus spesial.',22000,NULL,1,0,25,1,'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=800&q=70'),
(3,'Rice Bowl Teriyaki','Makanan Berat','Nasi, ayam teriyaki, jagung manis, dan telur onsen.',19000,16000,0,1,28,1,'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=800&q=70'),
(3,'Pisang Goreng Crispy','Snack','Pisang kepok goreng tepung renyah, taburan keju & cokelat.',8000,NULL,0,0,40,1,'https://images.unsplash.com/photo-1551024601-bec78aea704b?auto=format&fit=crop&w=800&q=70'),
(3,'Es Jeruk Peras','Minuman','Jeruk peras asli tanpa pengawet, disajikan dingin.',7000,NULL,0,0,45,1,'https://images.unsplash.com/photo-1600271886742-f049cd451bba?auto=format&fit=crop&w=800&q=70'),
(3,'Paket Burger + Es Teh','Paket Hemat','Beef burger klasik + kentang mini + es teh. Pas buat jam istirahat.',30000,24000,1,1,15,1,'https://images.unsplash.com/photo-1550547660-d9450f859349?auto=format&fit=crop&w=800&q=70');

INSERT INTO banners (badge, title, subtitle, image, sort_order) VALUES
('🔥 Paling Laris','Ayam Geprek Sambal Matah','Pedasnya bikin melek kuliah siang. Sekarang cuma Rp 15.000.','https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?auto=format&fit=crop&w=1400&q=70',1),
('⚡ Flash Promo Hari Ini','Diskon sampai 20% semua paket','Paket Kenyang & Paket Burger lebih murah, stok terbatas.','https://images.unsplash.com/photo-1504674900247-0877df9cc836?auto=format&fit=crop&w=1400&q=70',2),
('☕ Booster Pagi','Es Kopi Susu Gula Aren','Dingin, manis, dan siap bantu kamu melewati kuis jam 8.','https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?auto=format&fit=crop&w=1400&q=70',3);

-- Contoh pesanan hari ini supaya dashboard tidak kosong (opsional, boleh dihapus)
INSERT INTO orders (order_code, tenant_id, customer_name, payment_method, service_type, table_no, notes, total, is_paid, status, created_at) VALUES
(CONCAT('ORD-', DATE_FORMAT(NOW(),'%Y%m%d'), '-001'), 1, 'Dewi',  'qris',   'dine_in',  5,    'Jangan terlalu pedas', 30000, 1, 'completed', NOW() - INTERVAL 40 MINUTE),
(CONCAT('ORD-', DATE_FORMAT(NOW(),'%Y%m%d'), '-002'), 2, 'Raka',  'tunai',  'takeaway', NULL, 'Es sedikit',           21000, 1, 'completed', NOW() - INTERVAL 30 MINUTE),
(CONCAT('ORD-', DATE_FORMAT(NOW(),'%Y%m%d'), '-003'), 3, 'Salsa', 'ewallet','dine_in',  12,   '',                     22000, 1, 'ready',     NOW() - INTERVAL 10 MINUTE);

INSERT INTO order_items (order_id, menu_id, menu_name, price, qty, subtotal)
SELECT o.id, m.id, m.name, 15000, 2, 30000 FROM orders o JOIN menus m ON m.name='Ayam Geprek Sambal Matah' WHERE o.order_code LIKE '%-001';
INSERT INTO order_items (order_id, menu_id, menu_name, price, qty, subtotal)
SELECT o.id, m.id, m.name, 15000, 1, 15000 FROM orders o JOIN menus m ON m.name='Es Kopi Susu Gula Aren' WHERE o.order_code LIKE '%-002';
INSERT INTO order_items (order_id, menu_id, menu_name, price, qty, subtotal)
SELECT o.id, m.id, m.name, 6000, 1, 6000 FROM orders o JOIN menus m ON m.name='Es Teh Lemon' WHERE o.order_code LIKE '%-002';
INSERT INTO order_items (order_id, menu_id, menu_name, price, qty, subtotal)
SELECT o.id, m.id, m.name, 22000, 1, 22000 FROM orders o JOIN menus m ON m.name='Beef Burger Klasik' WHERE o.order_code LIKE '%-003';
