<?php
require_once __DIR__ . '/includes/session.php';
require_login();

$currentUser = get_active_user();
$flashMessage = get_flash_message();
$cashout = get_cashout_settings();
$cashoutHistory = get_cashout_history();
$balance = (int) ($currentUser['balance'] ?? 0);
$sysSettings = get_system_settings();
$minCashout = max(1000, (int) ($sysSettings['min_cashout'] ?? 10000));
$adminFee = max(0, (int) ($sysSettings['cashout_admin_fee'] ?? 0));
$defaultWithdraw = min($balance, max($minCashout, 100000)) >= $minCashout
    ? min($balance, max($minCashout, 100000))
    : $minCashout;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Cashout — SapaKreator</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<?php render_unified_navbar('cashout.php'); ?>

<div class="app-hero-backdrop"></div>

<main class="app-container">
    <?php if ($flashMessage !== ''): ?>
        <div class="app-flash" role="status"><?= h($flashMessage) ?></div>
    <?php endif; ?>

    <!-- Banner Atas -->
    <section class="page-banner-card">
        <div class="page-banner-left">
            <span class="page-banner-icon tile-masuk" aria-hidden="true">
                <img src="assets/maskot-dukungan-masuk-cashout-hd.png" alt="Logo Cashout" class="banner-mascot-img" width="52" height="52">
            </span>
            <div>
                <h1>Cashout &amp; Rekening Pencairan</h1>
                <p>Atur rekening bank atau e-wallet tujuan pencairan dana dukunganmu dengan aman dalam satu tema.</p>
            </div>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="dukungan_masuk.php" class="theme-btn theme-btn-soft">&larr; Dukungan Masuk</a>
            <a href="dashboard.php" class="theme-btn theme-btn-primary">Menu Kotak-Kotak</a>
        </div>
    </section>

    <div class="feature-grid-equal">
        <!-- Form Pengaturan Rekening -->
        <section class="theme-card">
            <div class="card-header-row" style="margin-bottom: 16px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Rekening Bank / E-Wallet Tujuan</h2>
                    <p class="card-subtitle">Status saat ini: <?= $cashout['saved'] ? 'Rekening Tersimpan &amp; Aktif' : 'Belum Diatur' ?></p>
                </div>
                <span class="status-pill <?= $cashout['saved'] ? 'status-open' : 'status-wait' ?>">
                    <?= $cashout['saved'] ? 'Aktif' : 'Perlu Diisi' ?>
                </span>
            </div>

            <form method="post" action="cashout.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_cashout">
                <input type="hidden" name="redirect_to" value="cashout.php">

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="theme-form-group">
                        <label for="cashType">Pilih Bank / E-Wallet</label>
                        <select id="cashType" name="type" class="theme-select">
                            <?php foreach (['Bank', 'GOPAY', 'OVO', 'DANA', 'QRIS'] as $opt): ?>
                                <option value="<?= h($opt) ?>" <?= $cashout['type'] === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="theme-form-group">
                        <label for="cashProvider">Nama Bank / Penyedia</label>
                        <input id="cashProvider" name="provider" type="text" class="theme-input" placeholder="BCA / BNI / GoPay" value="<?= h($cashout['provider']) ?>" required>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="theme-form-group">
                        <label for="cashAccount">Nomor Rekening / HP E-Wallet</label>
                        <input id="cashAccount" name="account_no" type="text" class="theme-input" placeholder="0882341902" value="<?= h($cashout['account_no']) ?>" required>
                    </div>
                    <div class="theme-form-group">
                        <label for="cashOwner">Nama Pemilik Rekening</label>
                        <input id="cashOwner" name="owner_name" type="text" class="theme-input" placeholder="<?= h($currentUser['name']) ?>" value="<?= h($cashout['owner_name']) ?>" required>
                    </div>
                </div>

                <button type="submit" class="theme-btn theme-btn-primary">Simpan Rekening Tujuan</button>
            </form>
        </section>

        <!-- Form Penarikan & Riwayat -->
        <section class="theme-card">
            <div class="card-header-row" style="margin-bottom: 16px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Tarik Saldo Dukungan</h2>
                    <p class="card-subtitle">Saldo tersedia: <strong><?= h(format_rupiah($balance)) ?></strong></p>
                </div>
            </div>

            <form method="post" action="cashout.php" class="theme-form-stack" style="margin-bottom: 22px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request_cashout">
                <input type="hidden" name="redirect_to" value="cashout.php">

                <div class="theme-form-group">
                    <label for="wdAmount">
                        Nominal Penarikan (Min. <?= h(format_rupiah($minCashout)) ?><?= $adminFee > 0 ? ' • Biaya Admin ' . h(format_rupiah($adminFee)) : '' ?>)
                    </label>
                    <input id="wdAmount" name="withdraw_amount" type="number" min="<?= $minCashout ?>" step="5000" class="theme-input" value="<?= $defaultWithdraw ?>" required>
                </div>

                <button type="submit" class="theme-btn theme-btn-pink">Ajukan Pencairan Dana</button>
            </form>

            <h3 style="margin: 0 0 12px; font-size: 15px; font-weight: 800;">Riwayat Cashout Terakhir</h3>
            <?php if (empty($cashoutHistory)): ?>
                <div class="theme-item-card">
                    <p>Belum ada riwayat penarikan dana.</p>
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
    </div>
</main>

</body>
</html>
