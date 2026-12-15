<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/midtrans.php';

send_security_headers(true);
ensure_midtrans_schema();

$pdo = db();
$midtransCfg = get_midtrans_config();
$snapJsUrl = get_midtrans_snap_js_url();

$rawUsername = strtolower(ltrim(trim((string) ($_GET['u'] ?? '')), '@'));
$preselectTujuan = strtolower(trim((string) ($_GET['tujuan'] ?? 'umum')));
if (!in_array($preselectTujuan, ['umum', 'mabar', 'wishlist', 'kirimkirim'], true)) {
    $preselectTujuan = 'umum';
}
$preselectTujuanId = (int) ($_GET['tujuan_id'] ?? 0);

// Jika pengunjung kebetulan sedang login sebagai kreator, isi otomatis nama & emailnya
$loggedUser = is_logged_in() ? get_active_user() : null;
if ($loggedUser && !empty($loggedUser['is_blocked'])) {
    unset($_SESSION['user_id']);
    $loggedUser = null;
}
$isAdminOnly = is_admin_logged_in() && !$loggedUser;

$defaultSupporterName = ($loggedUser && (int) $loggedUser['id'] > 0)
    ? (string) $loggedUser['name']
    : '';
$defaultSupporterEmail = ($loggedUser && (int) $loggedUser['id'] > 0)
    ? (string) $loggedUser['gmail']
    : '';

// Cari kreator berdasarkan parameter ?u=username
$creator = null;
if ($rawUsername !== '') {
    $stmt = $pdo->prepare(
        "SELECT id, name, username, avatar, tier
         FROM users
         WHERE LOWER(username) = ? AND role <> 'admin' AND is_blocked = 0
         LIMIT 1"
    );
    $stmt->execute([$rawUsername]);
    $creator = $stmt->fetch() ?: null;
}

// Data fitur kreator (Mabar, Wishlist, KirimKirim)
$mabarInfo = null;
$mabarFilledSlots = 0;
$wishlistOptions = [];
$kirimOptions = [];

if ($creator) {
    $creatorId = (int) $creator['id'];

    // 1. Cek apakah Room Mabar kreator sedang dibuka
    $mbStmt = $pdo->prepare(
        'SELECT is_open, game, min_support, max_slots, COALESCE(room_note, "") AS room_note
         FROM mabar_settings
         WHERE user_id = ?
         LIMIT 1'
    );
    $mbStmt->execute([$creatorId]);
    $mbRow = $mbStmt->fetch();
    if ($mbRow && (int) $mbRow['is_open'] === 1) {
        $qStmt = $pdo->prepare("SELECT COUNT(*) FROM mabar_queue WHERE user_id = ? AND status <> 'Selesai'");
        $qStmt->execute([$creatorId]);
        $mabarFilledSlots = (int) $qStmt->fetchColumn();
        $mabarInfo = [
            'game'        => (string) $mbRow['game'],
            'min_support' => max(10000, (int) $mbRow['min_support']),
            'max_slots'   => (int) $mbRow['max_slots'],
            'room_note'   => (string) $mbRow['room_note'],
        ];
    }

    // 2. Ambil daftar Wishlist kreator yang belum mencapai 100%
    $wlStmt = $pdo->prepare(
        'SELECT id, title, category, target_amount, collected_amount
         FROM wishlist_items
         WHERE user_id = ? AND collected_amount < target_amount
         ORDER BY created_at DESC, id DESC'
    );
    $wlStmt->execute([$creatorId]);
    $wishlistOptions = $wlStmt->fetchAll();

    // 3. Ambil daftar paket KirimKirim kreator yang sedang aktif
    $kkStmt = $pdo->prepare(
        'SELECT id, title, category, min_support, COALESCE(description, "") AS description
         FROM kirimkirim_items
         WHERE user_id = ? AND is_active = 1
         ORDER BY min_support ASC, id DESC'
    );
    $kkStmt->execute([$creatorId]);
    $kirimOptions = $kkStmt->fetchAll();

    // Validasi tab tujuan awal jika fitur terkait kosong/tutup
    if ($preselectTujuan === 'mabar' && !$mabarInfo) {
        $preselectTujuan = 'umum';
    } elseif ($preselectTujuan === 'wishlist' && empty($wishlistOptions)) {
        $preselectTujuan = 'umum';
    } elseif ($preselectTujuan === 'kirimkirim' && empty($kirimOptions)) {
        $preselectTujuan = 'umum';
    }
} else {
    // Jika ?u= kosong atau tidak ditemukan, ambil daftar kreator aktif sebagai saran
    $availableCreators = $pdo->query(
        "SELECT name, username, avatar, tier
         FROM users
         WHERE role = 'kreator' AND is_blocked = 0
         ORDER BY id ASC
         LIMIT 12"
    )->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $creator ? 'Dukung ' . h($creator['name']) . ' — SapaKreator' : 'Halaman Dukungan Kreator — SapaKreator' ?></title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <script src="<?= h($snapJsUrl) ?>" data-client-key="<?= h($midtransCfg['client_key'] ?? '') ?>"></script>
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

<!-- Tombol Ganti Tema Terang / Gelap -->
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

<main class="app-container" style="max-width: 680px; padding-top: 12px;">
    <?php if (!$creator): ?>
        <!-- Tampilan jika ?u= kosong atau username tidak ditemukan -->
        <section class="theme-card">
            <div class="card-header-row">
                <div>
                    <h1 class="card-title">
                        <?= $rawUsername !== '' ? 'Kreator @' . h($rawUsername) . ' Tidak Ditemukan' : 'Pilih Kreator untuk Didukung' ?>
                    </h1>
                    <p class="card-subtitle">Pilih salah satu halaman publik kreator aktif di bawah ini:</p>
                </div>
                <?php if ($loggedUser): ?>
                    <a href="dashboard.php" class="theme-btn theme-btn-soft theme-btn-sm">Dashboard</a>
                <?php elseif ($isAdminOnly): ?>
                    <a href="admin.php" class="theme-btn theme-btn-soft theme-btn-sm">Panel Admin</a>
                <?php else: ?>
                    <a href="login.php" class="theme-btn theme-btn-soft theme-btn-sm">Login Kreator</a>
                <?php endif; ?>
            </div>

            <?php if (empty($availableCreators)): ?>
                <div class="theme-item-card">
                    <p>Belum ada kreator aktif yang terdaftar.</p>
                </div>
            <?php else: ?>
                <div class="theme-list">
                    <?php foreach ($availableCreators as $cr): ?>
                        <?php $crTier = clamp_tier($cr['tier']); ?>
                        <a href="dukung.php?u=<?= urlencode($cr['username']) ?>" class="summary-row">
                            <div class="summary-left">
                                <img src="<?= h(get_avatar_src((string) $cr['avatar'])) ?>" alt="<?= h($cr['name']) ?>" width="44" height="44" class="user-search-avatar">
                                <div class="summary-info">
                                    <h4><?= h($cr['name']) ?></h4>
                                    <p>@<?= h($cr['username']) ?> &bull; Tier <?= $crTier ?></p>
                                </div>
                            </div>
                            <span class="summary-val">Dukung &rarr;</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <?php else: ?>
        <?php
        $creatorTier = clamp_tier($creator['tier']);
        $creatorAvatar = get_avatar_src((string) $creator['avatar'], true);
        $isSelfSupport = ($loggedUser && (int) $loggedUser['id'] === (int) $creator['id']);
        ?>
        <!-- Kartu Profil Singkat Kreator -->
        <section class="theme-card profile-strip-card">
            <div class="profile-strip-main">
                <div class="profile-strip-identity">
                    <div class="profile-portrait profile-portrait-compact">
                        <img src="<?= h($creatorAvatar) ?>" alt="<?= h($creator['name']) ?>" width="76" height="76">
                    </div>
                    <div class="profile-strip-text">
                        <div class="profile-strip-badges">
                            <span class="tier-badge tier-badge-<?= $creatorTier ?>">Tier <?= $creatorTier ?></span>
                            <span class="profile-handle-chip">@<?= h($creator['username']) ?></span>
                        </div>
                        <h1 class="card-title"><?= h($creator['name']) ?></h1>
                        <p class="card-subtitle">Kirimkan dukungan via QRIS, GoPay, Virtual Account, atau Kartu</p>
                    </div>
                </div>
                <?php if ($loggedUser): ?>
                    <a href="dashboard.php" class="theme-btn theme-btn-soft theme-btn-sm">&larr; Dashboard</a>
                <?php elseif ($isAdminOnly): ?>
                    <a href="admin.php" class="theme-btn theme-btn-soft theme-btn-sm">&larr; Panel Admin</a>
                <?php endif; ?>
            </div>
        </section>

        <!-- Kartu Fitur Aktif Kreator (Tombol Dukung Wishlist & Dapatkan KirimKirim) -->
        <?php if (!empty($wishlistOptions) || !empty($kirimOptions)): ?>
            <section class="theme-card" style="margin-bottom: 20px;">
                <?php if (!empty($wishlistOptions)): ?>
                    <h2 class="card-title" style="font-size: 16.5px; margin-bottom: 10px;">Target Wishlist Aktif</h2>
                    <div class="theme-list" style="margin-bottom: <?= !empty($kirimOptions) ? '18px' : '0' ?>;">
                        <?php foreach ($wishlistOptions as $wl): ?>
                            <?php
                            $wlTarget = max(1, (int) $wl['target_amount']);
                            $wlCol = (int) $wl['collected_amount'];
                            $wlPct = min(100, (int) round(($wlCol / $wlTarget) * 100));
                            ?>
                            <div class="theme-item-card" style="display: block;">
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                                    <div>
                                        <span class="status-pill status-active" style="margin-bottom: 4px;"><?= h($wl['category']) ?></span>
                                        <h4 style="margin: 2px 0;"><?= h($wl['title']) ?></h4>
                                        <p><?= h(format_rupiah($wlCol)) ?> / <?= h(format_rupiah($wlTarget)) ?> (<?= $wlPct ?>%)</p>
                                    </div>
                                    <a href="dukung.php?u=<?= urlencode($creator['username']) ?>&amp;tujuan=wishlist&amp;tujuan_id=<?= (int) $wl['id'] ?>#formCard"
                                       class="theme-btn theme-btn-primary theme-btn-sm js-pick-tujuan"
                                       data-tujuan="wishlist"
                                       data-id="<?= (int) $wl['id'] ?>">
                                        Dukung Wishlist
                                    </a>
                                </div>
                                <div class="progress-track" style="margin-bottom: 0;">
                                    <div class="progress-fill" style="width: <?= $wlPct ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($kirimOptions)): ?>
                    <h2 class="card-title" style="font-size: 16.5px; margin-bottom: 10px;">Paket Hadiah KirimKirim</h2>
                    <div class="theme-list">
                        <?php foreach ($kirimOptions as $kk): ?>
                            <?php $kkMin = max(10000, (int) $kk['min_support']); ?>
                            <div class="theme-item-card">
                                <div style="flex: 1; min-width: 190px;">
                                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                        <span class="status-pill status-active"><?= h($kk['category']) ?></span>
                                        <strong style="font-size: 12.5px; color: var(--primary);">Min. <?= h(format_rupiah($kkMin)) ?></strong>
                                    </div>
                                    <h4 style="margin-bottom: 2px;"><?= h($kk['title']) ?></h4>
                                    <?php if ($kk['description'] !== ''): ?>
                                        <p><?= h($kk['description']) ?></p>
                                    <?php endif; ?>
                                </div>
                                <a href="dukung.php?u=<?= urlencode($creator['username']) ?>&amp;tujuan=kirimkirim&amp;tujuan_id=<?= (int) $kk['id'] ?>#formCard"
                                   class="theme-btn theme-btn-pink theme-btn-sm js-pick-tujuan"
                                   data-tujuan="kirimkirim"
                                   data-id="<?= (int) $kk['id'] ?>">
                                    Dapatkan
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <!-- Form Kirim Dukungan Publik -->
        <section id="formCard" class="theme-card">
            <div class="card-header-row" style="margin-bottom: 16px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Form Dukungan untuk <?= h($creator['name']) ?></h2>
                    <p class="card-subtitle">Pilih tujuan dukungan, isi nominal, dan selesaikan pembayaran lewat Midtrans Snap</p>
                </div>
            </div>

            <div id="payErrorBox" class="inline-error<?= $isSelfSupport ? ' visible' : '' ?>" role="alert" style="margin-bottom: 14px;"><?= $isSelfSupport ? 'Kamu sedang membuka halaman dukungan milikmu sendiri. Pembayaran ke akun sendiri dinonaktifkan.' : '' ?></div>

            <?php if ($isAdminOnly): ?>
                <div class="inline-error visible" role="alert" style="margin-bottom: 14px;">
                    Kamu sedang membuka halaman ini dalam sesi <strong>Administrator</strong> tanpa akun Kreator aktif. Akun Administrator tidak diperbolehkan mengirim dukungan Midtrans.
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <a href="login.php?switch=1" class="theme-btn theme-btn-primary">Masuk Akun Kreator</a>
                    <a href="admin.php" class="theme-btn theme-btn-soft">Kembali ke Panel Admin</a>
                </div>
            <?php else: ?>
            <form id="formDukung" method="post" action="payment/create.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="username" value="<?= h($creator['username']) ?>">

                <!-- 1. Nama & Email Pendukung -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px;">
                    <div class="theme-form-group">
                        <label for="supName">Nama / Nickname Pendukung</label>
                        <input id="supName" name="supporter" type="text" class="theme-input" placeholder="Contoh: Budi Penonton" value="<?= h($defaultSupporterName) ?>" required>
                    </div>

                    <div class="theme-form-group">
                        <label for="supEmail">Email Pendukung (Bukti Pembayaran)</label>
                        <input id="supEmail" name="email" type="email" class="theme-input" placeholder="nama@email.com" value="<?= h($defaultSupporterEmail) ?>" required>
                    </div>
                </div>

                <!-- 2. Pilihan Tujuan Dukungan -->
                <div class="theme-form-group">
                    <label for="supTujuan">Tujuan Dukungan</label>
                    <select id="supTujuan" name="tujuan" class="theme-select">
                        <option value="umum" <?= $preselectTujuan === 'umum' ? 'selected' : '' ?>>
                            Dukungan Umum (Tampil di Alert Live Stream)
                        </option>
                        <?php if ($mabarInfo): ?>
                            <option value="mabar" data-min="<?= (int) $mabarInfo['min_support'] ?>" <?= $preselectTujuan === 'mabar' ? 'selected' : '' ?>>
                                Ikut Antrean Mabar — <?= h($mabarInfo['game']) ?> (Min. <?= h(format_rupiah($mabarInfo['min_support'])) ?>)
                            </option>
                        <?php endif; ?>
                        <?php if (!empty($wishlistOptions)): ?>
                            <option value="wishlist" <?= $preselectTujuan === 'wishlist' ? 'selected' : '' ?>>
                                Patungan Target Wishlist Kreator (<?= count($wishlistOptions) ?> Target)
                            </option>
                        <?php endif; ?>
                        <?php if (!empty($kirimOptions)): ?>
                            <option value="kirimkirim" <?= $preselectTujuan === 'kirimkirim' ? 'selected' : '' ?>>
                                Klaim Hadiah / Paket KirimKirim (<?= count($kirimOptions) ?> Paket)
                            </option>
                        <?php endif; ?>
                    </select>
                </div>

                <!-- Opsi Tambahan: Jika Tujuan = Mabar -->
                <?php if ($mabarInfo): ?>
                    <div id="sectionMabar" class="admin-subcard" style="display: none;">
                        <div style="font-size: 12.5px; font-weight: 700; color: var(--primary); margin-bottom: 8px;">
                            Room Mabar <?= h($mabarInfo['game']) ?> &bull; Slot terisi <?= $mabarFilledSlots ?>/<?= (int) $mabarInfo['max_slots'] ?>
                            &bull; Min. <?= h(format_rupiah($mabarInfo['min_support'])) ?>
                        </div>
                        <?php if ($mabarInfo['room_note'] !== ''): ?>
                            <p style="margin: 0 0 10px; font-size: 12.5px; color: var(--muted);"><?= h($mabarInfo['room_note']) ?></p>
                        <?php endif; ?>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 10px;">
                            <div class="theme-form-group">
                                <label for="mabarGameId">ID Game / Nickname</label>
                                <input id="mabarGameId" name="game_id" type="text" class="theme-input" placeholder="Contoh: 88291044 (2019)">
                            </div>
                            <div class="theme-form-group">
                                <label for="mabarRole">Role / Lane</label>
                                <input id="mabarRole" name="role" type="text" class="theme-input" placeholder="Contoh: Jungler / Roamer">
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Opsi Tambahan: Jika Tujuan = Wishlist -->
                <?php if (!empty($wishlistOptions)): ?>
                    <div id="sectionWishlist" class="admin-subcard" style="display: none;">
                        <div class="theme-form-group">
                            <label for="wishlistSelect">Pilih Target Wishlist yang Ingin Didukung</label>
                            <select id="wishlistSelect" class="theme-select">
                                <?php foreach ($wishlistOptions as $wl): ?>
                                    <?php
                                    $sisa = max(0, (int) $wl['target_amount'] - (int) $wl['collected_amount']);
                                    ?>
                                    <option value="<?= (int) $wl['id'] ?>" <?= $preselectTujuanId === (int) $wl['id'] ? 'selected' : '' ?>>
                                        <?= h($wl['title']) ?> — Kurang <?= h(format_rupiah($sisa)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Opsi Tambahan: Jika Tujuan = KirimKirim -->
                <?php if (!empty($kirimOptions)): ?>
                    <div id="sectionKirim" class="admin-subcard" style="display: none;">
                        <div class="theme-form-group">
                            <label for="kirimSelect">Pilih Paket KirimKirim</label>
                            <select id="kirimSelect" class="theme-select">
                                <?php foreach ($kirimOptions as $kk): ?>
                                    <?php $kkMin = max(10000, (int) $kk['min_support']); ?>
                                    <option value="<?= (int) $kk['id'] ?>" data-min="<?= $kkMin ?>" <?= $preselectTujuanId === (int) $kk['id'] ? 'selected' : '' ?>>
                                        [<?= h($kk['category']) ?>] <?= h($kk['title']) ?> — Min. <?= h(format_rupiah($kkMin)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <input type="hidden" id="hiddenTujuanId" name="tujuan_id" value="">

                <!-- 3. Nominal Dukungan + Tombol Cepat -->
                <div class="theme-form-group">
                    <label for="supAmount">Nominal Dukungan (Minimal <span id="minAmountLabel">Rp 10.000</span>)</label>
                    <input id="supAmount" name="amount" type="number" min="10000" step="1000" class="theme-input" value="25000" required>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px;">
                        <?php foreach ([10000, 25000, 50000, 100000, 250000] as $preset): ?>
                            <button type="button" class="pill-nav-btn quick-amount-btn" data-amount="<?= $preset ?>" style="padding: 6px 14px; font-size: 12.5px;">
                                <?= h(format_rupiah($preset)) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 4. Pesan Dukungan -->
                <div class="theme-form-group">
                    <label for="supMessage">Pesan untuk Kreator</label>
                    <textarea id="supMessage" name="message" class="theme-textarea" placeholder="Tulis pesan semangat atau pertanyaan untuk dibaca saat live..."></textarea>
                </div>

                <button type="submit" id="btnSubmitDukung" class="theme-btn theme-btn-primary" style="width: 100%; height: 46px; font-size: 14px;"<?= $isSelfSupport ? ' disabled' : '' ?>>
                    <?= $isSelfSupport ? 'Tidak Dapat Mendukung Akun Sendiri' : 'Kirim Dukungan' ?>
                </button>
            </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<script>
(function () {
    // 1. Toggle Tema Terang / Gelap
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

    // 2. Sinkronisasi Tujuan Dukungan & Minimal Nominal
    var form = document.getElementById('formDukung');
    if (!form) return;

    var tujuanEl = document.getElementById('supTujuan');
    var secMabar = document.getElementById('sectionMabar');
    var secWish = document.getElementById('sectionWishlist');
    var secKirim = document.getElementById('sectionKirim');
    var wishSel = document.getElementById('wishlistSelect');
    var kirimSel = document.getElementById('kirimSelect');
    var gameIdInput = document.getElementById('mabarGameId');
    var hiddenTujuanId = document.getElementById('hiddenTujuanId');
    var amountEl = document.getElementById('supAmount');
    var minLabel = document.getElementById('minAmountLabel');
    var errorBox = document.getElementById('payErrorBox');
    var submitBtn = document.getElementById('btnSubmitDukung');

    function formatRp(num) {
        return 'Rp ' + Number(num).toLocaleString('id-ID');
    }

    function syncTujuanUI() {
        var val = tujuanEl.value;
        var minAmt = 10000;
        hiddenTujuanId.value = '';

        if (secMabar) secMabar.style.display = (val === 'mabar') ? '' : 'none';
        if (secWish) secWish.style.display = (val === 'wishlist') ? '' : 'none';
        if (secKirim) secKirim.style.display = (val === 'kirimkirim') ? '' : 'none';
        if (gameIdInput) gameIdInput.required = (val === 'mabar');

        if (val === 'mabar') {
            var optMabar = tujuanEl.options[tujuanEl.selectedIndex];
            minAmt = Math.max(10000, parseInt(optMabar.getAttribute('data-min') || '10000', 10));
        } else if (val === 'wishlist' && wishSel) {
            hiddenTujuanId.value = wishSel.value;
        } else if (val === 'kirimkirim' && kirimSel) {
            hiddenTujuanId.value = kirimSel.value;
            var optKk = kirimSel.options[kirimSel.selectedIndex];
            if (optKk) {
                minAmt = Math.max(10000, parseInt(optKk.getAttribute('data-min') || '10000', 10));
            }
        }

        amountEl.min = String(minAmt);
        if (parseInt(amountEl.value || '0', 10) < minAmt) {
            amountEl.value = String(minAmt);
        }
        if (minLabel) minLabel.textContent = formatRp(minAmt);
    }

    tujuanEl.addEventListener('change', syncTujuanUI);
    if (wishSel) wishSel.addEventListener('change', syncTujuanUI);
    if (kirimSel) kirimSel.addEventListener('change', syncTujuanUI);
    syncTujuanUI();

    document.querySelectorAll('.quick-amount-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var amt = parseInt(btn.getAttribute('data-amount') || '10000', 10);
            var minReq = parseInt(amountEl.min || '10000', 10);
            amountEl.value = String(Math.max(minReq, amt));
        });
    });

    document.querySelectorAll('.js-pick-tujuan').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            var targetTujuan = link.getAttribute('data-tujuan') || 'umum';
            var targetId = link.getAttribute('data-id') || '';
            tujuanEl.value = targetTujuan;
            if (targetTujuan === 'wishlist' && wishSel && targetId) {
                wishSel.value = targetId;
            } else if (targetTujuan === 'kirimkirim' && kirimSel && targetId) {
                kirimSel.value = targetId;
            }
            syncTujuanUI();
            var formCard = document.getElementById('formCard');
            if (formCard) {
                formCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });

    // 3. Submit ke payment/create.php & Buka Popup Midtrans Snap
    function showError(msg) {
        if (!errorBox) { alert(msg); return; }
        errorBox.textContent = msg;
        errorBox.classList.add('visible');
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (errorBox) errorBox.classList.remove('visible');
        syncTujuanUI();

        if (!window.snap || typeof window.snap.pay !== 'function') {
            showError('Script Midtrans Snap gagal dimuat. Periksa koneksi internet dan Client Key Sandbox.');
            return;
        }

        var originalLabel = submitBtn.textContent;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Membuat Transaksi...';

        try {
            var res = await fetch('payment/create.php', {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin'
            });
            var data = await res.json();

            if (!res.ok || !data.token) {
                showError(data.error || 'Gagal membuat transaksi pembayaran.');
                submitBtn.disabled = false;
                submitBtn.textContent = originalLabel;
                return;
            }

            window.snap.pay(data.token, {
                onSuccess: function () {
                    window.location.href = 'payment/finish.php?order_id=' + encodeURIComponent(data.order_id) + '&sig=' + encodeURIComponent(data.receipt_sig || '');
                },
                onPending: function () {
                    window.location.href = 'payment/finish.php?order_id=' + encodeURIComponent(data.order_id) + '&sig=' + encodeURIComponent(data.receipt_sig || '');
                },
                onError: function () {
                    showError('Pembayaran gagal diproses. Silakan coba lagi.');
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalLabel;
                },
                onClose: function () {
                    showError('Popup pembayaran ditutup sebelum transaksi selesai.');
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalLabel;
                }
            });
        } catch (err) {
            showError('Endpoint payment/create.php belum tersedia atau gagal dihubungi (lanjutkan Langkah 6).');
            submitBtn.disabled = false;
            submitBtn.textContent = originalLabel;
        }
    });
})();
</script>

</body>
</html>