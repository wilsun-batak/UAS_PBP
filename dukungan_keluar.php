<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/midtrans.php';
require_login();

$currentUser = get_active_user();
$midtransCfg = get_midtrans_config();
$snapJsUrl = get_midtrans_snap_js_url();

if (isset($_GET['ajax']) && $_GET['ajax'] === 'search_users') {
    header('Content-Type: application/json; charset=UTF-8');
    $q = strtolower(ltrim(trim((string) ($_GET['q'] ?? '')), '@'));
    $pdo = db();
    $currentId = (int) $currentUser['id'];

    if ($q === '') {
        $stmt = $pdo->prepare(
            'SELECT id, name, username, avatar, tier
             FROM users
             WHERE id <> ? AND role <> "admin"
             ORDER BY username ASC
             LIMIT 8'
        );
        $stmt->execute([$currentId]);
    } else {
        $likeAny = '%' . $q . '%';
        $likePrefix = $q . '%';
        $stmt = $pdo->prepare(
            'SELECT id, name, username, avatar, tier
             FROM users
             WHERE id <> ? AND role <> "admin"
               AND (LOWER(username) LIKE ? OR LOWER(name) LIKE ?)
             ORDER BY
               CASE
                 WHEN LOWER(username) LIKE ? THEN 0
                 WHEN LOWER(name) LIKE ? THEN 1
                 ELSE 2
               END,
               username ASC
             LIMIT 8'
        );
        $stmt->execute([$currentId, $likeAny, $likeAny, $likePrefix, $likePrefix]);
    }

    $results = [];
    foreach ($stmt->fetchAll() as $u) {
        $results[] = [
            'id'         => (int) $u['id'],
            'name'       => (string) $u['name'],
            'username'   => (string) $u['username'],
            'tier'       => clamp_tier($u['tier']),
            'avatar_src' => get_avatar_src((string) $u['avatar']),
        ];
    }

    echo json_encode(['users' => $results]);
    exit;
}

$flashMessage = get_flash_message();
$outgoing = get_dukungan_keluar();
$tierInfo = get_user_donation_tier_info((int) $currentUser['id']);
$totalOutgoing = 0;
foreach ($outgoing as $item) {
    $totalOutgoing += (int) $item['amount'];
}

$allowedTabs = ['kirim', 'riwayat'];
$activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'kirim')));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'kirim';
}

$keluarSubNav = [
    [
        'key'   => 'kirim',
        'label' => 'Kirim Dukungan',
        'href'  => 'dukungan_keluar.php?tab=kirim',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>',
    ],
    [
        'key'   => 'riwayat',
        'label' => 'Riwayat Keluar',
        'href'  => 'dukungan_keluar.php?tab=riwayat',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'badge' => count($outgoing),
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dukungan Keluar — SapaKreator</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <script src="<?= h($snapJsUrl) ?>" data-client-key="<?= h($midtransCfg['client_key'] ?? '') ?>"></script>
</head>
<body class="app-page">

<?php render_unified_navbar('dukungan_keluar.php'); ?>

<div class="app-hero-backdrop"></div>

<main class="app-container">
    <?php if ($flashMessage !== ''): ?>
        <div class="app-flash" role="status"><?= h($flashMessage) ?></div>
    <?php endif; ?>

    <!-- Banner Atas -->
    <section class="page-banner-card">
        <div class="page-banner-left">
            <span class="page-banner-icon tile-keluar" aria-hidden="true">
                <img src="assets/maskot-dukungan-keluar-hd.png" alt="Logo Dukungan Keluar" class="banner-mascot-img" width="52" height="52">
            </span>
            <div>
                <h1>Dukungan Keluar</h1>
                <p>Kirimkan apresiasi ke kreator favoritmu dan lihat seluruh histori dukungan yang kamu kirimkan.</p>
            </div>
        </div>
        <a href="dashboard.php" class="theme-btn theme-btn-soft">&larr; Menu Kotak-Kotak</a>
    </section>

    <!-- 3 Kartu Ringkasan -->
    <div class="stats-row-3">
        <div class="stat-card">
            <div class="stat-card-label">Total Dukungan Dikirim</div>
            <div class="stat-card-value" style="color: #5b4eff;"><?= h(format_rupiah($totalOutgoing)) ?></div>
            <div class="stat-card-sub">Apresiasi kepada sesama kreator</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Jumlah Transaksi Keluar</div>
            <div class="stat-card-value"><?= count($outgoing) ?> Kali</div>
            <div class="stat-card-sub">Tercatat pada sesi akun</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Tier Kreator Kamu</div>
            <div class="stat-card-value" style="font-size: 20px; padding-top: 2px;">Tier <?= $tierInfo['tier'] ?> / 10</div>
            <div class="stat-card-sub">
                <?php if (!empty($tierInfo['is_manual'])): ?>
                    Ditetapkan manual oleh Admin
                <?php elseif ($tierInfo['next_tier'] !== null): ?>
                    Masuk + Keluar: kurang <?= h(format_rupiah($tierInfo['remaining'])) ?> ke Tier <?= $tierInfo['next_tier'] ?>
                <?php else: ?>
                    Tier tertinggi tercapai
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Sub-Menu Kapsul: Kirim Dukungan | Riwayat Keluar -->
    <?php render_pill_subnav($keluarSubNav, $activeTab, 'Sub Menu Dukungan Keluar'); ?>

    <!-- Panel 1: Form Kirim Dukungan Baru -->
    <?php if ($activeTab === 'kirim'): ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row" style="margin-bottom: 16px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Kirim Dukungan ke Kreator Lain</h2>
                    <p class="card-subtitle">Dukung kreator lain langsung dari akunmu</p>
                </div>
            </div>

            <div id="keluarPayError" class="inline-error" role="alert" style="margin-bottom: 14px;"></div>

            <form id="formDukunganKeluar" method="post" action="payment/create.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="tujuan" value="umum">

                <div class="theme-form-group user-search-wrap">
                    <label for="crHandle">Cari Username Kreator Tujuan</label>
                    <div class="prefix-group user-search-input-group">
                        <span class="prefix-tag">@</span>
                        <input
                            id="crHandle"
                            name="creator_handle"
                            type="text"
                            placeholder="Ketik username atau nama kreator..."
                            autocomplete="off"
                            required
                        >
                    </div>
                    <div id="creatorSearchDropdown" class="user-search-dropdown" role="listbox" aria-label="Saran kreator"></div>
                    <div id="selectedCreatorPreview" class="selected-creator-preview" hidden></div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                    <div class="theme-form-group">
                        <label for="crAmount">Nominal Dukungan (Min. Rp 10.000)</label>
                        <input id="crAmount" name="amount" type="number" min="10000" step="5000" class="theme-input" value="25000" required>
                    </div>
                    <div class="theme-form-group">
                        <label for="crMethod">Metode Pembayaran</label>
                        <input id="crMethod" type="text" class="theme-input" value="Midtrans Snap (QRIS, GoPay, VA, Kartu)" readonly>
                    </div>
                </div>

                <div class="theme-form-group">
                    <label for="crMsg">Pesan Apresiasi</label>
                    <textarea id="crMsg" name="message" class="theme-textarea" placeholder="Tulis pesan dukunganmu agar muncul di live stream kreator..."></textarea>
                </div>

                <div>
                    <button type="submit" id="btnSubmitKeluar" class="theme-btn theme-btn-primary">Bayar &amp; Kirim Dukungan</button>
                </div>
            </form>
        </section>

    <!-- Panel 2: Histori Dukungan Keluar -->
    <?php else: ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Histori Dukungan Keluar</h2>
                    <p class="card-subtitle">Catatan dukungan yang sudah kamu kirimkan</p>
                </div>
                <span class="status-pill status-active"><?= count($outgoing) ?> Riwayat</span>
            </div>

            <?php if (empty($outgoing)): ?>
                <div class="theme-item-card">
                    <p>Kamu belum mengirimkan dukungan ke kreator manapun.</p>
                    <a href="dukungan_keluar.php?tab=kirim" class="pill-nav-btn">
                        <span class="pill-nav-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                        </span>
                        <span>Kirim Dukungan</span>
                    </a>
                </div>
            <?php else: ?>
                <div class="theme-list">
                    <?php foreach ($outgoing as $item): ?>
                        <div class="theme-item-card">
                            <div style="flex: 1; min-width: 210px;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                    <h4 style="margin: 0;"><?= h($item['creator_name']) ?></h4>
                                    <span style="font-size: 12px; font-weight: 700; color: #5b4eff;"><?= h($item['creator_handle']) ?></span>
                                    <span class="status-pill status-done"><?= h($item['method']) ?></span>
                                    <span style="font-size: 11.5px; color: #64748b;"><?= h(format_waktu($item['created_at'])) ?></span>
                                </div>
                                <p>"<?= h($item['message']) ?>"</p>
                            </div>
                            <strong style="font-size: 15px; color: #db2777;">-<?= h(format_rupiah($item['amount'])) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>

<script>
(function () {
    var input = document.getElementById('crHandle');
    var dropdown = document.getElementById('creatorSearchDropdown');
    var preview = document.getElementById('selectedCreatorPreview');
    if (!input || !dropdown || !preview) {
        return;
    }

    var debounceTimer = null;
    var activeRequest = 0;

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function hideDropdown() {
        dropdown.classList.remove('open');
        dropdown.innerHTML = '';
    }

    function showSelectedUser(user) {
        input.value = user.username;
        preview.hidden = false;
        preview.innerHTML =
            '<img src="' + escapeHtml(user.avatar_src) + '" alt="" width="34" height="34" class="user-search-avatar">' +
            '<div class="user-search-meta">' +
                '<strong>' + escapeHtml(user.name) + '</strong>' +
                '<span>@' + escapeHtml(user.username) + ' &bull; Tier ' + escapeHtml(user.tier) + '</span>' +
            '</div>';
        hideDropdown();
    }

    function renderSuggestions(users, query) {
        if (!users || users.length === 0) {
            dropdown.innerHTML = '<div class="user-search-empty">Tidak ada kreator yang cocok dengan "' + escapeHtml(query) + '"</div>';
            dropdown.classList.add('open');
            return;
        }

        dropdown.innerHTML = users.map(function (u) {
            return (
                '<button type="button" class="user-search-option" role="option" data-username="' + escapeHtml(u.username) + '">' +
                    '<img src="' + escapeHtml(u.avatar_src) + '" alt="" width="34" height="34" class="user-search-avatar">' +
                    '<div class="user-search-meta">' +
                        '<strong>' + escapeHtml(u.name) + '</strong>' +
                        '<span>@' + escapeHtml(u.username) + '</span>' +
                    '</div>' +
                    '<span class="tier-badge tier-badge-' + escapeHtml(u.tier) + '">Tier ' + escapeHtml(u.tier) + '</span>' +
                '</button>'
            );
        }).join('');
        dropdown.classList.add('open');

        var buttons = dropdown.querySelectorAll('.user-search-option');
        buttons.forEach(function (btn, idx) {
            btn.addEventListener('click', function () {
                showSelectedUser(users[idx]);
            });
        });
    }

    function fetchUsers(query) {
        var reqId = ++activeRequest;
        fetch('dukungan_keluar.php?ajax=search_users&q=' + encodeURIComponent(query), {
            credentials: 'same-origin'
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (reqId !== activeRequest) {
                    return;
                }
                renderSuggestions(data.users || [], query);
            })
            .catch(function () {
                if (reqId === activeRequest) {
                    hideDropdown();
                }
            });
    }

    input.addEventListener('input', function () {
        preview.hidden = true;
        preview.innerHTML = '';
        clearTimeout(debounceTimer);
        var val = input.value.replace(/^@+/, '').trim();
        debounceTimer = setTimeout(function () {
            fetchUsers(val);
        }, 160);
    });

    input.addEventListener('focus', function () {
        var val = input.value.replace(/^@+/, '').trim();
        fetchUsers(val);
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.user-search-wrap')) {
            hideDropdown();
        }
    });

    // Langkah 7 — Submit ke payment/create.php & Tampilkan Popup Midtrans Snap
    var formKeluar = document.getElementById('formDukunganKeluar');
    var errBox = document.getElementById('keluarPayError');
    var submitBtn = document.getElementById('btnSubmitKeluar');

    function showPayError(msg) {
        if (!errBox) {
            alert(msg);
            return;
        }
        errBox.textContent = msg;
        errBox.classList.add('visible');
    }

    if (formKeluar && submitBtn) {
        formKeluar.addEventListener('submit', async function (e) {
            e.preventDefault();
            if (errBox) {
                errBox.classList.remove('visible');
            }

            if (!window.snap || typeof window.snap.pay !== 'function') {
                showPayError('Script Midtrans Snap gagal dimuat. Periksa koneksi internet dan Client Key Sandbox.');
                return;
            }

            var originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Membuat Transaksi...';

            try {
                var res = await fetch('payment/create.php', {
                    method: 'POST',
                    body: new FormData(formKeluar),
                    credentials: 'same-origin'
                });
                var data = await res.json();

                if (!res.ok || !data.token) {
                    showPayError(data.error || 'Gagal membuat transaksi pembayaran.');
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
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
                        showPayError('Pembayaran gagal, silakan coba lagi.');
                        submitBtn.disabled = false;
                        submitBtn.textContent = originalText;
                    },
                    onClose: function () {
                        showPayError('Kamu menutup popup sebelum menyelesaikan pembayaran.');
                        submitBtn.disabled = false;
                        submitBtn.textContent = originalText;
                    }
                });
            } catch (err) {
                showPayError('Gagal menghubungi payment/create.php. Silakan coba lagi.');
                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            }
        });
    }
})();
</script>

</body>
</html>