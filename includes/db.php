<?php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'sapakreator_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Mengembalikan instance koneksi PDO tunggal (singleton).
 * Jika gagal terhubung, detail dicatat ke error_log dan browser menerima pesan ramah.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 3,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        error_log('[SapaKreator DB Connection Error] ' . $e->getMessage());

        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: text/html; charset=UTF-8');
        }

        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<title>Koneksi Database Bermasalah — SapaKreator</title>'
            . '<style>'
            . 'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;'
            . 'font-family:"Plus Jakarta Sans","Segoe UI",system-ui,sans-serif;background:#f8fafc;color:#0f172a;}'
            . '.box{max-width:520px;background:#ffffff;border:1px solid #e2e8f0;border-radius:20px;padding:28px 30px;'
            . 'box-shadow:0 20px 45px rgba(15,23,42,0.08);}'
            . '.badge{display:inline-block;padding:5px 12px;border-radius:999px;background:#fef3c7;color:#92400e;'
            . 'font-size:12px;font-weight:700;margin-bottom:12px;}'
            . 'h1{margin:0 0 10px;font-size:21px;color:#0b1526;}'
            . 'p{margin:0 0 12px;font-size:14px;line-height:1.6;color:#475569;}'
            . 'code{background:#f1f5f9;padding:2px 6px;border-radius:6px;font-size:13px;color:#0f172a;}'
            . '</style></head><body><div class="box">'
            . '<span class="badge">Database Belum Terhubung</span>'
            . '<h1>Koneksi ke Database Gagal</h1>'
            . '<p><strong>Pastikan MySQL di XAMPP Control Panel sudah Start dan database sudah di-import.</strong></p>'
            . '<p>Buka <code>http://localhost/phpmyadmin</code>, pilih tab <strong>Import</strong>, lalu unggah file '
            . '<code>database/sapakreator_db.sql</code>.</p>'
            . '</div></body></html>';
        exit;
    }
}
