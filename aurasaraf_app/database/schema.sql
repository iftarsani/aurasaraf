-- Kedai Minyak Aura Saraf — skema MySQL/MariaDB
-- Import melalui phpMyAdmin selepas cipta database (utf8mb4_unicode_ci)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS admins (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  name          VARCHAR(100) NOT NULL DEFAULT '',
  email         VARCHAR(190) NOT NULL DEFAULT '',
  phone         VARCHAR(30)  NOT NULL DEFAULT '',
  -- superadmin = semua termasuk backup, log trail dan urus pemilik;
  -- owner = boleh urus admin lain; staff = urus pesanan/produk/stok sahaja
  role          ENUM('superadmin','owner','staff') NOT NULL DEFAULT 'staff',
  -- dinaikkan selepas reset kata laluan; admin dipaksa tukar sebelum guna panel
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login    DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Naik taraf pemasangan sedia ada: CREATE TABLE IF NOT EXISTS di atas tidak
-- menyentuh jadual yang sudah wujud, jadi kolum baharu ditambah di sini.
-- MySQL 8 tiada ADD COLUMN IF NOT EXISTS (MariaDB sahaja), jadi setiap kolum
-- disemak dalam information_schema dahulu; ALTER hanya dijalankan jika tiada.
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'name') = 0,
  "ALTER TABLE admins ADD COLUMN name VARCHAR(100) NOT NULL DEFAULT '' AFTER password_hash", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'email') = 0,
  "ALTER TABLE admins ADD COLUMN email VARCHAR(190) NOT NULL DEFAULT '' AFTER name", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'phone') = 0,
  "ALTER TABLE admins ADD COLUMN phone VARCHAR(30) NOT NULL DEFAULT '' AFTER email", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'role') = 0,
  "ALTER TABLE admins ADD COLUMN role ENUM('superadmin','owner','staff') NOT NULL DEFAULT 'staff' AFTER phone", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND COLUMN_NAME = 'must_change_password') = 0,
  "ALTER TABLE admins ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER role", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
ALTER TABLE admins MODIFY role ENUM('superadmin','owner','staff') NOT NULL DEFAULT 'staff';

-- Jika tiada pemilik atau superadmin langsung, admin terawal dijadikan pemilik
-- supaya sentiasa ada seseorang yang boleh urus yang lain. Peranan yang sudah
-- ditetapkan (termasuk superadmin) tidak disentuh.
UPDATE admins a
  JOIN (SELECT MIN(id) AS id FROM admins) m ON a.id = m.id
  JOIN (SELECT COUNT(*) AS c FROM admins WHERE role IN ('superadmin','owner')) k ON k.c = 0
   SET a.role = 'owner';

-- Log trail tindakan admin. Hanya ditambah (append-only) — jangan kemas kini atau padam baris.
CREATE TABLE IF NOT EXISTS audit_logs (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id       INT UNSIGNED NULL,
  admin_username VARCHAR(50)  NOT NULL DEFAULT '',   -- disimpan berasingan supaya kekal walaupun admin dipadam
  action         VARCHAR(40)  NOT NULL,              -- cth. order.paid, product.update, auth.login
  entity         VARCHAR(30)  NOT NULL DEFAULT '',
  entity_id      VARCHAR(40)  NOT NULL DEFAULT '',
  summary        VARCHAR(1000) NOT NULL DEFAULT '',
  ip             VARCHAR(45)  NOT NULL DEFAULT '',
  user_agent     VARCHAR(255) NOT NULL DEFAULT '',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_time (created_at),
  KEY idx_admin (admin_id, created_at),
  KEY idx_action (action, created_at),
  KEY idx_entity (entity, entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip           VARCHAR(45) NOT NULL,
  username     VARCHAR(50) NOT NULL,
  success      TINYINT(1)  NOT NULL DEFAULT 0,
  attempted_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ip_time (ip, attempted_at),
  KEY idx_user_time (username, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lupa kata laluan admin. Setiap permintaan direkod (termasuk yang tiada akaun
-- sepadan, admin_id NULL) untuk had kadar per IP. Hanya hash SHA-256 token disimpan;
-- token mentah hanya wujud dalam pautan e-mel. Sekali guna, tamat 30 minit.
CREATE TABLE IF NOT EXISTS admin_password_resets (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id    INT UNSIGNED NULL,
  token_hash  CHAR(64)     NULL,
  ip          VARCHAR(45)  NOT NULL DEFAULT '',
  expires_at  DATETIME     NULL,
  used_at     DATETIME     NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_token (token_hash),
  KEY idx_admin_time (admin_id, created_at),
  KEY idx_ip_time (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sku           VARCHAR(40)  NOT NULL UNIQUE,
  name          VARCHAR(150) NOT NULL,
  size          VARCHAR(40)  NOT NULL DEFAULT '',
  short_desc    VARCHAR(255) NOT NULL DEFAULT '',
  description   TEXT NULL,
  price         DECIMAL(10,2) NOT NULL DEFAULT 0,
  compare_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  image         VARCHAR(120) NULL,
  stock         INT NOT NULL DEFAULT 0,
  low_stock     INT NOT NULL DEFAULT 10,
  active        TINYINT(1) NOT NULL DEFAULT 1,
  sort          INT NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Butiran halaman produk: cara penggunaan (satu langkah sebaris) dan amaran.
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'usage_steps') = 0,
  "ALTER TABLE products ADD COLUMN usage_steps TEXT NULL AFTER description", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'warning') = 0,
  "ALTER TABLE products ADD COLUMN warning TEXT NULL AFTER usage_steps", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Gambar tambahan untuk slide (JSON senarai nama fail dalam uploads/products/).
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'gallery') = 0,
  "ALTER TABLE products ADD COLUMN gallery TEXT NULL AFTER image", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS orders (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_no       VARCHAR(20)  NOT NULL UNIQUE,
  access_token   CHAR(32)     NOT NULL,
  customer_name  VARCHAR(120) NOT NULL,
  phone          VARCHAR(20)  NOT NULL,
  email          VARCHAR(150) NOT NULL DEFAULT '',
  address        VARCHAR(255) NOT NULL,
  postcode       VARCHAR(10)  NOT NULL,
  city           VARCHAR(80)  NOT NULL,
  state          VARCHAR(40)  NOT NULL,
  region         ENUM('SM','SS') NOT NULL DEFAULT 'SM',
  note           VARCHAR(500) NOT NULL DEFAULT '',
  subtotal       DECIMAL(10,2) NOT NULL,
  shipping       DECIMAL(10,2) NOT NULL,
  total          DECIMAL(10,2) NOT NULL,
  payment_method ENUM('fpx','transfer','whatsapp') NOT NULL,
  status         ENUM('new','pending_payment','paid','shipped','completed','cancelled') NOT NULL DEFAULT 'new',
  receipt_file   VARCHAR(120) NULL,
  bill_code      VARCHAR(40)  NULL,
  payment_ref    VARCHAR(80)  NULL,
  paid_at        DATETIME NULL,
  courier        VARCHAR(60)  NOT NULL DEFAULT '',
  tracking_no    VARCHAR(60)  NOT NULL DEFAULT '',
  admin_note     VARCHAR(500) NOT NULL DEFAULT '',
  stock_deducted TINYINT(1) NOT NULL DEFAULT 0,
  ip             VARCHAR(45) NOT NULL DEFAULT '',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_status (status), KEY idx_bill (bill_code), KEY idx_created (created_at), KEY idx_ip (ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Berat produk untuk kadar pos dan tempahan SPX (gram sebotol, termasuk kotak).
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'weight_g') = 0,
  "ALTER TABLE products ADD COLUMN weight_g INT NOT NULL DEFAULT 100 AFTER size", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- SPX Express: no. tracking disimpan dalam tracking_no dengan courier = 'spx'.
-- spx_attempt = berapa kali ditempah (order_id SPX tidak boleh diguna semula
-- selepas batal). spx_status_* = status parcel terkini dari webhook/semakan.
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'spx_attempt') = 0,
  "ALTER TABLE orders ADD COLUMN spx_attempt TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER tracking_no", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'spx_fee') = 0,
  "ALTER TABLE orders ADD COLUMN spx_fee DECIMAL(10,2) NULL AFTER spx_attempt", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'spx_status_code') = 0,
  "ALTER TABLE orders ADD COLUMN spx_status_code VARCHAR(8) NOT NULL DEFAULT '' AFTER spx_fee", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'spx_status') = 0,
  "ALTER TABLE orders ADD COLUMN spx_status VARCHAR(60) NOT NULL DEFAULT '' AFTER spx_status_code", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'spx_status_at') = 0,
  "ALTER TABLE orders ADD COLUMN spx_status_at DATETIME NULL AFTER spx_status", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'spx_synced_at') = 0,
  "ALTER TABLE orders ADD COLUMN spx_synced_at DATETIME NULL AFTER spx_status_at", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_tracking') = 0,
  "ALTER TABLE orders ADD INDEX idx_tracking (tracking_no)", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- J&T Express: sama seperti SPX, courier = 'jnt'. jnt_attempt menentukan
-- txlogisticId (J&T memulangkan semula no. tracking lama jika id diguna semula,
-- walaupun selepas batal). jnt_status_code = scanTypeCode terkini.
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'jnt_attempt') = 0,
  "ALTER TABLE orders ADD COLUMN jnt_attempt TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER spx_synced_at", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'jnt_fee') = 0,
  "ALTER TABLE orders ADD COLUMN jnt_fee DECIMAL(10,2) NULL AFTER jnt_attempt", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'jnt_status_code') = 0,
  "ALTER TABLE orders ADD COLUMN jnt_status_code VARCHAR(8) NOT NULL DEFAULT '' AFTER jnt_fee", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'jnt_status') = 0,
  "ALTER TABLE orders ADD COLUMN jnt_status VARCHAR(60) NOT NULL DEFAULT '' AFTER jnt_status_code", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'jnt_status_at') = 0,
  "ALTER TABLE orders ADD COLUMN jnt_status_at DATETIME NULL AFTER jnt_status", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'jnt_synced_at') = 0,
  "ALTER TABLE orders ADD COLUMN jnt_synced_at DATETIME NULL AFTER jnt_status_at", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS order_items (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  sku        VARCHAR(40)  NOT NULL,
  name       VARCHAR(150) NOT NULL,
  price      DECIMAL(10,2) NOT NULL,
  qty        INT NOT NULL,
  line_total DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_items_order   FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id    INT UNSIGNED NOT NULL,
  type          ENUM('in','out','adjust','sale','return') NOT NULL,
  qty           INT NOT NULL COMMENT 'positif = masuk, negatif = keluar',
  balance_after INT NOT NULL,
  batch_no      VARCHAR(60)  NULL,
  expiry_date   DATE NULL,
  unit_cost     DECIMAL(10,2) NULL,
  supplier      VARCHAR(120) NULL,
  note          VARCHAR(255) NULL,
  order_id      INT UNSIGNED NULL,
  admin_id      INT UNSIGNED NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_product (product_id, created_at), KEY idx_expiry (expiry_date),
  CONSTRAINT fk_move_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  skey   VARCHAR(64) PRIMARY KEY,
  svalue TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NULL,
  source     VARCHAR(40) NOT NULL,
  payload    TEXT NULL,
  ip         VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Semua trafik SPX (permintaan tanpa user_secret + respons) dan webhook.
CREATE TABLE IF NOT EXISTS spx_logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NULL,
  source     VARCHAR(60) NOT NULL,
  payload    MEDIUMTEXT NULL,
  ip         VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_order (order_id), KEY idx_src_ip (source, ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Semua trafik J&T (permintaan tanpa password + respons) dan webhook.
CREATE TABLE IF NOT EXISTS jnt_logs (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NULL,
  source     VARCHAR(60) NOT NULL,
  payload    MEDIUMTEXT NULL,
  ip         VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_order (order_id), KEY idx_src_ip (source, ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache anggaran kos pos kurier (12 jam) ikut kurier + poskod destinasi + berat (100g).
CREATE TABLE IF NOT EXISTS shipping_quotes (
  courier    VARCHAR(8) NOT NULL DEFAULT 'spx',
  postcode   CHAR(5) NOT NULL,
  grams      INT NOT NULL,
  fee        DECIMAL(10,2) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (courier, postcode, grams)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Pangkalan data lama: cache dahulu hanya untuk SPX.
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shipping_quotes' AND COLUMN_NAME = 'courier') = 0,
  "ALTER TABLE shipping_quotes ADD COLUMN courier VARCHAR(8) NOT NULL DEFAULT 'spx' FIRST, DROP PRIMARY KEY, ADD PRIMARY KEY (courier, postcode, grams)", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Cubaan "Semak pesanan" oleh pembeli (semak.php) untuk had kadar per IP, per
-- no. pesanan dan per no. telefon. Telefon disimpan sebagai hash SHA-256 sahaja.
-- order_lookup_table() dalam orders.php mencipta jadual yang sama jika belum wujud.
CREATE TABLE IF NOT EXISTS order_lookups (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip         VARCHAR(45) NOT NULL,
  order_no   VARCHAR(20) NOT NULL,
  phone_hash CHAR(64)    NOT NULL,
  success    TINYINT(1)  NOT NULL DEFAULT 0,
  created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ip_time (ip, created_at),
  KEY idx_no_time (order_no, created_at),
  KEY idx_phone_time (phone_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Parcel SPX dari fail Excel (admin/parcels.php). Sama dengan parcel_schema() dalam parcels.php.
CREATE TABLE IF NOT EXISTS parcels (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tracking_no  VARCHAR(40)  NOT NULL UNIQUE,
  status       VARCHAR(60)  NOT NULL DEFAULT '',
  name         VARCHAR(120) NOT NULL DEFAULT '',
  phone        VARCHAR(20)  NOT NULL,
  item         VARCHAR(190) NOT NULL DEFAULT '',
  qty          INT UNSIGNED NOT NULL DEFAULT 0,
  spx_at       DATETIME NULL,
  delivered_at DATETIME NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_phone (phone, spx_at), KEY idx_spx_at (spx_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Poster doa (doa.php). Sama dengan poster_schema() dalam posters.php.
CREATE TABLE IF NOT EXISTS posters (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  image      VARCHAR(255) NOT NULL,          -- fail dalam uploads/doa/
  title      VARCHAR(150) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Testimoni pelanggan: gambar yang dimuat naik atau video YouTube.
-- PENTING: bahagian ini hanya dipaparkan di storefront apabila setting kkliu_no
-- diisi. Iklan produk tradisional yang membawa testimoni memerlukan kelulusan
-- KKLIU daripada Lembaga Iklan Ubat — lihat CLAUDE.md.
CREATE TABLE IF NOT EXISTS testimonials (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind       ENUM('image','youtube') NOT NULL,
  image      VARCHAR(255) NOT NULL DEFAULT '',   -- fail dalam uploads/testimonials/
  youtube_id VARCHAR(20)  NOT NULL DEFAULT '',   -- ID video sahaja, bukan URL penuh
  author     VARCHAR(100) NOT NULL DEFAULT '',
  caption    VARCHAR(500) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active  TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_papar (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Leader & Agent: link jualan dan komisen. seller_schema() dalam sellers.php mencipta
-- jadual dan lajur yang sama jika belum wujud; ubah kedua-duanya bersama.
CREATE TABLE IF NOT EXISTS sellers (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code       VARCHAR(20)  NOT NULL UNIQUE,
    name       VARCHAR(120) NOT NULL,
    phone      VARCHAR(20)  NOT NULL UNIQUE,
    type       ENUM('leader','agent') NOT NULL,
    pin_hash   VARCHAR(255) NOT NULL,
    active     TINYINT(1) NOT NULL DEFAULT 1,
    last_login DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS commissions (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id       INT UNSIGNED NOT NULL UNIQUE,
    seller_id      INT UNSIGNED NOT NULL,
    seller_type    ENUM('leader','agent') NOT NULL,
    units          INT NOT NULL,
    amount         DECIMAL(10,2) NOT NULL,
    payout_id      INT UNSIGNED NULL,
    claw_payout_id INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_seller (seller_id, payout_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS commission_payouts (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seller_id  INT UNSIGNED NOT NULL,
    amount     DECIMAL(10,2) NOT NULL,
    reference  VARCHAR(80) NOT NULL DEFAULT '',
    admin_id   INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_seller (seller_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS seller_logins (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    phone_hash CHAR(64)    NOT NULL,
    success    TINYINT(1)  NOT NULL DEFAULT 0,
    created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip_time (ip, created_at), KEY idx_phone_time (phone_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'price_agent') = 0,
  "ALTER TABLE products ADD COLUMN price_agent DECIMAL(10,2) NULL AFTER compare_price", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @s = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'price_leader') = 0,
  "ALTER TABLE products ADD COLUMN price_leader DECIMAL(10,2) NULL AFTER compare_price", 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Data permulaan
INSERT IGNORE INTO settings (skey, svalue) VALUES
 ('shop_name','Minyak Aura Saraf'), ('company','Warisan Maktok Empire'),
 ('whatsapp','0183775941'), ('whatsapp2','0192385941'), ('notify_email',''),
 ('shop_address',''), ('shop_email',''),
 ('ship_sm','8'), ('ship_ss','12'), ('free_min','0'),
 ('bank_name',''), ('bank_acc',''), ('bank_holder',''), ('qr_image',''),
 ('ssm_no',''), ('not_no',''), ('mal_no',''), ('kkliu_no',''),
 -- '1' = papar bahagian testimoni di storefront. Lalai MATI secara sengaja.
 ('testimonials_show',''),
 -- SPX: alamat pengirim, 2 = drop-off (1 = pickup), kadar SPX di checkout MATI secara lalai.
 ('spx_sender_name',''), ('spx_sender_phone',''), ('spx_sender_address',''),
 ('spx_sender_postcode',''), ('spx_sender_city',''), ('spx_sender_state',''),
 ('spx_collect','2'), ('spx_rates',''), ('spx_markup','0'), ('spx_pack_g','50'),
 -- J&T: 6 = drop-off di kaunter (1 = pickup), PP_PM = bayar bulanan (akaun kontrak).
 ('jnt_service','6'), ('jnt_paytype','PP_PM');

-- Kadar pos checkout ikut kurier utama: '' = kadar tetap, 'spx' atau 'jnt'.
-- Dipindah daripada tetapan lama spx_rates/spx_markup (sekali sahaja, INSERT IGNORE).
INSERT IGNORE INTO settings (skey, svalue) SELECT 'rate_courier', IF(svalue = '1', 'spx', '') FROM settings WHERE skey = 'spx_rates';
INSERT IGNORE INTO settings (skey, svalue) SELECT 'rate_markup', svalue FROM settings WHERE skey = 'spx_markup';
INSERT IGNORE INTO settings (skey, svalue) VALUES ('rate_courier',''), ('rate_markup','0');

INSERT IGNORE INTO products (sku, name, size, short_desc, description, price, stock, low_stock, sort) VALUES
 ('MAS-30', 'Minyak Aura Saraf', '30ml',
  'Minyak urut tradisional diperkaya minyak kelapa, minyak bidara dan akar herba.',
  'Kegunaan luaran sahaja. Tidak dibenarkan untuk kanak-kanak bawah 12 tahun dan ibu mengandung.',
  30.00, 0, 10, 1);
