<?php
declare(strict_types=1);

/**
 * api/bootstrap.php
 * Letakkan di folder: panasonic-v3-ready/api/bootstrap.php
 */

$GLOBALS['CFG'] = require __DIR__ . '/../config.php';
date_default_timezone_set($GLOBALS['CFG']['timezone'] ?? 'Asia/Jakarta');

function cfg(string $k, $d = null) { return $GLOBALS['CFG'][$k] ?? $d; }

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $msg, int $code = 400): void
{
    json_out(['success' => false, 'message' => $msg], $code);
}

/**
 * Membuat koneksi PDO. MELEMPAR exception jika gagal.
 * Dipakai oleh halaman HTML (mis. SUMMARY.php) yang ingin menangkap
 * error sendiri lewat try/catch.
 */
function db_or_throw(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    if (!empty($GLOBALS['CFG']['db_dsn'])) {                 // hanya untuk uji (SQLite)
        $conn = new PDO($GLOBALS['CFG']['db_dsn']);
    } else {
        $dsn = 'mysql:host=' . cfg('db_host', '127.0.0.1')
             . ';port=' . cfg('db_port', 3306)
             . ';dbname=' . cfg('db_name')
             . ';charset=utf8mb4';
        $conn = new PDO($dsn, (string)cfg('db_user'), (string)cfg('db_pass'));
    }

    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    $pdo = $conn;
    return $pdo;
}

/**
 * Untuk endpoint API (JSON). Jika gagal, mengirim JSON error lalu exit.
 * Alasan asli selalu masuk error_log. Tambahkan 'debug' => true di config.php
 * untuk menampilkan alasan asli di respons (hanya saat pengembangan).
 */
function db(): PDO
{
    try {
        return db_or_throw();
    } catch (Throwable $e) {
        error_log('DB ERROR: ' . $e->getMessage());
        $msg = 'Database tidak bisa dibuka. Periksa config.php dan pastikan tabel sudah dibuat.';
        if (cfg('debug', false)) {
            $msg .= ' [' . $e->getMessage() . ']';
        }
        fail($msg, 500);
    }
}

function valid_date(?string $s): bool
{
    if ($s === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    return checkdate((int)substr($s, 5, 2), (int)substr($s, 8, 2), (int)substr($s, 0, 4));
}

// Baris transaksi untuk dashboard = event KELUAR yang belum dibatalkan.
function record_select(): string
{
    return "SELECT id, recorded_at, 1 AS quantity, 'KARUNG' AS unit, item_type, 'completed' AS status, '' AS pic, source_name, epc
            FROM urea_events WHERE kind = 'OUT' AND cancelled = 0";
}

function normalize_rows(array $rows): array
{
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['quantity'] = (int)$r['quantity'];
    }
    return $rows;
}