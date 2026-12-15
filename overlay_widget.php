<?php
/**
 * Langkah 11 — Halaman Browser Source OBS: overlay_widget.php?key=...
 * Berlatar transparan untuk ditempel ke OBS Studio / Streamlabs, melakukan polling ke overlay_poll.php setiap 3 detik.
 */

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/midtrans.php';

$rawKey = trim((string) ($_GET['key'] ?? ''));
$creator = resolve_overlay_key($rawKey);
$isTestPreview = (($_GET['test'] ?? '') === '1');

if (!$creator) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Key Overlay Tidak Valid</title></head>'
        . '<body style="font-family:sans-serif;padding:24px;color:#b91c1c;">Key Browser Source OBS tidak valid. Salin ulang URL dari menu Overlay &rarr; URL OBS.</body></html>';
    exit;
}

$pdo = db();
$ovStmt = $pdo->prepare(
    'SELECT bg_color, highlight_color, text_color, template_text, no_border,
            font_weight, duration_ms, font_family, gif_enabled
     FROM overlay_settings
     WHERE user_id = ?
     LIMIT 1'
);
$ovStmt->execute([(int) $creator['id']]);
$ov = $ovStmt->fetch() ?: [
    'bg_color'        => '#5b4eff',
    'highlight_color' => '#fde047',
    'text_color'      => '#ffffff',
    'template_text'   => 'baru saja mengirim dukungan',
    'no_border'       => 0,
    'font_weight'     => '600',
    'duration_ms'     => '5000',
    'font_family'     => 'Plus Jakarta Sans',
    'gif_enabled'     => 1,
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OBS Alert Widget — @<?= h($creator['username']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            height: 100%;
            background: transparent !important;
            overflow: hidden;
            font-family: 'Plus Jakarta Sans', 'Inter', system-ui, sans-serif;
        }
        .obs-stage {
            width: 100%;
            min-height: 100vh;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 28px 20px;
        }
        .obs-alert-card {
            max-width: 580px;
            width: 100%;
            border-radius: 20px;
            padding: 22px 28px;
            text-align: center;
            font-size: 18px;
            line-height: 1.55;
            background: <?= h($ov['bg_color']) ?>;
            color: <?= h($ov['text_color']) ?>;
            font-weight: <?= h($ov['font_weight']) ?>;
            font-family: '<?= h($ov['font_family']) ?>', system-ui, sans-serif;
            border: 2px solid rgba(255, 255, 255, 0.68);
            box-shadow: 0 20px 44px rgba(15, 23, 42, 0.35);
            opacity: 0;
            transform: translateY(22px) scale(0.88);
            pointer-events: none;
            transition: opacity 0.36s ease, transform 0.42s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .obs-alert-card.no-border {
            border: none;
            box-shadow: none;
        }
        .obs-alert-card.visible {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
        .obs-mascot {
            width: 58px;
            height: 58px;
            object-fit: contain;
            display: block;
            margin: 0 auto 10px;
            filter: drop-shadow(0 6px 12px rgba(0, 0, 0, 0.25));
            animation: mascotBounce 1.1s ease infinite alternate;
        }
        .obs-mascot[hidden] { display: none; }
        @keyframes mascotBounce {
            from { transform: translateY(0); }
            to { transform: translateY(-5px); }
        }
        .obs-hl {
            color: <?= h($ov['highlight_color']) ?>;
            font-weight: 800;
        }
        .obs-msg {
            display: block;
            margin-top: 6px;
            font-size: 15.5px;
            opacity: 0.96;
            word-break: break-word;
        }
    </style>
</head>
<body>
<div class="obs-stage">
    <div id="obsAlertCard" class="obs-alert-card<?= !empty($ov['no_border']) ? ' no-border' : '' ?>" role="status" aria-live="polite">
        <img id="obsMascot" src="assets/maskot-overlay-hd.png" alt="" class="obs-mascot" <?= empty($ov['gif_enabled']) ? 'hidden' : '' ?>>
        <div>
            <span id="obsSupporter" class="obs-hl">Pendukung</span>
            <span id="obsTemplate"><?= h($ov['template_text']) ?></span>
            <span id="obsAmount" class="obs-hl">Rp 50.000</span>
        </div>
        <span id="obsMessage" class="obs-msg"></span>
    </div>
</div>

<script>
(function () {
    var POLL_KEY = <?= json_encode($rawKey) ?>;
    var IS_TEST = <?= $isTestPreview ? 'true' : 'false' ?>;
    var card = document.getElementById('obsAlertCard');
    var mascot = document.getElementById('obsMascot');
    var elSupporter = document.getElementById('obsSupporter');
    var elTemplate = document.getElementById('obsTemplate');
    var elAmount = document.getElementById('obsAmount');
    var elMessage = document.getElementById('obsMessage');

    var isShowing = false;
    var currentSettings = {
        bg_color: <?= json_encode((string) $ov['bg_color']) ?>,
        highlight_color: <?= json_encode((string) $ov['highlight_color']) ?>,
        text_color: <?= json_encode((string) $ov['text_color']) ?>,
        template_text: <?= json_encode((string) $ov['template_text']) ?>,
        no_border: <?= !empty($ov['no_border']) ? 'true' : 'false' ?>,
        font_weight: <?= json_encode((string) $ov['font_weight']) ?>,
        duration_ms: <?= max(1500, (int) $ov['duration_ms']) ?>,
        font_family: <?= json_encode((string) $ov['font_family']) ?>,
        gif_enabled: <?= !empty($ov['gif_enabled']) ? 'true' : 'false' ?>
    };

    function applySettings(s) {
        if (!s) return;
        currentSettings = s;
        card.style.background = s.bg_color || '#5b4eff';
        card.style.color = s.text_color || '#ffffff';
        card.style.fontWeight = s.font_weight || '600';
        card.style.fontFamily = (s.font_family || 'Plus Jakarta Sans') + ', system-ui, sans-serif';
        card.classList.toggle('no-border', !!s.no_border);
        elSupporter.style.color = s.highlight_color || '#fde047';
        elAmount.style.color = s.highlight_color || '#fde047';
        elTemplate.textContent = ' ' + (s.template_text || 'baru saja mengirim dukungan') + ' ';
        if (mascot) mascot.hidden = !s.gif_enabled;
    }

    function speakTts(ev) {
        if (!ev.tts_enabled || !('speechSynthesis' in window)) return;
        try {
            window.speechSynthesis.cancel();
            var text = ev.supporter + ' mengirim ' + ev.amount_formatted + '. ' + (ev.message || '');
            var utter = new SpeechSynthesisUtterance(text);
            utter.lang = 'id-ID';
            utter.rate = 1.0;
            window.speechSynthesis.speak(utter);
        } catch (e) {}
    }

    function showAlert(ev) {
        isShowing = true;
        elSupporter.textContent = ev.supporter || 'Anonim';
        elTemplate.textContent = ' ' + (currentSettings.template_text || 'baru saja mengirim dukungan') + ' ';
        elAmount.textContent = ev.amount_formatted || '';
        elMessage.textContent = ev.message ? '"' + ev.message + '"' : '';

        card.classList.add('visible');
        speakTts(ev);

        var dur = Math.max(1800, parseInt(currentSettings.duration_ms || 5000, 10));
        setTimeout(function () {
            card.classList.remove('visible');
            setTimeout(function () {
                isShowing = false;
            }, 450);
        }, dur);
    }

    async function pollOnce() {
        if (isShowing) return;
        try {
            var res = await fetch('overlay_poll.php?key=' + encodeURIComponent(POLL_KEY) + '&_t=' + Date.now(), {
                cache: 'no-store'
            });
            if (!res.ok) return;
            var data = await res.json();
            if (data.settings) {
                applySettings(data.settings);
            }
            if (data.event) {
                showAlert(data.event);
            }
        } catch (e) {}
    }

    if (IS_TEST) {
        setTimeout(function () {
            showAlert({
                supporter: 'Mumu (Tes OBS)',
                amount_formatted: 'Rp 50.000',
                message: 'Widget OBS SapaKreator sudah aktif dan terhubung!',
                tts_enabled: false
            });
        }, 300);
    }

    // Polling setiap 3 detik sesuai Langkah 11
    setInterval(pollOnce, 3000);
    pollOnce();
})();
</script>
</body>
</html>
