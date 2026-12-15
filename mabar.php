<?php
require_once __DIR__ . '/includes/session.php';
require_login();

$currentUser = get_active_user();
$flashMessage = get_flash_message();
$mabar = get_mabar_settings();
$queue = get_mabar_queue();
$games = ['Mobile Legends', 'Valorant', 'PUBG Mobile', 'Genshin Impact', 'Roblox'];

$allowedTabs = ['pengaturan', 'antrean'];
$activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'pengaturan')));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'pengaturan';
}

$mabarSubNav = [
    [
        'key'   => 'pengaturan',
        'label' => 'Pengaturan',
        'href'  => 'mabar.php?tab=pengaturan',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>',
    ],
    [
        'key'   => 'antrean',
        'label' => 'Antrean',
        'href'  => 'mabar.php?tab=antrean',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="4" cy="6" r="1" fill="currentColor"/><circle cx="4" cy="12" r="1" fill="currentColor"/><circle cx="4" cy="18" r="1" fill="currentColor"/></svg>',
        'badge' => count($queue),
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mabar — SapaKreator</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<?php render_unified_navbar('mabar.php'); ?>

<div class="app-hero-backdrop"></div>

<main class="app-container">
    <?php if ($flashMessage !== ''): ?>
        <div class="app-flash" role="status"><?= h($flashMessage) ?></div>
    <?php endif; ?>

    <!-- Banner Atas -->
    <section class="page-banner-card">
        <div class="page-banner-left">
            <span class="page-banner-icon tile-mabar" aria-hidden="true">
                <img src="assets/maskot-mabar-hd.png" alt="Logo Mabar" class="banner-mascot-img" width="52" height="52">
            </span>
            <div>
                <h1>Mabar (Main Bareng)</h1>
                <p>Kelola antrean mabar, game yang dimainkan, dan minimal dukungan per slot.</p>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <span class="status-pill <?= $mabar['open'] ? 'status-open' : 'status-done' ?>">
                <?= $mabar['open'] ? 'Room Mabar Dibuka' : 'Room Mabar Ditutup' ?>
            </span>
            <span class="status-pill status-active">
                <?= h($mabar['game']) ?> &bull; Min <?= h(format_rupiah($mabar['min_support'])) ?>
            </span>
        </div>
    </section>

    <!-- 2 Tombol Sub-Menu Kapsul Mandiri: Pengaturan | Antrean -->
    <?php render_pill_subnav($mabarSubNav, $activeTab, 'Menu Fitur Mabar'); ?>

    <!-- Panel 1: Pengaturan Room Mabar -->
    <?php if ($activeTab === 'pengaturan'): ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Pengaturan Room Mabar</h2>
                    <p class="card-subtitle">Atur game aktif, jumlah slot, dan syarat dukungan masuk antrean</p>
                </div>
            </div>

            <form method="post" action="mabar.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_mabar_settings">
                <input type="hidden" name="current_tab" value="pengaturan">

                <div class="theme-form-group">
                    <label for="mabarGame">Game Aktif</label>
                    <select id="mabarGame" name="game" class="theme-select">
                        <?php foreach ($games as $g): ?>
                            <option value="<?= h($g) ?>" <?= $mabar['game'] === $g ? 'selected' : '' ?>><?= h($g) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px;">
                    <div class="theme-form-group">
                        <label for="minSupport">Minimal Dukungan (Rp)</label>
                        <input id="minSupport" name="min_support" type="number" min="1000" step="1000" class="theme-input" value="<?= (int) $mabar['min_support'] ?>" required>
                    </div>
                    <div class="theme-form-group">
                        <label for="maxSlots">Maksimal Slot</label>
                        <input id="maxSlots" name="max_slots" type="number" min="1" max="50" class="theme-input" value="<?= (int) $mabar['max_slots'] ?>" required>
                    </div>
                </div>

                <div class="theme-form-group">
                    <label for="roomNote">Catatan untuk Pemain</label>
                    <textarea id="roomNote" name="room_note" class="theme-textarea"><?= h($mabar['room_note']) ?></textarea>
                </div>

                <div>
                    <button type="submit" class="theme-btn theme-btn-primary">Simpan Pengaturan Mabar</button>
                </div>
            </form>
        </section>

    <!-- Panel 2: Daftar Antrean Mabar -->
    <?php else: ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Antrean Mabar — <?= h($mabar['game']) ?></h2>
                    <p class="card-subtitle">Terisi <?= count($queue) ?> dari maksimal <?= (int) $mabar['max_slots'] ?> slot antrean</p>
                </div>
                <span class="status-pill status-active">Min <?= h(format_rupiah($mabar['min_support'])) ?></span>
            </div>

            <?php if (empty($queue)): ?>
                <div class="theme-item-card">
                    <p>Belum ada pemain di antrean mabar saat ini. Pemain masuk otomatis setelah melakukan pembayaran Mabar.</p>
                </div>
            <?php else: ?>
                <div class="theme-list">
                    <?php foreach ($queue as $idx => $item): ?>
                        <?php
                        $statusClass = 'status-wait';
                        if ($item['status'] === 'Main Sekarang') {
                            $statusClass = 'status-open';
                        } elseif ($item['status'] === 'Selesai') {
                            $statusClass = 'status-done';
                        }
                        ?>
                        <div class="theme-item-card">
                            <div>
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                    <span style="font-size: 12px; font-weight: 800; color: #0284C7;">#<?= $idx + 1 ?></span>
                                    <h4 style="margin: 0;"><?= h($item['player_name']) ?></h4>
                                    <span class="status-pill <?= $statusClass ?>"><?= h($item['status']) ?></span>
                                </div>
                                <p>ID: <strong><?= h($item['game_id']) ?></strong> &bull; Role: <?= h($item['role']) ?> &bull; Dukungan: <strong><?= h(format_rupiah($item['support_amount'])) ?></strong></p>
                            </div>

                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                <form method="post" action="mabar.php" style="margin: 0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_mabar_status">
                                    <input type="hidden" name="current_tab" value="antrean">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <input type="hidden" name="status" value="Main Sekarang">
                                    <button type="submit" class="theme-btn theme-btn-primary theme-btn-sm">Mainkan</button>
                                </form>

                                <form method="post" action="mabar.php" style="margin: 0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_mabar_status">
                                    <input type="hidden" name="current_tab" value="antrean">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <input type="hidden" name="status" value="Selesai">
                                    <button type="submit" class="theme-btn theme-btn-soft theme-btn-sm">Selesai</button>
                                </form>

                                <form method="post" action="mabar.php" style="margin: 0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_mabar_player">
                                    <input type="hidden" name="current_tab" value="antrean">
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button type="submit" class="theme-btn theme-btn-danger theme-btn-sm">Hapus</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

</body>
</html>