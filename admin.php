<?php
require_once __DIR__ . '/includes/session.php';
require_admin();

$pdo = db();
$adminUser = get_active_admin();
$flashMessage = get_flash_message();
$sysSettings = get_system_settings();

$allowedPages = ['dashboard', 'users', 'cashout', 'dukungan_masuk', 'logs'];
$activePage = strtolower(trim((string) ($_GET['page'] ?? 'dashboard')));
if (!in_array($activePage, $allowedPages, true)) {
    $activePage = 'dashboard';
}

// Hitung badge notifikasi untuk sidebar Admin
$badgeUsersCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'kreator'")->fetchColumn();
$badgePendingCashout = (int) $pdo->query("SELECT COUNT(*) FROM cashout_history WHERE status = 'Diproses'")->fetchColumn();
$badgePendingMasuk = (int) $pdo->query("SELECT COUNT(*) FROM dukungan_masuk WHERE status = 'pending'")->fetchColumn();

$sidebarBadges = [
    'users'          => $badgeUsersCount,
    'cashout'        => $badgePendingCashout,
    'dukungan_masuk' => $badgePendingMasuk,
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Administrator — SapaKreator</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<?php render_admin_navbar($activePage, $sidebarBadges); ?>

<div class="app-hero-backdrop"></div>

<main class="app-container">
    <?php if ($flashMessage !== ''): ?>
        <div class="app-flash" role="status"><?= h($flashMessage) ?></div>
    <?php endif; ?>

    <?php if ($activePage === 'dashboard'): ?>
        <?php
        // --- I1: RINGKASAN ANGKA DASHBOARD ADMIN ---
        $userStats = $pdo->query(
            "SELECT
                COUNT(*) AS total_kreator,
                COALESCE(SUM(CASE WHEN is_blocked = 1 THEN 1 ELSE 0 END), 0) AS total_blocked,
                COALESCE(SUM(balance), 0) AS total_balance
             FROM users
             WHERE role = 'kreator'"
        )->fetch();

        $pendingCashoutRow = $pdo->query(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total_amount
             FROM cashout_history
             WHERE status = 'Diproses'"
        )->fetch();

        $todayMasukRow = $pdo->query(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'berhasil' THEN 1 ELSE 0 END), 0) AS ok_cnt,
                COALESCE(SUM(CASE WHEN status = 'berhasil' THEN amount ELSE 0 END), 0) AS ok_amount,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_cnt
             FROM dukungan_masuk
             WHERE created_at >= CURDATE() AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"
        )->fetch();

        $recentLogs = $pdo->query(
            "SELECT l.id, l.action_type, l.target_label, l.details, l.created_at, u.name AS admin_name
             FROM admin_logs l
             JOIN users u ON u.id = l.admin_id
             ORDER BY l.created_at DESC, l.id DESC
             LIMIT 5"
        )->fetchAll();
        ?>

        <section class="page-banner-card">
            <div class="page-banner-left">
                <span class="page-banner-icon tile-keluar" aria-hidden="true">
                    <img src="assets/logo-saweria.jpg" alt="Admin" class="banner-mascot-img" width="52" height="52" style="border-radius: 12px; object-fit: cover;">
                </span>
                <div>
                    <h1>Dashboard Administrator</h1>
                    <p>Pusat kendali user kreator, pembayaran cashout, monitoring dukungan masuk, dan pengumuman global.</p>
                </div>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="admin.php?page=cashout&amp;status=Diproses" class="theme-btn theme-btn-pink">
                    Cashout Menunggu (<?= (int) ($pendingCashoutRow['cnt'] ?? 0) ?>)
                </a>
                <a href="admin.php?page=users" class="theme-btn theme-btn-primary">Kelola Kreator</a>
            </div>
        </section>

        <!-- I1: 4 Kartu Statistik Utama -->
        <div class="admin-stats-grid">
            <div class="stat-card">
                <div class="stat-card-label">Total User Kreator</div>
                <div class="stat-card-value"><?= (int) ($userStats['total_kreator'] ?? 0) ?> Akun</div>
                <div class="stat-card-sub">
                    <?= (int) ($userStats['total_kreator'] ?? 0) - (int) ($userStats['total_blocked'] ?? 0) ?> aktif &bull;
                    <?= (int) ($userStats['total_blocked'] ?? 0) ?> diblokir
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-card-label">Total Saldo Kreator</div>
                <div class="stat-card-value" style="color: #1d4ed8;"><?= h(format_rupiah($userStats['total_balance'] ?? 0)) ?></div>
                <div class="stat-card-sub">Akumulasi saldo aktif seluruh kreator</div>
            </div>

            <div class="stat-card">
                <div class="stat-card-label">Cashout Menunggu</div>
                <div class="stat-card-value" style="color: #be185d;"><?= (int) ($pendingCashoutRow['cnt'] ?? 0) ?> Permintaan</div>
                <div class="stat-card-sub">Total <?= h(format_rupiah($pendingCashoutRow['total_amount'] ?? 0)) ?> berstatus Diproses</div>
            </div>

            <div class="stat-card">
                <div class="stat-card-label">Dukungan Masuk Hari Ini</div>
                <div class="stat-card-value" style="color: #047857;"><?= h(format_rupiah($todayMasukRow['ok_amount'] ?? 0)) ?></div>
                <div class="stat-card-sub">
                    <?= (int) ($todayMasukRow['ok_cnt'] ?? 0) ?> berhasil &bull; <?= (int) ($todayMasukRow['pending_cnt'] ?? 0) ?> pending
                </div>
            </div>
        </div>

        <div class="feature-grid-equal">
            <!-- I3: Pengumuman / Banner Global untuk Dashboard Kreator -->
            <section class="theme-card">
                <div class="card-header-row" style="margin-bottom: 16px;">
                    <div>
                        <h2 class="card-title" style="font-size: 18px;">Pengumuman / Banner Global</h2>
                        <p class="card-subtitle">Tampilkan informasi penting di bagian atas Dashboard seluruh kreator</p>
                    </div>
                    <span class="status-pill <?= $sysSettings['announcement_active'] ? 'status-open' : 'status-done' ?>">
                        <?= $sysSettings['announcement_active'] ? 'Banner Aktif' : 'Nonaktif' ?>
                    </span>
                </div>

                <?php
                $initType = $sysSettings['announcement_type'];
                $initTag = 'Pengumuman';
                if ($initType === 'warning') {
                    $initTag = 'Pemberitahuan Penting';
                } elseif ($initType === 'urgent') {
                    $initTag = 'Info Mendesak';
                }
                $hasInitPreview = ($sysSettings['announcement_title'] !== '' || $sysSettings['announcement_body'] !== '');
                ?>
                <div id="annLivePreviewWrap" style="margin-bottom: 16px; <?= $hasInitPreview ? '' : 'display: none;' ?>">
                    <section id="annLivePreview" class="announcement-banner announcement-<?= h($initType) ?>" style="margin-bottom: 0;" aria-label="Pratinjau Pengumuman">
                        <div class="announcement-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3zm-8.27 4a2 2 0 0 1-3.46 0"/>
                            </svg>
                        </div>
                        <div class="announcement-content">
                            <div class="announcement-head">
                                <span id="annPreviewTag" class="announcement-tag"><?= h($initTag) ?></span>
                                <strong id="annPreviewTitle" class="announcement-title"><?= h($sysSettings['announcement_title']) ?></strong>
                            </div>
                            <p id="annPreviewBody" class="announcement-body" style="white-space: pre-line;"><?= h($sysSettings['announcement_body']) ?></p>
                        </div>
                    </section>
                </div>

                <form method="post" action="admin.php?page=dashboard" class="theme-form-stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="admin_save_announcement">

                    <label style="display: inline-flex; align-items: center; gap: 10px; font-size: 13.5px; font-weight: 700; cursor: pointer;">
                        <input id="annActiveCheck" type="checkbox" name="announcement_active" value="1" <?= $sysSettings['announcement_active'] ? 'checked' : '' ?>>
                        <span>Tampilkan Banner Pengumuman di Dashboard Semua Kreator</span>
                    </label>

                    <div class="theme-form-group">
                        <label for="annTitle">Judul Pengumuman</label>
                        <input id="annTitle" name="announcement_title" type="text" class="theme-input" placeholder="Contoh: Jadwal Pencairan Cashout Akhir Pekan" value="<?= h($sysSettings['announcement_title']) ?>">
                    </div>

                    <div class="theme-form-group">
                        <label for="annType">Tipe Warna Banner</label>
                        <select id="annType" name="announcement_type" class="theme-select">
                            <option value="info" <?= $sysSettings['announcement_type'] === 'info' ? 'selected' : '' ?>>Informasi (Biru)</option>
                            <option value="warning" <?= $sysSettings['announcement_type'] === 'warning' ? 'selected' : '' ?>>Peringatan (Kuning Emas)</option>
                            <option value="urgent" <?= $sysSettings['announcement_type'] === 'urgent' ? 'selected' : '' ?>>Penting / Mendesak (Merah Muda)</option>
                        </select>
                    </div>

                    <div class="theme-form-group">
                        <label for="annBody">Isi Pesan Pengumuman</label>
                        <textarea id="annBody" name="announcement_body" class="theme-textarea" placeholder="Tulis isi pengumuman untuk seluruh kreator..."><?= h($sysSettings['announcement_body']) ?></textarea>
                    </div>

                    <div>
                        <button type="submit" class="theme-btn theme-btn-primary">Simpan Pengumuman Global</button>
                    </div>
                </form>

                <script>
                (function () {
                    var titleEl = document.getElementById('annTitle');
                    var typeEl = document.getElementById('annType');
                    var bodyEl = document.getElementById('annBody');
                    var wrapEl = document.getElementById('annLivePreviewWrap');
                    var boxEl = document.getElementById('annLivePreview');
                    var pTag = document.getElementById('annPreviewTag');
                    var pTitle = document.getElementById('annPreviewTitle');
                    var pBody = document.getElementById('annPreviewBody');
                    if (!titleEl || !typeEl || !bodyEl || !wrapEl || !boxEl) return;

                    var tagMap = {
                        info: 'Pengumuman',
                        warning: 'Pemberitahuan Penting',
                        urgent: 'Info Mendesak'
                    };

                    function syncPreview() {
                        var tVal = titleEl.value.trim();
                        var bVal = bodyEl.value.trim();
                        var kind = typeEl.value || 'info';
                        if (tVal === '' && bVal === '') {
                            wrapEl.style.display = 'none';
                            return;
                        }
                        wrapEl.style.display = '';
                        boxEl.className = 'announcement-banner announcement-' + kind;
                        if (pTag) pTag.textContent = tagMap[kind] || 'Pengumuman';
                        if (pTitle) pTitle.textContent = tVal;
                        if (pBody) pBody.textContent = bVal;
                    }

                    titleEl.addEventListener('input', syncPreview);
                    bodyEl.addEventListener('input', syncPreview);
                    typeEl.addEventListener('change', syncPreview);
                })();
                </script>
            </section>

            <!-- Log Aktivitas Terbaru -->
            <section class="theme-card">
                <div class="card-header-row" style="margin-bottom: 14px;">
                    <div>
                        <h2 class="card-title" style="font-size: 18px;">Log Aktivitas Terbaru</h2>
                        <p class="card-subtitle">5 tindakan terakhir yang dilakukan Administrator</p>
                    </div>
                    <a href="admin.php?page=logs" class="theme-btn theme-btn-soft theme-btn-sm">Semua Log &rarr;</a>
                </div>

                <?php if (empty($recentLogs)): ?>
                    <div class="theme-item-card">
                        <p>Belum ada catatan aktivitas admin.</p>
                    </div>
                <?php else: ?>
                    <div class="theme-list">
                        <?php foreach ($recentLogs as $lg): ?>
                            <div class="theme-item-card" style="align-items: flex-start;">
                                <div style="flex: 1;">
                                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                        <span class="status-pill status-active"><?= h($lg['action_type']) ?></span>
                                        <strong style="font-size: 13px;"><?= h($lg['target_label']) ?></strong>
                                        <span style="font-size: 11.5px; color: var(--muted);"><?= h(format_waktu($lg['created_at'])) ?></span>
                                    </div>
                                    <?php if (!empty($lg['details'])): ?>
                                        <p><?= h($lg['details']) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>

    <?php elseif ($activePage === 'users'): ?>
        <?php
        //MANAJEMEN USER / KREATOR 
        $q = trim((string) ($_GET['q'] ?? ''));
        $filterTier = (int) ($_GET['tier'] ?? 0);
        $filterBlock = trim((string) ($_GET['block'] ?? ''));
        $dateFrom = trim((string) ($_GET['date_from'] ?? ''));
        $dateTo = trim((string) ($_GET['date_to'] ?? ''));
        $sort = trim((string) ($_GET['sort'] ?? 'newest'));
        $manageId = (int) ($_GET['manage'] ?? 0);

        $where = ["u.role = 'kreator'"];
        $params = [];

        if ($q !== '') {
            $like = '%' . strtolower($q) . '%';
            $where[] = '(LOWER(u.name) LIKE ? OR LOWER(u.username) LIKE ? OR LOWER(u.email) LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if ($filterTier >= 1 && $filterTier <= 10) {
            $where[] = 'u.tier = ?';
            $params[] = $filterTier;
        }
        if ($filterBlock === 'active') {
            $where[] = 'u.is_blocked = 0';
        } elseif ($filterBlock === 'blocked') {
            $where[] = 'u.is_blocked = 1';
        }
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'DATE(u.created_at) >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'DATE(u.created_at) <= ?';
            $params[] = $dateTo;
        }

        $orderBy = 'u.created_at DESC, u.id DESC';
        if ($sort === 'oldest') {
            $orderBy = 'u.created_at ASC, u.id ASC';
        } elseif ($sort === 'balance_desc') {
            $orderBy = 'u.balance DESC, u.id DESC';
        } elseif ($sort === 'tier_desc') {
            $orderBy = 'u.tier DESC, u.balance DESC';
        }

        $sqlUsers = 'SELECT u.id, u.name, u.username, u.email, u.avatar, u.tier, u.tier_override,
                            u.balance, u.is_blocked, COALESCE(u.blocked_reason, "") AS blocked_reason,
                            u.last_login_at, u.created_at
                     FROM users u
                     WHERE ' . implode(' AND ', $where) . '
                     ORDER BY ' . $orderBy;

        $uStmt = $pdo->prepare($sqlUsers);
        $uStmt->execute($params);
        $usersList = $uStmt->fetchAll();

        $managedUser = null;
        if ($manageId > 0) {
            $mStmt = $pdo->prepare(
                "SELECT id, name, username, email, avatar, tier, tier_override, balance,
                        is_blocked, COALESCE(blocked_reason, '') AS blocked_reason, created_at
                 FROM users
                 WHERE id = ? AND role = 'kreator'
                 LIMIT 1"
            );
            $mStmt->execute([$manageId]);
            $managedUser = $mStmt->fetch();
        }
        ?>

        <section class="page-banner-card">
            <div class="page-banner-left">
                <span class="page-banner-icon tile-mabar" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                        <circle cx="9" cy="7" r="4"/>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                    </svg>
                </span>
                <div>
                    <h1>Manajemen User / Kreator</h1>
                    <p>Cari &amp; filter akun kreator, blokir/aktifkan akun, sesuaikan saldo &amp; tier, reset sandi, atau hapus akun.</p>
                </div>
            </div>
            <span class="status-pill status-active"><?= count($usersList) ?> Kreator Ditampilkan</span>
        </section>

        <?php if ($managedUser): ?>
            <?php
            $mId = (int) $managedUser['id'];
            $mTier = clamp_tier($managedUser['tier']);
            $mIsManualTier = ($managedUser['tier_override'] !== null);
            $mBlocked = ((int) $managedUser['is_blocked'] === 1);
            ?>
            <!-- Panel Kelola Detail Kreator (A2, A3, A4, A5) -->
            <section id="managePanel" class="theme-card admin-manage-panel">
                <div class="card-header-row" style="margin-bottom: 16px;">
                    <div class="profile-strip-identity">
                        <div class="drawer-profile-avatar" style="width: 52px; height: 52px;">
                            <img src="<?= h(get_avatar_src((string) $managedUser['avatar'])) ?>" alt="<?= h($managedUser['name']) ?>" width="52" height="52">
                        </div>
                        <div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <h2 class="card-title" style="font-size: 18px;"><?= h($managedUser['name']) ?></h2>
                                <span class="profile-handle-chip">@<?= h($managedUser['username']) ?></span>
                                <span class="tier-badge tier-badge-<?= $mTier ?>">
                                    Tier <?= $mTier ?> (<?= $mIsManualTier ? 'Manual Admin' : 'Otomatis Donasi' ?>)
                                </span>
                                <span class="status-pill <?= $mBlocked ? 'status-danger' : 'status-open' ?>">
                                    <?= $mBlocked ? 'Diblokir' : 'Aktif' ?>
                                </span>
                            </div>
                            <p class="card-subtitle"><?= h($managedUser['email']) ?> &bull; Saldo saat ini: <strong><?= h(format_rupiah($managedUser['balance'])) ?></strong></p>
                        </div>
                    </div>
                    <a href="admin.php?page=users" class="theme-btn theme-btn-soft theme-btn-sm">Tutup Panel &times;</a>
                </div>

                <div class="feature-grid-equal">
                    <!-- A3: Ubah Tier & Saldo Manual + Catatan Alasan Wajib -->
                    <div class="admin-subcard">
                        <h3 class="admin-subcard-title">Ubah Saldo &amp; Tier Kreator (Wajib Alasan)</h3>
                        <form method="post" action="admin.php?page=users" class="theme-form-stack">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="admin_adjust_user_tier_balance">
                            <input type="hidden" name="user_id" value="<?= $mId ?>">

                            <div class="admin-form-row-2">
                                <div class="theme-form-group">
                                    <label for="adjBalance">Saldo Baru (Rp)</label>
                                    <input id="adjBalance" name="balance" type="number" min="0" step="1000" class="theme-input" value="<?= (int) $managedUser['balance'] ?>" required>
                                </div>
                                <div class="theme-form-group">
                                    <label for="adjTier">Pengaturan Tier (1 – 10)</label>
                                    <select id="adjTier" name="tier_mode" class="theme-select">
                                        <option value="auto" <?= !$mIsManualTier ? 'selected' : '' ?>>Otomatis (Sesuai Total Donasi)</option>
                                        <?php for ($t = 1; $t <= 10; $t++): ?>
                                            <option value="<?= $t ?>" <?= ($mIsManualTier && $mTier === $t) ? 'selected' : '' ?>>
                                                Kunci Manual: Tier <?= $t ?>
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="theme-form-group">
                                <label for="adjReason">Catatan Alasan Perubahan (Wajib)</label>
                                <input id="adjReason" name="reason" type="text" class="theme-input" placeholder="Contoh: Koreksi kompensasi dukungan / bonus kreator" required>
                            </div>

                            <div>
                                <button type="submit" class="theme-btn theme-btn-primary">Simpan Saldo &amp; Tier</button>
                            </div>
                        </form>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 14px;">
                        <!-- A4: Reset Password User -->
                        <div class="admin-subcard">
                            <h3 class="admin-subcard-title">Reset Password User</h3>
                            <form method="post" action="admin.php?page=users" class="theme-form-stack">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="admin_reset_user_password">
                                <input type="hidden" name="user_id" value="<?= $mId ?>">

                                <div class="admin-form-row-2">
                                    <div class="theme-form-group">
                                        <label for="rstPass">Password Baru (Min. 8 Karakter)</label>
                                        <input id="rstPass" name="new_password" type="text" minlength="8" class="theme-input" placeholder="Masukkan sandi baru" required>
                                    </div>
                                    <div class="theme-form-group">
                                        <label for="rstReason">Catatan (Opsional)</label>
                                        <input id="rstReason" name="reason" type="text" class="theme-input" placeholder="Permintaan reset pemilik akun">
                                    </div>
                                </div>

                                <div>
                                    <button type="submit" class="theme-btn theme-btn-soft">Reset Password</button>
                                </div>
                            </form>
                        </div>

                        <!-- A2 & A5: Blokir / Aktifkan & Hapus Akun -->
                        <div class="admin-subcard">
                            <h3 class="admin-subcard-title">Status Blokir &amp; Penghapusan Akun</h3>
                            <div style="display: flex; flex-direction: column; gap: 10px;">
                                <form method="post" action="admin.php?page=users" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="admin_toggle_block_user">
                                    <input type="hidden" name="user_id" value="<?= $mId ?>">
                                    <?php if ($mBlocked): ?>
                                        <input type="hidden" name="block_mode" value="unblock">
                                        <span style="font-size: 12.5px; color: #be123c; font-weight: 600;">
                                            Alasan blokir: <?= h($managedUser['blocked_reason'] !== '' ? $managedUser['blocked_reason'] : '-') ?>
                                        </span>
                                        <button type="submit" class="theme-btn theme-btn-primary theme-btn-sm">Aktifkan Akun Kembali</button>
                                    <?php else: ?>
                                        <input type="hidden" name="block_mode" value="block">
                                        <input type="text" name="blocked_reason" class="theme-input" style="flex: 1; min-width: 180px; padding: 8px 12px;" placeholder="Alasan pemblokiran akun...">
                                        <button type="submit" class="theme-btn theme-btn-pink theme-btn-sm" onclick="return confirm('Blokir akun kreator @<?= h($managedUser['username']) ?>?');">Blokir Akun</button>
                                    <?php endif; ?>
                                </form>

                                <form method="post" action="admin.php?page=users" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; padding-top: 8px; border-top: 1px dashed var(--card-border);" onsubmit="return confirm('PERINGATAN: Hapus akun @<?= h($managedUser['username']) ?> beserta SELURUH data mabar, overlay, wishlist, dan transaksinya secara permanen?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="admin_delete_user">
                                    <input type="hidden" name="user_id" value="<?= $mId ?>">
                                    <input type="text" name="reason" class="theme-input" style="flex: 1; min-width: 180px; padding: 8px 12px;" placeholder="Catatan alasan hapus akun (opsional)...">
                                    <button type="submit" class="theme-btn theme-btn-danger theme-btn-sm">Hapus Permanen Akun</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <section class="theme-card">
            <form method="get" action="admin.php" class="admin-filter-bar">
                <input type="hidden" name="page" value="users">

                <div class="theme-form-group" style="flex: 1.5; min-width: 200px;">
                    <label for="fUserQ">Cari Nama / Username / Email</label>
                    <input id="fUserQ" type="text" name="q" class="theme-input" value="<?= h($q) ?>" placeholder="Ketik nama, @username, atau email...">
                </div>

                <div class="theme-form-group" style="min-width: 120px;">
                    <label for="fUserTier">Filter Tier</label>
                    <select id="fUserTier" name="tier" class="theme-select">
                        <option value="0">Semua Tier</option>
                        <?php for ($t = 1; $t <= 10; $t++): ?>
                            <option value="<?= $t ?>" <?= $filterTier === $t ? 'selected' : '' ?>>Tier <?= $t ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="theme-form-group" style="min-width: 135px;">
                    <label for="fUserBlock">Status Akun</label>
                    <select id="fUserBlock" name="block" class="theme-select">
                        <option value="" <?= $filterBlock === '' ? 'selected' : '' ?>>Semua Status</option>
                        <option value="active" <?= $filterBlock === 'active' ? 'selected' : '' ?>>Aktif</option>
                        <option value="blocked" <?= $filterBlock === 'blocked' ? 'selected' : '' ?>>Diblokir</option>
                    </select>
                </div>

                <div class="theme-form-group" style="min-width: 140px;">
                    <label for="fDateFrom">Daftar Dari</label>
                    <input id="fDateFrom" type="date" name="date_from" class="theme-input" value="<?= h($dateFrom) ?>">
                </div>

                <div class="theme-form-group" style="min-width: 140px;">
                    <label for="fDateTo">Sampai</label>
                    <input id="fDateTo" type="date" name="date_to" class="theme-input" value="<?= h($dateTo) ?>">
                </div>

                <div class="theme-form-group" style="min-width: 150px;">
                    <label for="fUserSort">Urutkan</label>
                    <select id="fUserSort" name="sort" class="theme-select">
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Terbaru Daftar</option>
                        <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Terlama Daftar</option>
                        <option value="balance_desc" <?= $sort === 'balance_desc' ? 'selected' : '' ?>>Saldo Tertinggi</option>
                        <option value="tier_desc" <?= $sort === 'tier_desc' ? 'selected' : '' ?>>Tier Tertinggi</option>
                    </select>
                </div>

                <div class="admin-filter-actions">
                    <button type="submit" class="theme-btn theme-btn-primary">Terapkan</button>
                    <a href="admin.php?page=users" class="theme-btn theme-btn-soft">Reset</a>
                </div>
            </form>

            <?php if (empty($usersList)): ?>
                <div class="theme-item-card">
                    <p>Tidak ada akun kreator yang sesuai dengan kriteria pencarian/filter.</p>
                </div>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Kreator</th>
                                <th>Email</th>
                                <th>Tier</th>
                                <th>Saldo</th>
                                <th>Status</th>
                                <th>Terdaftar</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($usersList as $u): ?>
                                <?php
                                $uid = (int) $u['id'];
                                $uTier = clamp_tier($u['tier']);
                                $uBlocked = ((int) $u['is_blocked'] === 1);
                                $uManual = ($u['tier_override'] !== null);
                                ?>
                                <tr>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <img src="<?= h(get_avatar_src((string) $u['avatar'])) ?>" alt="" width="36" height="36" class="user-search-avatar">
                                            <div>
                                                <strong><?= h($u['name']) ?></strong>
                                                <div style="font-size: 12px; color: var(--muted);">@<?= h($u['username']) ?> &bull; #<?= $uid ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?= h($u['email']) ?></td>
                                    <td>
                                        <span class="tier-badge tier-badge-<?= $uTier ?>">Tier <?= $uTier ?></span>
                                        <?php if ($uManual): ?>
                                            <div style="font-size: 10.5px; font-weight: 700; color: var(--primary); margin-top: 2px;">Manual Admin</div>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?= h(format_rupiah($u['balance'])) ?></strong></td>
                                    <td>
                                        <span class="status-pill <?= $uBlocked ? 'status-danger' : 'status-open' ?>">
                                            <?= $uBlocked ? 'Diblokir' : 'Aktif' ?>
                                        </span>
                                        <?php if ($uBlocked && $u['blocked_reason'] !== ''): ?>
                                            <div style="font-size: 11px; color: #be123c; margin-top: 3px; max-width: 180px;"><?= h($u['blocked_reason']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size: 12.5px; color: var(--muted);">
                                        <?= h(format_waktu($u['created_at'])) ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                            <a href="admin.php?page=users&amp;manage=<?= $uid ?>#managePanel" class="theme-btn theme-btn-primary theme-btn-sm">
                                                Kelola User
                                            </a>
                                            <form method="post" action="admin.php?page=users" style="margin: 0;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="admin_toggle_block_user">
                                                <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                <input type="hidden" name="block_mode" value="<?= $uBlocked ? 'unblock' : 'block' ?>">
                                                <input type="hidden" name="return_q" value="<?= h($q) ?>">
                                                <input type="hidden" name="return_block" value="<?= h($filterBlock) ?>">
                                                <button type="submit" class="theme-btn <?= $uBlocked ? 'theme-btn-soft' : 'theme-btn-danger' ?> theme-btn-sm" onclick="return confirm('<?= $uBlocked ? 'Aktifkan kembali' : 'Blokir' ?> akun @<?= h($u['username']) ?>?');">
                                                    <?= $uBlocked ? 'Aktifkan' : 'Blokir' ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

    <?php elseif ($activePage === 'cashout'): ?>
        <?php
        // --- B1, B3, B5: PEMBAYARAN & CASHOUT ---
        $allowedStatuses = ['Semua', 'Diproses', 'Selesai', 'Gagal'];
        $statusFilter = trim((string) ($_GET['status'] ?? 'Semua'));
        if (!in_array($statusFilter, $allowedStatuses, true)) {
            $statusFilter = 'Semua';
        }

        $coCounts = ['Semua' => 0, 'Diproses' => 0, 'Selesai' => 0, 'Gagal' => 0];
        foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM cashout_history GROUP BY status')->fetchAll() as $cRow) {
            $st = (string) $cRow['status'];
            $cnt = (int) $cRow['cnt'];
            if (isset($coCounts[$st])) {
                $coCounts[$st] = $cnt;
            }
            $coCounts['Semua'] += $cnt;
        }

        $cashoutPills = [
            [
                'key'   => 'Semua',
                'label' => 'Semua Permintaan',
                'href'  => 'admin.php?page=cashout&status=Semua',
                'badge' => $coCounts['Semua'],
                'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
            ],
            [
                'key'   => 'Diproses',
                'label' => 'Diproses',
                'href'  => 'admin.php?page=cashout&status=Diproses',
                'badge' => $coCounts['Diproses'],
                'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
            ],
            [
                'key'   => 'Selesai',
                'label' => 'Selesai',
                'href'  => 'admin.php?page=cashout&status=Selesai',
                'badge' => $coCounts['Selesai'],
                'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
            ],
            [
                'key'   => 'Gagal',
                'label' => 'Gagal',
                'href'  => 'admin.php?page=cashout&status=Gagal',
                'badge' => $coCounts['Gagal'],
                'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
            ],
        ];

        $coSql = 'SELECT ch.id, ch.kode_transaksi, ch.amount, COALESCE(ch.admin_fee, 0) AS admin_fee,
                         ch.target, ch.status, ch.created_at,
                         u.name, u.username, COALESCE(cs.owner_name, "") AS owner_name
                  FROM cashout_history ch
                  JOIN users u ON u.id = ch.user_id
                  LEFT JOIN cashout_settings cs ON cs.user_id = ch.user_id';
        $coParams = [];
        if ($statusFilter !== 'Semua') {
            $coSql .= ' WHERE ch.status = ?';
            $coParams[] = $statusFilter;
        }
        $coSql .= ' ORDER BY CASE WHEN ch.status = "Diproses" THEN 0 ELSE 1 END, ch.created_at DESC, ch.id DESC';
        $coStmt = $pdo->prepare($coSql);
        $coStmt->execute($coParams);
        $cashoutRows = $coStmt->fetchAll();
        ?>

        <section class="page-banner-card">
            <div class="page-banner-left">
                <span class="page-banner-icon tile-masuk" aria-hidden="true">
                    <img src="assets/maskot-dukungan-masuk-cashout-hd.png" alt="Cashout" class="banner-mascot-img" width="52" height="52">
                </span>
                <div>
                    <h1>Pembayaran &amp; Pencairan Dana (Cashout)</h1>
                    <p>Atur minimal penarikan &amp; biaya admin, pantau permintaan cashout semua kreator, dan ubah status Diproses menjadi Selesai.</p>
                </div>
            </div>
            <span class="status-pill status-wait"><?= $coCounts['Diproses'] ?> Menunggu Diproses</span>
        </section>

        <!-- B5: Pengaturan Minimal Cashout & Biaya Admin -->
        <section class="theme-card" style="margin-bottom: 22px;">
            <div class="card-header-row" style="margin-bottom: 14px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Aturan Minimal Cashout &amp; Biaya Admin</h2>
                    <p class="card-subtitle">Berlaku otomatis saat kreator mengajukan pencairan saldo dukungan</p>
                </div>
                <span class="status-pill status-active">
                    Min <?= h(format_rupiah($sysSettings['min_cashout'])) ?> &bull; Biaya Admin <?= h(format_rupiah($sysSettings['cashout_admin_fee'])) ?>
                </span>
            </div>

            <form method="post" action="admin.php?page=cashout" class="admin-filter-bar" style="margin-bottom: 0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="admin_save_cashout_rules">
                <input type="hidden" name="return_status" value="<?= h($statusFilter) ?>">

                <div class="theme-form-group" style="flex: 1; min-width: 200px;">
                    <label for="ruleMinCashout">Minimal Cashout per Penarikan (Rp)</label>
                    <input id="ruleMinCashout" name="min_cashout" type="number" min="1000" step="1000" class="theme-input" value="<?= (int) $sysSettings['min_cashout'] ?>" required>
                </div>

                <div class="theme-form-group" style="flex: 1; min-width: 200px;">
                    <label for="ruleAdminFee">Biaya Admin per Penarikan (Rp)</label>
                    <input id="ruleAdminFee" name="cashout_admin_fee" type="number" min="0" step="500" class="theme-input" value="<?= (int) $sysSettings['cashout_admin_fee'] ?>" required>
                </div>

                <div class="admin-filter-actions">
                    <button type="submit" class="theme-btn theme-btn-primary">Simpan Aturan Cashout</button>
                </div>
            </form>
        </section>

        <!-- B3: Filter Kapsul per Status -->
        <?php render_pill_subnav($cashoutPills, $statusFilter, 'Filter Status Cashout'); ?>

        <!-- B3 & B1: Tabel Permintaan Cashout Semua Kreator -->
        <section class="theme-card feature-panel-card">
            <div class="card-header-row" style="margin-bottom: 14px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Daftar Permintaan Cashout — <?= h($statusFilter) ?></h2>
                    <p class="card-subtitle">Menampilkan <?= count($cashoutRows) ?> transaksi pencairan dana kreator</p>
                </div>
            </div>

            <?php if (empty($cashoutRows)): ?>
                <div class="theme-item-card">
                    <p>Tidak ada data permintaan cashout pada filter status "<?= h($statusFilter) ?>".</p>
                </div>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Kode &amp; Waktu</th>
                                <th>Kreator</th>
                                <th>Nominal Tarik</th>
                                <th>Biaya Admin</th>
                                <th>Ditransfer Bersih</th>
                                <th>Rekening Tujuan</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cashoutRows as $ch): ?>
                                <?php
                                $gross = (int) $ch['amount'];
                                $fee = (int) $ch['admin_fee'];
                                $net = max(0, $gross - $fee);
                                $st = (string) $ch['status'];
                                $stClass = 'status-wait';
                                if ($st === 'Selesai') {
                                    $stClass = 'status-open';
                                } elseif ($st === 'Gagal') {
                                    $stClass = 'status-danger';
                                }
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= h($ch['kode_transaksi']) ?></strong>
                                        <div style="font-size: 12px; color: var(--muted);"><?= h(format_waktu($ch['created_at'])) ?></div>
                                    </td>
                                    <td>
                                        <strong><?= h($ch['name']) ?></strong>
                                        <div style="font-size: 12px; color: var(--muted);">@<?= h($ch['username']) ?></div>
                                    </td>
                                    <td><?= h(format_rupiah($gross)) ?></td>
                                    <td><?= h(format_rupiah($fee)) ?></td>
                                    <td><strong style="color: #047857;"><?= h(format_rupiah($net)) ?></strong></td>
                                    <td>
                                        <div><?= h($ch['target']) ?></div>
                                        <?php if ($ch['owner_name'] !== ''): ?>
                                            <div style="font-size: 11.5px; color: var(--muted);">a.n. <?= h($ch['owner_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="status-pill <?= $stClass ?>"><?= h($st) ?></span></td>
                                    <td>
                                        <?php if ($st === 'Diproses'): ?>
                                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                                <form method="post" action="admin.php?page=cashout" style="margin: 0;" onsubmit="return confirm('Tandai cashout <?= h($ch['kode_transaksi']) ?> Berhasil (Selesai)?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="admin_update_cashout_status">
                                                    <input type="hidden" name="cashout_id" value="<?= (int) $ch['id'] ?>">
                                                    <input type="hidden" name="decision" value="berhasil">
                                                    <input type="hidden" name="return_status" value="<?= h($statusFilter) ?>">
                                                    <button type="submit" class="theme-btn theme-btn-primary theme-btn-sm">Berhasil</button>
                                                </form>
                                                <form method="post" action="admin.php?page=cashout" style="margin: 0;" onsubmit="return confirm('Tandai cashout <?= h($ch['kode_transaksi']) ?> Gagal dan kembalikan saldo <?= h(format_rupiah($gross)) ?> ke @<?= h($ch['username']) ?>?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="admin_update_cashout_status">
                                                    <input type="hidden" name="cashout_id" value="<?= (int) $ch['id'] ?>">
                                                    <input type="hidden" name="decision" value="gagal">
                                                    <input type="hidden" name="return_status" value="<?= h($statusFilter) ?>">
                                                    <button type="submit" class="theme-btn theme-btn-danger theme-btn-sm">Gagal</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span style="font-size: 12px; color: var(--muted); font-weight: 600;">
                                                <?= $st === 'Gagal' ? 'Ditolak (Saldo Dikembalikan)' : 'Selesai diproses' ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

    <?php elseif ($activePage === 'dukungan_masuk'): ?>
        <?php
        // --- MONITORING DUKUNGAN MASUK (TANPA AKSI ADMIN) ---
        $allowedDmStatus = ['semua', 'pending', 'berhasil', 'gagal'];
        $dmStatus = strtolower(trim((string) ($_GET['status'] ?? 'semua')));
        if (!in_array($dmStatus, $allowedDmStatus, true)) {
            $dmStatus = 'semua';
        }
        $dmQ = trim((string) ($_GET['q'] ?? ''));

        $dmCounts = ['semua' => 0, 'pending' => 0, 'berhasil' => 0, 'gagal' => 0];
        foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM dukungan_masuk GROUP BY status')->fetchAll() as $r) {
            $stKey = strtolower((string) $r['status']);
            $c = (int) $r['cnt'];
            if (isset($dmCounts[$stKey])) {
                $dmCounts[$stKey] = $c;
            }
            $dmCounts['semua'] += $c;
        }

        $dmPills = [
            [
                'key'   => 'semua',
                'label' => 'Semua Transaksi',
                'href'  => 'admin.php?page=dukungan_masuk&status=semua',
                'badge' => $dmCounts['semua'],
                'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>',
            ],
            [
                'key'   => 'pending',
                'label' => 'Pending',
                'href'  => 'admin.php?page=dukungan_masuk&status=pending',
                'badge' => $dmCounts['pending'],
                'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
            ],
            [
                'key'   => 'berhasil',
                'label' => 'Berhasil',
                'href'  => 'admin.php?page=dukungan_masuk&status=berhasil',
                'badge' => $dmCounts['berhasil'],
                'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
            ],
            [
                'key'   => 'gagal',
                'label' => 'Gagal',
                'href'  => 'admin.php?page=dukungan_masuk&status=gagal',
                'badge' => $dmCounts['gagal'],
                'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
            ],
        ];

        $dmWhere = ['1=1'];
        $dmParams = [];
        if ($dmStatus !== 'semua') {
            $dmWhere[] = 'dm.status = ?';
            $dmParams[] = $dmStatus;
        }
        if ($dmQ !== '') {
            $like = '%' . strtolower($dmQ) . '%';
            $dmWhere[] = '(LOWER(dm.kode_transaksi) LIKE ? OR LOWER(dm.supporter) LIKE ? OR LOWER(u.username) LIKE ? OR LOWER(u.name) LIKE ?)';
            $dmParams[] = $like;
            $dmParams[] = $like;
            $dmParams[] = $like;
            $dmParams[] = $like;
        }

        $dmStmt = $pdo->prepare(
            'SELECT dm.id, dm.kode_transaksi, dm.supporter, dm.amount, dm.method,
                    COALESCE(dm.message, "") AS message, dm.status, dm.created_at,
                    u.name AS creator_name, u.username AS creator_username
             FROM dukungan_masuk dm
             JOIN users u ON u.id = dm.user_id
             WHERE ' . implode(' AND ', $dmWhere) . '
             ORDER BY CASE WHEN dm.status = "pending" THEN 0 ELSE 1 END, dm.created_at DESC, dm.id DESC'
        );
        $dmStmt->execute($dmParams);
        $dmRows = $dmStmt->fetchAll();
        ?>

        <section class="page-banner-card">
            <div class="page-banner-left">
                <span class="page-banner-icon tile-masuk" aria-hidden="true">
                    <img src="assets/maskot-dukungan-masuk-cashout-hd.png" alt="Dukungan Masuk" class="banner-mascot-img" width="52" height="52">
                </span>
                <div>
                    <h1>Monitoring Dukungan Masuk</h1>
                    <p>Pantau riwayat transaksi dukungan masuk ke seluruh kreator berdasarkan status pembayaran.</p>
                </div>
            </div>
            <span class="status-pill status-active"><?= $dmCounts['semua'] ?> Transaksi</span>
        </section>

        <?php render_pill_subnav($dmPills, $dmStatus, 'Filter Status Dukungan Masuk'); ?>

        <section class="theme-card feature-panel-card">
            <form method="get" action="admin.php" class="admin-filter-bar">
                <input type="hidden" name="page" value="dukungan_masuk">
                <input type="hidden" name="status" value="<?= h($dmStatus) ?>">

                <div class="theme-form-group" style="flex: 1; min-width: 220px;">
                    <label for="dmSearch">Cari Kode Transaksi / Pendukung / Kreator</label>
                    <input id="dmSearch" type="text" name="q" class="theme-input" value="<?= h($dmQ) ?>" placeholder="Contoh: DM-2026... atau nama pendukung / @kreator">
                </div>

                <div class="admin-filter-actions">
                    <button type="submit" class="theme-btn theme-btn-primary">Cari</button>
                    <a href="admin.php?page=dukungan_masuk&amp;status=<?= h($dmStatus) ?>" class="theme-btn theme-btn-soft">Reset</a>
                </div>
            </form>

            <?php if (empty($dmRows)): ?>
                <div class="theme-item-card">
                    <p>Tidak ada transaksi dukungan masuk yang ditemukan.</p>
                </div>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Kode &amp; Waktu</th>
                                <th>Kreator Penerima</th>
                                <th>Pendukung &amp; Pesan</th>
                                <th>Nominal &amp; Metode</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dmRows as $dm): ?>
                                <?php
                                $st = (string) $dm['status'];
                                $pillClass = 'status-open';
                                if ($st === 'pending') {
                                    $pillClass = 'status-wait';
                                } elseif ($st === 'gagal') {
                                    $pillClass = 'status-danger';
                                }
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= h($dm['kode_transaksi']) ?></strong>
                                        <div style="font-size: 12px; color: var(--muted);"><?= h(format_waktu($dm['created_at'])) ?></div>
                                    </td>
                                    <td>
                                        <strong><?= h($dm['creator_name']) ?></strong>
                                        <div style="font-size: 12px; color: var(--muted);">@<?= h($dm['creator_username']) ?></div>
                                    </td>
                                    <td>
                                        <strong><?= h($dm['supporter']) ?></strong>
                                        <div style="font-size: 12px; color: var(--muted); max-width: 240px;">"<?= h($dm['message']) ?>"</div>
                                    </td>
                                    <td>
                                        <strong><?= h(format_rupiah($dm['amount'])) ?></strong>
                                        <div style="font-size: 11.5px; color: var(--muted);"><?= h($dm['method']) ?></div>
                                    </td>
                                    <td>
                                        <span class="status-pill <?= $pillClass ?>"><?= h(ucfirst($st)) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

    <?php else: ?>
        <?php
        //  LOG AKTIVITAS ADMIN
        $logQ = trim((string) ($_GET['q'] ?? ''));
        $logWhere = ['1=1'];
        $logParams = [];

        if ($logQ !== '') {
            $like = '%' . strtolower($logQ) . '%';
            $logWhere[] = '(LOWER(l.action_type) LIKE ? OR LOWER(l.target_label) LIKE ? OR LOWER(COALESCE(l.details, "")) LIKE ? OR LOWER(u.name) LIKE ?)';
            $logParams = [$like, $like, $like, $like];
        }

        $logStmt = $pdo->prepare(
            'SELECT l.id, l.action_type, l.target_label, COALESCE(l.details, "") AS details,
                    l.created_at, u.name AS admin_name, u.email AS admin_email
             FROM admin_logs l
             JOIN users u ON u.id = l.admin_id
             WHERE ' . implode(' AND ', $logWhere) . '
             ORDER BY l.created_at DESC, l.id DESC
             LIMIT 150'
        );
        $logStmt->execute($logParams);
        $logRows = $logStmt->fetchAll();
        ?>

        <section class="page-banner-card">
            <div class="page-banner-left">
                <span class="page-banner-icon tile-wishlist" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                    </svg>
                </span>
                <div>
                    <h1>Log Aktivitas Administrator</h1>
                    <p>Rekam jejak lengkap siapa mengubah apa, target perubahan, catatan alasan, dan waktu kejadian.</p>
                </div>
            </div>
            <span class="status-pill status-active"><?= count($logRows) ?> Log Tercatat</span>
        </section>

        <section class="theme-card">
            <form method="get" action="admin.php" class="admin-filter-bar">
                <input type="hidden" name="page" value="logs">

                <div class="theme-form-group" style="flex: 1; min-width: 240px;">
                    <label for="logSearch">Cari Jenis Aksi / Target / Alasan</label>
                    <input id="logSearch" type="text" name="q" class="theme-input" value="<?= h($logQ) ?>" placeholder="Contoh: Cashout Selesai, Refund, Ubah Saldo, @username...">
                </div>

                <div class="admin-filter-actions">
                    <button type="submit" class="theme-btn theme-btn-primary">Filter Log</button>
                    <a href="admin.php?page=logs" class="theme-btn theme-btn-soft">Reset</a>
                </div>
            </form>

            <?php if (empty($logRows)): ?>
                <div class="theme-item-card">
                    <p>Belum ada log aktivitas administrator yang tercatat.</p>
                </div>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Administrator</th>
                                <th>Jenis Aksi</th>
                                <th>Target</th>
                                <th>Rincian &amp; Catatan Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logRows as $lg): ?>
                                <tr>
                                    <td style="white-space: nowrap; font-size: 12.5px; color: var(--muted);">
                                        <?= h(format_waktu($lg['created_at'])) ?>
                                    </td>
                                    <td>
                                        <strong><?= h($lg['admin_name']) ?></strong>
                                        <div style="font-size: 11.5px; color: var(--muted);"><?= h($lg['admin_email']) ?></div>
                                    </td>
                                    <td>
                                        <span class="status-pill status-active"><?= h($lg['action_type']) ?></span>
                                    </td>
                                    <td><strong><?= h($lg['target_label']) ?></strong></td>
                                    <td style="font-size: 12.8px; color: var(--ink-soft); max-width: 380px;">
                                        <?= h($lg['details'] !== '' ? $lg['details'] : '-') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

</body>
</html>
