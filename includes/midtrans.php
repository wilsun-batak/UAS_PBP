<?php
require_once __DIR__ . '/../vendor/autoload.php';

$midtransConfigPath = __DIR__ . '/../config/midtrans.php';
if (!is_file($midtransConfigPath)) {
    throw new RuntimeException('File konfigurasi config/midtrans.php tidak ditemukan.');
}

$midtransConfig = require $midtransConfigPath;

\Midtrans\Config::$serverKey    = (string) ($midtransConfig['server_key'] ?? '');
\Midtrans\Config::$clientKey    = (string) ($midtransConfig['client_key'] ?? '');
\Midtrans\Config::$isProduction = (bool) ($midtransConfig['is_production'] ?? false);
\Midtrans\Config::$isSanitized  = true;
\Midtrans\Config::$is3ds        = true;

/**
 * Ambil array konfigurasi Midtrans dari config/midtrans.php.
 */
function get_midtrans_config(): array
{
    global $midtransConfig;
    if (is_array($midtransConfig)) {
        return $midtransConfig;
    }
    return require __DIR__ . '/../config/midtrans.php';
}

/**
 * Ambil URL script Snap JS sesuai mode Sandbox atau Production.
 */
function get_midtrans_snap_js_url(): string
{
    return \Midtrans\Config::$isProduction
        ? 'https://app.midtrans.com/snap/snap.js'
        : 'https://app.sandbox.midtrans.com/snap/snap.js';
}

/**
 * Buat tanda tangan HMAC-SHA256 khusus bukti transaksi payment/finish.php untuk mencegah IDOR.
 */
function get_midtrans_receipt_sig(string $orderId): string
{
    $cfg = get_midtrans_config();
    $secret = (string) ($cfg['server_key'] ?? '');
    if ($secret === '') {
        $secret = 'sapakreator_midtrans_fallback_key';
    }
    return hash_hmac('sha256', 'sapakreator_receipt|' . $orderId, $secret);
}

/**
 * Verifikasi tanda tangan HMAC bukti transaksi payment/finish.php secara constant-time.
 */
function verify_midtrans_receipt_sig(string $orderId, string $sig): bool
{
    if ($orderId === '' || $sig === '') {
        return false;
    }
    return hash_equals(get_midtrans_receipt_sig($orderId), $sig);
}

/**
 * Kirim header keamanan dasar pada halaman checkout/bukti pembayaran.
 */
function send_security_headers(bool $noCache = false): void
{
    if (!headers_sent()) {
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        if ($noCache && function_exists('send_no_cache_headers')) {
            send_no_cache_headers();
        }
    }
}

/**
 * Pastikan kolom dukungan_masuk serta tabel payment_logs & overlay_events (Langkah 4) tersedia
 * agar payment/create.php dan payment/notification.php tidak gagal bila SQL belum dijalankan manual.
 */
function ensure_midtrans_schema(): void
{
    static $checkedInRequest = false;
    if ($checkedInRequest) {
        return;
    }
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['midtrans_schema_v1'])) {
        $checkedInRequest = true;
        return;
    }
    if (!function_exists('db')) {
        return;
    }

    try {
        $pdo = db();

        $dmCols = [];
        foreach ($pdo->query('SHOW COLUMNS FROM dukungan_masuk')->fetchAll() as $col) {
            $dmCols[(string) $col['Field']] = true;
        }

        if (!isset($dmCols['pengirim_user_id'])) {
            $pdo->exec('ALTER TABLE dukungan_masuk ADD COLUMN pengirim_user_id INT UNSIGNED NULL DEFAULT NULL AFTER user_id');
        }
        if (!isset($dmCols['tujuan'])) {
            $pdo->exec("ALTER TABLE dukungan_masuk ADD COLUMN tujuan ENUM('umum','mabar','wishlist','kirimkirim') NOT NULL DEFAULT 'umum'");
        }
        if (!isset($dmCols['tujuan_id'])) {
            $pdo->exec('ALTER TABLE dukungan_masuk ADD COLUMN tujuan_id INT UNSIGNED NULL DEFAULT NULL');
        }
        if (!isset($dmCols['email_pendukung'])) {
            $pdo->exec('ALTER TABLE dukungan_masuk ADD COLUMN email_pendukung VARCHAR(150) NULL DEFAULT NULL');
        }
        if (!isset($dmCols['snap_token'])) {
            $pdo->exec('ALTER TABLE dukungan_masuk ADD COLUMN snap_token VARCHAR(255) NULL DEFAULT NULL');
        }
        if (!isset($dmCols['payment_type'])) {
            $pdo->exec('ALTER TABLE dukungan_masuk ADD COLUMN payment_type VARCHAR(50) NULL DEFAULT NULL');
        }
        if (!isset($dmCols['paid_at'])) {
            $pdo->exec('ALTER TABLE dukungan_masuk ADD COLUMN paid_at DATETIME NULL DEFAULT NULL');
        }
        if (!isset($dmCols['metadata'])) {
            $pdo->exec('ALTER TABLE dukungan_masuk ADD COLUMN metadata JSON NULL DEFAULT NULL');
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS payment_logs (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                kode_transaksi VARCHAR(50) NOT NULL,
                transaction_status VARCHAR(30) NULL DEFAULT NULL,
                payload JSON NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_payment_logs_kode (kode_transaksi)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS overlay_events (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id INT UNSIGNED NOT NULL,
                dukungan_id INT UNSIGNED NOT NULL,
                ditampilkan TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_overlay_events_user (user_id, ditampilkan),
                CONSTRAINT fk_overlay_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $checkedInRequest = true;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['midtrans_schema_v1'] = 1;
        }
    } catch (Throwable $e) {
        error_log('[SapaKreator Midtrans Schema Check Error] ' . $e->getMessage());
    }
}

/**
 * Sinkronkan ulang kolom tier user berdasarkan gabungan dukungan masuk (berhasil) + dukungan keluar.
 */
function midtrans_recompute_user_tier(PDO $pdo, int $userId): void
{
    if ($userId <= 0) {
        return;
    }

    $uStmt = $pdo->prepare('SELECT role, tier_override FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$userId]);
    $uRow = $uStmt->fetch();
    if (!$uRow || ($uRow['role'] ?? '') === 'admin' || $uRow['tier_override'] !== null) {
        return;
    }

    $inStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM dukungan_masuk WHERE user_id = ? AND status = 'berhasil'");
    $inStmt->execute([$userId]);
    $totalIn = (int) $inStmt->fetchColumn();

    $outStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM dukungan_keluar WHERE user_id = ?');
    $outStmt->execute([$userId]);
    $totalOut = (int) $outStmt->fetchColumn();

    $combined = $totalIn + $totalOut;
    $thresholds = [
        1 => 0, 2 => 50000, 3 => 150000, 4 => 300000, 5 => 500000,
        6 => 1000000, 7 => 2500000, 8 => 5000000, 9 => 10000000, 10 => 25000000,
    ];
    $newTier = 1;
    foreach ($thresholds as $lvl => $minReq) {
        if ($combined >= $minReq) {
            $newTier = $lvl;
        }
    }

    $pdo->prepare('UPDATE users SET tier = ? WHERE id = ?')->execute([$newTier, $userId]);
}

/**
 * Terapkan perubahan status pembayaran Midtrans ('berhasil' atau 'gagal') secara idempoten
 * dalam satu TRANSACTION dengan row lock FOR UPDATE (dipakai oleh webhook Langkah 8 & finish.php).
 */
function apply_midtrans_transaction_status(
    string $orderId,
    string $statusBaru,
    ?string $paymentType = null,
    ?int $expectedGrossAmount = null
): bool {
    if (!in_array($statusBaru, ['berhasil', 'gagal'], true)) {
        return false;
    }

    ensure_midtrans_schema();
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $st = $pdo->prepare('SELECT * FROM dukungan_masuk WHERE kode_transaksi = ? FOR UPDATE');
        $st->execute([$orderId]);
        $trx = $st->fetch();

        // Idempoten: abaikan jika tidak ditemukan, status sudah final, atau nominal tidak cocok
        if (!$trx || $trx['status'] !== 'pending') {
            $pdo->commit();
            return false;
        }
        if ($expectedGrossAmount !== null && (int) $trx['amount'] !== $expectedGrossAmount) {
            $pdo->commit();
            return false;
        }

        $rawType = trim((string) ($paymentType ?? ''));
        $methodLabel = $rawType !== ''
            ? strtoupper(str_replace('_', ' ', $rawType))
            : 'MIDTRANS';

        $updTrx = $pdo->prepare(
            'UPDATE dukungan_masuk
             SET status = ?, payment_type = ?, method = ?, paid_at = IF(? = "berhasil", NOW(), NULL)
             WHERE id = ?'
        );
        $updTrx->execute([
            $statusBaru,
            $rawType !== '' ? $rawType : null,
            mb_substr($methodLabel, 0, 50),
            $statusBaru,
            (int) $trx['id'],
        ]);

        if ($statusBaru === 'berhasil') {
            $creatorId = (int) $trx['user_id'];
            $amount = (int) $trx['amount'];
            $dukunganId = (int) $trx['id'];
            $tujuan = (string) ($trx['tujuan'] ?? 'umum');
            $tujuanId = !empty($trx['tujuan_id']) ? (int) $trx['tujuan_id'] : 0;

            // 1. Tambah saldo kreator penerima
            $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')
                ->execute([$amount, $creatorId]);

            // 2. Masukkan ke antrean live alert Overlay OBS
            $pdo->prepare('INSERT INTO overlay_events (user_id, dukungan_id) VALUES (?, ?)')
                ->execute([$creatorId, $dukunganId]);

            // 3. Efek otomatis sesuai tujuan dukungan
            if ($tujuan === 'wishlist' && $tujuanId > 0) {
                $pdo->prepare(
                    'UPDATE wishlist_items
                     SET collected_amount = LEAST(target_amount, collected_amount + ?)
                     WHERE id = ? AND user_id = ?'
                )->execute([$amount, $tujuanId, $creatorId]);
            } elseif ($tujuan === 'kirimkirim' && $tujuanId > 0) {
                $pdo->prepare(
                    'UPDATE kirimkirim_items
                     SET claims = claims + 1
                     WHERE id = ? AND user_id = ?'
                )->execute([$tujuanId, $creatorId]);
            } elseif ($tujuan === 'mabar') {
                $meta = json_decode((string) ($trx['metadata'] ?? '{}'), true);
                if (!is_array($meta)) {
                    $meta = [];
                }
                $gameId = trim((string) ($meta['game_id'] ?? ''));
                $role = trim((string) ($meta['role'] ?? ''));

                $pdo->prepare(
                    'INSERT INTO mabar_queue (user_id, player_name, game_id, role, support_amount, status)
                     VALUES (?, ?, ?, ?, ?, "Menunggu")'
                )->execute([
                    $creatorId,
                    (string) $trx['supporter'],
                    $gameId !== '' ? $gameId : '-',
                    $role !== '' ? $role : 'Fleksibel',
                    $amount,
                ]);
            }

            // 4. Jika pembayar sedang login -> catat di dukungan_keluar
            if (!empty($trx['pengirim_user_id'])) {
                $senderId = (int) $trx['pengirim_user_id'];
                $pdo->prepare(
                    'INSERT IGNORE INTO dukungan_keluar
                        (user_id, kode_transaksi, creator_name, creator_handle, amount, method, message)
                     SELECT ?, ?, u.name, CONCAT("@", u.username), ?, ?, ?
                     FROM users u
                     WHERE u.id = ?'
                )->execute([
                    $senderId,
                    (string) $trx['kode_transaksi'],
                    $amount,
                    mb_substr($methodLabel, 0, 50),
                    (string) ($trx['message'] ?? ''),
                    $creatorId,
                ]);

                // Sinkronkan Tier pengirim (dari dukungan masuk + keluar)
                midtrans_recompute_user_tier($pdo, $senderId);
            }

            // 5. Sinkronkan Tier kreator penerima (dari dukungan masuk + keluar)
            midtrans_recompute_user_tier($pdo, $creatorId);
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

if (function_exists('db')) {
    ensure_midtrans_schema();
}
