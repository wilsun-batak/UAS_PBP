<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/admin_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    if (!headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

ensure_admin_schema();

/**
 * Escape output HTML untuk mencegah XSS.
 */
function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format angka menjadi Rupiah Indonesia.
 */
function format_rupiah($amount): string
{
    return 'Rp ' . number_format((int) $amount, 0, ',', '.');
}

/**
 * Format DATETIME MySQL menjadi "Hari ini, HH:ii", "Kemarin, HH:ii", atau "dd/mm/yyyy HH:ii".
 */
function format_waktu($datetime): string
{
    $raw = trim((string) $datetime);
    if ($raw === '') {
        return '-';
    }

    try {
        $dt = new DateTimeImmutable($raw);
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $yesterday = (new DateTimeImmutable('yesterday'))->format('Y-m-d');
        $targetDate = $dt->format('Y-m-d');

        if ($targetDate === $today) {
            return 'Hari ini, ' . $dt->format('H:i');
        }
        if ($targetDate === $yesterday) {
            return 'Kemarin, ' . $dt->format('H:i');
        }
        return $dt->format('d/m/Y H:i');
    } catch (Throwable $e) {
        return $raw;
    }
}

/**
 * Buat kode transaksi unik dengan prefix (mis. DM-20261211195501-A1B2C3).
 */
function generate_kode_transaksi(string $prefix): string
{
    $cleanPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix));
    if ($cleanPrefix === '') {
        $cleanPrefix = 'TRX';
    }
    return $cleanPrefix . '-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

/**
 * Ambil atau buat token CSRF di session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Kembalikan elemen input hidden CSRF untuk disisipkan ke setiap form POST.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

/**
 * Validasi token CSRF dari request POST.
 */
function verify_csrf_token(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['csrf_token'], $token);
}

/**
 * Bangun URL redirect dengan parameter ?tab= jika tersedia di request POST.
 */
function build_tab_redirect(string $page, string $defaultTab = ''): string
{
    $tab = trim((string) ($_POST['current_tab'] ?? ''));
    if ($tab === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $tab)) {
        $tab = $defaultTab;
    }
    if ($tab !== '') {
        return $page . '?tab=' . urlencode($tab);
    }
    return $page;
}

/**
 * Ambil base URL aplikasi saat ini (mendukung localhost maupun HTTPS ngrok).
 */
function get_app_base_url(): string
{
    $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if ($forwardedProto === 'https' || $forwardedProto === 'http') {
        $scheme = $forwardedProto;
    } else {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
        $scheme = $isHttps ? 'https' : 'http';
    }

    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/UAS/index.php')));
    $scriptDir = rtrim($scriptDir, '/');
    if (substr($scriptDir, -8) === '/payment') {
        $scriptDir = substr($scriptDir, 0, -8);
    }

    return $scheme . '://' . $host . $scriptDir;
}

/**
 * Buat key unik deterministik untuk URL Browser Source OBS milik kreator.
 */
function build_overlay_key(int $userId, string $username): string
{
    $cleanUser = strtolower(trim($username));
    if ($cleanUser === '') {
        $cleanUser = 'kreator';
    }
    $sig = substr(hash('sha256', 'sapakreator_obs_widget_v1_' . $userId . '_' . $cleanUser), 0, 12);
    return $userId . '-' . $cleanUser . '-' . $sig;
}

/**
 * Validasi key Browser Source OBS dan kembalikan data kreator jika valid.
 */
function resolve_overlay_key(string $rawKey): ?array
{
    $trimmed = trim($rawKey);
    if (!preg_match('/^(\d+)-([a-z0-9._-]+)-([a-f0-9]{12})$/', $trimmed, $m)) {
        return null;
    }

    $userId = (int) $m[1];
    if ($userId <= 0) {
        return null;
    }

    $stmt = db()->prepare(
        "SELECT id, name, username
         FROM users
         WHERE id = ? AND role <> 'admin' AND is_blocked = 0
         LIMIT 1"
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) {
        return null;
    }

    $expected = build_overlay_key((int) $user['id'], (string) $user['username']);
    if (!hash_equals($expected, $trimmed)) {
        return null;
    }

    return [
        'id'       => (int) $user['id'],
        'name'     => (string) $user['name'],
        'username' => (string) $user['username'],
    ];
}

/**
 * Batasi nilai Tier antara 1 sampai 10.
 */
function clamp_tier($tier): int
{
    $intTier = filter_var($tier, FILTER_VALIDATE_INT);
    if ($intTier === false) {
        $intTier = (int) $tier;
    }
    if ($intTier < 1) {
        return 1;
    }
    if ($intTier > 10) {
        return 10;
    }
    return $intTier;
}

/**
 * Ambang batas total akumulasi dukungan masuk (berhasil) + dukungan keluar (Rupiah) untuk Tier 1 - 10.
 */
function get_tier_thresholds(): array
{
    return [
        1  => 0,
        2  => 50000,
        3  => 150000,
        4  => 300000,
        5  => 500000,
        6  => 1000000,
        7  => 2500000,
        8  => 5000000,
        9  => 10000000,
        10 => 25000000,
    ];
}

/**
 * Hitung Tier (1 - 10) berdasarkan total akumulasi dukungan masuk + donasi keluar (Rupiah).
 */
function calculate_tier_from_total(int $totalCombined): int
{
    $tier = 1;
    foreach (get_tier_thresholds() as $level => $minAmount) {
        if ($totalCombined >= $minAmount) {
            $tier = (int) $level;
        }
    }
    return clamp_tier($tier);
}

/**
 * Hitung rincian nominal dukungan masuk (berhasil), donasi keluar, dan total gabungannya untuk perhitungan Tier.
 */
function get_user_tier_activity_totals(int $userId): array
{
    $pdo = db();

    $inStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount), 0) FROM dukungan_masuk WHERE user_id = ? AND status = 'berhasil'"
    );
    $inStmt->execute([$userId]);
    $totalIncoming = (int) $inStmt->fetchColumn();

    $outStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM dukungan_keluar WHERE user_id = ?');
    $outStmt->execute([$userId]);
    $totalOutgoing = (int) $outStmt->fetchColumn();

    return [
        'incoming' => $totalIncoming,
        'outgoing' => $totalOutgoing,
        'combined' => $totalIncoming + $totalOutgoing,
    ];
}

/**
 * Sinkronkan kolom tier user di database dari total dukungan masuk (berhasil) + dukungan keluar
 * (menghormati tier_override apabila disetel manual oleh Administrator).
 */
function sync_user_tier(int $userId): int
{
    $pdo = db();
    $uStmt = $pdo->prepare('SELECT role, tier, tier_override FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$userId]);
    $uRow = $uStmt->fetch();

    if ($uRow && ($uRow['role'] ?? '') === 'admin') {
        return 10;
    }

    if ($uRow && $uRow['tier_override'] !== null) {
        $manualTier = clamp_tier($uRow['tier_override']);
        if ((int) $uRow['tier'] !== $manualTier) {
            $updManual = $pdo->prepare('UPDATE users SET tier = ? WHERE id = ?');
            $updManual->execute([$manualTier, $userId]);
        }
        return $manualTier;
    }

    $totals = get_user_tier_activity_totals($userId);
    $computedTier = calculate_tier_from_total($totals['combined']);

    $upd = $pdo->prepare('UPDATE users SET tier = ? WHERE id = ? AND tier <> ?');
    $upd->execute([$computedTier, $userId, $computedTier]);

    return $computedTier;
}

/**
 * Ambil detail progres Tier user berdasarkan gabungan dukungan masuk (berhasil) + donasi keluar.
 */
function get_user_donation_tier_info(int $userId): array
{
    $pdo = db();
    $totals = get_user_tier_activity_totals($userId);
    $totalCombined = $totals['combined'];

    $ovrStmt = $pdo->prepare('SELECT tier_override FROM users WHERE id = ? LIMIT 1');
    $ovrStmt->execute([$userId]);
    $ovrVal = $ovrStmt->fetchColumn();
    $isManual = ($ovrVal !== false && $ovrVal !== null);

    $thresholds = get_tier_thresholds();
    $tier = $isManual ? clamp_tier($ovrVal) : calculate_tier_from_total($totalCombined);
    $currentMin = $thresholds[$tier] ?? 0;

    if ($tier >= 10) {
        return [
            'tier'           => 10,
            'is_manual'      => $isManual,
            'total_donated'  => $totalCombined,
            'total_incoming' => $totals['incoming'],
            'total_outgoing' => $totals['outgoing'],
            'current_min'    => $currentMin,
            'next_tier'      => null,
            'next_min'       => $currentMin,
            'remaining'      => 0,
            'progress_pct'   => 100,
        ];
    }

    $nextTier = $tier + 1;
    $nextMin = $thresholds[$nextTier];
    $span = max(1, $nextMin - $currentMin);
    $progressPct = (int) min(100, max(0, round((($totalCombined - $currentMin) / $span) * 100)));

    return [
        'tier'           => $tier,
        'is_manual'      => $isManual,
        'total_donated'  => $totalCombined,
        'total_incoming' => $totals['incoming'],
        'total_outgoing' => $totals['outgoing'],
        'current_min'    => $currentMin,
        'next_tier'      => $nextTier,
        'next_min'       => $nextMin,
        'remaining'      => max(0, $nextMin - $totalCombined),
        'progress_pct'   => $progressPct,
    ];
}

/**
 * Daftar preset avatar profil kreator.
 */
function get_avatar_presets(): array
{
    return [
        'indigo-creator' => 'Avatar Kreator Indigo',
        'rose-streamer'  => 'Avatar Streamer Rose',
        'violet-studio'  => 'Avatar Studio Violet',
        'cyan-gamer'     => 'Avatar Gamer Cyan',
    ];
}

/**
 * Hasilkan data-URI SVG avatar atau kembalikan URL kustom.
 */
function get_avatar_src(string $avatarKey, bool $wide = false): string
{
    if (preg_match('/^(https?:\/\/|data:image\/)/i', $avatarKey)) {
        return $avatarKey;
    }

    if (preg_match('/^uploads\/avatars\/[a-zA-Z0-9._-]+$/', $avatarKey)) {
        $fullPath = __DIR__ . '/../' . $avatarKey;
        if (is_file($fullPath)) {
            return $avatarKey;
        }
    }

    $svgWidth = $wide ? 320 : 160;
    $gOpen = $wide ? '<g transform="translate(80, 0)">' : '';
    $gClose = $wide ? '</g>' : '';

    switch ($avatarKey) {
        case 'rose-streamer':
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $svgWidth . ' 180">'
                 . '<defs><linearGradient id="rb" x1="0" y1="0" x2="1" y2="1">'
                 . '<stop offset="0%" stop-color="#f472b6"/><stop offset="100%" stop-color="#7c3aed"/>'
                 . '</linearGradient></defs>'
                 . '<rect width="' . $svgWidth . '" height="180" fill="url(#rb)"/>'
                 . $gOpen
                 . '<path d="M24 180 C28 134 54 124 80 124 C106 124 132 134 136 180 Z" fill="#1e1b4b"/>'
                 . '<path d="M62 124 L80 156 L98 124 Z" fill="#fdf2f8"/>'
                 . '<rect x="68" y="102" width="24" height="24" rx="8" fill="#f3c6a5"/>'
                 . '<ellipse cx="80" cy="76" rx="30" ry="36" fill="#f7d1b5"/>'
                 . '<path d="M48 68 C48 34 112 32 112 68 C104 49 92 45 80 46 C66 47 54 53 48 68 Z" fill="#312e81"/>'
                 . '<path d="M44 74 C44 42 116 42 116 74" stroke="#fbcfe8" stroke-width="6" fill="none" stroke-linecap="round"/>'
                 . '<rect x="38" y="68" width="10" height="22" rx="5" fill="#f472b6"/>'
                 . '<rect x="112" y="68" width="10" height="22" rx="5" fill="#f472b6"/>'
                 . '<circle cx="68" cy="76" r="3" fill="#1e1b4b"/>'
                 . '<circle cx="92" cy="76" r="3" fill="#1e1b4b"/>'
                 . '<path d="M72 93 Q80 98 88 93" stroke="#be185d" stroke-width="2.5" fill="none" stroke-linecap="round"/>'
                 . $gClose
                 . '</svg>';
            break;

        case 'violet-studio':
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $svgWidth . ' 180">'
                 . '<defs><linearGradient id="vb" x1="0" y1="0" x2="1" y2="1">'
                 . '<stop offset="0%" stop-color="#e0e7ff"/><stop offset="100%" stop-color="#c4b5fd"/>'
                 . '</linearGradient></defs>'
                 . '<rect width="' . $svgWidth . '" height="180" fill="url(#vb)"/>'
                 . $gOpen
                 . '<circle cx="80" cy="92" r="44" fill="#5b4eff"/>'
                 . '<path d="M54 106 L80 64 L106 106 Z" fill="#ffffff" opacity="0.92"/>'
                 . '<circle cx="80" cy="92" r="11" fill="#ec4899"/>'
                 . '<circle cx="118" cy="48" r="10" fill="#fde047"/>'
                 . $gClose
                 . '</svg>';
            break;

        case 'cyan-gamer':
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $svgWidth . ' 180">'
                 . '<defs><linearGradient id="cb" x1="0" y1="0" x2="1" y2="1">'
                 . '<stop offset="0%" stop-color="#38bdf8"/><stop offset="100%" stop-color="#4f46e5"/>'
                 . '</linearGradient></defs>'
                 . '<rect width="' . $svgWidth . '" height="180" fill="url(#cb)"/>'
                 . $gOpen
                 . '<rect x="34" y="64" width="92" height="54" rx="22" fill="#ffffff"/>'
                 . '<rect x="52" y="87" width="20" height="6" rx="3" fill="#4f46e5"/>'
                 . '<rect x="59" y="80" width="6" height="20" rx="3" fill="#4f46e5"/>'
                 . '<circle cx="102" cy="85" r="5" fill="#ec4899"/>'
                 . '<circle cx="112" cy="96" r="5" fill="#06b6d4"/>'
                 . $gClose
                 . '</svg>';
            break;

        case 'indigo-creator':
        default:
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $svgWidth . ' 180">'
                 . '<defs><linearGradient id="ib" x1="0" y1="0" x2="1" y2="1">'
                 . '<stop offset="0%" stop-color="#6366f1"/><stop offset="100%" stop-color="#4338ca"/>'
                 . '</linearGradient></defs>'
                 . '<rect width="' . $svgWidth . '" height="180" fill="url(#ib)"/>'
                 . $gOpen
                 . '<path d="M22 180 C24 132 52 122 80 122 C108 122 136 132 138 180 Z" fill="#0f172a"/>'
                 . '<polygon points="64,122 96,122 80,162" fill="#ffffff"/>'
                 . '<polygon points="75,128 85,128 83,164 80,170 77,164" fill="#ec4899"/>'
                 . '<rect x="68" y="102" width="24" height="24" rx="8" fill="#e9b896"/>'
                 . '<ellipse cx="50" cy="80" rx="5" ry="9" fill="#f2c4a2"/>'
                 . '<ellipse cx="110" cy="80" rx="5" ry="9" fill="#f2c4a2"/>'
                 . '<ellipse cx="80" cy="76" rx="30" ry="36" fill="#f5cba7"/>'
                 . '<path d="M49 67 C48 35 112 31 111 67 C104 49 92 45 80 46 C67 47 55 53 49 67 Z" fill="#18181b"/>'
                 . '<circle cx="67" cy="75" r="3" fill="#18181b"/>'
                 . '<circle cx="93" cy="75" r="3" fill="#18181b"/>'
                 . '<path d="M72 95 Q80 99 88 95" stroke="#b9775e" stroke-width="2.4" fill="none" stroke-linecap="round"/>'
                 . $gClose
                 . '</svg>';
            break;
    }

    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}

/**
 * Ambil pesan flash satu kali pakai dari session.
 */
function get_flash_message(): string
{
    $msg = (string) ($_SESSION['flash_message'] ?? '');
    unset($_SESSION['flash_message']);
    if ($msg === '' && (($_GET['logged_out'] ?? '') === '1')) {
        return 'Kamu berhasil keluar. Silakan masuk kembali.';
    }
    return $msg;
}

/**
 * Ambil dan hapus nilai input lama (saat gagal validasi login/register).
 */
function get_old_input(): array
{
    $old = isset($_SESSION['old_input']) && is_array($_SESSION['old_input'])
        ? $_SESSION['old_input']
        : [];
    unset($_SESSION['old_input']);
    return $old;
}

/**
 * Cek apakah session memiliki user_id aktif.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
}

/**
 * Cek apakah session memiliki admin_id aktif.
 */
function is_admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']) && (int) $_SESSION['admin_id'] > 0;
}

/**
 * Cegah browser menyimpan cache halaman terproteksi.
 */
function send_no_cache_headers(): void
{
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Cache-Control: post-check=0, pre-check=0', false);
        header('Pragma: no-cache');
        header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
    }
}

/**
 * Ambil data user yang sedang login dari database (dengan key 'gmail' kompatibel).
 */
function get_active_user(bool $refresh = false): array
{
    static $cachedUser = null;
    static $cachedId = null;

    $defaultUser = [
        'id'             => 0,
        'name'           => '',
        'username'       => '',
        'gmail'          => '',
        'role'           => 'kreator',
        'is_blocked'     => false,
        'blocked_reason' => '',
        'tier_override'  => null,
        'currency'       => 'IDR',
        'avatar'         => 'indigo-creator',
        'tier'           => 1,
        'balance'        => 0,
    ];

    if (!is_logged_in()) {
        return $defaultUser;
    }

    $userId = (int) $_SESSION['user_id'];
    if (!$refresh && $cachedUser !== null && $cachedId === $userId) {
        return $cachedUser;
    }

    $stmt = db()->prepare(
        'SELECT id, name, username, email AS gmail, role, is_blocked,
                COALESCE(blocked_reason, "") AS blocked_reason, tier_override,
                currency, avatar, tier, balance
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row || ($row['role'] ?? 'kreator') === 'admin') {
        unset($_SESSION['user_id']);
        $cachedUser = null;
        $cachedId = null;
        return $defaultUser;
    }

    $computedTier = sync_user_tier($userId);

    $cachedId = $userId;
    $cachedUser = [
        'id'             => (int) $row['id'],
        'name'           => (string) $row['name'],
        'username'       => (string) $row['username'],
        'gmail'          => (string) $row['gmail'],
        'role'           => 'kreator',
        'is_blocked'     => ((int) ($row['is_blocked'] ?? 0) === 1),
        'blocked_reason' => (string) ($row['blocked_reason'] ?? ''),
        'tier_override'  => $row['tier_override'] !== null ? clamp_tier($row['tier_override']) : null,
        'currency'       => (string) $row['currency'],
        'avatar'         => (string) $row['avatar'],
        'tier'           => $computedTier,
        'balance'        => (int) $row['balance'],
    ];

    return $cachedUser;
}

/**
 * Ambil data Administrator yang sedang login dari database melalui session admin_id terpisah.
 */
function get_active_admin(bool $refresh = false): array
{
    static $cachedAdmin = null;
    static $cachedAdminId = null;

    $defaultAdmin = [
        'id'             => 0,
        'name'           => '',
        'username'       => '',
        'gmail'          => '',
        'role'           => 'admin',
        'is_blocked'     => false,
        'blocked_reason' => '',
        'currency'       => 'IDR',
        'avatar'         => 'indigo-creator',
        'tier'           => 10,
        'balance'        => 0,
    ];

    if (!is_admin_logged_in()) {
        return $defaultAdmin;
    }

    $adminId = (int) $_SESSION['admin_id'];
    if (!$refresh && $cachedAdmin !== null && $cachedAdminId === $adminId) {
        return $cachedAdmin;
    }

    $stmt = db()->prepare(
        'SELECT id, name, username, email AS gmail, role, is_blocked,
                COALESCE(blocked_reason, "") AS blocked_reason,
                currency, avatar, balance
         FROM users
         WHERE id = ? AND role = "admin"
         LIMIT 1'
    );
    $stmt->execute([$adminId]);
    $row = $stmt->fetch();

    if (!$row) {
        unset($_SESSION['admin_id']);
        $cachedAdmin = null;
        $cachedAdminId = null;
        return $defaultAdmin;
    }

    $cachedAdminId = $adminId;
    $cachedAdmin = [
        'id'             => (int) $row['id'],
        'name'           => (string) $row['name'],
        'username'       => (string) $row['username'],
        'gmail'          => (string) $row['gmail'],
        'role'           => 'admin',
        'is_blocked'     => ((int) ($row['is_blocked'] ?? 0) === 1),
        'blocked_reason' => (string) ($row['blocked_reason'] ?? ''),
        'currency'       => (string) $row['currency'],
        'avatar'         => (string) $row['avatar'],
        'tier'           => 10,
        'balance'        => (int) $row['balance'],
    ];

    return $cachedAdmin;
}

/**
 * Wajibkan user ber-role Kreator sudah login & tidak diblokir.
 */
function require_login(): void
{
    send_no_cache_headers();

    if (!is_logged_in()) {
        $_SESSION['flash_message'] = 'Silakan login terlebih dahulu';
        header('Location: login.php');
        exit;
    }

    $user = get_active_user();
    if ((int) $user['id'] <= 0) {
        unset($_SESSION['user_id']);
        $_SESSION['flash_message'] = 'Silakan login terlebih dahulu';
        header('Location: login.php');
        exit;
    }

    if (!empty($user['is_blocked'])) {
        unset($_SESSION['user_id']);
        $reason = trim((string) ($user['blocked_reason'] ?? ''));
        $_SESSION['flash_message'] = 'Akun kamu telah diblokir oleh Administrator.' . ($reason !== '' ? ' Alasan: ' . $reason : '');
        header('Location: login.php');
        exit;
    }
}

/**
 * Wajibkan user ber-role Administrator untuk mengakses Panel Admin (admin.php).
 */
function require_admin(): void
{
    send_no_cache_headers();

    if (!is_admin_logged_in()) {
        $_SESSION['flash_message'] = 'Silakan login sebagai Administrator terlebih dahulu.';
        header('Location: login.php');
        exit;
    }

    $admin = get_active_admin();
    if ((int) $admin['id'] <= 0) {
        unset($_SESSION['admin_id']);
        $_SESSION['flash_message'] = 'Silakan login sebagai Administrator terlebih dahulu.';
        header('Location: login.php');
        exit;
    }

    if (!empty($admin['is_blocked'])) {
        unset($_SESSION['admin_id']);
        $_SESSION['flash_message'] = 'Akun Administrator ini sedang dinonaktifkan.';
        header('Location: login.php');
        exit;
    }
}

/**
 * Arahkan user Kreator yang sudah login dari halaman login/register ke dashboard.php.
 * Sesi Admin yang aktif di session terpisah tidak memaksa redirect keluar dari form login pengguna.
 */
function redirect_if_logged_in(): void
{
    if (($_GET['switch'] ?? '') === '1' || ($_GET['logged_out'] ?? '') === '1') {
        return;
    }

    if (is_logged_in()) {
        $user = get_active_user();
        if ((int) $user['id'] > 0 && empty($user['is_blocked'])) {
            header('Location: dashboard.php');
            exit;
        }
        unset($_SESSION['user_id']);
    }
}

// =========================================================
// GETTER DATA FITUR DARI DATABASE (KEY KOMPATIBEL UI)
// =========================================================

function get_mabar_settings(): array
{
    $default = [
        'open'        => true,
        'game'        => 'Mobile Legends',
        'min_support' => 25000,
        'max_slots'   => 10,
        'room_note'   => '',
    ];

    if (!is_logged_in()) {
        return $default;
    }

    $stmt = db()->prepare(
        'SELECT is_open AS open, game, min_support, max_slots, COALESCE(room_note, "") AS room_note
         FROM mabar_settings
         WHERE user_id = ?
         LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row) {
        return $default;
    }

    return [
        'open'        => (bool) $row['open'],
        'game'        => (string) $row['game'],
        'min_support' => (int) $row['min_support'],
        'max_slots'   => (int) $row['max_slots'],
        'room_note'   => (string) $row['room_note'],
    ];
}

function get_mabar_queue(): array
{
    if (!is_logged_in()) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT id, player_name, game_id, role, support_amount, status, created_at
         FROM mabar_queue
         WHERE user_id = ?
         ORDER BY id ASC'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['support_amount'] = (int) $row['support_amount'];
    }
    unset($row);

    return $rows;
}

function get_overlay_settings(): array
{
    $default = [
        'bg_color'        => '#5b4eff',
        'highlight_color' => '#fde047',
        'text_color'      => '#ffffff',
        'template_text'   => 'baru saja mengirim dukungan',
        'no_border'       => false,
        'font_weight'     => '600',
        'duration_ms'     => '5000',
        'font_family'     => 'Plus Jakarta Sans',
        'gif_enabled'     => true,
        'tts_voice'       => 'Indonesia (Perempuan)',
        'min_alert'       => 10000,
        'min_mediashare'  => 20000,
        'min_tts'         => 25000,
        'block_gambling'  => true,
        'filter_words'    => 'slot gacor togel judol',
    ];

    if (!is_logged_in()) {
        return $default;
    }

    $stmt = db()->prepare(
        'SELECT bg_color, highlight_color, text_color, template_text, no_border,
                font_weight, duration_ms, font_family, gif_enabled, tts_voice,
                min_alert, min_mediashare, min_tts, block_gambling,
                COALESCE(filter_words, "") AS filter_words
         FROM overlay_settings
         WHERE user_id = ?
         LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row) {
        return $default;
    }

    return [
        'bg_color'        => (string) $row['bg_color'],
        'highlight_color' => (string) $row['highlight_color'],
        'text_color'      => (string) $row['text_color'],
        'template_text'   => (string) $row['template_text'],
        'no_border'       => (bool) $row['no_border'],
        'font_weight'     => (string) $row['font_weight'],
        'duration_ms'     => (string) $row['duration_ms'],
        'font_family'     => (string) $row['font_family'],
        'gif_enabled'     => (bool) $row['gif_enabled'],
        'tts_voice'       => (string) $row['tts_voice'],
        'min_alert'       => (int) $row['min_alert'],
        'min_mediashare'  => (int) $row['min_mediashare'],
        'min_tts'         => (int) $row['min_tts'],
        'block_gambling'  => (bool) $row['block_gambling'],
        'filter_words'    => (string) $row['filter_words'],
    ];
}

function get_kirimkirim_items(): array
{
    if (!is_logged_in()) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT id, title, category, min_support, payload,
                COALESCE(description, "") AS description, claims, is_active AS active, created_at
         FROM kirimkirim_items
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['min_support'] = (int) $row['min_support'];
        $row['claims'] = (int) $row['claims'];
        $row['active'] = (bool) $row['active'];
    }
    unset($row);

    return $rows;
}

function get_wishlist_items(): array
{
    if (!is_logged_in()) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT id, title, category, target_amount, collected_amount,
                COALESCE(note, "") AS note, created_at
         FROM wishlist_items
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['target_amount'] = (int) $row['target_amount'];
        $row['collected_amount'] = (int) $row['collected_amount'];
    }
    unset($row);

    return $rows;
}

function get_dukungan_masuk(): array
{
    if (!is_logged_in()) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT id, kode_transaksi, supporter, amount, method,
                COALESCE(message, "") AS message, status, created_at
         FROM dukungan_masuk
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['amount'] = (int) $row['amount'];
    }
    unset($row);

    return $rows;
}

function get_cashout_settings(): array
{
    $default = [
        'type'       => 'Bank',
        'provider'   => '',
        'account_no' => '',
        'owner_name' => '',
        'saved'      => false,
    ];

    if (!is_logged_in()) {
        return $default;
    }

    $stmt = db()->prepare(
        'SELECT type, provider, account_no, owner_name
         FROM cashout_settings
         WHERE user_id = ?
         LIMIT 1'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row) {
        return $default;
    }

    $provider = trim((string) $row['provider']);
    $accountNo = trim((string) $row['account_no']);

    return [
        'type'       => (string) $row['type'],
        'provider'   => $provider,
        'account_no' => $accountNo,
        'owner_name' => (string) $row['owner_name'],
        'saved'      => ($provider !== '' && $accountNo !== ''),
    ];
}

function get_cashout_history(): array
{
    if (!is_logged_in()) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT id, kode_transaksi, amount, COALESCE(admin_fee, 0) AS admin_fee, target, status, created_at
         FROM cashout_history
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['amount'] = (int) $row['amount'];
        $row['admin_fee'] = (int) $row['admin_fee'];
    }
    unset($row);

    return $rows;
}

function get_dukungan_keluar(): array
{
    if (!is_logged_in()) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT id, kode_transaksi, creator_name, creator_handle, amount, method,
                COALESCE(message, "") AS message, created_at
         FROM dukungan_keluar
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute([(int) $_SESSION['user_id']]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['amount'] = (int) $row['amount'];
    }
    unset($row);

    return $rows;
}

// =========================================================
// HANDLE LOGOUT (?logout=1)
// =========================================================
if (isset($_GET['logout']) && $_GET['logout'] === '1') {
    $logoutScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($logoutScript === 'admin.php') {
        unset($_SESSION['admin_id']);
    } else {
        unset($_SESSION['user_id']);
    }

    if (!is_logged_in() && !is_admin_logged_in()) {
        $_SESSION = [];
        session_unset();

        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?: '/',
                    'domain'   => $params['domain'] ?: '',
                    'secure'   => (bool) $params['secure'],
                    'httponly' => true,
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }

        session_destroy();
    }

    header('Location: login.php?logged_out=1');
    exit;
}

// =========================================================
// HANDLE POST ACTIONS (DENGAN VALIDASI CSRF & PREPARED STATEMENTS)
// =========================================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    $action = (string) $_POST['action'];

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_message'] = 'Sesi keamanan formulir tidak valid. Silakan muat ulang dan coba lagi.';
        if ($action === 'login' || $action === 'register') {
            $target = ($action === 'register') ? 'login.php?mode=register' : 'login.php';
            header('Location: ' . $target);
            exit;
        }
        if (strpos($action, 'admin_') === 0) {
            header('Location: ' . (is_admin_logged_in() ? 'admin.php' : 'login.php'));
            exit;
        }
        header('Location: ' . (is_logged_in() ? 'dashboard.php' : 'login.php'));
        exit;
    }

    // --- 1. LOGIN ---
    if ($action === 'login') {
        $emailInput = strtolower(trim((string) ($_POST['email'] ?? '')));
        $passInput = (string) ($_POST['password'] ?? '');
        $_SESSION['old_input'] = ['login_email' => $emailInput];

        $now = time();
        $throttle = isset($_SESSION['login_throttle']) && is_array($_SESSION['login_throttle'])
            ? $_SESSION['login_throttle']
            : ['count' => 0, 'lock_until' => 0];

        if ((int) ($throttle['lock_until'] ?? 0) > $now) {
            $waitMinutes = (int) ceil(((int) $throttle['lock_until'] - $now) / 60);
            $_SESSION['flash_message'] = 'Terlalu banyak percobaan login gagal. Coba lagi dalam ' . $waitMinutes . ' menit.';
            header('Location: login.php');
            exit;
        }

        if ((int) ($throttle['lock_until'] ?? 0) > 0 && (int) $throttle['lock_until'] <= $now) {
            $throttle = ['count' => 0, 'lock_until' => 0];
        }

        $userRow = false;
        if ($emailInput !== '' && filter_var($emailInput, FILTER_VALIDATE_EMAIL) && $passInput !== '') {
            $stmt = db()->prepare(
                'SELECT id, name, email, password_hash, role, is_blocked, COALESCE(blocked_reason, "") AS blocked_reason
                 FROM users
                 WHERE email = ?
                 LIMIT 1'
            );
            $stmt->execute([$emailInput]);
            $userRow = $stmt->fetch();
        }

        if (!$userRow || !password_verify($passInput, (string) $userRow['password_hash'])) {
            $throttle['count'] = (int) ($throttle['count'] ?? 0) + 1;
            if ($throttle['count'] >= 5) {
                $throttle['lock_until'] = $now + 300;
                $_SESSION['login_throttle'] = $throttle;
                $_SESSION['flash_message'] = 'Email atau password salah. Percobaan gagal 5 kali, login dikunci selama 5 menit.';
            } else {
                $_SESSION['login_throttle'] = $throttle;
                $_SESSION['flash_message'] = 'Email atau password salah';
            }
            header('Location: login.php');
            exit;
        }

        if ((int) ($userRow['is_blocked'] ?? 0) === 1) {
            $reason = trim((string) ($userRow['blocked_reason'] ?? ''));
            $_SESSION['flash_message'] = 'Akun kamu sedang diblokir oleh Administrator.'
                . ($reason !== '' ? ' Alasan: ' . $reason : '');
            header('Location: login.php');
            exit;
        }

        session_regenerate_id(true);
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        unset($_SESSION['login_throttle'], $_SESSION['old_input']);

        $upd = db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
        $upd->execute([(int) $userRow['id']]);

        $isAdminRole = (($userRow['role'] ?? 'kreator') === 'admin');
        if ($isAdminRole) {
            $_SESSION['admin_id'] = (int) $userRow['id'];
            $_SESSION['flash_message'] = 'Selamat datang di Panel Administrator, ' . $userRow['name'] . '!';
            header('Location: admin.php');
        } else {
            $_SESSION['user_id'] = (int) $userRow['id'];
            $_SESSION['flash_message'] = 'Selamat datang kembali, ' . $userRow['name'] . '!';
            header('Location: dashboard.php');
        }
        exit;
    }

    // --- 2. REGISTER AKUN BARU ---
    if ($action === 'register') {
        $fullNameInput = trim((string) ($_POST['full_name'] ?? ''));
        $emailInput = strtolower(trim((string) ($_POST['email'] ?? '')));
        $usernameInput = trim((string) ($_POST['username'] ?? ''));
        $currencyInput = trim((string) ($_POST['currency'] ?? 'IDR'));
        $currency = in_array($currencyInput, ['IDR', 'PHP'], true) ? $currencyInput : 'IDR';
        $passInput = (string) ($_POST['password'] ?? '');
        $passConfirmInput = (string) ($_POST['password_confirm'] ?? '');

        $_SESSION['old_input'] = [
            'reg_full_name' => $fullNameInput,
            'reg_email'     => $emailInput,
            'reg_username'  => $usernameInput,
            'reg_currency'  => $currency,
        ];

        $error = '';
        if ($fullNameInput === '') {
            $error = 'Nama tampilan wajib diisi.';
        } elseif ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format alamat email tidak valid.';
        } elseif ($usernameInput === '' || !preg_match('/^[a-z0-9._-]+$/', $usernameInput)) {
            $error = 'Username hanya boleh berisi huruf kecil (a-z), angka (0-9), titik (.), garis bawah (_), atau strip (-).';
        } elseif (strlen($passInput) < 8) {
            $error = 'Password minimal harus 8 karakter.';
        } elseif ($passInput !== $passConfirmInput) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            $pdo = db();

            $chkEmail = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $chkEmail->execute([$emailInput]);
            if ($chkEmail->fetch()) {
                $error = 'Alamat email sudah terdaftar. Silakan gunakan email lain atau login.';
            } else {
                $chkUser = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
                $chkUser->execute([$usernameInput]);
                if ($chkUser->fetch()) {
                    $error = 'Username sudah digunakan. Silakan pilih username lain.';
                }
            }
        }

        if ($error !== '') {
            $_SESSION['flash_message'] = $error;
            header('Location: login.php?mode=register');
            exit;
        }

        $pdo = db();
        $passwordHash = password_hash($passInput, PASSWORD_DEFAULT);

        try {
            $pdo->beginTransaction();

            $insUser = $pdo->prepare(
                'INSERT INTO users (name, username, email, password_hash, role, currency, avatar, tier, balance, last_login_at)
                 VALUES (?, ?, ?, ?, "kreator", ?, "indigo-creator", 1, 0, NOW())'
            );
            $insUser->execute([$fullNameInput, $usernameInput, $emailInput, $passwordHash, $currency]);
            $newUserId = (int) $pdo->lastInsertId();

            $insMabar = $pdo->prepare(
                'INSERT INTO mabar_settings (user_id, is_open, game, min_support, max_slots, room_note)
                 VALUES (?, 1, "Mobile Legends", 25000, 10, "Open mabar santai, sertakan ID + Nickname saat kirim dukungan.")'
            );
            $insMabar->execute([$newUserId]);

            $insOverlay = $pdo->prepare(
                'INSERT INTO overlay_settings (
                    user_id, bg_color, highlight_color, text_color, template_text, no_border,
                    font_weight, duration_ms, font_family, gif_enabled, tts_voice,
                    min_alert, min_mediashare, min_tts, block_gambling, filter_words
                 ) VALUES (
                    ?, "#5b4eff", "#fde047", "#ffffff", "baru saja mengirim dukungan", 0,
                    "600", "5000", "Plus Jakarta Sans", 1, "Indonesia (Perempuan)",
                    10000, 20000, 25000, 1, "slot gacor togel judol"
                 )'
            );
            $insOverlay->execute([$newUserId]);

            $insCashout = $pdo->prepare(
                'INSERT INTO cashout_settings (user_id, type, provider, account_no, owner_name)
                 VALUES (?, "Bank", "", "", ?)'
            );
            $insCashout->execute([$newUserId, $fullNameInput]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[SapaKreator Register Error] ' . $e->getMessage());
            $_SESSION['flash_message'] = 'Terjadi kesalahan saat mendaftarkan akun. Silakan coba lagi.';
            header('Location: login.php?mode=register');
            exit;
        }

        session_regenerate_id(true);
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        $_SESSION['user_id'] = $newUserId;
        unset($_SESSION['login_throttle'], $_SESSION['old_input']);

        $_SESSION['flash_message'] = 'Akun baru berhasil didaftarkan! Selamat datang, ' . $fullNameInput . '.';
        header('Location: dashboard.php');
        exit;
    }

    // --- 3. ACTION KHUSUS ADMINISTRATOR (prefix "admin_") ---
    if (strpos($action, 'admin_') === 0) {
        require_admin();
        handle_admin_post_action($action, (int) $_SESSION['admin_id']);
        exit;
    }

    // --- SEMUA ACTION BERIKUTNYA WAJIB LOGIN KREATOR ---
    require_login();
    $userId = (int) $_SESSION['user_id'];
    $pdo = db();

    if ($action === 'set_tier') {
        $_SESSION['flash_message'] = 'Tier dihitung otomatis berdasarkan total donasi (dukungan keluar) yang kamu kirimkan.';
        header('Location: dashboard.php');
        exit;
    }

    if ($action === 'update_profile') {
        $activeUser = get_active_user();
        $newName = trim((string) ($_POST['name'] ?? ''));
        $rawUsername = strtolower(trim((string) ($_POST['username'] ?? '')));
        $rawGmail = isset($_POST['gmail']) ? strtolower(trim((string) $_POST['gmail'])) : $activeUser['gmail'];
        $newAvatar = trim((string) ($_POST['avatar'] ?? $activeUser['avatar']));

        if ($newName === '') {
            $_SESSION['flash_message'] = 'Nama kreator tidak boleh kosong.';
            header('Location: dashboard.php');
            exit;
        }

        if ($rawUsername === '' || !preg_match('/^[a-z0-9._-]+$/', $rawUsername)) {
            $_SESSION['flash_message'] = 'Username hanya boleh berisi huruf kecil (a-z), angka (0-9), titik (.), garis bawah (_), atau strip (-).';
            header('Location: dashboard.php');
            exit;
        }

        if ($rawUsername !== $activeUser['username']) {
            $chkU = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1');
            $chkU->execute([$rawUsername, $userId]);
            if ($chkU->fetch()) {
                $_SESSION['flash_message'] = 'Username "' . $rawUsername . '" sudah digunakan oleh kreator lain.';
                header('Location: dashboard.php');
                exit;
            }
        }

        if ($rawGmail !== $activeUser['gmail']) {
            if ($rawGmail === '' || !filter_var($rawGmail, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_message'] = 'Format email tidak valid.';
                header('Location: dashboard.php');
                exit;
            }
            $chkE = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $chkE->execute([$rawGmail, $userId]);
            if ($chkE->fetch()) {
                $_SESSION['flash_message'] = 'Alamat email tersebut sudah digunakan oleh akun lain.';
                header('Location: dashboard.php');
                exit;
            }
        }

        $allowedAvatars = array_keys(get_avatar_presets());
        $uploadedAvatarPath = null;

        if (isset($_FILES['avatar_file']) && ($_FILES['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['avatar_file'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $_SESSION['flash_message'] = 'Gagal mengunggah foto profil. Silakan coba lagi.';
                header('Location: dashboard.php');
                exit;
            }

            if ((int) $file['size'] > 2 * 1024 * 1024) {
                $_SESSION['flash_message'] = 'Ukuran foto profil maksimal 2 MB.';
                header('Location: dashboard.php');
                exit;
            }

            $mimeToExt = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
                'image/gif'  => 'gif',
            ];

            $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
            $detectedMime = $finfo ? (string) finfo_file($finfo, $file['tmp_name']) : '';
            if ($finfo) {
                finfo_close($finfo);
            }

            if (!isset($mimeToExt[$detectedMime])) {
                $_SESSION['flash_message'] = 'Format foto harus JPG, PNG, WEBP, atau GIF.';
                header('Location: dashboard.php');
                exit;
            }

            $uploadDir = __DIR__ . '/../uploads/avatars';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                $_SESSION['flash_message'] = 'Folder penyimpanan foto profil tidak dapat dibuat.';
                header('Location: dashboard.php');
                exit;
            }

            $fileName = 'user_' . $userId . '_' . bin2hex(random_bytes(6)) . '.' . $mimeToExt[$detectedMime];
            $targetPath = $uploadDir . '/' . $fileName;
            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                $_SESSION['flash_message'] = 'Gagal menyimpan file foto profil ke server.';
                header('Location: dashboard.php');
                exit;
            }

            $uploadedAvatarPath = 'uploads/avatars/' . $fileName;
            $newAvatar = $uploadedAvatarPath;
        } elseif ($newAvatar === '__keep_custom__') {
            $newAvatar = $activeUser['avatar'];
        }

        $isLocalUpload = preg_match('/^uploads\/avatars\/[a-zA-Z0-9._-]+$/', $newAvatar) === 1;
        if (!in_array($newAvatar, $allowedAvatars, true) && !preg_match('/^https?:\/\//i', $newAvatar) && !$isLocalUpload) {
            $newAvatar = 'indigo-creator';
        }

        if ($uploadedAvatarPath !== null && preg_match('/^uploads\/avatars\/[a-zA-Z0-9._-]+$/', (string) $activeUser['avatar'])) {
            $oldFile = __DIR__ . '/../' . $activeUser['avatar'];
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }

        $upd = $pdo->prepare(
            'UPDATE users SET name = ?, username = ?, email = ?, avatar = ? WHERE id = ?'
        );
        $upd->execute([$newName, $rawUsername, $rawGmail, $newAvatar, $userId]);
        sync_user_tier($userId);
        get_active_user(true);

        $_SESSION['flash_message'] = 'Profil berhasil disimpan.';
        header('Location: dashboard.php');
        exit;
    }

    // --- MABAR ACTIONS ---
    if ($action === 'save_mabar_settings') {
        $isOpen = 1;
        $game = trim((string) ($_POST['game'] ?? 'Mobile Legends'));
        if ($game === '') {
            $game = 'Mobile Legends';
        }
        $minSupport = max(1000, (int) ($_POST['min_support'] ?? 25000));
        $maxSlots = max(1, min(50, (int) ($_POST['max_slots'] ?? 10)));
        $roomNote = trim((string) ($_POST['room_note'] ?? ''));

        $stmt = $pdo->prepare(
            'INSERT INTO mabar_settings (user_id, is_open, game, min_support, max_slots, room_note)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                is_open = VALUES(is_open),
                game = VALUES(game),
                min_support = VALUES(min_support),
                max_slots = VALUES(max_slots),
                room_note = VALUES(room_note)'
        );
        $stmt->execute([$userId, $isOpen, $game, $minSupport, $maxSlots, $roomNote]);

        $_SESSION['flash_message'] = 'Pengaturan room Mabar berhasil disimpan.';
        header('Location: ' . build_tab_redirect('mabar.php', 'pengaturan'));
        exit;
    }

    if ($action === 'update_mabar_status') {
        $targetId = (int) ($_POST['id'] ?? 0);
        $newStatus = trim((string) ($_POST['status'] ?? 'Menunggu'));
        $allowedStatuses = ['Menunggu', 'Main Sekarang', 'Selesai'];

        if ($targetId > 0 && in_array($newStatus, $allowedStatuses, true)) {
            $stmt = $pdo->prepare('UPDATE mabar_queue SET status = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$newStatus, $targetId, $userId]);
            if ($stmt->rowCount() > 0) {
                $_SESSION['flash_message'] = 'Status pemain antrean diperbarui menjadi "' . $newStatus . '".';
            }
        }
        header('Location: ' . build_tab_redirect('mabar.php', 'antrean'));
        exit;
    }

    if ($action === 'delete_mabar_player') {
        $targetId = (int) ($_POST['id'] ?? 0);
        if ($targetId > 0) {
            $stmt = $pdo->prepare('DELETE FROM mabar_queue WHERE id = ? AND user_id = ?');
            $stmt->execute([$targetId, $userId]);
            if ($stmt->rowCount() > 0) {
                $_SESSION['flash_message'] = 'Pemain dihapus dari antrean Mabar.';
            }
        }
        header('Location: ' . build_tab_redirect('mabar.php', 'antrean'));
        exit;
    }

    // --- OVERLAY ACTIONS ---
    if ($action === 'save_overlay') {
        $tab = trim((string) ($_POST['current_tab'] ?? 'Alert'));
        $bgColor = trim((string) ($_POST['bg_color'] ?? '#5b4eff'));
        $hlColor = trim((string) ($_POST['highlight_color'] ?? '#fde047'));
        $txColor = trim((string) ($_POST['text_color'] ?? '#ffffff'));
        $tplText = trim((string) ($_POST['template_text'] ?? 'baru saja mengirim dukungan'));
        $noBorder = isset($_POST['no_border']) ? 1 : 0;
        $fontWeight = trim((string) ($_POST['font_weight'] ?? '600'));
        $durationMs = trim((string) ($_POST['duration_ms'] ?? '5000'));
        $fontFamily = trim((string) ($_POST['font_family'] ?? 'Plus Jakarta Sans'));
        $gifEnabled = isset($_POST['gif_enabled']) ? 1 : 0;
        $ttsVoice = trim((string) ($_POST['tts_voice'] ?? 'Indonesia (Perempuan)'));
        $minAlert = max(1000, (int) ($_POST['min_alert'] ?? 10000));
        $minMedia = max(1000, (int) ($_POST['min_mediashare'] ?? 20000));
        $minTts = max(1000, (int) ($_POST['min_tts'] ?? 25000));
        $blockGambling = isset($_POST['block_gambling']) ? 1 : 0;
        $filterWords = trim((string) ($_POST['filter_words'] ?? ''));

        $stmt = $pdo->prepare(
            'INSERT INTO overlay_settings (
                user_id, bg_color, highlight_color, text_color, template_text, no_border,
                font_weight, duration_ms, font_family, gif_enabled, tts_voice,
                min_alert, min_mediashare, min_tts, block_gambling, filter_words
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                bg_color = VALUES(bg_color),
                highlight_color = VALUES(highlight_color),
                text_color = VALUES(text_color),
                template_text = VALUES(template_text),
                no_border = VALUES(no_border),
                font_weight = VALUES(font_weight),
                duration_ms = VALUES(duration_ms),
                font_family = VALUES(font_family),
                gif_enabled = VALUES(gif_enabled),
                tts_voice = VALUES(tts_voice),
                min_alert = VALUES(min_alert),
                min_mediashare = VALUES(min_mediashare),
                min_tts = VALUES(min_tts),
                block_gambling = VALUES(block_gambling),
                filter_words = VALUES(filter_words)'
        );
        $stmt->execute([
            $userId, $bgColor, $hlColor, $txColor, $tplText, $noBorder,
            $fontWeight, $durationMs, $fontFamily, $gifEnabled, $ttsVoice,
            $minAlert, $minMedia, $minTts, $blockGambling, $filterWords,
        ]);

        $_SESSION['flash_message'] = 'Pengaturan & tampilan overlay berhasil disimpan.';
        header('Location: overlays.php?tab=' . urlencode($tab));
        exit;
    }

    // --- KIRIMKIRIM ACTIONS ---
    if ($action === 'add_kirimkirim') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $rawCat = trim((string) ($_POST['category'] ?? 'Link'));
        $category = in_array($rawCat, ['File', 'Link', 'Kode', 'Preset'], true) ? $rawCat : 'Link';
        $minSupport = max(1000, (int) ($_POST['min_support'] ?? 15000));
        $payload = trim((string) ($_POST['payload'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));

        if ($title !== '' && $payload !== '') {
            $stmt = $pdo->prepare(
                'INSERT INTO kirimkirim_items (user_id, title, category, min_support, payload, description, claims, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, 0, 1)'
            );
            $stmt->execute([
                $userId,
                $title,
                $category,
                $minSupport,
                $payload,
                $desc !== '' ? $desc : 'Konten eksklusif untuk pendukung.',
            ]);
            $_SESSION['flash_message'] = 'Konten KirimKirim "' . $title . '" berhasil ditambahkan.';
        }
        header('Location: ' . build_tab_redirect('kirimkirim.php'));
        exit;
    }

    if ($action === 'toggle_kirimkirim') {
        $targetId = (int) ($_POST['id'] ?? 0);
        if ($targetId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE kirimkirim_items SET is_active = IF(is_active = 1, 0, 1) WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([$targetId, $userId]);
            if ($stmt->rowCount() > 0) {
                $_SESSION['flash_message'] = 'Status konten KirimKirim diperbarui.';
            }
        }
        header('Location: ' . build_tab_redirect('kirimkirim.php'));
        exit;
    }

    if ($action === 'delete_kirimkirim') {
        $targetId = (int) ($_POST['id'] ?? 0);
        if ($targetId > 0) {
            $stmt = $pdo->prepare('DELETE FROM kirimkirim_items WHERE id = ? AND user_id = ?');
            $stmt->execute([$targetId, $userId]);
            if ($stmt->rowCount() > 0) {
                $_SESSION['flash_message'] = 'Paket KirimKirim berhasil dihapus.';
            }
        }
        header('Location: ' . build_tab_redirect('kirimkirim.php'));
        exit;
    }

    // --- WISHLIST ACTIONS ---
    if ($action === 'add_wishlist') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $category = trim((string) ($_POST['category'] ?? 'Peralatan'));
        $targetAmount = max(10000, (int) ($_POST['target_amount'] ?? 500000));
        $note = trim((string) ($_POST['note'] ?? ''));

        if ($title !== '') {
            $stmt = $pdo->prepare(
                'INSERT INTO wishlist_items (user_id, title, category, target_amount, collected_amount, note)
                 VALUES (?, ?, ?, ?, 0, ?)'
            );
            $stmt->execute([
                $userId,
                $title,
                $category !== '' ? $category : 'Peralatan',
                $targetAmount,
                $note !== '' ? $note : 'Target wishlist baru untuk peningkatan kualitas konten.',
            ]);
            $_SESSION['flash_message'] = 'Target Wishlist "' . $title . '" berhasil dibuat.';
        }
        header('Location: ' . build_tab_redirect('wishlist.php'));
        exit;
    }

    if ($action === 'fund_wishlist') {
        $targetId = (int) ($_POST['id'] ?? 0);
        $amount = max(5000, (int) ($_POST['amount'] ?? 50000));

        if ($targetId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE wishlist_items
                 SET collected_amount = LEAST(target_amount, collected_amount + ?)
                 WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([$amount, $targetId, $userId]);
            if ($stmt->rowCount() > 0) {
                $_SESSION['flash_message'] = 'Simulasi dukungan sebesar ' . format_rupiah($amount) . ' ditambahkan ke Wishlist.';
            }
        }
        header('Location: ' . build_tab_redirect('wishlist.php'));
        exit;
    }

    if ($action === 'delete_wishlist') {
        $targetId = (int) ($_POST['id'] ?? 0);
        if ($targetId > 0) {
            $stmt = $pdo->prepare('DELETE FROM wishlist_items WHERE id = ? AND user_id = ?');
            $stmt->execute([$targetId, $userId]);
            if ($stmt->rowCount() > 0) {
                $_SESSION['flash_message'] = 'Item Wishlist dihapus.';
            }
        }
        header('Location: ' . build_tab_redirect('wishlist.php'));
        exit;
    }

    // --- DUKUNGAN MASUK & CASHOUT ACTIONS ---
    if ($action === 'save_cashout') {
        $redirect = (($_POST['redirect_to'] ?? '') === 'cashout.php') ? 'cashout.php' : 'dukungan_masuk.php';
        $type = trim((string) ($_POST['type'] ?? 'Bank'));
        $provider = trim((string) ($_POST['provider'] ?? ''));
        $accountNo = trim((string) ($_POST['account_no'] ?? ''));
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));

        if ($provider === '' || $accountNo === '' || $ownerName === '') {
            $_SESSION['flash_message'] = 'Harap lengkapi seluruh informasi rekening tujuan cashout.';
            header('Location: ' . build_tab_redirect($redirect));
            exit;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO cashout_settings (user_id, type, provider, account_no, owner_name)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                type = VALUES(type),
                provider = VALUES(provider),
                account_no = VALUES(account_no),
                owner_name = VALUES(owner_name)'
        );
        $stmt->execute([$userId, $type !== '' ? $type : 'Bank', $provider, $accountNo, $ownerName]);

        $_SESSION['flash_message'] = 'Rekening tujuan cashout berhasil disimpan.';
        header('Location: ' . build_tab_redirect($redirect));
        exit;
    }

    if ($action === 'request_cashout') {
        $redirect = (($_POST['redirect_to'] ?? '') === 'cashout.php') ? 'cashout.php' : 'dukungan_masuk.php';
        $withdrawAmount = (int) ($_POST['withdraw_amount'] ?? 0);
        $sysSettings = get_system_settings();
        $minCashout = max(1000, (int) ($sysSettings['min_cashout'] ?? 10000));
        $adminFee = max(0, (int) ($sysSettings['cashout_admin_fee'] ?? 0));

        try {
            $pdo->beginTransaction();

            $csStmt = $pdo->prepare(
                'SELECT type, provider, account_no, owner_name FROM cashout_settings WHERE user_id = ? LIMIT 1'
            );
            $csStmt->execute([$userId]);
            $csRow = $csStmt->fetch();

            $balStmt = $pdo->prepare('SELECT balance FROM users WHERE id = ? FOR UPDATE');
            $balStmt->execute([$userId]);
            $balRow = $balStmt->fetch();
            $currentBalance = $balRow ? (int) $balRow['balance'] : 0;

            if (!$csRow || trim((string) $csRow['provider']) === '' || trim((string) $csRow['account_no']) === '') {
                $pdo->rollBack();
                $_SESSION['flash_message'] = 'Harap simpan rekening tujuan cashout terlebih dahulu.';
            } elseif ($withdrawAmount < $minCashout) {
                $pdo->rollBack();
                $_SESSION['flash_message'] = 'Minimal penarikan dana saat ini adalah ' . format_rupiah($minCashout) . '.';
            } elseif ($withdrawAmount <= $adminFee) {
                $pdo->rollBack();
                $_SESSION['flash_message'] = 'Nominal penarikan harus lebih besar dari biaya admin (' . format_rupiah($adminFee) . ').';
            } elseif ($withdrawAmount > $currentBalance) {
                $pdo->rollBack();
                $_SESSION['flash_message'] = 'Saldo tidak mencukupi untuk penarikan sebesar ' . format_rupiah($withdrawAmount) . '.';
            } else {
                $upd = $pdo->prepare('UPDATE users SET balance = balance - ? WHERE id = ?');
                $upd->execute([$withdrawAmount, $userId]);

                $kode = generate_kode_transaksi('CO');
                $target = $csRow['type'] . ' ' . $csRow['provider'] . ' - ' . $csRow['account_no'];

                $insHist = $pdo->prepare(
                    'INSERT INTO cashout_history (user_id, kode_transaksi, amount, admin_fee, target, status)
                     VALUES (?, ?, ?, ?, ?, "Diproses")'
                );
                $insHist->execute([$userId, $kode, $withdrawAmount, $adminFee, $target]);

                $pdo->commit();
                get_active_user(true);
                $netReceived = max(0, $withdrawAmount - $adminFee);
                $_SESSION['flash_message'] = $adminFee > 0
                    ? 'Permintaan pencairan ' . format_rupiah($withdrawAmount) . ' berhasil diajukan (Biaya admin ' . format_rupiah($adminFee) . ', diterima bersih ' . format_rupiah($netReceived) . ').'
                    : 'Permintaan pencairan dana ' . format_rupiah($withdrawAmount) . ' berhasil diajukan.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[SapaKreator Cashout Error] ' . $e->getMessage());
            $_SESSION['flash_message'] = 'Gagal memproses permintaan pencairan dana.';
        }

        header('Location: ' . build_tab_redirect($redirect));
        exit;
    }

    // --- DUKUNGAN KELUAR ACTIONS ---
    if ($action === 'send_dukungan_keluar') {
        $activeUser = get_active_user();
        $rawHandle = trim((string) ($_POST['creator_handle'] ?? ''));
        $targetUsername = strtolower(ltrim($rawHandle, '@'));
        $amount = max(5000, (int) ($_POST['amount'] ?? 25000));
        $method = trim((string) ($_POST['method'] ?? 'QRIS'));
        $message = trim((string) ($_POST['message'] ?? ''));
        $finalMethod = $method !== '' ? $method : 'QRIS';
        $finalMessage = $message !== '' ? $message : 'Sukses terus untuk kontennya!';

        if ($targetUsername === '') {
            $_SESSION['flash_message'] = 'Masukkan atau pilih username kreator tujuan terlebih dahulu.';
            header('Location: ' . build_tab_redirect('dukungan_keluar.php'));
            exit;
        }

        $targetStmt = $pdo->prepare('SELECT id, name, username FROM users WHERE LOWER(username) = ? AND role <> "admin" LIMIT 1');
        $targetStmt->execute([$targetUsername]);
        $recipient = $targetStmt->fetch();

        if (!$recipient) {
            $_SESSION['flash_message'] = 'Username kreator @' . $targetUsername . ' tidak ditemukan di database.';
            header('Location: ' . build_tab_redirect('dukungan_keluar.php'));
            exit;
        }

        $recipientId = (int) $recipient['id'];
        if ($recipientId === $userId) {
            $_SESSION['flash_message'] = 'Kamu tidak dapat mengirim dukungan ke akunmu sendiri.';
            header('Location: ' . build_tab_redirect('dukungan_keluar.php'));
            exit;
        }

        $kodeKeluar = generate_kode_transaksi('DK');
        $kodeMasuk = generate_kode_transaksi('DM');
        $supporterLabel = $activeUser['name'] . ' (@' . $activeUser['username'] . ')';

        try {
            $pdo->beginTransaction();

            $stmtOut = $pdo->prepare(
                'INSERT INTO dukungan_keluar (user_id, kode_transaksi, creator_name, creator_handle, amount, method, message)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmtOut->execute([
                $userId,
                $kodeKeluar,
                (string) $recipient['name'],
                '@' . (string) $recipient['username'],
                $amount,
                $finalMethod,
                $finalMessage,
            ]);

            $stmtIn = $pdo->prepare(
                'INSERT INTO dukungan_masuk (user_id, kode_transaksi, supporter, amount, method, message, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmtIn->execute([
                $recipientId,
                $kodeMasuk,
                $supporterLabel,
                $amount,
                $finalMethod,
                $finalMessage,
                'berhasil',
            ]);

            $stmtBal = $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?');
            $stmtBal->execute([$amount, $recipientId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['flash_message'] = 'Terjadi kesalahan saat memproses transaksi dukungan.';
            header('Location: ' . build_tab_redirect('dukungan_keluar.php'));
            exit;
        }

        $updatedTier = sync_user_tier($userId);
        get_active_user(true);

        $_SESSION['flash_message'] = 'Dukungan sebesar ' . format_rupiah($amount) . ' berhasil dikirim ke '
            . $recipient['name'] . ' (@' . $recipient['username'] . '). Tier kamu saat ini: Tier ' . $updatedTier . '.';
        header('Location: ' . build_tab_redirect('dukungan_keluar.php'));
        exit;
    }
}

/**
 * Helper render bar tombol sub-menu kapsul (Pill) horizontal di dalam halaman fitur.
 */
function render_pill_subnav(array $items, string $activeKey, string $ariaLabel = 'Sub Menu Fitur'): void
{
    ?>
    <section class="subnav-pill-section" aria-label="<?= h($ariaLabel) ?>">
        <nav class="pill-nav-track">
            <?php foreach ($items as $item): ?>
                <?php
                $isActive = ((string) ($item['key'] ?? '') === $activeKey);
                $badge = $item['badge'] ?? null;
                ?>
                <a href="<?= h($item['href'] ?? '#') ?>"
                   class="pill-nav-btn<?= $isActive ? ' active' : '' ?>"
                   <?= $isActive ? 'aria-current="page"' : '' ?>>
                    <span class="pill-nav-icon" aria-hidden="true"><?= $item['icon'] ?? '' ?></span>
                    <span><?= h($item['label'] ?? '') ?></span>
                    <?php if ($badge !== null && $badge !== ''): ?>
                        <span class="pill-nav-badge"><?= h($badge) ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </section>
    <?php
}

/**
 * Render Navigation Drawer & top trigger bar terpadu untuk Dashboard dan 6 halaman fitur (ASLI).
 */
function render_unified_navbar(string $activePage): void
{
    $user = get_active_user();
    $avatarSrc = get_avatar_src($user['avatar']);
    $tier = clamp_tier($user['tier']);

    $navItems = [
        'dashboard.php' => [
            'label' => 'Dashboard',
            'icon'  => '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 11h6a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1zm0 10h6a1 1 0 0 0 1-1v-6a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1zm10 0h6a1 1 0 0 0 1-1v-6a1 1 0 0 0-1-1h-6a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1zm0-10h6a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1h-6a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1z"/></svg>',
        ],
        'mabar.php' => [
            'label' => 'Mabar',
            'icon'  => '<img src="assets/maskot-mabar-hd.png" alt="" width="24" height="24" class="drawer-mascot-img">',
        ],
        'overlays.php' => [
            'label' => 'Overlay',
            'icon'  => '<img src="assets/maskot-overlay-hd.png" alt="" width="24" height="24" class="drawer-mascot-img">',
        ],
        'kirimkirim.php' => [
            'label' => 'KirimKirim',
            'icon'  => '<img src="assets/maskot-kirimkirim-hd.png" alt="" width="24" height="24" class="drawer-mascot-img">',
        ],
        'wishlist.php' => [
            'label' => 'Wishlist',
            'icon'  => '<img src="assets/maskot-wishlist-hd.png" alt="" width="24" height="24" class="drawer-mascot-img">',
        ],
        'dukungan_masuk.php' => [
            'label' => 'Dukungan Masuk',
            'icon'  => '<img src="assets/maskot-dukungan-masuk-cashout-hd.png" alt="" width="24" height="24" class="drawer-mascot-img">',
        ],
        'dukungan_keluar.php' => [
            'label' => 'Dukungan Keluar',
            'icon'  => '<img src="assets/maskot-dukungan-keluar-hd.png" alt="" width="24" height="24" class="drawer-mascot-img">',
        ],
    ];

    $activePageTitle = $activePage === 'cashout.php'
        ? 'Cashout & Pencairan'
        : ($navItems[$activePage]['label'] ?? 'SapaKreator');
    ?>
    <script>
    (function () {
        try {
            if (localStorage.getItem('sapakreator_theme') === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        } catch (e) {}
        try {
            if (window.innerWidth >= 1024 && sessionStorage.getItem('sapakreator_drawer_collapsed') === '1') {
                document.body.classList.add('drawer-collapsed');
            }
        } catch (e) {}
    })();
    </script>
    <div id="appDrawerBackdrop" class="app-drawer-backdrop" aria-hidden="true"></div>

    <aside id="appDrawer" class="app-drawer" aria-label="Navigation Drawer">
        <div class="drawer-header">
            <a href="dashboard.php" class="app-brand" title="SapaKreator Dashboard">
                <span class="app-brand-icon" aria-hidden="true">
                    <img src="assets/logo-saweria.jpg" alt="Saweria" width="38" height="38" class="brand-logo-img">
                </span>
                <span class="app-brand-name">SapaKreator</span>
            </a>

            <button type="button" id="drawerCloseBtn" class="drawer-close-btn" aria-label="Tutup Navigation Drawer">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="18" y1="6" x2="6" y2="18"/>
                    <line x1="6" y1="6" x2="18" y2="18"/>
                </svg>
            </button>
        </div>

        <div class="drawer-profile">
            <a href="dashboard.php" class="drawer-profile-avatar" title="<?= h($user['name']) ?>">
                <img src="<?= h($avatarSrc) ?>" alt="<?= h($user['name']) ?>" width="44" height="44">
            </a>
            <div class="drawer-profile-info">
                <div class="drawer-profile-name"><?= h($user['name']) ?></div>
                <div class="drawer-profile-handle">@<?= h($user['username'] !== '' ? $user['username'] : 'kreator') ?></div>
                <span class="drawer-profile-tier">Tier <?= $tier ?></span>
            </div>
        </div>

        <nav class="drawer-nav" aria-label="Menu Navigasi Utama">
            <div class="drawer-section-label">Menu Kreator</div>
            <?php foreach ($navItems as $href => $item): ?>
                <?php
                $isActive = ($activePage === $href) || ($activePage === 'cashout.php' && $href === 'dukungan_masuk.php');
                ?>
                <a href="<?= h($href) ?>" class="drawer-link<?= $isActive ? ' active' : '' ?>">
                    <span class="drawer-link-icon"><?= $item['icon'] ?></span>
                    <span><?= h($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="drawer-footer">
            <a href="dashboard.php?logout=1" class="drawer-logout-btn" title="Keluar ke Halaman Login">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                    <polyline points="16 17 21 12 16 7"/>
                    <line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
                <span>Keluar (Logout)</span>
            </a>
        </div>
    </aside>

    <header class="app-topbar">
        <div class="app-topbar-left">
            <button type="button" id="drawerToggleBtn" class="drawer-toggle-btn" aria-label="Buka atau tutup menu" aria-controls="appDrawer" aria-expanded="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="3" y1="6" x2="21" y2="6"/>
                    <line x1="3" y1="12" x2="21" y2="12"/>
                    <line x1="3" y1="18" x2="21" y2="18"/>
                </svg>
            </button>
            <span class="app-topbar-title"><?= h($activePageTitle) ?></span>
        </div>

        <div class="app-topbar-right">
            <button type="button" id="themeToggleBtn" class="theme-toggle-btn" aria-label="Ganti tema terang atau gelap" title="Ganti Tema (Terang / Gelap)">
                <svg class="theme-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="5"/>
                    <line x1="12" y1="1" x2="12" y2="3"/>
                    <line x1="12" y1="21" x2="12" y2="23"/>
                    <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/>
                    <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
                    <line x1="1" y1="12" x2="3" y2="12"/>
                    <line x1="21" y1="12" x2="23" y2="12"/>
                    <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
                    <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
                </svg>
                <svg class="theme-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                </svg>
                <span class="theme-toggle-label">Gelap</span>
            </button>
            <span class="app-nav-tier">Tier <?= $tier ?></span>
            <a href="dashboard.php" class="app-nav-avatar" title="<?= h($user['name']) ?>">
                <img src="<?= h($avatarSrc) ?>" alt="<?= h($user['name']) ?>" width="38" height="38">
            </a>
        </div>
    </header>

    <script>
    (function () {
        if (window.__appDrawerInit) {
            return;
        }
        window.__appDrawerInit = true;

        var STORAGE_KEY = 'sapakreator_drawer_collapsed';
        var toggleBtn = document.getElementById('drawerToggleBtn');
        var closeBtn = document.getElementById('drawerCloseBtn');
        var backdrop = document.getElementById('appDrawerBackdrop');
        var body = document.body;

        function isDesktop() {
            return window.innerWidth >= 1024;
        }

        function syncAria() {
            if (!toggleBtn) {
                return;
            }
            var expanded = isDesktop()
                ? !body.classList.contains('drawer-collapsed')
                : body.classList.contains('drawer-open');
            toggleBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }

        try {
            if (isDesktop() && sessionStorage.getItem(STORAGE_KEY) === '1') {
                body.classList.add('drawer-collapsed');
            }
        } catch (e) {}
        syncAria();

        if (window.requestAnimationFrame) {
            window.requestAnimationFrame(function () {
                window.requestAnimationFrame(function () {
                    body.classList.add('drawer-ready');
                });
            });
        } else {
            body.classList.add('drawer-ready');
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                if (isDesktop()) {
                    var collapsed = body.classList.toggle('drawer-collapsed');
                    try {
                        sessionStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
                    } catch (e) {}
                } else {
                    body.classList.toggle('drawer-open');
                }
                syncAria();
            });
        }

        function closeDrawer() {
            if (isDesktop()) {
                body.classList.add('drawer-collapsed');
                try {
                    sessionStorage.setItem(STORAGE_KEY, '1');
                } catch (e) {}
            } else {
                body.classList.remove('drawer-open');
            }
            syncAria();
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', closeDrawer);
        }

        if (backdrop) {
            backdrop.addEventListener('click', function () {
                body.classList.remove('drawer-open');
                syncAria();
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !isDesktop() && body.classList.contains('drawer-open')) {
                body.classList.remove('drawer-open');
                syncAria();
            }
        });

        window.addEventListener('resize', function () {
            if (isDesktop()) {
                body.classList.remove('drawer-open');
            }
            syncAria();
        });
    })();

    (function () {
        if (window.__sapakreatorThemeInit) {
            return;
        }
        window.__sapakreatorThemeInit = true;

        var THEME_KEY = 'sapakreator_theme';
        var root = document.documentElement;
        var btn = document.getElementById('themeToggleBtn');

        function applyTheme(theme) {
            var isDark = theme === 'dark';
            if (isDark) {
                root.setAttribute('data-theme', 'dark');
            } else {
                root.removeAttribute('data-theme');
            }
            if (btn) {
                var label = btn.querySelector('.theme-toggle-label');
                if (label) {
                    label.textContent = isDark ? 'Terang' : 'Gelap';
                }
                btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
                btn.setAttribute('title', isDark ? 'Ubah ke Tema Terang' : 'Ubah ke Tema Gelap');
            }
        }

        var savedTheme = 'light';
        try {
            var stored = localStorage.getItem(THEME_KEY);
            if (stored === 'dark' || stored === 'light') {
                savedTheme = stored;
            }
        } catch (e) {}

        applyTheme(savedTheme);

        if (btn) {
            btn.addEventListener('click', function () {
                var nextTheme = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                try {
                    localStorage.setItem(THEME_KEY, nextTheme);
                } catch (e) {}
                applyTheme(nextTheme);
            });
        }
    })();
    </script>
    <?php
}