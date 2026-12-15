<?php
require_once __DIR__ . '/includes/session.php';
require_login();

$currentUser = get_active_user();
$creatorUsername = $currentUser['username'] ?? 'afriansyauqi';
$flashMessage = get_flash_message();
$wishlist = get_wishlist_items();
$totalTarget = 0;
$totalCollected = 0;
foreach ($wishlist as $w) {
    $totalTarget += (int) $w['target_amount'];
    $totalCollected += (int) $w['collected_amount'];
}

$allowedTabs = ['daftar', 'buat'];
$activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'daftar')));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'daftar';
}

$wishlistSubNav = [
    [
        'key'   => 'daftar',
        'label' => 'Daftar Wishlist',
        'href'  => 'wishlist.php?tab=daftar',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
        'badge' => count($wishlist),
    ],
    [
        'key'   => 'buat',
        'label' => 'Buat Target Baru',
        'href'  => 'wishlist.php?tab=buat',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>',
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wishlist — SapaKreator</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<?php render_unified_navbar('wishlist.php'); ?>

<div class="app-hero-backdrop"></div>

<main class="app-container">
    <?php if ($flashMessage !== ''): ?>
        <div class="app-flash" role="status"><?= h($flashMessage) ?></div>
    <?php endif; ?>

    <!-- Banner Atas -->
    <section class="page-banner-card">
        <div class="page-banner-left">
            <span class="page-banner-icon tile-wishlist" aria-hidden="true">
                <img src="assets/maskot-wishlist-hd.png" alt="Logo Wishlist" class="banner-mascot-img" width="52" height="52">
            </span>
            <div>
                <h1>Wishlist Kreator</h1>
                <p>Buat target impian atau upgrade peralatan studio agar penonton bisa ikut patungan mewujudkannya.</p>
            </div>
        </div>
        <a href="dashboard.php" class="theme-btn theme-btn-soft">&larr; Menu Kotak-Kotak</a>
    </section>

    <!-- Ringkasan Statistik -->
    <div class="stats-row-3">
        <div class="stat-card">
            <div class="stat-card-label">Total Target Wishlist</div>
            <div class="stat-card-value"><?= h(format_rupiah($totalTarget)) ?></div>
            <div class="stat-card-sub"><?= count($wishlist) ?> target aktif</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Dana Terkumpul</div>
            <div class="stat-card-value" style="color: #5b4eff;"><?= h(format_rupiah($totalCollected)) ?></div>
            <div class="stat-card-sub">Dari dukungan penonton</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Progres Keseluruhan</div>
            <div class="stat-card-value" style="color: #ec4899;">
                <?= $totalTarget > 0 ? min(100, round(($totalCollected / $totalTarget) * 100)) : 0 ?>%
            </div>
            <div class="stat-card-sub">Progres gabungan seluruh target</div>
        </div>
    </div>

    <!-- Sub-Menu Kapsul: Daftar Wishlist | Buat Target Baru -->
    <?php render_pill_subnav($wishlistSubNav, $activeTab, 'Sub Menu Wishlist'); ?>

    <!-- Panel 1: Daftar Wishlist & Progres -->
    <?php if ($activeTab === 'daftar'): ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Daftar Target Wishlist</h2>
                    <p class="card-subtitle">Simulasikan dukungan untuk melihat progres target naik secara langsung</p>
                </div>
            </div>

            <?php if (empty($wishlist)): ?>
                <div class="theme-item-card">
                    <p>Belum ada target Wishlist saat ini.</p>
                    <a href="wishlist.php?tab=buat" class="pill-nav-btn">
                        <span class="pill-nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                        </span>
                        <span>Buat Target Baru</span>
                    </a>
                </div>
            <?php else: ?>
                <div class="theme-list">
                    <?php foreach ($wishlist as $item): ?>
                        <?php
                        $target = max(1, (int) $item['target_amount']);
                        $collected = (int) $item['collected_amount'];
                        $pct = min(100, (int) round(($collected / $target) * 100));
                        $isReached = $collected >= $target;
                        ?>
                        <div class="theme-item-card" style="display: block;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <span class="status-pill status-active"><?= h($item['category']) ?></span>
                                    <span class="status-pill <?= $isReached ? 'status-open' : 'status-pink' ?>">
                                        <?= $isReached ? 'Tercapai 100%' : $pct . '% Terkumpul' ?>
                                    </span>
                                </div>
                                <strong style="font-size: 13.5px; color: #312e81;">
                                    <?= h(format_rupiah($collected)) ?> / <?= h(format_rupiah($target)) ?>
                                </strong>
                            </div>

                            <h4 style="margin-top: 8px; margin-bottom: 3px;"><?= h($item['title']) ?></h4>
                            <p><?= h($item['note']) ?></p>

                            <div class="progress-track">
                                <div class="progress-fill" style="width: <?= $pct ?>%;"></div>
                            </div>

                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: 10px;">
                                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                    <?php if (!$isReached): ?>
                                        <a href="dukung.php?u=<?= urlencode($creatorUsername) ?>&amp;tujuan=wishlist&amp;tujuan_id=<?= (int) $item['id'] ?>#formCard"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           class="theme-btn theme-btn-primary theme-btn-sm">
                                            Dukung Wishlist &nearr;
                                        </a>
                                    <?php else: ?>
                                        <span style="font-size: 12px; font-weight: 700; color: #166534;">Target sudah terpenuhi!</span>
                                    <?php endif; ?>
                                </div>

                                <form method="post" action="wishlist.php" style="margin: 0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_wishlist">
                                    <input type="hidden" name="current_tab" value="daftar">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" class="theme-btn theme-btn-danger theme-btn-sm">Hapus</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <!-- Panel 2: Form Buat Target Wishlist Baru -->
    <?php else: ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row" style="margin-bottom: 16px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Buat Target Wishlist Baru</h2>
                    <p class="card-subtitle">Tambahkan barang atau tujuan proyek yang ingin dicapai</p>
                </div>
            </div>

            <form method="post" action="wishlist.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_wishlist">
                <input type="hidden" name="current_tab" value="daftar">

                <div class="theme-form-group">
                    <label for="wlTitle">Nama Target Wishlist</label>
                    <input id="wlTitle" name="title" type="text" class="theme-input" placeholder="Contoh: Monitor Gaming 27 Inch" required>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                    <div class="theme-form-group">
                        <label for="wlCategory">Kategori</label>
                        <input id="wlCategory" name="category" type="text" class="theme-input" placeholder="Audio / Kamera / PC" required>
                    </div>
                    <div class="theme-form-group">
                        <label for="wlTarget">Target Dana (Rp)</label>
                        <input id="wlTarget" name="target_amount" type="number" min="10000" step="10000" class="theme-input" value="1500000" required>
                    </div>
                </div>

                <div class="theme-form-group">
                    <label for="wlNote">Catatan untuk Pendukung</label>
                    <textarea id="wlNote" name="note" class="theme-textarea" placeholder="Jelaskan manfaat target ini untuk kualitas live kamu..."></textarea>
                </div>

                <div>
                    <button type="submit" class="theme-btn theme-btn-primary">+ Tambah Target Wishlist</button>
                </div>
            </form>
        </section>
    <?php endif; ?>
</main>

</body>
</html>