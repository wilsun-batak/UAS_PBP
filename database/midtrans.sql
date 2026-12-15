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