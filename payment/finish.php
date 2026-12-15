<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/midtrans.php';

send_security_headers(true);
ensure_midtrans_schema();
$pdo = db();
$midtransCfg = get_midtrans_config();
$snapJsUrl = get_midtrans_snap_js_url();

$rawOrderId = trim((string) ($_GET['order_id'] ?? ''));
$orderId = preg_match('/^[A-Za-z0-9_-]{4,64}$/', $rawOrderId) ? $rawOrderId : '';
$sig = trim((string) ($_GET['sig'] ?? ''));

$loggedUser = is_logged_in() ? get_active_user() : null;
if ($loggedUser && !empty($loggedUser['is_blocked'])) {
    unset($_SESSION['user_id']);
    $loggedUser = null;
}
$isAdminOnly = is_admin_logged_in() && !$loggedUser;

$fetchStmt = $pdo->prepare(
    'SELECT dm.*, u.name AS creator_name, u.username AS creator_username, u.avatar AS creator_avatar, u.tier AS creator_tier
     FROM dukungan_masuk dm
     JOIN users u ON u.id = dm.user_id
     WHERE dm.kode_transaksi = ?
     LIMIT 1'
);

$trx = null;
if ($orderId !== '') {
    $fetchStmt->execute([$orderId]);
    $trx = $fetchStmt->fetch() ?: null;
}

// Verifikasi otorisasi bukti transaksi sebelum sinkronisasi ke API Midtrans atau membuka reward KirimKirim (mencegah IDOR)
$hasSessionReceipt = ($orderId !== '' && !empty($_SESSION['midtrans_receipts'][$orderId]));
$hasValidSig = ($orderId !== '' && verify_midtrans_receipt_sig($orderId, $sig));
$isCreatorOwner = ($trx && $loggedUser && (int) $loggedUser['id'] === (int) $trx['user_id']);
$isSenderLoggedIn = (
    $trx &&
    $loggedUser &&
    !empty($trx['pengirim_user_id']) &&
    (int) $loggedUser['id'] === (int) $trx['pengirim_user_id']
);

$isAuthorizedReceipt = ($trx && ($hasSessionReceipt || $hasValidSig || $isCreatorOwner || $isSenderLoggedIn));
$authDenied = ($trx && !$isAuthorizedReceipt);
if ($authDenied) {
    http_response_code(403);
    $trx = null;
    $isSenderLoggedIn = false;
}

// Jika status masih pending (misal webhook belum masuk atau belum memakai ngrok), cek langsung ke API Midtrans
if ($trx && $trx['status'] === 'pending') {
    try {
        $remote = \Midtrans\Transaction::status($orderId);
        $remoteArr = is_object($remote) ? (array) $remote : (is_array($remote) ? $remote : []);

        if (!empty($remoteArr['transaction_status'])) {
            $ts = strtolower((string) $remoteArr['transaction_status']);
            $fraud = strtolower((string) ($remoteArr['fraud_status'] ?? 'accept'));
            $paymentType = isset($remoteArr['payment_type']) ? (string) $remoteArr['payment_type'] : null;
            $grossInt = isset($remoteArr['gross_amount'])
                ? (int) round((float) $remoteArr['gross_amount'])
                : (int) $trx['amount'];

            $statusBaru = null;
            if (($ts === 'capture' && $fraud === 'accept') || $ts === 'settlement') {
                $statusBaru = 'berhasil';
            } elseif (in_array($ts, ['deny', 'cancel', 'expire', 'failure'], true)) {
                $statusBaru = 'gagal';
            }

            if ($statusBaru !== null) {
                try {
                    $rawJson = json_encode($remoteArr, JSON_UNESCAPED_UNICODE);
                    $pdo->prepare('INSERT INTO payment_logs (kode_transaksi, transaction_status, payload) VALUES (?, ?, ?)')
                        ->execute([$orderId, $ts, $rawJson ?: '{}']);
                } catch (Throwable $logErr) {
                    error_log('[SapaKreator Finish Log Error] ' . $logErr->getMessage());
                }

                apply_midtrans_transaction_status($orderId, $statusBaru, $paymentType, $grossInt);

                // Muat ulang data transaksi terbaru dari database
                $fetchStmt->execute([$orderId]);
                $trx = $fetchStmt->fetch() ?: null;
            }
        }
    } catch (Throwable $apiErr) {
        // Jika user belum memilih metode bayar di Snap (Midtrans 404), biarkan tetap pending
        error_log('[SapaKreator Finish Status Check] ' . $apiErr->getMessage());
    }
}

// Ambil detail tambahan sesuai tujuan (khususnya payload hadiah KirimKirim atau judul Wishlist)
$kirimReward = null;
$wishlistTarget = null;
$mabarMeta = null;

if ($trx) {
    $tujuan = (string) ($trx['tujuan'] ?? 'umum');
    $tujuanId = !empty($trx['tujuan_id']) ? (int) $trx['tujuan_id'] : 0;

    if ($tujuan === 'kirimkirim' && $tujuanId > 0) {
        $kkStmt = $pdo->prepare(
            'SELECT id, title, category, payload, COALESCE(description, "") AS description
             FROM kirimkirim_items
             WHERE id = ? AND user_id = ?
             LIMIT 1'
        );
        $kkStmt->execute([$tujuanId, (int) $trx['user_id']]);
        $kirimReward = $kkStmt->fetch() ?: null;
    } elseif ($tujuan === 'wishlist' && $tujuanId > 0) {
        $wlStmt = $pdo->prepare(
            'SELECT id, title, target_amount, collected_amount
             FROM wishlist_items
             WHERE id = ? AND user_id = ?
             LIMIT 1'
        );
        $wlStmt->execute([$tujuanId, (int) $trx['user_id']]);
        $wishlistTarget = $wlStmt->fetch() ?: null;
    } elseif ($tujuan === 'mabar') {
        $decoded = json_decode((string) ($trx['metadata'] ?? '{}'), true);
        if (is_array($decoded)) {
            $mabarMeta = $decoded;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Pembayaran Dukungan — SapaKreator</title>
    <link rel="stylesheet" href="../style.css?v=<?= filemtime(__DIR__ . '/../style.css') ?>">
    <?php if ($trx && $trx['status'] === 'pending' && !empty($trx['snap_token'])): ?>
        <script src="<?= h($snapJsUrl) ?>" data-client-key="<?= h($midtransCfg['client_key'] ?? '') ?>"></script>
    <?php endif; ?>
</head>
<body class="app-page drawer-collapsed">
<script>
(function () {
    try {
        if (localStorage.getItem('sapakreator_theme') === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    } catch (e) {}
})();
</script>

<button type="button" id="themeToggleBtn" class="theme-toggle-btn auth-theme-toggle" aria-label="Ganti tema terang atau gelap">
    <svg class="theme-icon-sun" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/>
        <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
        <line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/>
        <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
    </svg>
    <svg class="theme-icon-moon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
    </svg>
    <span class="theme-toggle-label">Gelap</span>
</button>

<div class="app-hero-backdrop"></div>

<main class="app-container" style="max-width: 660px; padding-top: 16px;">
    <?php if (!$trx): ?>
        <section class="theme-card">
            <div class="card-header-row">
                <div>
                    <h1 class="card-title"><?= $authDenied ? 'Akses Bukti Transaksi Ditolak' : 'Transaksi Tidak Ditemukan' ?></h1>
                    <p class="card-subtitle">
                        <?php if ($authDenied): ?>
                            Tanda tangan keamanan bukti transaksi tidak valid atau transaksi ini bukan milik sesi kamu. Gunakan tautan resmi setelah checkout atau login sebagai akun pengirim/penerima.
                        <?php else: ?>
                            <?= $rawOrderId !== '' ? 'Kode transaksi "' . h($rawOrderId) . '" tidak ditemukan di database.' : 'Parameter order_id tidak tersedia.' ?>
                        <?php endif; ?>
                    </p>
                </div>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="../dukung.php" class="theme-btn theme-btn-primary">Ke Halaman Dukungan Kreator</a>
                <?php if ($loggedUser): ?>
                    <a href="../dashboard.php" class="theme-btn theme-btn-soft">Ke Dashboard</a>
                <?php elseif ($isAdminOnly): ?>
                    <a href="../admin.php" class="theme-btn theme-btn-soft">Ke Panel Admin</a>
                <?php endif; ?>
            </div>
        </section>

    <?php else: ?>
        <?php
        $status = (string) $trx['status'];
        $tujuan = (string) ($trx['tujuan'] ?? 'umum');
        $rawAvatar = get_avatar_src((string) $trx['creator_avatar']);
        $avatarUrl = (strpos($rawAvatar, 'uploads/') === 0) ? '../' . $rawAvatar : $rawAvatar;

        if ($status === 'berhasil') {
            $statusBadgeClass = 'status-open';
            $statusBadgeText = 'Pembayaran Berhasil';
            $headline = 'Terima kasih! Dukunganmu sudah diterima';
            $subline = 'Dukungan kamu untuk ' . $trx['creator_name'] . ' (@' . $trx['creator_username'] . ') telah berhasil dikonfirmasi.';
        } elseif ($status === 'pending') {
            $statusBadgeClass = 'status-wait';
            $statusBadgeText = 'Menunggu Pembayaran';
            $headline = 'Menunggu pembayaran';
            $subline = 'Selesaikan pembayaran sesuai instruksi QRIS / Virtual Account / E-Wallet, lalu klik tombol Cek Ulang Status di bawah.';
        } else {
            $statusBadgeClass = 'status-danger';
            $statusBadgeText = 'Pembayaran Gagal';
            $headline = 'Pembayaran gagal / kedaluwarsa';
            $subline = 'Transaksi ini dibatalkan, ditolak, atau telah melewati batas waktu pembayaran.';
        }

        $tujuanLabelMap = [
            'umum'       => 'Dukungan Umum (Live Alert)',
            'mabar'      => 'Antrean Mabar',
            'wishlist'   => 'Patungan Wishlist',
            'kirimkirim' => 'Paket Hadiah KirimKirim',
        ];
        $tujuanLabel = $tujuanLabelMap[$tujuan] ?? 'Dukungan Umum';
        ?>

        <section class="theme-card">
            <div class="card-header-row" style="margin-bottom: 18px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <img src="<?= h($avatarUrl) ?>" alt="<?= h($trx['creator_name']) ?>" width="50" height="50" class="user-search-avatar" style="width: 50px; height: 50px;">
                    <div>
                        <span class="status-pill <?= $statusBadgeClass ?>" style="margin-bottom: 6px;"><?= h($statusBadgeText) ?></span>
                        <h1 class="card-title" style="font-size: 20px;"><?= h($headline) ?></h1>
                    </div>
                </div>
            </div>

            <p class="card-subtitle" style="margin-bottom: 18px; line-height: 1.55;"><?= h($subline) ?></p>

            <!-- Rincian Transaksi dari Database -->
            <div class="identity-stack" style="border-top: none; padding-top: 0; margin-bottom: 18px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px;">
                    <div class="field-card">
                        <span class="field-label">Kode Transaksi</span>
                        <div class="field-value" style="font-size: 13.5px;"><?= h($trx['kode_transaksi']) ?></div>
                    </div>
                    <div class="field-card">
                        <span class="field-label">Nominal Dukungan</span>
                        <div class="field-value accent"><?= h(format_rupiah($trx['amount'])) ?></div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 10px;">
                    <div class="field-card">
                        <span class="field-label">Kreator Penerima</span>
                        <div class="field-value" style="font-size: 13.5px;"><?= h($trx['creator_name']) ?> (@<?= h($trx['creator_username']) ?>)</div>
                    </div>
                    <div class="field-card">
                        <span class="field-label">Tujuan &amp; Metode</span>
                        <div class="field-value" style="font-size: 13.5px;">
                            <?= h($tujuanLabel) ?> &bull; <?= h($trx['method']) ?>
                        </div>
                    </div>
                </div>

                <div class="field-card">
                    <span class="field-label">Dari Pendukung &amp; Pesan</span>
                    <div class="field-value" style="font-size: 13.5px; margin-bottom: 3px;"><?= h($trx['supporter']) ?></div>
                    <div style="font-size: 12.5px; color: var(--muted);">"<?= h($trx['message']) ?>"</div>
                </div>
            </div>

            <!-- Jika Tujuan = KirimKirim dan Status SUDAH BERHASIL: Tampilkan Payload Hadiah -->
            <?php if ($status === 'berhasil' && $tujuan === 'kirimkirim' && $kirimReward): ?>
                <?php
                $payload = trim((string) $kirimReward['payload']);
                $isUrlPayload = (preg_match('/^https?:\/\//i', $payload) === 1);
                ?>
                <div class="admin-subcard" style="margin-bottom: 18px; border-color: #86efac;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                        <strong style="font-size: 14.5px; color: var(--ink);">
                            Hadiah KirimKirim: <?= h($kirimReward['title']) ?>
                        </strong>
                        <span class="status-pill status-open"><?= h($kirimReward['category']) ?> Terbuka</span>
                    </div>
                    <?php if ($kirimReward['description'] !== ''): ?>
                        <p style="margin: 0 0 10px; font-size: 12.5px; color: var(--muted);"><?= h($kirimReward['description']) ?></p>
                    <?php endif; ?>

                    <div id="rewardPayloadText" class="url-copy-box"><?= h($payload) ?></div>

                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <?php if ($isUrlPayload): ?>
                            <a href="<?= h($payload) ?>" target="_blank" rel="noopener noreferrer" class="theme-btn theme-btn-primary theme-btn-sm">
                                Buka / Unduh Konten &rarr;
                            </a>
                        <?php endif; ?>
                        <button type="button" id="copyRewardBtn" class="theme-btn theme-btn-soft theme-btn-sm" data-payload="<?= h($payload) ?>">
                            Salin <?= $isUrlPayload ? 'Link' : 'Kode' ?>
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Info Tambahan Jika Tujuan = Mabar atau Wishlist (Status Berhasil) -->
            <?php if ($status === 'berhasil' && $tujuan === 'mabar'): ?>
                <div class="admin-subcard" style="margin-bottom: 18px;">
                    <strong style="font-size: 13.5px;">Kamu sudah terdaftar di Antrean Mabar!</strong>
                    <p style="margin: 4px 0 0; font-size: 12.5px; color: var(--muted);">
                        ID Game: <strong><?= h($mabarMeta['game_id'] ?? '-') ?></strong> &bull;
                        Role: <strong><?= h($mabarMeta['role'] ?? 'Fleksibel') ?></strong>
                    </p>
                </div>
            <?php elseif ($status === 'berhasil' && $tujuan === 'wishlist' && $wishlistTarget): ?>
                <div class="admin-subcard" style="margin-bottom: 18px;">
                    <strong style="font-size: 13.5px;">Patungan Wishlist Bertambah!</strong>
                    <p style="margin: 4px 0 0; font-size: 12.5px; color: var(--muted);">
                        Target <strong><?= h($wishlistTarget['title']) ?></strong> kini terkumpul
                        <strong><?= h(format_rupiah($wishlistTarget['collected_amount'])) ?></strong> dari
                        <?= h(format_rupiah($wishlistTarget['target_amount'])) ?>.
                    </p>
                </div>
            <?php endif; ?>

            <!-- Tombol Navigasi & Aksi -->
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <?php if ($status === 'pending'): ?>
                    <a href="finish.php?order_id=<?= urlencode($orderId) ?>" class="theme-btn theme-btn-primary">
                        Cek Ulang Status Pembayaran
                    </a>
                    <?php if (!empty($trx['snap_token'])): ?>
                        <button type="button" id="reopenSnapBtn" class="theme-btn theme-btn-pink" data-token="<?= h($trx['snap_token']) ?>">
                            Buka Instruksi Bayar Snap
                        </button>
                    <?php endif; ?>
                <?php endif; ?>

                <a href="../dukung.php?u=<?= urlencode($trx['creator_username']) ?>" class="theme-btn <?= $status === 'pending' ? 'theme-btn-soft' : 'theme-btn-primary' ?>">
                    Kirim Dukungan Lagi ke @<?= h($trx['creator_username']) ?>
                </a>

                <?php if ($isSenderLoggedIn): ?>
                    <a href="../dukungan_keluar.php?tab=riwayat" class="theme-btn theme-btn-soft">
                        Lihat Riwayat Dukungan Keluar
                    </a>
                <?php elseif ($loggedUser): ?>
                    <a href="../dashboard.php" class="theme-btn theme-btn-soft">
                        Ke Dashboard
                    </a>
                <?php elseif ($isAdminOnly): ?>
                    <a href="../admin.php" class="theme-btn theme-btn-soft">
                        Ke Panel Admin
                    </a>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</main>

<script>
(function () {
    var THEME_KEY = 'sapakreator_theme';
    var root = document.documentElement;
    var themeBtn = document.getElementById('themeToggleBtn');

    function applyTheme(theme) {
        var isDark = (theme === 'dark');
        if (isDark) {
            root.setAttribute('data-theme', 'dark');
        } else {
            root.removeAttribute('data-theme');
        }
        if (themeBtn) {
            var lbl = themeBtn.querySelector('.theme-toggle-label');
            if (lbl) lbl.textContent = isDark ? 'Terang' : 'Gelap';
        }
    }
    try {
        applyTheme(localStorage.getItem(THEME_KEY) === 'dark' ? 'dark' : 'light');
    } catch (e) {}
    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            try { localStorage.setItem(THEME_KEY, next); } catch (e) {}
            applyTheme(next);
        });
    }

    var copyBtn = document.getElementById('copyRewardBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var val = copyBtn.getAttribute('data-payload') || '';
            if (navigator.clipboard && val) {
                navigator.clipboard.writeText(val);
            }
            alert('Konten hadiah KirimKirim berhasil disalin!');
        });
    }

    var reopenBtn = document.getElementById('reopenSnapBtn');
    if (reopenBtn) {
        reopenBtn.addEventListener('click', function () {
            var token = reopenBtn.getAttribute('data-token') || '';
            if (!token || !window.snap || typeof window.snap.pay !== 'function') {
                return;
            }
            window.snap.pay(token, {
                onSuccess: function () { window.location.reload(); },
                onPending: function () { window.location.reload(); }
            });
        });
    }
})();
</script>

</body>
</html>
