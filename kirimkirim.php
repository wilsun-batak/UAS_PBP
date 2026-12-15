<?php
require_once __DIR__ . '/includes/session.php';
require_login();

$currentUser = get_active_user();
$creatorUsername = $currentUser['username'] ?? 'afriansyauqi';
$flashMessage = get_flash_message();
$items = get_kirimkirim_items();
$categories = ['File', 'Link', 'Kode', 'Preset'];

$allowedTabs = ['daftar', 'buat'];
$activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'daftar')));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'daftar';
}

$kirimSubNav = [
    [
        'key'   => 'daftar',
        'label' => 'Daftar Konten',
        'href'  => 'kirimkirim.php?tab=daftar',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
        'badge' => count($items),
    ],
    [
        'key'   => 'buat',
        'label' => 'Buat Paket Baru',
        'href'  => 'kirimkirim.php?tab=buat',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>',
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KirimKirim — SapaKreator</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<?php render_unified_navbar('kirimkirim.php'); ?>

<div class="app-hero-backdrop"></div>

<main class="app-container">
    <?php if ($flashMessage !== ''): ?>
        <div class="app-flash" role="status"><?= h($flashMessage) ?></div>
    <?php endif; ?>

    <!-- Banner Atas -->
    <section class="page-banner-card">
        <div class="page-banner-left">
            <span class="page-banner-icon tile-kirim" aria-hidden="true">
                <img src="assets/maskot-kirimkirim-hd.png" alt="Logo KirimKirim" class="banner-mascot-img" width="52" height="52">
            </span>
            <div>
                <h1>KirimKirim</h1>
                <p>Bagikan file, link eksklusif, preset, atau kode hadiah otomatis kepada pendukungmu.</p>
            </div>
        </div>
        <a href="dashboard.php" class="theme-btn theme-btn-soft">&larr; Menu Kotak-Kotak</a>
    </section>

    <!-- Sub-Menu Kapsul: Daftar Konten | Buat Paket Baru -->
    <?php render_pill_subnav($kirimSubNav, $activeTab, 'Sub Menu KirimKirim'); ?>

    <!-- Panel 1: Daftar Konten KirimKirim -->
    <?php if ($activeTab === 'daftar'): ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Daftar Konten KirimKirim</h2>
                    <p class="card-subtitle"><?= count($items) ?> konten siap dikirim ke pendukung</p>
                </div>
            </div>

            <?php if (empty($items)): ?>
                <div class="theme-item-card">
                    <p>Belum ada paket KirimKirim yang dibuat.</p>
                    <a href="kirimkirim.php?tab=buat" class="pill-nav-btn">
                        <span class="pill-nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                        </span>
                        <span>Buat Paket Baru</span>
                    </a>
                </div>
            <?php else: ?>
                <div class="theme-list">
                    <?php foreach ($items as $item): ?>
                        <div class="theme-item-card" style="align-items: flex-start;">
                            <div style="flex: 1; min-width: 220px;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 5px;">
                                    <span class="status-pill status-active"><?= h($item['category']) ?></span>
                                    <span class="status-pill <?= $item['active'] ? 'status-open' : 'status-done' ?>">
                                        <?= $item['active'] ? 'Aktif' : 'Nonaktif' ?>
                                    </span>
                                    <span style="font-size: 11.5px; color: #64748b; font-weight: 700;"><?= (int) $item['claims'] ?>x diklaim</span>
                                </div>
                                <h4 style="margin-bottom: 4px;"><?= h($item['title']) ?></h4>
                                <p style="margin-bottom: 6px;"><?= h($item['description']) ?></p>
                                <div style="font-size: 12px; font-weight: 700; color: #4338ca; word-break: break-all;">
                                    Min. <?= h(format_rupiah($item['min_support'])) ?> &bull; Konten: <?= h($item['payload']) ?>
                                </div>
                            </div>

                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <?php if ($item['active']): ?>
                                    <a href="dukung.php?u=<?= urlencode($creatorUsername) ?>&amp;tujuan=kirimkirim&amp;tujuan_id=<?= (int) $item['id'] ?>#formCard"
                                       target="_blank"
                                       rel="noopener noreferrer"
                                       class="theme-btn theme-btn-pink theme-btn-sm">
                                        Dapatkan &nearr;
                                    </a>
                                <?php endif; ?>
                                <form method="post" action="kirimkirim.php" style="margin: 0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_kirimkirim">
                                    <input type="hidden" name="current_tab" value="daftar">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" class="theme-btn theme-btn-soft theme-btn-sm">
                                        <?= $item['active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                                <form method="post" action="kirimkirim.php" style="margin: 0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_kirimkirim">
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

    <!-- Panel 2: Form Buat Paket KirimKirim Baru -->
    <?php else: ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row" style="margin-bottom: 16px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Buat Paket KirimKirim Baru</h2>
                    <p class="card-subtitle">Pendukung otomatis menerima konten setelah memenuhi syarat dukungan</p>
                </div>
            </div>

            <form method="post" action="kirimkirim.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_kirimkirim">
                <input type="hidden" name="current_tab" value="daftar">

                <div class="theme-form-group">
                    <label for="kkTitle">Judul Konten / Hadiah</label>
                    <input id="kkTitle" name="title" type="text" class="theme-input" placeholder="Contoh: E-Book Panduan Streaming" required>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                    <div class="theme-form-group">
                        <label for="kkCat">Kategori</label>
                        <select id="kkCat" name="category" class="theme-select">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= h($cat) ?>"><?= h($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="theme-form-group">
                        <label for="kkMin">Minimal Dukungan (Rp)</label>
                        <input id="kkMin" name="min_support" type="number" min="1000" step="1000" class="theme-input" value="25000" required>
                    </div>
                </div>

                <div class="theme-form-group">
                    <label for="kkPayload">Link File / Kode Voucher / Konten</label>
                    <input id="kkPayload" name="payload" type="text" class="theme-input" placeholder="https://... atau KODE-VOUCHER" required>
                </div>

                <div class="theme-form-group">
                    <label for="kkDesc">Deskripsi Singkat</label>
                    <textarea id="kkDesc" name="description" class="theme-textarea" placeholder="Jelaskan isi konten yang didapatkan pendukung..."></textarea>
                </div>

                <div>
                    <button type="submit" class="theme-btn theme-btn-primary">+ Tambah Paket KirimKirim</button>
                </div>
            </form>
        </section>
    <?php endif; ?>
</main>

</body>
</html>