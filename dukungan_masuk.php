<?php
require_once __DIR__ . '/includes/session.php';
require_login();

$currentUser = get_active_user();
$flashMessage = get_flash_message();
$incoming = get_dukungan_masuk();
$cashout = get_cashout_settings();
$cashoutHistory = get_cashout_history();
$balance = (int) ($currentUser['balance'] ?? 0);
$sysSettings = get_system_settings();
$minCashout = max(1000, (int) ($sysSettings['min_cashout'] ?? 10000));
$adminFee = max(0, (int) ($sysSettings['cashout_admin_fee'] ?? 0));
$defaultWithdraw = min($balance, max($minCashout, 100000)) >= $minCashout
    ? min($balance, max($minCashout, 100000))
    : $minCashout;

$totalIncoming = 0;
$incomingSuccess = [];
foreach ($incoming as $row) {
    $st = (string) ($row['status'] ?? 'berhasil');
    if ($st === 'berhasil') {
        $totalIncoming += (int) $row['amount'];
        $incomingSuccess[] = $row;
    }
}

$allowedTabs = ['histori', 'cashout', 'riwayat_cashout'];
$activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'histori')));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'histori';
}

$masukSubNav = [
    [
        'key'   => 'histori',
        'label' => 'Histori Masuk',
        'href'  => 'dukungan_masuk.php?tab=histori',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>',
        'badge' => count($incomingSuccess),
    ],
    [
        'key'   => 'cashout',
        'label' => 'Cashout & Rekening',
        'href'  => 'dukungan_masuk.php?tab=cashout',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
    ],
    [
        'key'   => 'riwayat_cashout',
        'label' => 'Riwayat Cashout',
        'href'  => 'dukungan_masuk.php?tab=riwayat_cashout',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'badge' => count($cashoutHistory),
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dukungan Masuk &amp; Cashout — SapaKreator</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<?php render_unified_navbar('dukungan_masuk.php'); ?>

<div class="app-hero-backdrop"></div>

<main class="app-container">
    <?php if ($flashMessage !== ''): ?>
        <div class="app-flash" role="status"><?= h($flashMessage) ?></div>
    <?php endif; ?>

    <!-- Banner Atas -->
    <section class="page-banner-card">
        <div class="page-banner-left">
            <span class="page-banner-icon tile-masuk" aria-hidden="true">
                <img src="assets/maskot-dukungan-masuk-cashout-hd.png" alt="Logo Dukungan Masuk" class="banner-mascot-img" width="52" height="52">
            </span>
            <div>
                <h1>Dukungan Masuk &amp; Pencairan</h1>
                <p>Pantau seluruh dukungan dari penonton, kelola rekening tujuan, dan ajukan cashout saldo.</p>
            </div>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="cashout.php" class="theme-btn theme-btn-pink">Halaman Khusus Cashout</a>
            <a href="dashboard.php" class="theme-btn theme-btn-soft">&larr; Menu Kotak-Kotak</a>
        </div>
    </section>

    <!-- 3 Kartu Ringkasan -->
    <div class="stats-row-3">
        <div class="stat-card">
            <div class="stat-card-label">Saldo Siap Cair</div>
            <div class="stat-card-value" style="color: #5b4eff;"><?= h(format_rupiah($balance)) ?></div>
            <div class="stat-card-sub">Tersedia untuk penarikan dana</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Total Dukungan Masuk</div>
            <div class="stat-card-value"><?= h(format_rupiah($totalIncoming)) ?></div>
            <div class="stat-card-sub">Dari <?= count($incomingSuccess) ?> transaksi berhasil</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Rekening Tujuan Aktif</div>
            <div class="stat-card-value" style="font-size: 18px; padding-top: 4px;">
                <?= $cashout['saved'] ? h($cashout['type'] . ' ' . $cashout['provider']) : 'Belum Diatur' ?>
            </div>
            <div class="stat-card-sub">
                <?= $cashout['saved'] ? h($cashout['account_no'] . ' • ' . $cashout['owner_name']) : 'Atur melalui kapsul Cashout & Rekening' ?>
            </div>
        </div>
    </div>

    <!-- 3 Tombol Sub-Menu Kapsul Mandiri -->
    <?php render_pill_subnav($masukSubNav, $activeTab, 'Sub Menu Dukungan Masuk'); ?>

    <!-- Panel 1: Histori Dukungan Masuk (Hanya Status Berhasil) -->
    <?php if ($activeTab === 'histori'): ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Histori Dukungan Masuk (Berhasil)</h2>
                    <p class="card-subtitle">Dukungan yang sudah terkonfirmasi berhasil masuk ke saldomu</p>
                </div>
                <span class="status-pill status-open"><?= count($incomingSuccess) ?> Berhasil</span>
            </div>

            <?php if (empty($incomingSuccess)): ?>
                <div class="theme-item-card">
                    <p>Belum ada dukungan masuk berstatus berhasil.</p>
                    <a href="dukung.php?u=<?= urlencode($currentUser['username'] ?? '') ?>" target="_blank" rel="noopener noreferrer" class="pill-nav-btn">
                        <span>Buka Halaman Dukungan Publik &nearr;</span>
                    </a>
                </div>
            <?php else: ?>
                <div class="theme-list">
                    <?php foreach ($incomingSuccess as $row): ?>
                        <div class="theme-item-card">
                            <div style="flex: 1; min-width: 200px;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                    <h4 style="margin: 0;"><?= h($row['supporter']) ?></h4>
                                    <span class="status-pill status-active"><?= h($row['method']) ?></span>
                                    <span style="font-size: 11.5px; color: #64748b;"><?= h(format_waktu($row['created_at'])) ?></span>
                                </div>
                                <p>"<?= h($row['message']) ?>"</p>
                            </div>
                            <strong style="font-size: 15px; color: #059669;">+<?= h(format_rupiah($row['amount'])) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <!-- Panel 2: Ajukan Cashout & Atur Rekening Tujuan (Digabung) -->
    <?php elseif ($activeTab === 'cashout'): ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row" style="margin-bottom: 16px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Ajukan Pencairan Dana (Cashout)</h2>
                    <p class="card-subtitle">Dana dikirimkan ke rekening bank / e-wallet tersimpan</p>
                </div>
                <span class="status-pill <?= $cashout['saved'] ? 'status-open' : 'status-wait' ?>">
                    <?= $cashout['saved'] ? h($cashout['type'] . ' ' . $cashout['provider']) : 'Rekening Belum Diatur' ?>
                </span>
            </div>

            <form method="post" action="dukungan_masuk.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request_cashout">
                <input type="hidden" name="redirect_to" value="dukungan_masuk.php">
                <input type="hidden" name="current_tab" value="cashout">

                <div class="theme-form-group">
                    <label for="withdrawAmount">
                        Nominal Pencairan (Min. <?= h(format_rupiah($minCashout)) ?><?= $adminFee > 0 ? ' • Biaya Admin ' . h(format_rupiah($adminFee)) : '' ?>)
                    </label>
                    <input id="withdrawAmount" name="withdraw_amount" type="number" min="<?= $minCashout ?>" step="5000" class="theme-input" value="<?= $defaultWithdraw ?>" required>
                </div>

                <div>
                    <button type="submit" class="theme-btn theme-btn-pink">Cairkan Dana Sekarang</button>
                </div>
            </form>

            <hr style="border: none; border-top: 1px solid #ede9fe; margin: 22px 0;">

            <h3 style="margin: 0 0 12px; font-size: 15px; font-weight: 800;">Atur Rekening Tujuan</h3>
            <form method="post" action="dukungan_masuk.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_cashout">
                <input type="hidden" name="redirect_to" value="dukungan_masuk.php">
                <input type="hidden" name="current_tab" value="cashout">

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                    <div class="theme-form-group">
                        <label for="cashType">Jenis Tujuan</label>
                        <select id="cashType" name="type" class="theme-select">
                            <?php foreach (['Bank', 'GOPAY', 'OVO', 'DANA', 'QRIS'] as $opt): ?>
                                <option value="<?= h($opt) ?>" <?= $cashout['type'] === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="theme-form-group">
                        <label for="cashProv">Bank / E-Wallet</label>
                        <input id="cashProv" name="provider" type="text" class="theme-input" value="<?= h($cashout['provider']) ?>" placeholder="BCA / Mandiri / GoPay" required>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                    <div class="theme-form-group">
                        <label for="cashNo">No. Rekening / HP</label>
                        <input id="cashNo" name="account_no" type="text" class="theme-input" value="<?= h($cashout['account_no']) ?>" required>
                    </div>
                    <div class="theme-form-group">
                        <label for="cashOwner">Nama Pemilik</label>
                        <input id="cashOwner" name="owner_name" type="text" class="theme-input" value="<?= h($cashout['owner_name']) ?>" required>
                    </div>
                </div>

                <div>
                    <button type="submit" class="theme-btn theme-btn-soft">Simpan Rekening Tujuan</button>
                </div>
            </form>
        </section>

    <!-- Panel 3: Riwayat Pencairan (Cashout) -->
    <?php else: ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row" style="margin-bottom: 14px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Riwayat Pencairan (Cashout)</h2>
                    <p class="card-subtitle">Log penarikan saldo ke rekening bank atau e-wallet</p>
                </div>
                <span class="status-pill status-active"><?= count($cashoutHistory) ?> Transaksi</span>
            </div>

            <?php if (empty($cashoutHistory)): ?>
                <div class="theme-item-card">
                    <p>Belum ada riwayat pencairan dana.</p>
                    <a href="dukungan_masuk.php?tab=cashout" class="pill-nav-btn">
                        <span class="pill-nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                        </span>
                        <span>Cashout &amp; Rekening</span>
                    </a>
                </div>
            <?php else: ?>
                <div class="theme-list">
                    <?php foreach ($cashoutHistory as $ch): ?>
                        <?php
                        $chFee = (int) ($ch['admin_fee'] ?? 0);
                        $chNet = max(0, (int) $ch['amount'] - $chFee);
                        $chClass = 'status-wait';
                        if ($ch['status'] === 'Selesai') {
                            $chClass = 'status-open';
                        } elseif ($ch['status'] === 'Gagal') {
                            $chClass = 'status-danger';
                        }
                        ?>
                        <div class="theme-item-card">
                            <div>
                                <h4><?= h(format_rupiah($ch['amount'])) ?></h4>
                                <p>
                                    <?= h($ch['target']) ?> &bull; <?= h(format_waktu($ch['created_at'])) ?>
                                    <?php if ($chFee > 0): ?>
                                        &bull; Biaya admin <?= h(format_rupiah($chFee)) ?> (Bersih <?= h(format_rupiah($chNet)) ?>)
                                    <?php endif; ?>
                                </p>
                            </div>
                            <span class="status-pill <?= $chClass ?>">
                                <?= h($ch['status']) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

</body>
</html>