<?php
function ensure_admin_schema(): void
{
    if (!empty($_SESSION['admin_schema_v1'])) {
        return;
    }

    try {
        $pdo = db();

        // 1. Cek dan tambahkan kolom tambahan pada tabel users bila belum ada
        $userCols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM users')->fetchAll() as $col) {
            $userCols[(string) $col['Field']] = true;
        }

        if (!isset($userCols['role'])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('kreator','admin') NOT NULL DEFAULT 'kreator' AFTER password_hash");
        }
        if (!isset($userCols['is_blocked'])) {
            $pdo->exec('ALTER TABLE users ADD COLUMN is_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER role');
        }
        if (!isset($userCols['blocked_reason'])) {
            $pdo->exec('ALTER TABLE users ADD COLUMN blocked_reason VARCHAR(255) NULL DEFAULT NULL AFTER is_blocked');
        }
        if (!isset($userCols['tier_override'])) {
            $pdo->exec('ALTER TABLE users ADD COLUMN tier_override TINYINT UNSIGNED NULL DEFAULT NULL AFTER blocked_reason');
        }

        // 2. Cek dan tambahkan kolom admin_fee pada tabel cashout_history bila belum ada
        $coCols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM cashout_history')->fetchAll() as $col) {
            $coCols[(string) $col['Field']] = true;
        }
        if (!isset($coCols['admin_fee'])) {
            $pdo->exec('ALTER TABLE cashout_history ADD COLUMN admin_fee BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER amount');
        }

        // 3. Pastikan tabel system_settings tersedia beserta nilai default
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS system_settings (
                setting_key VARCHAR(64) NOT NULL,
                setting_value TEXT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $defaultSettings = [
            'min_cashout'         => '10000',
            'cashout_admin_fee'   => '0',
            'announcement_active' => '0',
            'announcement_type'   => 'info',
            'announcement_title'  => '',
            'announcement_body'   => '',
        ];
        $insSetting = $pdo->prepare('INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES (?, ?)');
        foreach ($defaultSettings as $k => $v) {
            $insSetting->execute([$k, $v]);
        }

        // 4. Pastikan tabel admin_logs tersedia
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS admin_logs (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        // 5. Pastikan minimal akun admin default (admin@sapakreator.id / admin12345) terdaftar
        $chkAdmin = $pdo->prepare('SELECT id, role FROM users WHERE email = ? LIMIT 1');
        $chkAdmin->execute(['admin@sapakreator.id']);
        $adminRow = $chkAdmin->fetch();

        if (!$adminRow) {
            $chkUname = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $chkUname->execute(['admin']);
            $adminUsername = $chkUname->fetch() ? 'admin_portal' : 'admin';

            $insAdmin = $pdo->prepare(
                'INSERT INTO users (name, username, email, password_hash, role, is_blocked, currency, avatar, tier, balance, last_login_at)
                 VALUES (?, ?, ?, ?, "admin", 0, "IDR", "indigo-creator", 10, 0, NOW())'
            );
            $insAdmin->execute([
                'Administrator SapaKreator',
                $adminUsername,
                'admin@sapakreator.id',
                '$2y$10$aUKgJtmPt78Xm074AGf8WutDiBKSpL7kIB0u2SUtZPFbdoqQyEU5W',
            ]);
        } elseif (($adminRow['role'] ?? '') !== 'admin') {
            $fixRole = $pdo->prepare('UPDATE users SET role = "admin", is_blocked = 0 WHERE id = ?');
            $fixRole->execute([(int) $adminRow['id']]);
        }

        $_SESSION['admin_schema_v1'] = 1;
    } catch (Throwable $e) {
        error_log('[SapaKreator Admin Schema Check Error] ' . $e->getMessage());
    }
}

/**
 * Ambil pengaturan global sistem (aturan cashout B5 & pengumuman global I3).
 */
function get_system_settings(bool $refresh = false): array
{
    static $cached = null;
    if (!$refresh && $cached !== null) {
        return $cached;
    }

    $defaults = [
        'min_cashout'         => 10000,
        'cashout_admin_fee'   => 0,
        'announcement_active' => false,
        'announcement_type'   => 'info',
        'announcement_title'  => '',
        'announcement_body'   => '',
    ];

    try {
        $rows = db()->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[(string) $r['setting_key']] = (string) ($r['setting_value'] ?? '');
        }

        $type = $map['announcement_type'] ?? 'info';
        if (!in_array($type, ['info', 'warning', 'urgent'], true)) {
            $type = 'info';
        }

        $cached = [
            'min_cashout'         => max(1000, (int) ($map['min_cashout'] ?? 10000)),
            'cashout_admin_fee'   => max(0, (int) ($map['cashout_admin_fee'] ?? 0)),
            'announcement_active' => (($map['announcement_active'] ?? '0') === '1'),
            'announcement_type'   => $type,
            'announcement_title'  => trim((string) ($map['announcement_title'] ?? '')),
            'announcement_body'   => trim((string) ($map['announcement_body'] ?? '')),
        ];
    } catch (Throwable $e) {
        error_log('[SapaKreator Get Settings Error] ' . $e->getMessage());
        $cached = $defaults;
    }

    return $cached;
}

/**
 * Simpan pasangan key-value ke tabel system_settings.
 */
function save_system_settings(array $pairs): void
{
    $pdo = db();
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value)
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($pairs as $key => $val) {
            $stmt->execute([(string) $key, (string) $val]);
        }
        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    get_system_settings(true);
}

/**
 * Catat aktivitas administrator ke tabel admin_logs (I2).
 */
function log_admin_action(int $adminId, string $actionType, string $targetLabel, string $details = ''): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO admin_logs (admin_id, action_type, target_label, details)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $adminId,
            mb_substr(trim($actionType), 0, 60),
            mb_substr(trim($targetLabel), 0, 190),
            trim($details) !== '' ? trim($details) : null,
        ]);
    } catch (Throwable $e) {
        error_log('[SapaKreator Admin Log Error] ' . $e->getMessage());
    }
}

/**
 * Render banner pengumuman global dari Admin di Dashboard Kreator (I3).
 */
function render_announcement_banner(): void
{
    $settings = get_system_settings();
    if (!$settings['announcement_active']) {
        return;
    }
    if ($settings['announcement_title'] === '' && $settings['announcement_body'] === '') {
        return;
    }

    $type = $settings['announcement_type'];
    $typeLabel = 'Pengumuman';
    if ($type === 'warning') {
        $typeLabel = 'Pemberitahuan Penting';
    } elseif ($type === 'urgent') {
        $typeLabel = 'Info Mendesak';
    }
    ?>
    <section class="announcement-banner announcement-<?= h($type) ?>" role="region" aria-label="Pengumuman Administrator">
        <div class="announcement-icon" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3zm-8.27 4a2 2 0 0 1-3.46 0"/>
            </svg>
        </div>
        <div class="announcement-content">
            <div class="announcement-head">
                <span class="announcement-tag"><?= h($typeLabel) ?></span>
                <?php if ($settings['announcement_title'] !== ''): ?>
                    <strong class="announcement-title"><?= h($settings['announcement_title']) ?></strong>
                <?php endif; ?>
            </div>
            <?php if ($settings['announcement_body'] !== ''): ?>
                <p class="announcement-body"><?= nl2br(h($settings['announcement_body'])) ?></p>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

/**
 * Bangun URL redirect untuk halaman Admin dengan query parameter bersih.
 */
function build_admin_url(string $page, array $params = []): string
{
    $allowedPages = ['dashboard', 'users', 'cashout', 'dukungan_masuk', 'logs'];
    $cleanPage = in_array($page, $allowedPages, true) ? $page : 'dashboard';

    $query = ['page' => $cleanPage];
    foreach ($params as $k => $v) {
        $strVal = trim((string) $v);
        if ($strVal !== '') {
            $query[(string) $k] = $strVal;
        }
    }

    return 'admin.php?' . http_build_query($query);
}

/**
 * Proses seluruh POST action khusus Administrator (diawali prefix "admin_").
 */
function handle_admin_post_action(string $action, int $adminId): void
{
    $pdo = db();

    // 1. I3 — Simpan Pengumuman / Banner Global
    if ($action === 'admin_save_announcement') {
        $isActive = isset($_POST['announcement_active']) ? '1' : '0';
        $rawType = trim((string) ($_POST['announcement_type'] ?? 'info'));
        $type = in_array($rawType, ['info', 'warning', 'urgent'], true) ? $rawType : 'info';
        $title = trim((string) ($_POST['announcement_title'] ?? ''));
        $body = trim((string) ($_POST['announcement_body'] ?? ''));

        if ($isActive === '1' && $title === '' && $body === '') {
            $_SESSION['flash_message'] = 'Harap isi judul atau pesan pengumuman terlebih dahulu sebelum mengaktifkan banner.';
            header('Location: ' . build_admin_url('dashboard'));
            exit;
        }

        save_system_settings([
            'announcement_active' => $isActive,
            'announcement_type'   => $type,
            'announcement_title'  => $title,
            'announcement_body'   => $body,
        ]);

        log_admin_action(
            $adminId,
            'Pengumuman Global',
            $isActive === '1' ? 'Banner Diaktifkan (' . strtoupper($type) . ')' : 'Banner Dinonaktifkan',
            ($title !== '' ? 'Judul: ' . $title . ' | ' : '') . ($body !== '' ? 'Pesan: ' . $body : 'Tanpa isi pesan')
        );

        $_SESSION['flash_message'] = $isActive === '1'
            ? 'Pengumuman global berhasil disimpan dan ditampilkan di Dashboard seluruh kreator.'
            : 'Pengumuman global berhasil disimpan dalam status nonaktif.';
        header('Location: ' . build_admin_url('dashboard'));
        exit;
    }

    // 2. A2 — Blokir / Aktifkan Akun Kreator
    if ($action === 'admin_toggle_block_user') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $mode = trim((string) ($_POST['block_mode'] ?? 'block'));
        $reason = trim((string) ($_POST['blocked_reason'] ?? ''));

        $stmt = $pdo->prepare('SELECT id, name, username, email, role, is_blocked FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();

        if (!$target || ($target['role'] ?? '') === 'admin') {
            $_SESSION['flash_message'] = 'Akun kreator tidak ditemukan atau tidak dapat diblokir.';
            header('Location: ' . build_admin_url('users'));
            exit;
        }

        $newBlocked = ($mode === 'unblock') ? 0 : 1;
        $finalReason = $newBlocked === 1
            ? ($reason !== '' ? $reason : 'Dinonaktifkan oleh Administrator.')
            : null;

        $upd = $pdo->prepare('UPDATE users SET is_blocked = ?, blocked_reason = ? WHERE id = ? AND role <> "admin"');
        $upd->execute([$newBlocked, $finalReason, $targetId]);

        $targetLabel = $target['name'] . ' (@' . $target['username'] . ' • #' . $targetId . ')';
        if ($newBlocked === 1) {
            log_admin_action($adminId, 'Blokir User', $targetLabel, 'Alasan: ' . $finalReason);
            $_SESSION['flash_message'] = 'Akun @' . $target['username'] . ' berhasil diblokir.';
        } else {
            log_admin_action($adminId, 'Aktifkan User', $targetLabel, 'Blokir akun dicabut dan diaktifkan kembali.');
            $_SESSION['flash_message'] = 'Akun @' . $target['username'] . ' berhasil diaktifkan kembali.';
        }

        header('Location: ' . build_admin_url('users', [
            'q'     => $_POST['return_q'] ?? '',
            'block' => $_POST['return_block'] ?? '',
        ]));
        exit;
    }

    // 3. A3 — Ubah Tier & Saldo User Secara Manual + Catatan Alasan Wajib
    if ($action === 'admin_adjust_user_tier_balance') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $rawBalance = (int) ($_POST['balance'] ?? 0);
        $newBalance = max(0, $rawBalance);
        $tierMode = trim((string) ($_POST['tier_mode'] ?? 'auto'));
        $reason = trim((string) ($_POST['reason'] ?? ''));

        if ($reason === '') {
            $_SESSION['flash_message'] = 'Catatan alasan wajib diisi saat mengubah saldo atau tier kreator secara manual.';
            header('Location: ' . build_admin_url('users', ['manage' => $targetId]));
            exit;
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'SELECT id, name, username, role, balance, tier, tier_override
                 FROM users
                 WHERE id = ?
                 FOR UPDATE'
            );
            $stmt->execute([$targetId]);
            $target = $stmt->fetch();

            if (!$target || ($target['role'] ?? '') === 'admin') {
                $pdo->rollBack();
                $_SESSION['flash_message'] = 'Akun kreator tidak valid untuk diubah.';
                header('Location: ' . build_admin_url('users'));
                exit;
            }

            $oldBalance = (int) $target['balance'];
            $oldTier = clamp_tier($target['tier']);
            $oldModeLabel = $target['tier_override'] !== null ? 'Manual' : 'Otomatis';

            if ($tierMode === 'auto') {
                $totals = get_user_tier_activity_totals($targetId);
                $finalTier = calculate_tier_from_total($totals['combined']);
                $tierOverride = null;
                $newModeLabel = 'Otomatis Masuk & Keluar';
            } else {
                $finalTier = clamp_tier($tierMode);
                $tierOverride = $finalTier;
                $newModeLabel = 'Manual Admin';
            }

            $upd = $pdo->prepare(
                'UPDATE users SET balance = ?, tier = ?, tier_override = ? WHERE id = ? AND role <> "admin"'
            );
            $upd->execute([$newBalance, $finalTier, $tierOverride, $targetId]);

            $pdo->commit();

            $targetLabel = $target['name'] . ' (@' . $target['username'] . ' • #' . $targetId . ')';
            $details = 'Saldo: ' . format_rupiah($oldBalance) . ' → ' . format_rupiah($newBalance)
                . ' | Tier: Tier ' . $oldTier . ' (' . $oldModeLabel . ') → Tier ' . $finalTier . ' (' . $newModeLabel . ')'
                . ' | Alasan: ' . $reason;

            log_admin_action($adminId, 'Ubah Saldo & Tier', $targetLabel, $details);
            $_SESSION['flash_message'] = 'Saldo & Tier untuk @' . $target['username'] . ' berhasil diperbarui.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[SapaKreator Admin Adjust User Error] ' . $e->getMessage());
            $_SESSION['flash_message'] = 'Gagal memperbarui saldo dan tier user.';
        }

        header('Location: ' . build_admin_url('users', ['manage' => $targetId]));
        exit;
    }

    // 4. A4 — Reset Password User
    if ($action === 'admin_reset_user_password') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $newPass = (string) ($_POST['new_password'] ?? '');
        $reason = trim((string) ($_POST['reason'] ?? ''));

        if (strlen($newPass) < 8) {
            $_SESSION['flash_message'] = 'Password baru minimal harus 8 karakter.';
            header('Location: ' . build_admin_url('users', ['manage' => $targetId]));
            exit;
        }

        $stmt = $pdo->prepare('SELECT id, name, username, role FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();

        if (!$target || ($target['role'] ?? '') === 'admin') {
            $_SESSION['flash_message'] = 'Akun kreator tidak ditemukan atau tidak dapat direset.';
            header('Location: ' . build_admin_url('users'));
            exit;
        }

        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND role <> "admin"');
        $upd->execute([$hash, $targetId]);

        $targetLabel = $target['name'] . ' (@' . $target['username'] . ' • #' . $targetId . ')';
        log_admin_action(
            $adminId,
            'Reset Password',
            $targetLabel,
            $reason !== '' ? 'Password direset oleh Admin. Catatan: ' . $reason : 'Password akun kreator direset oleh Admin.'
        );

        $_SESSION['flash_message'] = 'Password akun @' . $target['username'] . ' berhasil direset.';
        header('Location: ' . build_admin_url('users', ['manage' => $targetId]));
        exit;
    }

    // 5. A5 — Hapus Akun User (Beserta Seluruh Data Terkait via ON DELETE CASCADE)
    if ($action === 'admin_delete_user') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $reason = trim((string) ($_POST['reason'] ?? ''));

        $stmt = $pdo->prepare('SELECT id, name, username, email, avatar, role FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();

        if (!$target || ($target['role'] ?? '') === 'admin' || (int) $target['id'] === $adminId) {
            $_SESSION['flash_message'] = 'Akun tidak ditemukan atau merupakan akun Administrator yang dilindungi.';
            header('Location: ' . build_admin_url('users'));
            exit;
        }

        $del = $pdo->prepare('DELETE FROM users WHERE id = ? AND role <> "admin"');
        $del->execute([$targetId]);

        if ($del->rowCount() > 0) {
            $avatarPath = (string) ($target['avatar'] ?? '');
            if (preg_match('/^uploads\/avatars\/[a-zA-Z0-9._-]+$/', $avatarPath)) {
                $fullAvatar = __DIR__ . '/../' . $avatarPath;
                if (is_file($fullAvatar)) {
                    @unlink($fullAvatar);
                }
            }

            $targetLabel = $target['name'] . ' (@' . $target['username'] . ' • ' . $target['email'] . ')';
            log_admin_action(
                $adminId,
                'Hapus User',
                $targetLabel,
                'Akun kreator beserta seluruh data fitur dihapus permanen.' . ($reason !== '' ? ' Alasan: ' . $reason : '')
            );
            $_SESSION['flash_message'] = 'Akun kreator @' . $target['username'] . ' beserta seluruh datanya berhasil dihapus.';
        }

        header('Location: ' . build_admin_url('users'));
        exit;
    }

    // 6. B5 — Atur Minimal Cashout & Biaya Admin per Penarikan
    if ($action === 'admin_save_cashout_rules') {
        $minCashout = max(1000, (int) ($_POST['min_cashout'] ?? 10000));
        $adminFee = max(0, (int) ($_POST['cashout_admin_fee'] ?? 0));

        if ($adminFee >= $minCashout) {
            $_SESSION['flash_message'] = 'Minimal cashout harus lebih besar daripada biaya admin per penarikan.';
            header('Location: ' . build_admin_url('cashout'));
            exit;
        }

        save_system_settings([
            'min_cashout'       => (string) $minCashout,
            'cashout_admin_fee' => (string) $adminFee,
        ]);

        log_admin_action(
            $adminId,
            'Aturan Cashout',
            'Pengaturan Global Pembayaran',
            'Minimal Cashout: ' . format_rupiah($minCashout) . ' | Biaya Admin: ' . format_rupiah($adminFee)
        );

        $_SESSION['flash_message'] = 'Pengaturan minimal cashout (' . format_rupiah($minCashout) . ') dan biaya admin (' . format_rupiah($adminFee) . ') berhasil disimpan.';
        header('Location: ' . build_admin_url('cashout', ['status' => $_POST['return_status'] ?? '']));
        exit;
    }

    // 7. B1 & B2 — Ubah Status Cashout: Diproses -> Berhasil (Selesai) atau Gagal (Refund Saldo Otomatis)
    if ($action === 'admin_update_cashout_status') {
        $cashoutId = (int) ($_POST['cashout_id'] ?? 0);
        $rawDecision = strtolower(trim((string) ($_POST['decision'] ?? 'berhasil')));
        $isFail = ($rawDecision === 'gagal');
        $newStatus = $isFail ? 'Gagal' : 'Selesai';
        $returnStatus = trim((string) ($_POST['return_status'] ?? ''));

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'SELECT ch.id, ch.user_id, ch.kode_transaksi, ch.amount, ch.admin_fee, ch.target, ch.status,
                        u.name, u.username
                 FROM cashout_history ch
                 JOIN users u ON u.id = ch.user_id
                 WHERE ch.id = ?
                 FOR UPDATE'
            );
            $stmt->execute([$cashoutId]);
            $row = $stmt->fetch();

            if (!$row) {
                $pdo->rollBack();
                $_SESSION['flash_message'] = 'Data permintaan cashout tidak ditemukan.';
            } elseif ($row['status'] !== 'Diproses') {
                $pdo->rollBack();
                $_SESSION['flash_message'] = 'Transaksi cashout ' . $row['kode_transaksi'] . ' sudah berstatus "' . $row['status'] . '".';
            } else {
                $gross = (int) $row['amount'];
                $fee = (int) ($row['admin_fee'] ?? 0);
                $net = max(0, $gross - $fee);
                $creatorId = (int) $row['user_id'];

                $upd = $pdo->prepare('UPDATE cashout_history SET status = ? WHERE id = ? AND status = "Diproses"');
                $upd->execute([$newStatus, $cashoutId]);

                if ($isFail) {
                    $lockUser = $pdo->prepare('SELECT balance FROM users WHERE id = ? FOR UPDATE');
                    $lockUser->execute([$creatorId]);
                    $refundBal = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
                    $refundBal->execute([$gross, $creatorId]);
                }

                $pdo->commit();

                if ($isFail) {
                    log_admin_action(
                        $adminId,
                        'Cashout Gagal',
                        $row['kode_transaksi'] . ' • @' . $row['username'],
                        'Status Diproses → Gagal | Saldo ' . format_rupiah($gross) . ' dikembalikan otomatis ke saldo @' . $row['username'] . '.'
                    );
                    $_SESSION['flash_message'] = 'Cashout ' . $row['kode_transaksi'] . ' ditandai Gagal dan saldo ' . format_rupiah($gross) . ' telah dikembalikan ke @' . $row['username'] . '.';
                } else {
                    log_admin_action(
                        $adminId,
                        'Cashout Berhasil',
                        $row['kode_transaksi'] . ' • @' . $row['username'],
                        'Status Diproses → Selesai | Tarik: ' . format_rupiah($gross)
                        . ' (Biaya Admin: ' . format_rupiah($fee) . ', Ditransfer Bersih: ' . format_rupiah($net) . ') ke ' . $row['target']
                    );
                    $_SESSION['flash_message'] = 'Cashout ' . $row['kode_transaksi'] . ' (@' . $row['username'] . ') berhasil diselesaikan.';
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[SapaKreator Admin Update Cashout Error] ' . $e->getMessage());
            $_SESSION['flash_message'] = 'Gagal memperbarui status cashout.';
        }

        $returnPage = (($_POST['return_page'] ?? '') === 'dashboard') ? 'dashboard' : 'cashout';
        header('Location: ' . build_admin_url($returnPage, ['status' => $returnStatus]));
        exit;
    }

    $_SESSION['flash_message'] = 'Aksi administrator tidak dikenali.';
    header('Location: ' . build_admin_url('dashboard'));
    exit;
}

/**
 * Render Navigation Drawer & Topbar khusus Administrator (5 menu utama).
 */
function render_admin_navbar(string $activeSection, array $badges = []): void
{
    $admin = get_active_admin();
    $avatarSrc = get_avatar_src($admin['avatar']);

    $adminMenus = [
        'dashboard' => [
            'label' => 'Dashboard & Banner',
            'href'  => 'admin.php?page=dashboard',
            'badge' => null,
            'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 11h6a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1zm0 10h6a1 1 0 0 0 1-1v-6a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1zm10 0h6a1 1 0 0 0 1-1v-6a1 1 0 0 0-1-1h-6a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1zm0-10h6a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1h-6a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1z"/></svg>',
        ],
        'users' => [
            'label' => 'Manajemen User',
            'href'  => 'admin.php?page=users',
            'badge' => $badges['users'] ?? null,
            'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        ],
        'cashout' => [
            'label' => 'Pembayaran Cashout',
            'href'  => 'admin.php?page=cashout',
            'badge' => $badges['cashout'] ?? null,
            'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
        ],
        'dukungan_masuk' => [
            'label' => 'Dukungan Masuk',
            'href'  => 'admin.php?page=dukungan_masuk',
            'badge' => $badges['dukungan_masuk'] ?? null,
            'icon'  => '<img src="assets/maskot-dukungan-masuk-cashout-hd.png" alt="" width="24" height="24" class="drawer-mascot-img">',
        ],
        'logs' => [
            'label' => 'Log Aktivitas Admin',
            'href'  => 'admin.php?page=logs',
            'badge' => null,
            'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
        ],
    ];

    $activeTitle = isset($adminMenus[$activeSection])
        ? 'Panel Admin — ' . $adminMenus[$activeSection]['label']
        : 'Panel Administrator';
    ?>
    <script>
    (function () {
        try {
            if (localStorage.getItem('sapakreator_theme') === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        } catch (e) {}
        try {
            if (window.innerWidth >= 1024 && sessionStorage.getItem('sapakreator_drawer_collapsed') === '1') {
                document.body.classList.add('drawer-collapsed');
            }
        } catch (e) {}
    })();
    </script>
    <div id="appDrawerBackdrop" class="app-drawer-backdrop" aria-hidden="true"></div>

    <aside id="appDrawer" class="app-drawer" aria-label="Navigation Drawer Administrator">
        <div class="drawer-header">
            <a href="admin.php?page=dashboard" class="app-brand" title="Panel Administrator SapaKreator">
                <span class="app-brand-icon" aria-hidden="true">
                    <img src="assets/logo-saweria.jpg" alt="Saweria" width="38" height="38" class="brand-logo-img">
                </span>
                <span class="app-brand-name">SapaKreator</span>
            </a>

            <button type="button" id="drawerCloseBtn" class="drawer-close-btn" aria-label="Tutup Navigation Drawer">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="18" y1="6" x2="6" y2="18"/>
                    <line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>

        <div class="drawer-profile">
            <a href="admin.php?page=dashboard" class="drawer-profile-avatar" title="<?= h($admin['name']) ?>">
                <img src="<?= h($avatarSrc) ?>" alt="<?= h($admin['name']) ?>" width="44" height="44">
            </a>
            <div class="drawer-profile-info">
                <div class="drawer-profile-name"><?= h($admin['name']) ?></div>
                <div class="drawer-profile-handle"><?= h($admin['gmail']) ?></div>
                <span class="drawer-profile-tier admin-role-pill">Administrator</span>
            </div>
        </div>

        <nav class="drawer-nav" aria-label="Menu Administrator">
            <div class="drawer-section-label">Menu Administrator</div>
            <?php foreach ($adminMenus as $key => $item): ?>
                <?php
                $isActive = ($activeSection === $key);
                $badgeVal = $item['badge'];
                ?>
                <a href="<?= h($item['href']) ?>" class="drawer-link<?= $isActive ? ' active' : '' ?>">
                    <span class="drawer-link-icon"><?= $item['icon'] ?></span>
                    <span style="flex: 1;"><?= h($item['label']) ?></span>
                    <?php if ($badgeVal !== null && (int) $badgeVal > 0): ?>
                        <span class="drawer-count-badge"><?= (int) $badgeVal ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="drawer-footer">
            <a href="admin.php?logout=1" class="drawer-logout-btn" title="Keluar ke Halaman Login">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                    <polyline points="16 17 21 12 16 7"/>
                    <line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
                <span>Keluar (Logout)</span>
            </a>
        </div>
    </aside>

    <header class="app-topbar">
        <div class="app-topbar-left">
            <button type="button" id="drawerToggleBtn" class="drawer-toggle-btn" aria-label="Buka atau tutup menu" aria-controls="appDrawer" aria-expanded="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"/>
                    <line x1="3" y1="12" x2="21" y2="12"/>
                    <line x1="3" y1="18" x2="21" y2="18"/>
                </svg>
            </button>
            <span class="app-topbar-title"><?= h($activeTitle) ?></span>
        </div>

        <div class="app-topbar-right">
            <button type="button" id="themeToggleBtn" class="theme-toggle-btn" aria-label="Ganti tema terang atau gelap" title="Ganti Tema (Terang / Gelap)">
                <svg class="theme-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="5"/>
                    <line x1="12" y1="1" x2="12" y2="3"/>
                    <line x1="12" y1="21" x2="12" y2="23"/>
                    <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/>
                    <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
                    <line x1="1" y1="12" x2="3" y2="12"/>
                    <line x1="21" y1="12" x2="23" y2="12"/>
                    <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
                    <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
                </svg>
                <svg class="theme-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                </svg>
                <span class="theme-toggle-label">Gelap</span>
            </button>
            <span class="app-nav-tier admin-role-pill">Admin</span>
            <a href="admin.php?page=dashboard" class="app-nav-avatar" title="<?= h($admin['name']) ?>">
                <img src="<?= h($avatarSrc) ?>" alt="<?= h($admin['name']) ?>" width="38" height="38">
            </a>
        </div>
    </header>

    <script>
    (function () {
        if (window.__appDrawerInit) {
            return;
        }
        window.__appDrawerInit = true;

        var STORAGE_KEY = 'sapakreator_drawer_collapsed';
        var toggleBtn = document.getElementById('drawerToggleBtn');
        var closeBtn = document.getElementById('drawerCloseBtn');
        var backdrop = document.getElementById('appDrawerBackdrop');
        var body = document.body;

        function isDesktop() {
            return window.innerWidth >= 1024;
        }

        function syncAria() {
            if (!toggleBtn) {
                return;
            }
            var expanded = isDesktop()
                ? !body.classList.contains('drawer-collapsed')
                : body.classList.contains('drawer-open');
            toggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }

        try {
            if (isDesktop() && sessionStorage.getItem(STORAGE_KEY) === '1') {
                body.classList.add('drawer-collapsed');
            }
        } catch (e) {}
        syncAria();

        if (window.requestAnimationFrame) {
            window.requestAnimationFrame(function () {
                window.requestAnimationFrame(function () {
                    body.classList.add('drawer-ready');
                });
            });
        } else {
            body.classList.add('drawer-ready');
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                if (isDesktop()) {
                    var collapsed = body.classList.toggle('drawer-collapsed');
                    try {
                        sessionStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
                    } catch (e) {}
                } else {
                    body.classList.toggle('drawer-open');
                }
                syncAria();
            });
        }

        function closeDrawer() {
            if (isDesktop()) {
                body.classList.add('drawer-collapsed');
                try {
                    sessionStorage.setItem(STORAGE_KEY, '1');
                } catch (e) {}
            } else {
                body.classList.remove('drawer-open');
            }
            syncAria();
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', closeDrawer);
        }

        if (backdrop) {
            backdrop.addEventListener('click', function () {
                body.classList.remove('drawer-open');
                syncAria();
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !isDesktop() && body.classList.contains('drawer-open')) {
                body.classList.remove('drawer-open');
                syncAria();
            }
        });

        window.addEventListener('resize', function () {
            if (isDesktop()) {
                body.classList.remove('drawer-open');
            }
            syncAria();
        });
    })();

    (function () {
        if (window.__sapakreatorThemeInit) {
            return;
        }
        window.__sapakreatorThemeInit = true;

        var THEME_KEY = 'sapakreator_theme';
        var root = document.documentElement;
        var btn = document.getElementById('themeToggleBtn');

        function applyTheme(theme) {
            var isDark = theme === 'dark';
            if (isDark) {
                root.setAttribute('data-theme', 'dark');
            } else {
                root.removeAttribute('data-theme');
            }
            if (btn) {
                var label = btn.querySelector('.theme-toggle-label');
                if (label) {
                    label.textContent = isDark ? 'Terang' : 'Gelap';
                }
                btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
                btn.setAttribute('title', isDark ? 'Ubah ke Tema Terang' : 'Ubah ke Tema Gelap');
            }
        }

        var savedTheme = 'light';
        try {
            var stored = localStorage.getItem(THEME_KEY);
            if (stored === 'dark' || stored === 'light') {
                savedTheme = stored;
            }
        } catch (e) {}

        applyTheme(savedTheme);

        if (btn) {
            btn.addEventListener('click', function () {
                var nextTheme = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                try {
                    localStorage.setItem(THEME_KEY, nextTheme);
                } catch (e) {}
                applyTheme(nextTheme);
            });
        }
    })();
    </script>
    <?php
}
