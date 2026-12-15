<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/midtrans.php';

send_security_headers(true);
header('Content-Type: application/json; charset=UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Metode request harus POST.']);
    exit;
}

// 1. Validasi token CSRF
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['error' => 'Sesi keamanan formulir tidak valid. Silakan muat ulang halaman.']);
    exit;
}

ensure_midtrans_schema();
$pdo = db();

// Cek apakah pengirim sedang login (khusus akun kreator; blokir jika diblokir atau memakai sesi admin)
$loggedUser = is_logged_in() ? get_active_user() : null;
if ($loggedUser && !empty($loggedUser['is_blocked'])) {
    unset($_SESSION['user_id']);
    http_response_code(403);
    echo json_encode(['error' => 'Akun kamu sedang diblokir oleh Administrator.']);
    exit;
}
if (is_admin_logged_in() && !$loggedUser) {
    http_response_code(403);
    echo json_encode(['error' => 'Akun Administrator tidak dapat melakukan pembayaran dukungan pengguna. Silakan login sebagai kreator.']);
    exit;
}
$pengirimId = ($loggedUser && (int) $loggedUser['id'] > 0)
    ? (int) $loggedUser['id']
    : null;

// Rate limit ringan berbasis session (maksimal 10 transaksi / 60 detik)
$nowTs = time();
$rlList = isset($_SESSION['midtrans_create_rl']) && is_array($_SESSION['midtrans_create_rl'])
    ? $_SESSION['midtrans_create_rl']
    : [];
$rlList = array_values(array_filter($rlList, static fn ($ts): bool => ($nowTs - (int) $ts) < 60));
if (count($rlList) >= 10) {
    http_response_code(429);
    echo json_encode(['error' => 'Terlalu banyak permintaan transaksi dalam waktu singkat. Tunggu sebentar lalu coba lagi.']);
    exit;
}
$rlList[] = $nowTs;
$_SESSION['midtrans_create_rl'] = $rlList;

// Ambil input (mendukung field dari dukung.php maupun dukungan_keluar.php)
$rawUsername = strtolower(ltrim(trim((string) ($_POST['username'] ?? $_POST['creator_handle'] ?? '')), '@'));
$nama = trim((string) ($_POST['supporter'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$amount = (int) ($_POST['amount'] ?? 0);
$pesan = trim((string) ($_POST['message'] ?? ''));
$rawTujuan = strtolower(trim((string) ($_POST['tujuan'] ?? 'umum')));
$tujuan = in_array($rawTujuan, ['umum', 'mabar', 'wishlist', 'kirimkirim'], true) ? $rawTujuan : 'umum';
$tujuanId = !empty($_POST['tujuan_id']) ? (int) $_POST['tujuan_id'] : null;

// Jika dipanggil dari dukungan_keluar.php (user login tanpa field nama/email terpisah), isi dari akun login
if ($pengirimId !== null && $loggedUser) {
    if ($nama === '') {
        $nama = (string) $loggedUser['name'] . ' (@' . (string) $loggedUser['username'] . ')';
    }
    if ($email === '') {
        $email = strtolower((string) $loggedUser['gmail']);
    }
}

if ($rawUsername === '' || !preg_match('/^[a-z0-9._-]{2,60}$/', $rawUsername)) {
    http_response_code(422);
    echo json_encode(['error' => 'Username kreator tujuan tidak valid.']);
    exit;
}

if ($amount < 10000 || $amount > 100000000 || $nama === '' || mb_strlen($nama) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['error' => 'Data tidak valid. Pastikan nama (maks. 100 karakter), email valid, dan nominal Rp 10.000 - Rp 100.000.000 terisi.']);
    exit;
}

if (mb_strlen($pesan) > 500) {
    http_response_code(422);
    echo json_encode(['error' => 'Pesan dukungan maksimal 500 karakter.']);
    exit;
}

// 2. Cari kreator tujuan
$stmt = $pdo->prepare(
    "SELECT id, name, username
     FROM users
     WHERE LOWER(username) = ? AND role <> 'admin' AND is_blocked = 0
     LIMIT 1"
);
$stmt->execute([$rawUsername]);
$kreator = $stmt->fetch();

if (!$kreator) {
    http_response_code(404);
    echo json_encode(['error' => 'Kreator @' . $rawUsername . ' tidak ditemukan.']);
    exit;
}

$creatorId = (int) $kreator['id'];
if ($pengirimId !== null && $pengirimId === $creatorId) {
    http_response_code(422);
    echo json_encode(['error' => 'Kamu tidak dapat mengirim dukungan ke akunmu sendiri.']);
    exit;
}

// Validasi tambahan sesuai tujuan dukungan (Mabar / Wishlist / KirimKirim)
$metadataJson = null;
$itemLabel = 'Dukungan untuk ' . $kreator['name'];

if ($tujuan === 'mabar') {
    $mbStmt = $pdo->prepare('SELECT is_open, game, min_support FROM mabar_settings WHERE user_id = ? LIMIT 1');
    $mbStmt->execute([$creatorId]);
    $mb = $mbStmt->fetch();

    if (!$mb || (int) $mb['is_open'] !== 1) {
        http_response_code(422);
        echo json_encode(['error' => 'Room Mabar kreator saat ini sedang ditutup.']);
        exit;
    }

    $minMabar = max(10000, (int) $mb['min_support']);
    if ($amount < $minMabar) {
        http_response_code(422);
        echo json_encode(['error' => 'Minimal dukungan untuk ikut Mabar adalah ' . format_rupiah($minMabar) . '.']);
        exit;
    }

    $gameId = trim((string) ($_POST['game_id'] ?? ''));
    $role = trim((string) ($_POST['role'] ?? ''));
    if ($gameId === '') {
        http_response_code(422);
        echo json_encode(['error' => 'ID Game / Nickname wajib diisi untuk ikut antrean Mabar.']);
        exit;
    }

    $tujuanId = null;
    $metadataJson = json_encode([
        'game'    => (string) $mb['game'],
        'game_id' => $gameId,
        'role'    => $role !== '' ? $role : 'Fleksibel',
    ], JSON_UNESCAPED_UNICODE);
    $itemLabel = 'Mabar ' . $mb['game'] . ' - ' . $kreator['name'];
} elseif ($tujuan === 'wishlist') {
    if (!$tujuanId || $tujuanId <= 0) {
        http_response_code(422);
        echo json_encode(['error' => 'Pilih target Wishlist terlebih dahulu.']);
        exit;
    }
    $wlStmt = $pdo->prepare('SELECT id, title FROM wishlist_items WHERE id = ? AND user_id = ? LIMIT 1');
    $wlStmt->execute([$tujuanId, $creatorId]);
    $wl = $wlStmt->fetch();
    if (!$wl) {
        http_response_code(404);
        echo json_encode(['error' => 'Target Wishlist tidak ditemukan.']);
        exit;
    }
    $itemLabel = 'Wishlist: ' . $wl['title'];
} elseif ($tujuan === 'kirimkirim') {
    if (!$tujuanId || $tujuanId <= 0) {
        http_response_code(422);
        echo json_encode(['error' => 'Pilih paket KirimKirim terlebih dahulu.']);
        exit;
    }
    $kkStmt = $pdo->prepare(
        'SELECT id, title, min_support FROM kirimkirim_items WHERE id = ? AND user_id = ? AND is_active = 1 LIMIT 1'
    );
    $kkStmt->execute([$tujuanId, $creatorId]);
    $kk = $kkStmt->fetch();
    if (!$kk) {
        http_response_code(404);
        echo json_encode(['error' => 'Paket KirimKirim tidak ditemukan atau sudah nonaktif.']);
        exit;
    }
    $minKirim = max(10000, (int) $kk['min_support']);
    if ($amount < $minKirim) {
        http_response_code(422);
        echo json_encode(['error' => 'Minimal dukungan untuk paket ini adalah ' . format_rupiah($minKirim) . '.']);
        exit;
    }
    $itemLabel = 'KirimKirim: ' . $kk['title'];
} else {
    $tujuanId = null;
}

// 3. Simpan transaksi berstatus PENDING ke tabel dukungan_masuk
$orderId = 'DM-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3))); // maks 50 karakter, unik
$finalMessage = $pesan !== '' ? $pesan : 'Semangat terus berkarya!';

try {
    $ins = $pdo->prepare(
        'INSERT INTO dukungan_masuk
            (user_id, pengirim_user_id, kode_transaksi, supporter, email_pendukung, amount, method, message, status, tujuan, tujuan_id, metadata)
         VALUES (?, ?, ?, ?, ?, ?, "MIDTRANS", ?, "pending", ?, ?, ?)'
    );
    $ins->execute([
        $creatorId,
        $pengirimId,
        $orderId,
        $nama,
        $email,
        $amount,
        $finalMessage,
        $tujuan,
        $tujuanId,
        $metadataJson,
    ]);
} catch (Throwable $e) {
    error_log('[SapaKreator Payment Insert Error] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Gagal mencatat transaksi ke database.']);
    exit;
}

// 4. Minta Snap Token ke Midtrans (gross_amount integer == price * quantity)
$params = [
    'transaction_details' => [
        'order_id'     => $orderId,
        'gross_amount' => (int) $amount,
    ],
    'item_details' => [[
        'id'       => $tujuan . ($tujuanId ? '-' . $tujuanId : ''),
        'price'    => (int) $amount,
        'quantity' => 1,
        'name'     => mb_substr($itemLabel, 0, 50),
    ]],
    'customer_details' => [
        'first_name' => mb_substr($nama, 0, 50),
        'email'      => $email,
    ],
    'expiry' => [
        'unit'     => 'minutes',
        'duration' => 60,
    ],
];

try {
    $snapToken = \Midtrans\Snap::getSnapToken($params);

    $pdo->prepare('UPDATE dukungan_masuk SET snap_token = ? WHERE kode_transaksi = ?')
        ->execute([$snapToken, $orderId]);

    if (!isset($_SESSION['midtrans_receipts']) || !is_array($_SESSION['midtrans_receipts'])) {
        $_SESSION['midtrans_receipts'] = [];
    }
    $_SESSION['midtrans_receipts'][$orderId] = time();
    if (count($_SESSION['midtrans_receipts']) > 20) {
        $_SESSION['midtrans_receipts'] = array_slice($_SESSION['midtrans_receipts'], -20, 20, true);
    }

    echo json_encode([
        'token'       => $snapToken,
        'order_id'    => $orderId,
        'receipt_sig' => get_midtrans_receipt_sig($orderId),
    ]);
} catch (Throwable $e) {
    error_log('[SapaKreator Midtrans Snap Error] ' . $e->getMessage());
    $pdo->prepare('UPDATE dukungan_masuk SET status = "gagal" WHERE kode_transaksi = ?')
        ->execute([$orderId]);

    http_response_code(500);
    echo json_encode(['error' => 'Gagal menghubungi Midtrans Snap. Periksa Server Key Sandbox dan koneksi internet.']);
}
