<?php
require_once __DIR__ . '/includes/session.php';
require_login();

$currentUser = get_active_user();
$flashMessage = get_flash_message();
$ov = get_overlay_settings();

$allowedTabs = ['tampilan', 'aturan', 'url'];
$activeTab = strtolower(trim((string) ($_GET['tab'] ?? 'tampilan')));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'tampilan';
}

$username = $currentUser['username'] ?? 'afriansyauqi';
$overlayKey = build_overlay_key((int) $currentUser['id'], (string) $username);
$widgetRelativeUrl = 'overlay_widget.php?key=' . rawurlencode($overlayKey);
$widgetUrl = get_app_base_url() . '/' . $widgetRelativeUrl;

$overlaySubNav = [
    [
        'key'   => 'tampilan',
        'label' => 'Tampilan Alert',
        'href'  => 'overlays.php?tab=tampilan',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
    ],
    [
        'key'   => 'aturan',
        'label' => 'Aturan & Filter',
        'href'  => 'overlays.php?tab=aturan',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>',
    ],
    [
        'key'   => 'url',
        'label' => 'URL OBS',
        'href'  => 'overlays.php?tab=url',
        'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>',
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Overlay Alert — SapaKreator</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="app-page">

<?php render_unified_navbar('overlays.php'); ?>

<div class="app-hero-backdrop"></div>

<main class="app-container">
    <?php if ($flashMessage !== ''): ?>
        <div class="app-flash" role="status"><?= h($flashMessage) ?></div>
    <?php endif; ?>

    <!-- Banner Atas -->
    <section class="page-banner-card">
        <div class="page-banner-left">
            <span class="page-banner-icon tile-overlay" aria-hidden="true">
                <img src="assets/maskot-overlay-hd.png" alt="Logo Overlay" class="banner-mascot-img" width="52" height="52">
            </span>
            <div>
                <h1>Overlay — Alert</h1>
                <p>Kustomisasi notifikasi Alert live streaming OBS, teks highlight, filter kata, dan URL Browser Source.</p>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <span class="status-pill status-active">Widget Alert Aktif</span>
            <a href="dashboard.php" class="theme-btn theme-btn-soft">&larr; Menu Kotak-Kotak</a>
        </div>
    </section>

    <!-- 3 Tombol Sub-Menu Kapsul Mandiri: Tampilan Alert | Aturan & Filter | URL OBS -->
    <?php render_pill_subnav($overlaySubNav, $activeTab, 'Sub Menu Overlay Alert'); ?>

    <!-- Panel 1: Pratinjau Live & Tampilan Alert -->
    <?php if ($activeTab === 'tampilan'): ?>
        <div style="display: flex; flex-direction: column; gap: 22px;" class="feature-panel-card">
            <section class="theme-card">
                <div class="card-header-row" style="margin-bottom: 16px;">
                    <div>
                        <h2 class="card-title" style="font-size: 18px;">Pratinjau Live Overlay (Alert)</h2>
                        <p class="card-subtitle">Perubahan warna, font, border, dan teks langsung terlihat sebelum disimpan</p>
                    </div>
                    <span class="status-pill status-active">OBS &amp; Streamlabs Ready</span>
                </div>

                <div class="overlay-preview-stage">
                    <div
                        id="liveOverlayPreview"
                        class="overlay-preview-box <?= $ov['no_border'] ? 'no-border' : '' ?>"
                        data-bg="<?= h($ov['bg_color']) ?>"
                        data-highlight="<?= h($ov['highlight_color']) ?>"
                        data-text="<?= h($ov['text_color']) ?>"
                        data-weight="<?= h($ov['font_weight']) ?>"
                        data-font="<?= h($ov['font_family']) ?>"
                    >
                        <span id="previewHighlight1" class="overlay-highlight">Mumu</span>
                        <span id="previewTemplate"><?= h($ov['template_text']) ?></span>
                        <span id="previewHighlight2" class="overlay-highlight">Rp 50.000</span>
                        <br>
                        <span style="font-size: 14.5px; opacity: 0.95;">Semangat terus live streamingnya kak!</span>
                    </div>
                </div>
            </section>

            <section class="theme-card">
                <div class="card-header-row" style="margin-bottom: 16px;">
                    <div>
                        <h2 class="card-title" style="font-size: 18px;">Tampilan Alert</h2>
                        <p class="card-subtitle">Atur warna, teks notifikasi, font, dan durasi tampil Alert</p>
                    </div>
                </div>

                <form method="post" action="overlays.php" class="theme-form-stack">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_overlay">
                    <input type="hidden" name="current_tab" value="tampilan">

                    <!-- Pertahankan nilai tab Aturan & Filter saat menyimpan tab Tampilan -->
                    <input type="hidden" name="tts_voice" value="<?= h($ov['tts_voice']) ?>">
                    <input type="hidden" name="min_alert" value="<?= (int) $ov['min_alert'] ?>">
                    <input type="hidden" name="min_mediashare" value="<?= (int) $ov['min_mediashare'] ?>">
                    <input type="hidden" name="min_tts" value="<?= (int) $ov['min_tts'] ?>">
                    <input type="hidden" name="filter_words" value="<?= h($ov['filter_words']) ?>">
                    <?php if ($ov['gif_enabled']): ?>
                        <input type="hidden" name="gif_enabled" value="1">
                    <?php endif; ?>
                    <?php if ($ov['block_gambling']): ?>
                        <input type="hidden" name="block_gambling" value="1">
                    <?php endif; ?>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px;">
                        <div class="theme-form-group">
                            <label for="bgHex">Warna Background</label>
                            <input id="bgHex" name="bg_color" type="text" class="theme-input" value="<?= h($ov['bg_color']) ?>" oninput="document.getElementById('liveOverlayPreview').style.background=this.value;">
                            <input type="color" value="<?= h($ov['bg_color']) ?>" oninput="document.getElementById('bgHex').value=this.value; document.getElementById('liveOverlayPreview').style.background=this.value;" style="width: 100%; height: 36px; margin-top: 8px; border: 1.5px solid #e2e8f0; border-radius: 10px; cursor: pointer;">
                        </div>

                        <div class="theme-form-group">
                            <label for="hlHex">Warna Highlight</label>
                            <input id="hlHex" name="highlight_color" type="text" class="theme-input" value="<?= h($ov['highlight_color']) ?>" oninput="document.getElementById('previewHighlight1').style.color=this.value; document.getElementById('previewHighlight2').style.color=this.value;">
                            <input type="color" value="<?= h($ov['highlight_color']) ?>" oninput="document.getElementById('hlHex').value=this.value; document.getElementById('previewHighlight1').style.color=this.value; document.getElementById('previewHighlight2').style.color=this.value;" style="width: 100%; height: 36px; margin-top: 8px; border: 1.5px solid #e2e8f0; border-radius: 10px; cursor: pointer;">
                        </div>

                        <div class="theme-form-group">
                            <label for="txHex">Warna Teks</label>
                            <input id="txHex" name="text_color" type="text" class="theme-input" value="<?= h($ov['text_color']) ?>" oninput="document.getElementById('liveOverlayPreview').style.color=this.value;">
                            <input type="color" value="<?= h($ov['text_color']) ?>" oninput="document.getElementById('txHex').value=this.value; document.getElementById('liveOverlayPreview').style.color=this.value;" style="width: 100%; height: 36px; margin-top: 8px; border: 1.5px solid #e2e8f0; border-radius: 10px; cursor: pointer;">
                        </div>

                        <div class="theme-form-group">
                            <label for="tplText">Template Teks Notifikasi</label>
                            <input id="tplText" name="template_text" type="text" class="theme-input" value="<?= h($ov['template_text']) ?>" oninput="document.getElementById('previewTemplate').textContent=this.value;">
                        </div>

                        <div class="theme-form-group">
                            <label for="fontWeight">Ketebalan Font</label>
                            <input id="fontWeight" name="font_weight" type="text" class="theme-input" value="<?= h($ov['font_weight']) ?>" oninput="document.getElementById('liveOverlayPreview').style.fontWeight=this.value;">
                        </div>

                        <div class="theme-form-group">
                            <label for="durationMs">Durasi Tampil (ms)</label>
                            <input id="durationMs" name="duration_ms" type="text" class="theme-input" value="<?= h($ov['duration_ms']) ?>">
                        </div>

                        <div class="theme-form-group">
                            <label for="fontFamily">Pilihan Font</label>
                            <select id="fontFamily" name="font_family" class="theme-select" onchange="document.getElementById('liveOverlayPreview').style.fontFamily=this.value;">
                                <option value="Plus Jakarta Sans" <?= $ov['font_family'] === 'Plus Jakarta Sans' ? 'selected' : '' ?>>Plus Jakarta Sans</option>
                                <option value="Inter" <?= $ov['font_family'] === 'Inter' ? 'selected' : '' ?>>Inter Modern</option>
                                <option value="system-ui" <?= $ov['font_family'] === 'system-ui' ? 'selected' : '' ?>>System Default</option>
                            </select>
                        </div>
                    </div>

                    <div style="display: flex; gap: 20px; flex-wrap: wrap; font-size: 13px; font-weight: 600;">
                        <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="no_border" <?= $ov['no_border'] ? 'checked' : '' ?> onchange="document.getElementById('liveOverlayPreview').classList.toggle('no-border', this.checked);">
                            <span>Sembunyikan Border Kartu</span>
                        </label>
                    </div>

                    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                        <button type="submit" class="theme-btn theme-btn-primary">Simpan Tampilan Alert</button>
                        <a href="overlays.php?tab=aturan" class="theme-btn theme-btn-soft">Lanjut ke Aturan &amp; Filter &rarr;</a>
                    </div>
                </form>
            </section>
        </div>

    <!-- Panel 2: Aturan & Filter Alert -->
    <?php elseif ($activeTab === 'aturan'): ?>
        <section class="theme-card feature-panel-card">
            <div class="card-header-row" style="margin-bottom: 16px;">
                <div>
                    <h2 class="card-title" style="font-size: 18px;">Aturan &amp; Filter Alert</h2>
                    <p class="card-subtitle">Atur minimal nominal dukungan, suara Text To Speech, GIF, dan filter kata terlarang</p>
                </div>
            </div>

            <form method="post" action="overlays.php" class="theme-form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_overlay">
                <input type="hidden" name="current_tab" value="aturan">

                <!-- Pertahankan nilai tab Tampilan saat menyimpan tab Aturan & Filter -->
                <input type="hidden" name="bg_color" value="<?= h($ov['bg_color']) ?>">
                <input type="hidden" name="highlight_color" value="<?= h($ov['highlight_color']) ?>">
                <input type="hidden" name="text_color" value="<?= h($ov['text_color']) ?>">
                <input type="hidden" name="template_text" value="<?= h($ov['template_text']) ?>">
                <input type="hidden" name="font_weight" value="<?= h($ov['font_weight']) ?>">
                <input type="hidden" name="duration_ms" value="<?= h($ov['duration_ms']) ?>">
                <input type="hidden" name="font_family" value="<?= h($ov['font_family']) ?>">
                <input type="hidden" name="min_mediashare" value="<?= (int) $ov['min_mediashare'] ?>">
                <?php if ($ov['no_border']): ?>
                    <input type="hidden" name="no_border" value="1">
                <?php endif; ?>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                    <div class="theme-form-group">
                        <label for="minAlert">Min. Alert Notifikasi (Rp)</label>
                        <input id="minAlert" name="min_alert" type="number" min="1000" step="1000" class="theme-input" value="<?= (int) $ov['min_alert'] ?>" required>
                    </div>

                    <div class="theme-form-group">
                        <label for="minTts">Min. Text To Speech (Rp)</label>
                        <input id="minTts" name="min_tts" type="number" min="1000" step="1000" class="theme-input" value="<?= (int) $ov['min_tts'] ?>" required>
                    </div>

                    <div class="theme-form-group">
                        <label for="ttsVoice">Suara Text To Speech</label>
                        <select id="ttsVoice" name="tts_voice" class="theme-select">
                            <option value="Non aktif" <?= $ov['tts_voice'] === 'Non aktif' ? 'selected' : '' ?>>Non aktif</option>
                            <option value="Indonesia (Perempuan)" <?= $ov['tts_voice'] === 'Indonesia (Perempuan)' ? 'selected' : '' ?>>Indonesia (Perempuan)</option>
                            <option value="Indonesia (Laki-laki)" <?= $ov['tts_voice'] === 'Indonesia (Laki-laki)' ? 'selected' : '' ?>>Indonesia (Laki-laki)</option>
                        </select>
                    </div>
                </div>

                <div style="display: flex; gap: 20px; flex-wrap: wrap; font-size: 13px; font-weight: 600;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="checkbox" name="gif_enabled" <?= $ov['gif_enabled'] ? 'checked' : '' ?>>
                        <span>Aktifkan GIF &amp; Animasi</span>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="checkbox" name="block_gambling" <?= $ov['block_gambling'] ? 'checked' : '' ?>>
                        <span>Blokir Kata Judol &amp; Pinjol Otomatis</span>
                    </label>
                </div>

                <div class="theme-form-group">
                    <label for="filterWords">Filter Kata Terlarang (pisahkan dengan spasi)</label>
                    <input id="filterWords" name="filter_words" type="text" class="theme-input" value="<?= h($ov['filter_words']) ?>" placeholder="contoh: slot gacor kasar">
                </div>

                <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                    <button type="submit" class="theme-btn theme-btn-primary">Simpan Aturan &amp; Filter</button>
                    <a href="overlays.php?tab=url" class="theme-btn theme-btn-soft">Ambil URL OBS &rarr;</a>
                </div>
            </form>
        </section>

    <!-- Panel 3: URL Browser Source OBS -->
    <?php else: ?>
        <div style="display: flex; flex-direction: column; gap: 22px;" class="feature-panel-card">
            <section class="theme-card">
                <div class="card-header-row" style="margin-bottom: 12px;">
                    <div>
                        <h2 class="card-title" style="font-size: 18px;">URL Widget Browser Source (Alert)</h2>
                        <p class="card-subtitle">Salin URL di bawah dan tempel pada Browser Source di OBS Studio / Streamlabs</p>
                    </div>
                    <span class="status-pill status-active">Alert Only</span>
                </div>

                <div class="url-copy-box"><?= h($widgetUrl) ?></div>

                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button type="button" id="copyOverlayUrlBtn" class="theme-btn theme-btn-primary" data-url="<?= h($widgetUrl) ?>">
                        Salin URL Overlay Alert
                    </button>
                    <a href="<?= h($widgetRelativeUrl) ?>&amp;test=1" target="_blank" rel="noopener noreferrer" class="theme-btn theme-btn-soft">
                        Buka Widget OBS &nearr;
                    </a>
                    <button type="button" id="testAlertBtn" class="theme-btn theme-btn-pink">
                        Tes Tampilkan Notifikasi
                    </button>
                </div>
            </section>

            <section class="theme-card">
                <div class="card-header-row" style="margin-bottom: 14px;">
                    <div>
                        <h2 class="card-title" style="font-size: 18px;">Simulasi Tampilan Alert di OBS</h2>
                        <p class="card-subtitle">Klik tombol "Tes Tampilkan Notifikasi" di atas untuk melihat animasi pop-up Alert</p>
                    </div>
                </div>

                <div class="overlay-preview-stage">
                    <div
                        id="liveOverlayPreview"
                        class="overlay-preview-box <?= $ov['no_border'] ? 'no-border' : '' ?>"
                        data-bg="<?= h($ov['bg_color']) ?>"
                        data-highlight="<?= h($ov['highlight_color']) ?>"
                        data-text="<?= h($ov['text_color']) ?>"
                        data-weight="<?= h($ov['font_weight']) ?>"
                        data-font="<?= h($ov['font_family']) ?>"
                    >
                        <span id="previewHighlight1" class="overlay-highlight">Mumu</span>
                        <span id="previewTemplate"><?= h($ov['template_text']) ?></span>
                        <span id="previewHighlight2" class="overlay-highlight">Rp 50.000</span>
                        <br>
                        <span style="font-size: 14.5px; opacity: 0.95;">Semangat terus live streamingnya kak!</span>
                    </div>
                </div>
            </section>
        </div>
    <?php endif; ?>
</main>

<script>
(function () {
    var box = document.getElementById('liveOverlayPreview');
    if (box) {
        if (box.dataset.bg) box.style.background = box.dataset.bg;
        if (box.dataset.text) box.style.color = box.dataset.text;
        if (box.dataset.weight) box.style.fontWeight = box.dataset.weight;
        if (box.dataset.font) box.style.fontFamily = box.dataset.font;
        if (box.dataset.highlight) {
            var h1 = document.getElementById('previewHighlight1');
            var h2 = document.getElementById('previewHighlight2');
            if (h1) h1.style.color = box.dataset.highlight;
            if (h2) h2.style.color = box.dataset.highlight;
        }
    }

    var copyBtn = document.getElementById('copyOverlayUrlBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var url = copyBtn.dataset.url || '';
            if (navigator.clipboard && url) {
                navigator.clipboard.writeText(url);
            }
            alert('URL Overlay Alert disalin!');
        });
    }

    var testBtn = document.getElementById('testAlertBtn');
    if (testBtn && box) {
        testBtn.addEventListener('click', function () {
            box.classList.remove('alert-pop-test');
            void box.offsetWidth;
            box.classList.add('alert-pop-test');
            box.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    }
})();
</script>

</body>
</html>