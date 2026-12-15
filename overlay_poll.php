<?php
/**
 * Langkah 11 — Endpoint Polling Live Alert OBS: overlay_poll.php?key=...
 * Dipanggil setiap 3 detik oleh overlay_widget.php untuk mengambil 1 overlay_events
 * yang belum ditampilkan, menerapkan filter kata & minimal alert, lalu menandai ditampilkan = 1.
 */

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/midtrans.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$rawKey = trim((string) ($_GET['key'] ?? ''));
$creator = resolve_overlay_key($rawKey);

if (!$creator) {
    http_response_code(403);
    echo json_encode(['error' => 'Key overlay tidak valid.']);
    exit;
}

ensure_midtrans_schema();
$pdo = db();
$creatorId = (int) $creator['id'];

// Ambil pengaturan tampilan & filter overlay milik kreator
$ovStmt = $pdo->prepare(
    'SELECT bg_color, highlight_color, text_color, template_text, no_border,
            font_weight, duration_ms, font_family, gif_enabled, tts_voice,
            min_alert, min_mediashare, min_tts, block_gambling,
            COALESCE(filter_words, "") AS filter_words
     FROM overlay_settings
     WHERE user_id = ?
     LIMIT 1'
);
$ovStmt->execute([$creatorId]);
$ovRow = $ovStmt->fetch();

$settings = [
    'bg_color'        => (string) ($ovRow['bg_color'] ?? '#5b4eff'),
    'highlight_color' => (string) ($ovRow['highlight_color'] ?? '#fde047'),
    'text_color'      => (string) ($ovRow['text_color'] ?? '#ffffff'),
    'template_text'   => (string) ($ovRow['template_text'] ?? 'baru saja mengirim dukungan'),
    'no_border'       => !empty($ovRow['no_border']),
    'font_weight'     => (string) ($ovRow['font_weight'] ?? '600'),
    'duration_ms'     => max(1500, min(30000, (int) ($ovRow['duration_ms'] ?? 5000))),
    'font_family'     => (string) ($ovRow['font_family'] ?? 'Plus Jakarta Sans'),
    'gif_enabled'     => isset($ovRow['gif_enabled']) ? (bool) $ovRow['gif_enabled'] : true,
    'tts_voice'       => (string) ($ovRow['tts_voice'] ?? 'Indonesia (Perempuan)'),
    'min_alert'       => max(0, (int) ($ovRow['min_alert'] ?? 10000)),
    'min_tts'         => max(0, (int) ($ovRow['min_tts'] ?? 25000)),
    'block_gambling'  => isset($ovRow['block_gambling']) ? (bool) $ovRow['block_gambling'] : true,
    'filter_words'    => (string) ($ovRow['filter_words'] ?? ''),
];

// Susun daftar kata terlarang untuk disensor
$bannedWords = [];
foreach (preg_split('/\s+/', strtolower($settings['filter_words']), -1, PREG_SPLIT_NO_EMPTY) as $w) {
    if (mb_strlen($w) >= 2) {
        $bannedWords[$w] = true;
    }
}
if ($settings['block_gambling']) {
    foreach (['slot', 'gacor', 'togel', 'judol', 'maxwin', 'pinjol', 'zeus', 'scatter'] as $gw) {
        $bannedWords[$gw] = true;
    }
}

$censorText = static function (string $text) use ($bannedWords): string {
    if (empty($bannedWords) || $text === '') {
        return $text;
    }
    foreach (array_keys($bannedWords) as $bad) {
        $pattern = '/' . preg_quote($bad, '/') . '/iu';
        $text = (string) preg_replace($pattern, '***', $text);
    }
    return $text;
};

// Ambil 1 event yang belum ditampilkan (lewati yang nominalnya di bawah min_alert)
$eventPayload = null;

try {
    $pdo->beginTransaction();

    $evStmt = $pdo->prepare(
        'SELECT oe.id AS event_id, dm.id AS dukungan_id, dm.supporter, dm.amount,
                dm.method, COALESCE(dm.message, "") AS message, dm.status
         FROM overlay_events oe
         JOIN dukungan_masuk dm ON dm.id = oe.dukungan_id
         WHERE oe.user_id = ? AND oe.ditampilkan = 0
         ORDER BY oe.id ASC
         LIMIT 5
         FOR UPDATE'
    );
    $evStmt->execute([$creatorId]);
    $candidates = $evStmt->fetchAll();

    foreach ($candidates as $cand) {
        $evId = (int) $cand['event_id'];
        $pdo->prepare('UPDATE overlay_events SET ditampilkan = 1 WHERE id = ?')->execute([$evId]);

        $amt = (int) $cand['amount'];
        if (($cand['status'] ?? '') !== 'berhasil' || $amt < $settings['min_alert']) {
            continue;
        }

        $cleanSupporter = $censorText((string) $cand['supporter']);
        $cleanMessage = $censorText((string) $cand['message']);
        $ttsAllowed = ($settings['tts_voice'] !== 'Non aktif') && ($amt >= $settings['min_tts']);

        $eventPayload = [
            'event_id'         => $evId,
            'supporter'        => $cleanSupporter,
            'amount'           => $amt,
            'amount_formatted' => format_rupiah($amt),
            'message'          => $cleanMessage,
            'tts_enabled'      => $ttsAllowed,
            'tts_voice'        => $settings['tts_voice'],
        ];
        break;
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[SapaKreator Overlay Poll Error] ' . $e->getMessage());
}

echo json_encode([
    'event'    => $eventPayload,
    'settings' => [
        'bg_color'        => $settings['bg_color'],
        'highlight_color' => $settings['highlight_color'],
        'text_color'      => $settings['text_color'],
        'template_text'   => $settings['template_text'],
        'no_border'       => $settings['no_border'],
        'font_weight'     => $settings['font_weight'],
        'duration_ms'     => $settings['duration_ms'],
        'font_family'     => $settings['font_family'],
        'gif_enabled'     => $settings['gif_enabled'],
    ],
]);
