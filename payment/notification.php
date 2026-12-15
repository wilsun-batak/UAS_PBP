<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/midtrans.php';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
}

$cfg = get_midtrans_config();

$raw = file_get_contents('php://input');
$body = is_string($raw) ? json_decode($raw, true) : null;

if (!is_array($body) || empty($body['order_id'])) {
    http_response_code(400);
    exit('Bad request');
}

$orderId = trim((string) $body['order_id']);
$statusCode = (string) ($body['status_code'] ?? '');
$grossAmountRaw = (string) ($body['gross_amount'] ?? '');
$signatureKey = (string) ($body['signature_key'] ?? '');

if (!preg_match('/^[A-Za-z0-9_-]{4,64}$/', $orderId) || !is_numeric($grossAmountRaw) || (float) $grossAmountRaw <= 0) {
    http_response_code(400);
    exit('Invalid payload');
}

// 1. Verifikasi signature SHA-512: sha512(order_id + status_code + gross_amount + server_key)
$expectedSignature = hash('sha512', $orderId . $statusCode . $grossAmountRaw . (string) ($cfg['server_key'] ?? ''));
if ($signatureKey === '' || !hash_equals($expectedSignature, $signatureKey)) {
    http_response_code(403);
    exit('Invalid signature');
}

ensure_midtrans_schema();

// 2. Catat payload mentah webhook ke tabel payment_logs
try {
    db()->prepare('INSERT INTO payment_logs (kode_transaksi, transaction_status, payload) VALUES (?, ?, ?)')
        ->execute([
            $orderId,
            isset($body['transaction_status']) ? (string) $body['transaction_status'] : null,
            $raw,
        ]);
} catch (Throwable $e) {
    error_log('[SapaKreator Payment Log Error] ' . $e->getMessage());
}

// 3. Tentukan status transaksi baru
$ts = strtolower((string) ($body['transaction_status'] ?? ''));
$fraud = strtolower((string) ($body['fraud_status'] ?? 'accept'));

if (($ts === 'capture' && $fraud === 'accept') || $ts === 'settlement') {
    $statusBaru = 'berhasil';
} elseif (in_array($ts, ['deny', 'cancel', 'expire', 'failure'], true)) {
    $statusBaru = 'gagal';
} else {
    // Status masih pending / challenge: belum ada perubahan final
    http_response_code(200);
    exit('OK');
}

// 4. Update database secara idempoten dalam TRANSACTION + FOR UPDATE
$grossInt = (int) round((float) $grossAmountRaw);
$paymentType = isset($body['payment_type']) ? (string) $body['payment_type'] : null;

try {
    apply_midtrans_transaction_status($orderId, $statusBaru, $paymentType, $grossInt);
} catch (Throwable $e) {
    error_log('[SapaKreator Midtrans Webhook Error] ' . $e->getMessage());
    http_response_code(500);
    exit('Error'); // Midtrans akan mengirim ulang notifikasi
}

http_response_code(200);
echo 'OK';
