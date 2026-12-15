CREATE DATABASE IF NOT EXISTS sapakreator_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE sapakreator_db;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS admin_logs;
DROP TABLE IF EXISTS system_settings;
DROP TABLE IF EXISTS dukungan_keluar;
DROP TABLE IF EXISTS cashout_history;
DROP TABLE IF EXISTS cashout_settings;
DROP TABLE IF EXISTS dukungan_masuk;
DROP TABLE IF EXISTS wishlist_items;
DROP TABLE IF EXISTS kirimkirim_items;
DROP TABLE IF EXISTS overlay_settings;
DROP TABLE IF EXISTS mabar_queue;
DROP TABLE IF EXISTS mabar_settings;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabel users
CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    username VARCHAR(60) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('kreator','admin') NOT NULL DEFAULT 'kreator',
    is_blocked TINYINT(1) NOT NULL DEFAULT 0,
    blocked_reason VARCHAR(255) NULL DEFAULT NULL,
    tier_override TINYINT UNSIGNED NULL DEFAULT NULL,
    currency ENUM('IDR','PHP') NOT NULL DEFAULT 'IDR',
    avatar VARCHAR(255) NOT NULL DEFAULT 'indigo-creator',
    tier TINYINT UNSIGNED NOT NULL DEFAULT 1,
    balance BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_login_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role),
    KEY idx_users_created_at (created_at),
    CONSTRAINT chk_users_tier CHECK (tier BETWEEN 1 AND 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel mabar_settings (1 baris per user)
CREATE TABLE mabar_settings (
    user_id INT UNSIGNED NOT NULL,
    is_open TINYINT(1) NOT NULL DEFAULT 1,
    game VARCHAR(100) NOT NULL DEFAULT 'Mobile Legends',
    min_support BIGINT UNSIGNED NOT NULL DEFAULT 25000,
    max_slots INT UNSIGNED NOT NULL DEFAULT 10,
    room_note TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    KEY idx_mabar_settings_created_at (created_at),
    CONSTRAINT fk_mabar_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel mabar_queue
CREATE TABLE mabar_queue (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    player_name VARCHAR(120) NOT NULL,
    game_id VARCHAR(100) NOT NULL,
    role VARCHAR(100) NOT NULL DEFAULT 'Fleksibel',
    support_amount BIGINT UNSIGNED NOT NULL DEFAULT 25000,
    status ENUM('Menunggu','Main Sekarang','Selesai') NOT NULL DEFAULT 'Menunggu',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mabar_queue_user_id (user_id),
    KEY idx_mabar_queue_created_at (created_at),
    CONSTRAINT fk_mabar_queue_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel overlay_settings (1 baris per user)
CREATE TABLE overlay_settings (
    user_id INT UNSIGNED NOT NULL,
    bg_color VARCHAR(30) NOT NULL DEFAULT '#5b4eff',
    highlight_color VARCHAR(30) NOT NULL DEFAULT '#fde047',
    text_color VARCHAR(30) NOT NULL DEFAULT '#ffffff',
    template_text VARCHAR(255) NOT NULL DEFAULT 'baru saja mengirim dukungan',
    no_border TINYINT(1) NOT NULL DEFAULT 0,
    font_weight VARCHAR(20) NOT NULL DEFAULT '600',
    duration_ms VARCHAR(20) NOT NULL DEFAULT '5000',
    font_family VARCHAR(100) NOT NULL DEFAULT 'Plus Jakarta Sans',
    gif_enabled TINYINT(1) NOT NULL DEFAULT 1,
    tts_voice VARCHAR(100) NOT NULL DEFAULT 'Indonesia (Perempuan)',
    min_alert BIGINT UNSIGNED NOT NULL DEFAULT 10000,
    min_mediashare BIGINT UNSIGNED NOT NULL DEFAULT 20000,
    min_tts BIGINT UNSIGNED NOT NULL DEFAULT 25000,
    block_gambling TINYINT(1) NOT NULL DEFAULT 1,
    filter_words TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    KEY idx_overlay_settings_created_at (created_at),
    CONSTRAINT fk_overlay_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel kirimkirim_items
CREATE TABLE kirimkirim_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    category ENUM('File','Link','Kode','Preset') NOT NULL DEFAULT 'Link',
    min_support BIGINT UNSIGNED NOT NULL DEFAULT 15000,
    payload TEXT NOT NULL,
    description TEXT NULL,
    claims INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kirimkirim_user_id (user_id),
    KEY idx_kirimkirim_created_at (created_at),
    CONSTRAINT fk_kirimkirim_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel wishlist_items
CREATE TABLE wishlist_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    category VARCHAR(100) NOT NULL DEFAULT 'Peralatan',
    target_amount BIGINT UNSIGNED NOT NULL DEFAULT 500000,
    collected_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    note TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_wishlist_user_id (user_id),
    KEY idx_wishlist_created_at (created_at),
    CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel dukungan_masuk
CREATE TABLE dukungan_masuk (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    kode_transaksi VARCHAR(40) NOT NULL,
    supporter VARCHAR(120) NOT NULL,
    amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    method VARCHAR(50) NOT NULL DEFAULT 'QRIS',
    message TEXT NULL,
    status ENUM('pending','berhasil','gagal') NOT NULL DEFAULT 'berhasil',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dukungan_masuk_kode (kode_transaksi),
    KEY idx_dukungan_masuk_user_id (user_id),
    KEY idx_dukungan_masuk_created_at (created_at),
    CONSTRAINT fk_dukungan_masuk_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel cashout_settings (1 baris per user)
CREATE TABLE cashout_settings (
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(40) NOT NULL DEFAULT 'Bank',
    provider VARCHAR(100) NOT NULL DEFAULT '',
    account_no VARCHAR(100) NOT NULL DEFAULT '',
    owner_name VARCHAR(120) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    KEY idx_cashout_settings_created_at (created_at),
    CONSTRAINT fk_cashout_settings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel cashout_history
CREATE TABLE cashout_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    kode_transaksi VARCHAR(40) NOT NULL,
    amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    admin_fee BIGINT UNSIGNED NOT NULL DEFAULT 0,
    target VARCHAR(255) NOT NULL,
    status ENUM('Diproses','Selesai','Gagal') NOT NULL DEFAULT 'Diproses',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cashout_history_kode (kode_transaksi),
    KEY idx_cashout_history_user_id (user_id),
    KEY idx_cashout_history_created_at (created_at),
    CONSTRAINT fk_cashout_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel dukungan_keluar
CREATE TABLE dukungan_keluar (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    kode_transaksi VARCHAR(40) NOT NULL,
    creator_name VARCHAR(120) NOT NULL,
    creator_handle VARCHAR(100) NOT NULL,
    amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
    method VARCHAR(50) NOT NULL DEFAULT 'QRIS',
    message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dukungan_keluar_kode (kode_transaksi),
    KEY idx_dukungan_keluar_user_id (user_id),
    KEY idx_dukungan_keluar_created_at (created_at),
    CONSTRAINT fk_dukungan_keluar_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabel system_settings (Aturan Cashout & Pengumuman Global Admin)
CREATE TABLE system_settings (
    setting_key VARCHAR(64) NOT NULL,
    setting_value TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tabel admin_logs (Log Aktivitas Admin)
CREATE TABLE admin_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_id INT UNSIGNED NOT NULL,
    action_type VARCHAR(60) NOT NULL,
    target_label VARCHAR(190) NOT NULL,
    details TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_admin_logs_admin_id (admin_id),
    KEY idx_admin_logs_created_at (created_at),
    CONSTRAINT fk_admin_logs_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================
-- SEED DATA PENGATURAN SISTEM, AKUN DEMO KREATOR & AKUN ADMIN
-- Kreator : afriansyauqi@gmail.com / kreator123
-- Admin   : admin@sapakreator.id   / admin12345
-- =========================================================

INSERT INTO system_settings (setting_key, setting_value) VALUES
    ('min_cashout', '10000'),
    ('cashout_admin_fee', '0'),
    ('announcement_active', '0'),
    ('announcement_type', 'info'),
    ('announcement_title', ''),
    ('announcement_body', '');

INSERT INTO users (id, name, username, email, password_hash, role, currency, avatar, tier, balance, last_login_at)
VALUES
(
    1,
    'Afrian Syauqi Al Hilmani',
    'afriansyauqi',
    'afriansyauqi@gmail.com',
    '$2y$10$vUyYbIJfB6I99J04dl/1KOIW/wcBaP8yD9dmMuGokqc6DVLPyzzzW',
    'kreator',
    'IDR',
    'indigo-creator',
    4,
    1450000,
    NOW()
),
(
    2,
    'Administrator SapaKreator',
    'admin',
    'admin@sapakreator.id',
    '$2y$10$aUKgJtmPt78Xm074AGf8WutDiBKSpL7kIB0u2SUtZPFbdoqQyEU5W',
    'admin',
    'IDR',
    'indigo-creator',
    10,
    0,
    NOW()
);

INSERT INTO mabar_settings (user_id, is_open, game, min_support, max_slots, room_note)
VALUES (
    1,
    1,
    'Mobile Legends',
    25000,
    10,
    'Open mabar santai rank Mythic, sertakan ID + Nickname saat kirim dukungan.'
);

INSERT INTO mabar_queue (user_id, player_name, game_id, role, support_amount, status, created_at)
VALUES
    (1, 'Raka Pratama', '88291044 (2019)', 'Roamer / Tank', 50000, 'Main Sekarang', DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
    (1, 'Nadia Putri', '44120933 (5120)', 'Midlaner / Mage', 25000, 'Menunggu', DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
    (1, 'Dimas Kurniawan', '77319022 (8801)', 'Goldlaner', 30000, 'Menunggu', DATE_SUB(NOW(), INTERVAL 10 MINUTE));

INSERT INTO overlay_settings (
    user_id, bg_color, highlight_color, text_color, template_text, no_border,
    font_weight, duration_ms, font_family, gif_enabled, tts_voice,
    min_alert, min_mediashare, min_tts, block_gambling, filter_words
) VALUES (
    1, '#5b4eff', '#fde047', '#ffffff', 'baru saja mengirim dukungan', 0,
    '600', '5000', 'Plus Jakarta Sans', 1, 'Indonesia (Perempuan)',
    10000, 20000, 25000, 1, 'slot gacor togel judol'
);

INSERT INTO kirimkirim_items (user_id, title, category, min_support, payload, description, claims, is_active, created_at)
VALUES
    (1, 'Preset OBS Studio Violet Glow', 'File', 25000, 'https://sapakreator.id/files/obs-violet-preset.zip', 'Paket overlay & scene OBS siap pakai bertema neon violet.', 18, 1, DATE_SUB(NOW(), INTERVAL 1 HOUR)),
    (1, 'Invite Link Discord VIP Mabar', 'Link', 15000, 'https://discord.gg/sapakreator-vip', 'Akses ruang suara khusus pendukung dan info jadwal live.', 42, 1, DATE_SUB(NOW(), INTERVAL 2 HOUR)),
    (1, 'Kode Redeem Merch 20%', 'Kode', 50000, 'KREATOR-VIP20', 'Potongan harga 20% untuk pembelian hoodie & stiker edisi terbatas.', 9, 1, DATE_SUB(NOW(), INTERVAL 3 HOUR));

INSERT INTO wishlist_items (user_id, title, category, target_amount, collected_amount, note, created_at)
VALUES
    (1, 'Upgrade Mic Kondensor Studio', 'Audio Gear', 2500000, 1750000, 'Untuk kualitas audio live streaming & podcast yang lebih jernih.', DATE_SUB(NOW(), INTERVAL 1 DAY)),
    (1, 'Kamera Mirrorless 4K Webcam', 'Kamera', 6000000, 2400000, 'Upgrade kualitas facecam saat mabar & QnA bersama penonton.', DATE_SUB(NOW(), INTERVAL 2 DAY)),
    (1, 'Kursi Ergonomis Streaming', 'Setup Meja', 1800000, 1800000, 'Target tercapai! Terima kasih untuk semua pendukung.', DATE_SUB(NOW(), INTERVAL 3 DAY));

INSERT INTO dukungan_masuk (user_id, kode_transaksi, supporter, amount, method, message, status, created_at)
VALUES
    (1, 'DM-SEED-0001', 'Mumu', 100000, 'QRIS', 'Semangat terus live streamingnya kak!', 'berhasil', CONCAT(CURDATE(), ' 13:45:00')),
    (1, 'DM-SEED-0002', 'Bima_GG', 50000, 'GOPAY', 'Gas mabar match berikutnya, id sudah aku tulis ya.', 'berhasil', CONCAT(CURDATE(), ' 12:20:00')),
    (1, 'DM-SEED-0003', 'SintaAulia', 25000, 'DANA', 'Buat nambah wishlist mic studio!', 'berhasil', CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), ' 21:10:00'));

INSERT INTO cashout_settings (user_id, type, provider, account_no, owner_name)
VALUES (1, 'Bank', 'BCA', '0882341902', 'Afrian Syauqi Al Hilmani');

INSERT INTO cashout_history (user_id, kode_transaksi, amount, target, status, created_at)
VALUES (1, 'CO-SEED-0001', 500000, 'Bank BCA - 0882341902', 'Selesai', CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 DAY), ' 15:30:00'));

INSERT INTO dukungan_keluar (user_id, kode_transaksi, creator_name, creator_handle, amount, method, message, created_at)
VALUES
    (1, 'DK-SEED-0001', 'RizkyDev Live', '@rizkydev', 50000, 'QRIS', 'Terima kasih tutorial PHP dan desain UI-nya!', CONCAT(CURDATE(), ' 10:15:00')),
    (1, 'DK-SEED-0002', 'AyuGaming', '@ayugaming', 25000, 'OVO', 'Ikut antrean mabar ya kak!', CONCAT(DATE_SUB(CURDATE(), INTERVAL 2 DAY), ' 19:20:00'));

USE sapakreator_db;
SET NAMES utf8mb4;

-- 1. Tambah kolom role, blokir, dan tier_override pada tabel users
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS role ENUM('kreator','admin') NOT NULL DEFAULT 'kreator' AFTER password_hash,
    ADD COLUMN IF NOT EXISTS is_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER role,
    ADD COLUMN IF NOT EXISTS blocked_reason VARCHAR(255) NULL DEFAULT NULL AFTER is_blocked,
    ADD COLUMN IF NOT EXISTS tier_override TINYINT UNSIGNED NULL DEFAULT NULL AFTER blocked_reason;

-- 2. Tambah kolom biaya admin pada tabel cashout_history
ALTER TABLE cashout_history
    ADD COLUMN IF NOT EXISTS admin_fee BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER amount;

-- 3. Buat tabel system_settings (Aturan Cashout B5 & Pengumuman Global I3)
CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(64) NOT NULL,
    setting_value TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
    ('min_cashout', '10000'),
    ('cashout_admin_fee', '0'),
    ('announcement_active', '0'),
    ('announcement_type', 'info'),
    ('announcement_title', ''),
    ('announcement_body', '');

-- 4. Buat tabel admin_logs (Log Aktivitas Admin I2)
CREATE TABLE IF NOT EXISTS admin_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_id INT UNSIGNED NOT NULL,
    action_type VARCHAR(60) NOT NULL,
    target_label VARCHAR(190) NOT NULL,
    details TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_admin_logs_admin_id (admin_id),
    KEY idx_admin_logs_created_at (created_at),
    CONSTRAINT fk_admin_logs_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Seed akun Administrator default (Email: admin@sapakreator.id | Sandi: admin12345)
INSERT INTO users (name, username, email, password_hash, role, currency, avatar, tier, balance, last_login_at)
VALUES (
    'Administrator SapaKreator',
    'admin',
    'admin@sapakreator.id',
    '$2y$10$aUKgJtmPt78Xm074AGf8WutDiBKSpL7kIB0u2SUtZPFbdoqQyEU5W',
    'admin',
    'IDR',
    'indigo-creator',
    10,
    0,
    NOW()
)
ON DUPLICATE KEY UPDATE
    role = 'admin',
    is_blocked = 0;

ALTER TABLE dukungan_masuk
  ADD COLUMN pengirim_user_id INT UNSIGNED NULL AFTER user_id,
  ADD COLUMN tujuan ENUM('umum','mabar','wishlist','kirimkirim') NOT NULL DEFAULT 'umum',
  ADD COLUMN tujuan_id INT UNSIGNED NULL,
  ADD COLUMN email_pendukung VARCHAR(150) NULL,
  ADD COLUMN snap_token VARCHAR(255) NULL,
  ADD COLUMN payment_type VARCHAR(50) NULL,
  ADD COLUMN paid_at DATETIME NULL,
  ADD COLUMN metadata JSON NULL,
  MODIFY status ENUM('pending','berhasil','gagal') NOT NULL DEFAULT 'pending';

CREATE TABLE payment_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_transaksi VARCHAR(50) NOT NULL,
  transaction_status VARCHAR(30),
  payload JSON NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX (kode_transaksi)
) ENGINE=InnoDB;

CREATE TABLE overlay_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  dukungan_id INT UNSIGNED NOT NULL,
  ditampilkan TINYINT(1) DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;