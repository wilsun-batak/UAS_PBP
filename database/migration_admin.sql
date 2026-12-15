-- =========================================================
-- Migrasi Non-Destruktif: Role & Panel Administrator SapaKreator
-- Aman dijalankan pada database sapakreator_db yang sudah berisi data
-- Kompatibel dengan MariaDB 10.4+ (XAMPP)
-- =========================================================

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
