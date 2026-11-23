<?php
/**
 * PANASONIC / UREA ANALYTICS
 * Dedicated UREA area page.
 * Charts use grouped material columns and a stepped total-output line.
 * Data is loaded from api/urea_data.php and synced MySQL transactions.
 * This page is self-contained for easy deployment on the LAN server.
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');
session_start();
date_default_timezone_set('Asia/Jakarta');
function ureaMasterEsc($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
if (empty($_SESSION['urea_master_csrf'])) $_SESSION['urea_master_csrf'] = bin2hex(random_bytes(24));
$path = __DIR__ . '/urea_master_products.json';
$error = ''; $success = '';
function loadProducts(string $path): array {
    if (!is_file($path)) return [];
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : [];
}
// Read-only master catalog endpoint for the Windows RFID application.
// Set UREA_MASTER_API_KEY in the PHP server environment; never put it in a public URL.
if (($_GET['urea_products'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $expected = (string)getenv('UREA_MASTER_API_KEY');
    $provided = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
    if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
        http_response_code(401);
        echo json_encode(['success'=>false, 'message'=>'Unauthorized']);
        exit;
    }
    $list = [];
    foreach (loadProducts($path) as $p) {
        $name = trim((string)($p['name'] ?? ''));
        if ($name !== '') $list[] = ['code'=>(string)($p['code'] ?? ''), 'name'=>$name];
    }
    echo json_encode(['success'=>true, 'products'=>$list], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
// Delete a product from the master JSON only; transaction history is untouched.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'delete_product') {
    $deleteCode = trim((string)($_POST['delete_code'] ?? ''));
    if (!hash_equals($_SESSION['urea_master_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $_SESSION['urea_master_error'] = 'Sesi formulir tidak valid. Muat ulang halaman.';
    } elseif ($deleteCode === '') {
        $_SESSION['urea_master_error'] = 'Kode produk tidak valid.';
    } else {
        $fp = @fopen($path, 'c+');
        if (!$fp || !flock($fp, LOCK_EX)) {
            $_SESSION['urea_master_error'] = 'Penyimpanan tidak bisa diakses. Periksa izin tulis folder.';
        } else {
            rewind($fp);
            $existing = stream_get_contents($fp);
            $items = json_decode($existing ?: '[]', true);
            if (!is_array($items)) {
                $_SESSION['urea_master_error'] = 'File data tidak valid; penghapusan dibatalkan.';
            } else {
                $filtered = [];
                $removed = false;
                foreach ($items as $item) {
                    if (!$removed && is_array($item) && (string)($item['code'] ?? '') === $deleteCode) {
                        $removed = true;
                        continue;
                    }
                    $filtered[] = $item;
                }
                if (!$removed) {
                    $_SESSION['urea_master_error'] = 'Produk tidak ditemukan.';
                } else {
                    $json = json_encode($filtered, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                    rewind($fp);
                    if ($json === false || !ftruncate($fp, 0) || fwrite($fp, $json) !== strlen($json) || !fflush($fp)) {
                        $_SESSION['urea_master_error'] = 'Gagal menghapus produk.';
                    } else {
                        $_SESSION['urea_master_success'] = 'Produk berhasil dihapus dari Master UREA.';
                    }
                }
            }
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#urea-master');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'delete_product') {
    $code = trim((string)($_POST['code'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $standardRaw = '0';
    $unit = 'PCS';
    if (!hash_equals($_SESSION['urea_master_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman.';
    } elseif ($code === '' || $name === '' || $standardRaw === '' || $unit === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (strlen($code) > 60 || strlen($name) > 200 || strlen($unit) > 30) {
        $error = 'Panjang teks melebihi batas.';
    } elseif (!is_numeric($standardRaw) || !is_finite((float)$standardRaw) || (float)$standardRaw < 0) {
        $error = 'Standard harus berupa angka nol atau lebih.';
    } else {
        $fp = @fopen($path, 'c+');
        if (!$fp || !flock($fp, LOCK_EX)) {
            $error = 'Penyimpanan tidak bisa diakses. Periksa izin tulis folder.';
        } else {
            rewind($fp);
            $existing = stream_get_contents($fp);
            $products = json_decode($existing ?: '[]', true);
            if (!is_array($products)) {
                $error = 'File data tidak valid; penyimpanan dibatalkan.';
            } else {
                foreach ($products as $product) {
                    if (strcasecmp((string)($product['code'] ?? ''), $code) === 0) {
                        $error = 'Kode produk sudah terdaftar.';
                        break;
                    }
                }
                if ($error === '') {
                    $products[] = ['code'=>$code, 'name'=>$name, 'standard'=>(float)$standardRaw, 'unit'=>$unit, 'created_at'=>date('Y-m-d H:i:s')];
                    $json = json_encode($products, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                    rewind($fp);
                    if ($json === false || !ftruncate($fp, 0) || fwrite($fp, $json) !== strlen($json) || !fflush($fp)) {
                        $error = 'Gagal menyimpan produk.';
                    } else {
                        $_SESSION['urea_master_success'] = 'Produk baru berhasil ditambahkan.';
                    }
                }
            }
            flock($fp, LOCK_UN); fclose($fp);
        }
        if ($error === '' && isset($_SESSION['urea_master_success'])) {
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#urea-master'); exit;
        }
    }
}
$success = (string)($_SESSION['urea_master_success'] ?? '');
unset($_SESSION['urea_master_success']);
if (isset($_SESSION['urea_master_error'])) { $error = (string)$_SESSION['urea_master_error']; unset($_SESSION['urea_master_error']); }
$products = loadProducts($path);

function ureaEsc($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$historyStart = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('-29 days')->format('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0056a6">
<meta name="description" content="Panasonic UREA Material Control">
<title>UREA Material Control — Panasonic</title>
<style>

:root {
    color-scheme: light;
    --blue: #0056a6;
    --blue-dark: #073b75;
    --blue-ink: #112d4b;
    --blue-light: #eaf4ff;
    --blue-bright: #1688e8;
    --muted: #71869e;
    --line: #dbe7f3;
    --surface: #ffffff;
    --bg: #f5faff;
    --green: #18855c;
    --amber: #f1b847;
    --danger: #c8434c;
    --shadow: 0 16px 50px rgba(8,58,105,.075);
    --radius: 20px;
}
* {
    box-sizing: border-box;
}
html {
    scroll-behavior: smooth;
}
body {
    margin: 0;
    min-height: 100vh;
    background: linear-gradient(135deg, #ffffff 0%, #f5faff 54%, #eaf4ff 100%);
    color: var(--blue-ink);
    font: 14px/1.5 Inter, "Segoe UI", Arial, sans-serif;
}
body:before {
    content: '';
    position: fixed;
    inset: 0;
    z-index: -1;
    background-image: linear-gradient(#075da50a 1px,transparent 1px),linear-gradient(90deg,#075da50a 1px,transparent 1px);
    background-size: 35px 35px;
    pointer-events: none;
}
button,input,select {
    font: inherit;
}
button {
    cursor: pointer;
}
a {
    color: inherit;
    text-decoration: none;
}
button:focus-visible,input:focus-visible,select:focus-visible,a:focus-visible {
    outline: 3px solid #4ba4f6;
    outline-offset: 3px;
}
[hidden] {
    display: none !important;
}
.shell {
    max-width: 1680px;
    margin: auto;
    padding: 0 30px 50px;
}
.connection {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 11px;
    font-weight: 800;
    color: #8b671c;
}
.connection-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #f1b847;
    box-shadow: 0 0 0 5px #f1b84723;
}
.connection.online {
    color: #18855c;
}
.connection.online .connection-dot {
    background: #18855c;
    box-shadow: 0 0 0 5px #18855c22;
}
.connection.offline {
    color: #b83f4b;
}
.connection.offline .connection-dot {
    background: #d34a56;
    box-shadow: 0 0 0 5px #d34a5622;
}
.btn {
    border: 1px solid #c9dced;
    background: #fff;
    color: var(--blue-dark);
    padding: 10px 14px;
    border-radius: 11px;
    font-weight: 750;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    white-space: nowrap;
    transition: background .2s,transform .2s,box-shadow .2s,border-color .2s;
}
.btn:hover {
    transform: translateY(-2px);
    border-color: #8ec4f1;
    box-shadow: 0 8px 24px #0056a620;
}
.btn:active {
    transform: translateY(0);
}
.btn.primary {
    background: var(--blue);
    border-color: var(--blue);
    color: white;
}
.btn.primary:hover {
    background: #004887;
}
.btn.ghost {
    border-color: #dce8f2;
    background: #f7fbff;
}
.btn.icon {
    min-width: 42px;
    padding: 10px;
}
.btn svg {
    width: 17px;
    height: 17px;
    flex: none;
}
.hero {
    position: relative;
    isolation: isolate;
    min-height: 195px;
    margin: 25px 0 20px;
    border-radius: 23px;
    overflow: hidden;
    color: #fff;
    background:
    linear-gradient(105deg,rgba(0, 65, 145, 0.88),rgba(10, 54, 94, 0.78),rgba(18, 39, 60, 0.82)),url("urea-warehouse.jpeg");

    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    box-shadow: 0 20px 55px #063c732b;
    display: flex;
    align-items: center;
}
.hero:before {
    content: '';
    position: absolute;
    inset: 0;
    background:
        linear-gradient(116deg,
            transparent 0%,
            rgba(255,255,255,.035) 20%,
            rgba(255,255,255,.15) 34%,
            rgba(255,255,255,.035) 43%,
            transparent 58%),
        repeating-linear-gradient(120deg,transparent 0 25px,#ffffff08 25px 26px);
    pointer-events: none;
    border-radius: inherit;
}
.hero:after {
    content: '';
    position: absolute;
    width: 460px;
    height: 460px;
    border: 1px solid rgba(207,237,255,.24);
    border-radius: 50%;
    top: -325px;
    right: -50px;
    box-shadow:
        0 0 38px rgba(94,190,255,.10),
        inset 0 0 26px rgba(94,190,255,.06);
    pointer-events: none;
}
.hero-copy {
    position: relative;
    z-index: 4;
    padding: 29px 36px;
    max-width: 65%;
}
.hero-kicker {
    color: #c4e3ff;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .17em;
}
.hero h1 {
    margin: 8px 0;
    font-size: clamp(30px,3vw,46px);
    letter-spacing: -.05em;
    line-height: 1.1;
}
.hero p {
    color: #c6e0f5;
    font-size: 13px;
    margin: 0;
    max-width: 510px;
}
.hero-art {
    position: absolute;
    width: min(48%,610px);
    right: 0;
    bottom: -10px;
    top: 0;
    pointer-events: none;
    overflow: hidden;
    opacity: .55;
    filter: drop-shadow(0 0 10px #a2d8ff45);
}
.hero-art svg {
    position: absolute;
    width: 100%;
    height: 100%;
    inset: 0;
}
.operator-group {
    animation: trolley-travel 9s ease-in-out infinite alternate;
    transform-origin: center;
}
.operator-body {
    animation: operator-step 1.8s ease-in-out infinite;
    transform-origin: 275px 120px;
}
.operator-wheel {
    animation: wheel-roll 3s linear infinite;
    transform-box: fill-box;
    transform-origin: center;
}
.hero-track {
    animation: track-flow 6s linear infinite;
}
.hero-glow {
    animation: hero-pulse 5s ease-in-out infinite;
}
@keyframes trolley-travel {
    0% { transform: translateX(-26px); }
    100% { transform: translateX(22px); }
}
@keyframes operator-step {
    0%,100% { transform: translateY(0); }
    50% { transform: translateY(-3px); }
}
@keyframes wheel-roll {
    to { transform: rotate(360deg); }
}
@keyframes track-flow {
    to { stroke-dashoffset: -72; }
}
@keyframes hero-pulse {
    0%,100% { opacity: .22; }
    50% { opacity: .58; }
}
.section {
    border: 1px solid var(--line);
    background: var(--surface);
    box-shadow: var(--shadow);
    border-radius: var(--radius);
    margin-bottom: 18px;
    overflow: hidden;
}
.chart-section {
    min-height: 550px;
}
.section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 23px 26px 12px;
}
.section-kicker {
    font-size: 10px;
    color: var(--blue);
    letter-spacing: .17em;
    font-weight: 900;
}
.section-title {
    margin: 5px 0 0;
    font-size: clamp(18px,2vw,23px);
    letter-spacing: -.03em;
}
.section-subtitle {
    color: var(--muted);
    font-size: 12px;
    margin: 5px 0 0;
}
.chart-actions {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}
.live-pill {
    background: #e8f8f0;
    color: #18784e;
    font-weight: 850;
    font-size: 10px;
    padding: 9px 12px;
    border-radius: 99px;
    display: inline-flex;
    gap: 7px;
    align-items: center;
}
.live-pill:before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #20a467;
    box-shadow: 0 0 0 4px #20a46720;
    animation: live-breath 2s infinite;
}
@keyframes live-breath {
    50% { box-shadow: 0 0 0 7px #20a4670b; }
}
.chart-stage {
    position: relative;
    min-height: 390px;
    position: relative;
    margin: 10px 22px 0;
    border-radius: 14px;
    background: linear-gradient(180deg,#fbfdff,#ffffff);
    border: 1px solid #e8eff7;
    overflow: hidden;
}
.chart-stage svg {
    width: 100%;
    height: 390px;
    display: block;
}
.chart-tooltip {
    position: absolute;
    z-index: 4;
    pointer-events: auto;
    background: #082b4ef5;
    color: white;
    padding: 10px 13px;
    border-radius: 10px;
    font-size: 12px;
    width: max-content;
    max-width: 280px;
    max-height: 250px;
    overflow: auto;
    box-shadow: 0 12px 30px #0002;
    white-space: pre-line;
    line-height: 1.55;
    scrollbar-width: thin;
}
.chart-foot {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
    padding: 17px 26px 23px;
    color: var(--muted);
    font-size: 11px;
}
.chart-legend {
    display: flex;
    align-items: center;
    gap: 8px;
}
.chart-legend i {
    width: 12px;
    height: 4px;
    border-radius: 99px;
    background: #1688e8;
}
.section:fullscreen {
    border: none;
    border-radius: 0;
    display: flex;
    flex-direction: column;
    background: #fff;
}
.section:fullscreen .chart-stage {
    position: relative;
    flex: 1;
    min-height: 0;
}
.section:fullscreen .chart-stage svg {
    height: 100%;
}
.section:fullscreen .section-head {
    padding: 25px 35px;
}
.section:fullscreen .chart-foot {
    padding: 16px 35px;
}
.action-strip {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 18px 21px;
}
.action-caption {
    flex: 1;
    min-width: 220px;
}
.action-caption strong {
    font-size: 14px;
    display: block;
}
.action-caption small {
    color: var(--muted);
}
.drawer {
    display: none;
    padding: 0 24px 24px;
    animation: drawer-enter .25s ease-out;
}
.drawer.open {
    display: block;
}
@keyframes drawer-enter {
    from { opacity: 0; transform: translateY(-7px); }
    to { opacity: 1; transform: translateY(0); }
}
.drawer-title {
    font-size: 15px;
    font-weight: 850;
    margin: 3px 0 17px;
}
.filter-grid {
    display: grid;
    grid-template-columns: 1.5fr 1fr 1fr 1fr;
    gap: 15px;
    align-items: end;
}
.field {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 0;
}
.field label {
    font-size: 11px;
    font-weight: 850;
    color: #58718b;
}
.field input,.field select {
    background: #fbfdff;
    border: 1px solid #cfdfea;
    border-radius: 11px;
    min-height: 44px;
    padding: 11px 12px;
    color: #153956;
    width: 100%;
}
.field small {
    color: var(--muted);
    font-size: 10px;
}
.combo {
    position: relative;
}
.combo-control {
    display: flex;
    gap: 6px;
    align-items: center;
}
.combo-control input {
    flex: 1;
}
.combo-toggle {
    min-width: 42px;
    min-height: 44px;
    background: #eef7ff;
    color: var(--blue);
    border: 1px solid #cfdfea;
    border-radius: 11px;
}
.combo-options {
    position: absolute;
    left: 0;
    right: 0;
    top: calc(100% + 4px);
    z-index: 25;
    border: 1px solid #d2e2ef;
    background: #fff;
    border-radius: 12px;
    max-height: 205px;
    overflow-y: auto;
    box-shadow: 0 15px 32px #073b7526;
    padding: 5px;
}
.combo-options button {
    display: block;
    border: 0;
    background: #fff;
    width: 100%;
    text-align: left;
    padding: 10px 11px;
    border-radius: 7px;
    color: #2b4a67;
}
.combo-options button:hover,.combo-options button.active {
    background: #eaf4ff;
    color: #0056a6;
}
.filter-actions {
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    margin-top: 19px;
}
.detail-stage {
    margin-top: 18px;
    border: 1px solid #e5eef6;
    border-radius: 14px;
    overflow: hidden;
    background: #fbfdff;
}
.detail-stage svg {
    width: 100%;
    height: 300px;
    display: block;
}
.detail-caption {
    padding: 10px 14px;
    color: var(--muted);
    font-size: 11px;
    border-top: 1px solid #e5eef6;
}
.history-date-toolbar {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 10px;
    margin: 0 0 12px;
}
.history-date-toolbar label {
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 12px;
    font-weight: 700;
    color: #375878;
}
.history-date-toolbar input[type="date"] {
    min-width: 170px;
    padding: 10px 12px;
    border: 1px solid #cbddec;
    border-radius: 10px;
    background: #fff;
    color: #173b60;
}
.history-date-toolbar .btn {
    min-height: 42px;
}
.history-tools {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 14px;
}
.history-tools input {
    flex: 1;
    min-width: 210px;
    max-width: 430px;
}
.history-scroll {
    max-height: 540px;
    overflow: auto;
    border: 1px solid #e2edf6;
    border-radius: 12px;
}

.history-trend-panel {
    margin: 0 0 14px;
    padding: 16px 16px 12px;
    border: 1px solid #dce9f6;
    border-radius: 14px;
    background: linear-gradient(180deg,#ffffff,#fbfdff);
    box-shadow: 0 8px 24px rgba(8,58,105,.045);
}
.history-trend-head {
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:8px;
}
.history-trend-head h4 {
    margin:0;
    color:#173b60;
    font-size:16px;
    font-weight:800;
    letter-spacing:-.025em;
}
.history-trend-meta {
    margin-top:3px;
    color:#7a91a8;
    font-size:11px;
}
.history-trend-stage {
    position:relative;
    min-height:260px;
    overflow-x:auto;
    border:1px solid #e6eef7;
    border-radius:11px;
    background:
      linear-gradient(#f8fbff 1px,transparent 1px),
      linear-gradient(90deg,#f8fbff 1px,transparent 1px),
      #fff;
    background-size:32px 32px;
}
.history-trend-stage svg {
    display:block;
    width:100%;
    min-width:760px;
    height:340px;
    overflow:visible;
}
.history-trend-legend {
    display:flex;
    flex-wrap:wrap;
    gap:7px;
    padding:12px 2px 2px;
}
.history-trend-legend button {
    display:inline-flex;
    align-items:center;
    gap:7px;
    max-width:240px;
    padding:6px 9px;
    border:1px solid #dbe7f3;
    border-radius:8px;
    background:#fff;
    color:#486681;
    font-size:11px;
    font-weight:650;
    cursor:pointer;
}
.history-trend-legend button[aria-pressed="false"] { opacity:.42; background:#f3f6fa; }
.history-trend-legend i { width:17px; height:3px; border-radius:99px; flex:0 0 auto; }
.history-trend-legend span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.history-trend-foot {
    display:flex;
    align-items:center;
    justify-content:space-between;
    flex-wrap:wrap;
    gap:8px;
    padding-top:9px;
    color:#8095aa;
    font-size:10px;
}
.history-trend-empty {
    padding:70px 15px;
    text-align:center;
    color:#7c92a9;
    font-size:13px;
}
@media(max-width:700px) {
    .history-trend-panel { padding:12px; }
    .history-trend-stage svg { height:300px; }
}
.history-table {
    width: 100%;
    min-width: 800px;
    border-collapse: collapse;
    font-size: 12px;
}
.history-table th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: #eaf4ff;
    color: #4b6c8b;
    text-align: left;
    padding: 12px;
    white-space: nowrap;
    font-size: 10px;
    letter-spacing: .08em;
    text-transform: uppercase;
}
.history-table td {
    padding: 12px;
    border-bottom: 1px solid #edf3f8;
    color: #355571;
}
.history-table tbody tr:hover {
    background: #f4faff;
}
.history-table td.material {
    color: #174a78;
    font-weight: 850;
}
.history-table td.qty {
    font-weight: 900;
}
.history-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 12px;
    color: var(--muted);
    font-size: 11px;
}
.history-pagination {
    display: flex;
    gap: 8px;
}
.notice {
    padding: 13px 16px;
    margin: 0 22px 12px;
    background: #f0f7ff;
    border: 1px solid #d9eafa;
    border-radius: 11px;
    color: #54718d;
    font-size: 12px;
}
.notice.error {
    background: #fff2f2;
    color: #a5424b;
    border-color: #f0ced1;
}
.empty {
    color: #8296a9;
    text-align: center;
    padding: 32px 12px;
}
.footer {
    color: #8599ac;
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    font-size: 11px;
    padding: 16px 0;
}
@media (max-width: 1000px) {
    .filter-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
    .hero-art { width: 55%; }
}
@media (max-width: 700px) {
    .shell { padding: 0 12px 28px; }
    .hero { margin: 13px 0; min-height: 172px; }
    .hero-copy { padding: 24px 20px; max-width: 85%; }
    .hero-art { opacity: .22; width: 100%; }
    .section-head { padding: 17px 15px 12px; flex-wrap: wrap; }
    .chart-stage {
    position: relative; margin: 9px 10px; }
    .chart-stage svg { height: 315px; }
    .chart-section { min-height: 450px; }
    .chart-foot { padding: 10px 15px 16px; }
    .filter-grid { grid-template-columns: 1fr; }
    .drawer { padding: 0 13px 16px; }
    .action-strip { padding: 15px; }
    .notice { margin: 0 10px 10px; }
}
@media (prefers-reduced-motion: reduce) {
    *,*:before,*:after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}

::selection {
    background: #c7e8ff;
    color: #073b75;
}
button:disabled {
    cursor: not-allowed;
    opacity: .52;
    transform: none !important;
    box-shadow: none !important;
}
input::placeholder {
    color: #96aabd;
    opacity: 1;
}
input[type="search"]::-webkit-search-cancel-button {
    cursor: pointer;
}
input[type="date"] {
    min-width: 0;
    color-scheme: light;
}
input[type="date"]::-webkit-calendar-picker-indicator {
    cursor: pointer;
    opacity: .7;
}
input[type="date"]:hover::-webkit-calendar-picker-indicator {
    opacity: 1;
}
input[type="search"]:focus,
input[type="date"]:focus,
select:focus {
    background: #ffffff;
    border-color: #429ae3;
    box-shadow: 0 0 0 4px #429ae315;
}
select {
    cursor: pointer;
}
.hero-kicker {
    display: inline-flex;
    align-items: center;
    gap: 10px;
}
.hero-kicker:before {
    content: '';
    display: inline-block;
    width: 20px;
    height: 3px;
    border-radius: 4px;
    background: #88c8f9;
}
.hero-copy {
    text-shadow: 0 2px 15px #031d3c20;
}
.hero-art {
    transform: translateZ(0);
    will-change: opacity;
}
.hero-art:before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg,#073b75 0%,transparent 38%);
    z-index: 2;
}
.hero-art:after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(0deg,#061e3c 0%,transparent 24%);
    z-index: 3;
}
.hero-track {
    stroke-linecap: round;
}
.chart-section {
    transition: box-shadow .25s ease;
}
.chart-section:hover {
    box-shadow: 0 20px 56px #064b8c15;
}
.chart-actions .btn {
    min-height: 40px;
}
.chart-stage:before {
    content: '';
    position: absolute;
    inset: 0;
    pointer-events: none;
    background-image: radial-gradient(#a6c9e629 .65px,transparent .65px);
    background-size: 18px 18px;
    opacity: .35;
}
.chart-stage svg {
    position: relative;
    z-index: 1;
}
.chart-stage svg circle {
    transition: r .18s ease,stroke-width .18s ease;
}
.chart-stage svg circle:hover {
    stroke-width: 4;
}
.chart-stage svg circle:focus {
    outline: none;
    stroke: #efb83e;
    stroke-width: 4;
}
.chart-legend {
    font-variant-numeric: tabular-nums;
}
.chart-foot {
    border-top: 1px solid #edf3f9;
    margin-top: 16px;
}
.chart-section:fullscreen {
    height: 100vh;
    width: 100vw;
}
.chart-section:fullscreen .chart-stage {
    position: relative;
    margin: 0 30px;
}
.chart-section:fullscreen .chart-stage svg {
    min-height: 0;
}
.action-strip .btn {
    min-height: 44px;
}
.action-caption small {
    display: block;
    margin-top: 3px;
}
.drawer {
    border-top: 1px solid #e7eff7;
    padding-top: 20px;
}
.drawer-title {
    display: flex;
    align-items: center;
    gap: 9px;
}
.drawer-title:before {
    content: '';
    width: 4px;
    height: 18px;
    border-radius: 4px;
    background: var(--blue-bright);
}
.combo-options {
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: #a3c5e2 transparent;
}
.combo-options::-webkit-scrollbar {
    width: 7px;
}
.combo-options::-webkit-scrollbar-thumb {
    background: #a3c5e2;
    border-radius: 8px;
}
.combo-options button {
    overflow-wrap: anywhere;
}
.combo-options button:focus-visible {
    outline-offset: -2px;
}
.detail-stage {
    animation: chart-reveal .3s ease;
}
@keyframes chart-reveal {
    from { opacity: .2; transform: translateY(5px); }
    to { opacity: 1; transform: translateY(0); }
}
.history-scroll {
    scrollbar-width: thin;
    scrollbar-color: #b2cee6 transparent;
    overscroll-behavior: contain;
}
.history-table tbody tr {
    transition: background .15s ease;
}
.history-table tbody tr:last-child td {
    border-bottom: none;
}
.history-table td {
    font-variant-numeric: tabular-nums;
}
.history-table td:nth-child(1) {
    white-space: nowrap;
}
.history-table td:nth-child(3) {
    white-space: nowrap;
}
.history-table td:nth-child(5) {
    white-space: nowrap;
}
.history-table td:nth-child(6) {
    color: #71869e;
}
.history-pagination .btn {
    padding: 8px 11px;
    font-size: 11px;
}
.history-footer {
    flex-wrap: wrap;
}
.notice {
    line-height: 1.65;
}
.connection {
    white-space: nowrap;
}
@media (min-width: 1500px) {
    .chart-stage svg {
        height: 450px;
    }
    .chart-section {
        min-height: 615px;
    }
    .hero {
        min-height: 215px;
    }
}
@media (max-width: 1150px) {
    .section-head {
        align-items: flex-start;
    }
    .chart-actions {
        justify-content: flex-end;
    }
    .hero-copy {
        max-width: 70%;
    }
}
@media (max-width: 850px) {
    .hero-copy {
        max-width: 78%;
    }
    .action-caption {
        flex-basis: 100%;
    }
    .history-tools input {
        max-width: none;
    }
}
@media (max-width: 520px) {
    .hero h1 {
        font-size: 29px;
    }
    .hero-kicker {
        font-size: 9px;
        letter-spacing: .1em;
    }
    .hero p {
        font-size: 11px;
    }
    .section-title {
        font-size: 19px;
    }
    .section-subtitle {
        font-size: 11px;
    }
    .chart-actions {
        width: 100%;
        justify-content: space-between;
    }
    .chart-actions .btn {
        font-size: 11px;
    }
    .chart-stage svg {
        height: 280px;
    }
    .chart-foot {
        font-size: 10px;
    }
    .history-pagination {
        width: 100%;
    }
    .history-pagination .btn {
        flex: 1;
    }
}
@media print {
    .topbar,.action-strip,.chart-actions,.footer {
        display: none !important;
    }
    .shell {
        max-width: none;
        padding: 0;
    }
    .section {
        box-shadow: none;
        break-inside: avoid;
    }
    .hero-art {
        opacity: .18;
    }
    .drawer.open {
        display: block;
    }
}
@media (prefers-reduced-motion: reduce) {
    .brand-symbol:after,
    .hero-track,
    .hero-glow,
    .operator-group,
    .operator-body,
    .operator-wheel {
        animation: none !important;
    }
}


/* ================================================================
   UREA / CINEMATIC 3D MATERIAL HANDLING HERO
   Fully self-contained canvas scene: no CDN, WebGL or model downloads.
   Platform trolley reference: flat steel deck, upright twin-rail handle,
   four small swivel casters. The operator PUSHES from behind the handle.
   ================================================================ */
.hero {
    min-height: 292px;
    background:
        radial-gradient(ellipse at 18% 0%, rgba(116,202,255,.20), transparent 34%),
        radial-gradient(ellipse at 75% 62%, rgba(34,133,214,.42), transparent 42%),
        linear-gradient(108deg, #125493 0%, #082e5c 57%, #061f3f 100%);
    border: 1px solid rgba(174,221,255,.22);
    box-shadow:
        0 20px 55px rgba(6,60,115,.20),
        inset 0 1px 0 rgba(255,255,255,.26),
        inset 0 -2px 0 rgba(0,12,36,.18);
}
.hero-copy { max-width: 100%; padding-bottom: 24px; }
.hero-back {
    position:absolute; z-index:9; left:36px; bottom:19px;
    display:inline-flex; align-items:center; gap:9px;
    padding:7px 12px; border:1px solid rgba(189,226,255,.48);
    border-radius:9px; background:rgba(4,37,75,.44);
    color:#e6f5ff; font-weight:750; font-size:11px;
    box-shadow:0 5px 16px rgba(0,0,0,.09);
    transition: background .2s, transform .2s, border-color .2s;
}
.hero-back:hover { background:rgba(25,113,188,.5); transform:translateX(-2px); border-color:#c7eaff; }
.dashboard-back { font-size:12px; font-weight:800; }
@media (max-width:950px) {
    .hero-copy { max-width:68%; }
}
@media (max-width:700px) {
    .hero { min-height:260px; }
    .hero-copy { max-width:100%; padding:24px 18px 54px; }
    .hero-copy h1 { text-shadow:0 3px 18px #001b38; }
    .hero-copy p { max-width:245px; }
    .hero-art-3d { width:92%; right:-27%; opacity:.65; }
    .hero-back { left:18px; bottom:14px; }
    .dashboard-back { font-size:11px; }
}
@media (prefers-reduced-motion:reduce) {
    .hero-back { transition:none; }
}

.hero-clickable { cursor:pointer; }
.hero-clickable:focus-visible { outline:3px solid #77c9ff; outline-offset:4px; }
.hero-clickable:hover { box-shadow:0 22px 58px rgba(2,54,108,.33); }
.hero-art-3d { pointer-events:none; }

/* INFINITE UREA TROLLEY — final isolated hero overrides */
.hero { min-height:292px; }
.hero-copy { position:relative; z-index:4; max-width:53%; }
.hero-art.hero-art-3d {
  position:absolute; top:0; bottom:0; right:0; width:64%; height:100%;
  opacity:1; overflow:hidden; filter:none; pointer-events:none;
  mask-image:linear-gradient(90deg,transparent 0%,black 16%,black 100%);
  -webkit-mask-image:linear-gradient(90deg,transparent 0%,black 16%,black 100%);
}
.hero-art.hero-art-3d canvas {display:block;width:100%;height:100%;position:absolute;inset:0;}
@media(max-width:700px){
  .hero-copy{max-width:100%;}
  .hero-art.hero-art-3d{width:100%;right:-24%;opacity:.50;}
}
/* ============================================================
   PANASONIC NAVBAR — satu sumber CSS, tanpa saling override.
   Logo dan susunan mengikuti dashboard index.php.
   ============================================================ */
html { overflow-x: hidden; }
.topbar {
    display: flex;
    align-items: center;
    gap: 24px;
    width: 100%;
    min-height: 86px;
    padding: 14px clamp(18px, 3vw, 48px);
    position: sticky;
    top: 0;
    z-index: 50;
    background: rgba(255,255,255,.97);
    border-bottom: 1px solid #d9e7f4;
    box-shadow: 0 5px 20px rgba(15,66,112,.045);
    backdrop-filter: blur(14px);
}
.panasonic-block {
    display: flex;
    align-items: center;
    min-width: 270px;
    flex-shrink: 0;
}
.panasonic-block > span { display: block; }
.panasonic-logo {
    display: block;
    width: 225px;
    max-width: 100%;
    height: auto;
    object-fit: contain;
    object-position: left center;
}
.panasonic-caption {
    display: block;
    margin-top: 2px;
    color: #7890a8;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .13px;
    line-height: 1.3;
    white-space: nowrap;
}
.topbar-heading {
    display: grid;
    padding-left: 24px;
    border-left: 1px solid #d9e5f0;
}
.topbar-heading strong {
    color: #193956;
    font-size: 14px;
    font-weight: 700;
    white-space: nowrap;
}
.topbar-space { flex: 1; }
.online-state {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    color: #56748f;
    background: #f8fbff;
    border: 1px solid #d9e7f4;
    border-radius: 9px;
    font-size: 9px;
    font-weight: 900;
    letter-spacing: .7px;
    white-space: nowrap;
}
.online-state.online { color:#18784e; background:#effaf4; border-color:#cdebd9; }
.online-state.online .online-dot { background:#269b67; box-shadow:0 0 0 4px rgba(38,155,103,.12); }
.online-state.offline { color:#b83f4b; background:#fff4f4; border-color:#f0d5d8; }
.online-state.offline .online-dot { background:#d34a56; box-shadow:0 0 0 4px rgba(211,74,86,.12); }
.online-dot {
    width: 6px;
    height: 6px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #2694df;
    box-shadow: 0 0 0 4px rgba(38,148,223,.1);
}
.clock-block {
    min-width: 110px;
    padding-left: 20px;
    border-left: 1px solid #d9e5f0;
    text-align: right;
}
.clock-time {
    display: block;
    color: #173a5b;
    font-size: 20px;
    font-weight: 700;
    letter-spacing: .7px;
    font-variant-numeric: tabular-nums;
    line-height: 1.25;
}
.clock-date {
    display: block;
    margin-top: 4px;
    color: #8194a8;
    font-size: 10px;
    white-space: nowrap;
}
.api-connection-sr {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}
@media (max-width: 950px) {
    .topbar { gap: 15px; }
    .panasonic-block { min-width: 235px; }
    .panasonic-logo { width: 205px; }
    .topbar-heading { padding-left: 15px; }
    .online-state { display: none; }
}
@media (max-width: 700px) {
    .topbar { min-height: 74px; padding: 11px 14px; gap: 10px; }
    .panasonic-block { min-width: 0; flex: 1 1 175px; }
    .panasonic-logo { width: 175px; }
    .panasonic-caption { font-size: 7px; white-space: normal; }
    .topbar-heading { display: none; }
    .clock-block { min-width: 75px; padding-left: 10px; }
    .clock-time { font-size: 14px; }
    .clock-date { font-size: 8px; }
}
@media (max-width: 390px) {
    .panasonic-logo { width: 145px; }
    .panasonic-caption { font-size: 6.5px; }
    .clock-time { font-size: 13px; }
}

/* Legend key: setiap warna selalu dipasangkan dengan nama bahan yang sesuai. */
.chart-foot { align-items:flex-start; flex-direction:column; gap:10px; }
.chart-legend {
    display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-start;
    gap:8px 10px; width:100%; min-width:0;
}
.chart-legend > span, #detail-legend > span {
    display:inline-flex !important; align-items:center; gap:7px;
    padding:6px 9px; border:1px solid #dce8f3; border-radius:8px;
    background:#f8fbff; color:#355571 !important; font-size:11px !important;
    line-height:1.3; white-space:normal !important; overflow-wrap:anywhere;
}
.chart-legend > span > i, #detail-legend > span > i {
    width:22px !important; height:4px !important; border-radius:5px; flex:none;
}
#live-meta { align-self:flex-end; }
#detail-legend { display:flex; flex-wrap:wrap; gap:8px 10px !important; padding:12px 14px 4px !important; }
@media(max-width:700px) {
    .chart-foot { padding:12px 15px 16px; }
    #live-meta { align-self:flex-start; }
}




/* Grafik sederhana: tooltip dan legenda interaktif, tanpa zoom atau drag. */
.chart-stage svg, .detail-stage svg { cursor: crosshair; touch-action: pan-y; }
.chart-legend > span, #detail-legend > span { cursor:pointer; user-select:none; transition:opacity .15s ease, border-color .15s ease, background .15s ease; }
.chart-legend > span[aria-pressed="false"], #detail-legend > span[aria-pressed="false"] { opacity:.42; background:#f1f4f8; }
.chart-tooltip { max-width:260px; line-height:1.5; }
.chart-interaction-hint { padding:0 26px 12px; color:#8297ad; font-size:10px; }
@media(max-width:700px){.chart-interaction-hint{padding:0 15px 12px}}


/* Tipografi dan kontrol */
body, button, input, select, textarea {
    font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
}
body { font-size: 14px; letter-spacing: -.01em; }
button, input, select { font-size: 13px; }
.hero h1 { font-weight: 800; letter-spacing: -.045em; }
.section-title { font-weight: 750; letter-spacing: -.035em; }
.section-kicker { letter-spacing: .12em; }
.btn { font-weight: 650; border-radius: 10px; }
.field label, .history-date-toolbar label { font-weight: 650; }
.field input, .field select, .history-tools input, .history-date-toolbar input[type="date"] {
    font-family: inherit; font-size: 13px; font-weight: 500;
}
.history-table { font-size: 13px; }
.history-table th { font-size: 10px; font-weight: 750; }
.history-table td { line-height: 1.5; }
.chart-tooltip { font-family: inherit; font-variant-numeric: tabular-nums; }
@media (max-width: 700px) {
    .shell { padding-bottom: 24px; }
    .section-head { gap: 12px; }
    .section-title { font-size: 20px; }
    .chart-actions .btn { font-size: 12px; }
}


/* ============================================================
   FINAL PANASONIC INDEX VISUAL SYSTEM
   Menyamakan tipografi, header, dan proporsi dengan index.php.
   Seluruh ID, API, chart, filter, dan fungsi UREA tetap dipertahankan.
============================================================ */
:root {
    --blue: #0056a6;
    --blue-dark: #073b75;
    --blue-ink: #122b46;
    --blue-light: #eaf5ff;
    --blue-bright: #1688e8;
    --muted: #6e8299;
    --line: #d8e5f2;
    --surface: #ffffff;
    --bg: #f5faff;
    --shadow: 0 8px 24px rgba(15,66,112,.055);
    --radius: 12px;
}
html { overflow-x: hidden; }
body {
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
    color: #122b46;
    background: linear-gradient(135deg, #ffffff 0%, #f5faff 54%, #eaf4ff 100%);
    font-size: 13px;
    line-height: 1.48;
}
body:before {
    background-image: linear-gradient(rgba(0,86,166,.035) 1px, transparent 1px), linear-gradient(90deg, rgba(0,86,166,.035) 1px, transparent 1px);
    background-size: 36px 36px;
    opacity: .42;
}
.topbar {
    min-height: 58px;
    height: auto;
    padding: 8px clamp(16px, 2.2vw, 30px);
    gap: 18px;
    background: rgba(255,255,255,.97);
    border-bottom: 1px solid #d9e7f4;
    box-shadow: 0 5px 20px rgba(15,66,112,.045);
    backdrop-filter: blur(14px);
}
.panasonic-block { min-width: 210px; gap: 9px; }
.panasonic-logo { width: 168px; max-width: 100%; height: auto; }
.panasonic-caption { margin-top: 3px; font-size: 7px; line-height: 1.3; letter-spacing: .13px; }
.topbar-heading { padding-left: 16px; border-left: 1px solid #d9e5f0; }
.topbar-heading strong { color: #193956; font-size: 11px; font-weight: 700; letter-spacing: .2px; }
.online-state { padding: 7px 10px; border-radius: 8px; font-size: 8px; }
.clock-block { min-width: 82px; padding-left: 12px; border-left: 1px solid #d9e5f0; }
.clock-time { color: #173a5b; font-size: 14px; font-weight: 700; letter-spacing: .5px; }
.clock-date { margin-top: 2px; color: #8194a8; font-size: 8px; }
.shell { max-width: 1680px; padding: 0 clamp(16px, 2vw, 28px) 36px; }
.hero {
    min-height: 176px;
    height: 176px;
    margin: 18px 0 16px;
    padding: 24px 30px;
    border-radius: 14px;
    background: linear-gradient(112deg, #07569b 0%, #103f6b 58%, #172b40 100%);
    box-shadow: 0 12px 26px rgba(10,45,78,.12);
}
.hero h1 { font-size: clamp(28px, 3vw, 42px); letter-spacing: -1.2px; font-weight: 750; }
.hero-kicker { font-size: 8px; letter-spacing: 1.6px; }
.section, .chart-section, .panel, .card {
    border-radius: 11px;
    box-shadow: 0 5px 15px rgba(27,78,124,.045);
}
.section-title { font-size: 19px; letter-spacing: -.35px; font-weight: 700; }
.section-kicker { font-size: 8px; letter-spacing: 1.25px; }
.btn { border-radius: 8px; font-size: 11px; padding: 8px 11px; box-shadow: none; }
.btn.icon { min-width: 36px; padding: 8px; }
input, select, button, textarea { font-family: Inter, "Segoe UI", Arial, sans-serif; }
@media (max-width: 950px) {
    .topbar { gap: 15px; }
    .panasonic-block { min-width: 190px; }
    .panasonic-logo { width: 158px; }
    .topbar-heading { padding-left: 12px; }
    .online-state { display: none; }
}
@media (max-width: 700px) {
    .topbar { min-height: 54px; padding: 8px 13px; gap: 10px; }
    .panasonic-block { min-width: 0; flex: 1 1 150px; }
    .panasonic-logo { width: 145px; }
    .panasonic-caption { font-size: 6.5px; white-space: normal; }
    .topbar-heading { display: none; }
    .clock-block { min-width: 75px; padding-left: 10px; }
    .clock-time { font-size: 13px; }
    .clock-date { font-size: 7px; }
    .shell { padding: 0 13px 24px; }
    .hero { min-height: 145px; height: auto; padding: 22px 19px; }
    .hero h1 { font-size: clamp(25px, 7vw, 34px); }
}
@media (max-width: 390px) {
    .panasonic-logo { width: 135px; }
    .clock-block { min-width: 68px; }
}



/* ==========================================================
   UREA PAGE — MATCH SUMMARY VISUAL SYSTEM
   Layout and appearance only. API and chart logic untouched.
   ========================================================== */
:root {
    --blue: #0041c0;
    --blue-dark: #073b75;
    --blue-ink: #172b40;
    --muted: #718096;
    --line: #dce4ec;
    --bg: #f1f3f5;
    --surface: #ffffff;
    --shadow: 0 8px 22px rgba(19, 43, 66, .055);
    --radius: 11px;
}
html, body {
    background: #f1f3f5 !important;
    color: #172b40;
}
body:before { display: none !important; }

.topbar {
    min-height: 92px !important;
    height: 92px !important;
    padding: 14px 3.05% !important;
    gap: 24px !important;
    background: #fff !important;
    border-bottom: 1px solid #d9e2eb !important;
    box-shadow: none !important;
    backdrop-filter: none !important;
}
.panasonic-block { min-width: 345px !important; }
.panasonic-logo { width: 212px !important; }
.panasonic-caption {
    color: #718096 !important;
    font-size: 8px !important;
    letter-spacing: .05px !important;
}
.topbar-heading {
    padding-left: 28px !important;
    border-left: 1px solid #d9e2eb !important;
}
.topbar-heading strong {
    color: #172b40 !important;
    font-size: 14px !important;
    font-weight: 650 !important;
    letter-spacing: .35px !important;
    text-transform: uppercase;
}
.online-state {
    background: transparent !important;
    border: 0 !important;
    padding: 8px 10px !important;
    color: #718096 !important;
    font-size: 9px !important;
    letter-spacing: .12em !important;
    text-transform: uppercase;
}
.clock-block {
    border-left: 1px solid #d9e2eb !important;
    padding-left: 24px !important;
}
.clock-time {
    color: #172b40 !important;
    font-size: 21px !important;
    font-weight: 650 !important;
    letter-spacing: .3px !important;
}
.clock-date {
    color: #8795a5 !important;
    font-size: 9px !important;
}
.shell {
    width: 100% !important;
    max-width: none !important;
    padding: 0 2.08% 36px !important;
}
.hero {
    min-height: 137px !important;
    height: 137px !important;
    margin: 33px 0 18px !important;
    padding: 0 !important;
    border-radius: 11px !important;
    background: linear-gradient(112deg, #07569b 0%, #103f6b 58%, #172b40 100%) !important;
    box-shadow: 0 8px 20px rgba(10,45,78,.09) !important;
    align-items: center !important;
}
.hero:before {
    opacity: .25 !important;
    background: radial-gradient(circle at 85% -20%, transparent 0 135px, rgba(255,255,255,.08) 136px 155px, transparent 156px) !important;
}
.hero:after {
    width: 290px !important;
    height: 290px !important;
    top: -185px !important;
    right: 7% !important;
    border-color: rgba(255,255,255,.08) !important;
    box-shadow: 0 0 0 18px rgba(255,255,255,.025), 0 0 0 36px rgba(255,255,255,.018) !important;
}
.hero-copy {
    padding: 22px 34px !important;
    max-width: 100% !important;
}
.hero-kicker {
    color: #d4e8fa !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    letter-spacing: .14em !important;
    margin-bottom: 5px !important;
}
.hero-kicker:before {
    content: "" !important;
    display: inline-block !important;
    width: 20px !important;
    height: 2px !important;
    margin: 0 12px 3px 0 !important;
    background: #b5e36b !important;
}
.hero h1 {
    margin: 0 !important;
    color: #fff !important;
    font-size: 40px !important;
    line-height: 1.05 !important;
    font-weight: 650 !important;
    letter-spacing: -.045em !important;
}
.section, .chart-section, .panel, .card {
    border: 1px solid #dce4ec !important;
    border-radius: 11px !important;
    box-shadow: 0 5px 16px rgba(27,78,124,.045) !important;
    background: #fff !important;
}
.section-head { padding: 20px 25px 12px !important; }
.section-title {
    color: #172b40 !important;
    font-size: 21px !important;
    font-weight: 650 !important;
    letter-spacing: -.45px !important;
}
.section-kicker {
    color: #0041c0 !important;
    font-size: 9px !important;
    letter-spacing: .12em !important;
}
.chart-stage {
    margin: 10px 20px 0 !important;
    border: 1px solid #e5ebf1 !important;
    border-radius: 10px !important;
    background: #fff !important;
}
.notice {
    margin-left: 25px !important;
    margin-right: 25px !important;
    border-radius: 8px !important;
}
.btn { border-radius: 7px !important; }
@media (max-width: 950px) {
    .topbar { min-height: 80px !important; height: 80px !important; }
    .panasonic-block { min-width: 245px !important; }
    .panasonic-logo { width: 190px !important; }
}
@media (max-width: 700px) {
    .topbar {
        min-height: 72px !important;
        height: auto !important;
        padding: 10px 14px !important;
        gap: 10px !important;
    }
    .panasonic-block { min-width: 0 !important; }
    .panasonic-logo { width: 165px !important; }
    .topbar-heading { display: none !important; }
    .clock-block { padding-left: 10px !important; }
    .clock-time { font-size: 15px !important; }
    .shell { padding: 0 14px 24px !important; }
    .hero {
        min-height: 112px !important;
        height: 112px !important;
        margin: 18px 0 14px !important;
    }
    .hero-copy { padding: 18px 20px !important; }
    .hero h1 { font-size: 32px !important; }
    .section-head { padding: 16px 16px 10px !important; }
    .chart-stage { margin: 8px 12px 0 !important; }
    .notice { margin-left: 12px !important; margin-right: 12px !important; }
}



/* HEADER COMPACT — MATCH THE MAIN INDEX */
.topbar {
    height: 76px !important;
    min-height: 76px !important;
    padding: 9px 3.05% !important;
    gap: 20px !important;
}
.panasonic-block {
    min-width: 325px !important;
}
.panasonic-logo {
    width: 190px !important;
    max-height: 34px !important;
    object-fit: contain !important;
}
.panasonic-caption {
    font-size: 7px !important;
    line-height: 1.15 !important;
    margin-top: 1px !important;
}
.topbar-heading {
    padding-left: 22px !important;
}
.topbar-heading strong {
    font-size: 12px !important;
    letter-spacing: .3px !important;
}
.online-state {
    padding: 5px 8px !important;
    font-size: 8px !important;
}
.clock-block {
    padding-left: 18px !important;
}
.clock-time {
    font-size: 18px !important;
    line-height: 1.05 !important;
}
.clock-date {
    font-size: 8px !important;
    margin-top: 3px !important;
}
@media (max-width: 950px) {
    .topbar {
        height: 72px !important;
        min-height: 72px !important;
        padding: 8px 2.5% !important;
    }
    .panasonic-block { min-width: 230px !important; }
    .panasonic-logo { width: 175px !important; }
}
@media (max-width: 700px) {
    .topbar {
        min-height: 66px !important;
        height: auto !important;
        padding: 8px 12px !important;
    }
    .panasonic-logo { width: 158px !important; }
    .clock-time { font-size: 15px !important; }
}



/* HEADER DIMENSIONS — MATCH INDEX.PHP */
.topbar {
    min-height: 58px !important;
    height: auto !important;
    padding: 8px clamp(16px, 2.2vw, 30px) !important;
    gap: 18px !important;
}
.panasonic-block {
    min-width: 210px !important;
    gap: 9px !important;
    flex-shrink: 0 !important;
}
.panasonic-logo {
    width: 168px !important;
    max-width: 100% !important;
    max-height: none !important;
    height: auto !important;
}
.panasonic-caption {
    display: block !important;
    margin-top: 3px !important;
    font-size: 7px !important;
    line-height: 1.3 !important;
    letter-spacing: .13px !important;
    white-space: nowrap !important;
}
.topbar-heading {
    display: grid !important;
    padding-left: 16px !important;
    border-left: 1px solid #d9e5f0 !important;
}
.topbar-heading strong {
    font-size: 11px !important;
    font-weight: 700 !important;
    letter-spacing: .2px !important;
    white-space: nowrap !important;
}
.online-state {
    padding: 7px 10px !important;
}
.clock-block {
    min-width: 82px !important;
    padding-left: 12px !important;
    border-left: 1px solid #d9e5f0 !important;
}
.clock-time {
    font-size: 14px !important;
    line-height: 1.25 !important;
}
.clock-date {
    margin-top: 2px !important;
    font-size: 8px !important;
    white-space: nowrap !important;
}
@media (max-width: 700px) {
    .topbar {
        min-height: 54px !important;
        height: auto !important;
        padding: 8px 13px !important;
        gap: 10px !important;
    }
    .panasonic-block {
        min-width: 0 !important;
        flex: 1 1 180px !important;
    }
    .panasonic-logo { width: 145px !important; }
    .panasonic-caption { font-size: 6px !important; }
    .topbar-heading { display: none !important; }
    .clock-block {
        min-width: 75px !important;
        padding-left: 10px !important;
    }
    .clock-time { font-size: 13px !important; }
    .clock-date { font-size: 7px !important; }
}


/* EXACT INDEX HEADER REFERENCE: desktop */
.topbar {
    display: flex !important;
    align-items: center !important;
    min-height: 58px !important;
    height: auto !important;
    padding: 8px clamp(16px, 2.2vw, 30px) !important;
    gap: 18px !important;
    background: linear-gradient(90deg, rgba(255,255,255,.99), rgba(248,252,255,.96)) !important;
    border-bottom: 1px solid rgba(0,86,166,.13) !important;
    box-shadow: 0 5px 24px rgba(12,65,115,.045) !important;
}
.panasonic-block {
    display: flex !important;
    align-items: center !important;
    min-width: 210px !important;
    flex: 0 0 auto !important;
    gap: 9px !important;
}
.panasonic-block > span {
    display: block !important;
}
.panasonic-logo {
    display: block !important;
    width: 168px !important;
    max-width: 100% !important;
    max-height: none !important;
    height: auto !important;
    object-fit: contain !important;
}
.panasonic-caption {
    display: block !important;
    margin-top: 3px !important;
    font-size: 7px !important;
    line-height: 1.3 !important;
    font-weight: 700 !important;
    letter-spacing: .13px !important;
    white-space: nowrap !important;
}
.topbar-heading {
    display: grid !important;
    gap: 5px !important;
    padding-left: 16px !important;
    border-left: 1px solid #d9e5f0 !important;
}
.topbar-heading strong {
    color: #193956 !important;
    font-size: 11px !important;
    font-weight: 700 !important;
    letter-spacing: .2px !important;
    white-space: nowrap !important;
}
.topbar-space {
    flex: 1 1 auto !important;
}
.online-state {
    display: inline-flex !important;
    align-items: center !important;
    gap: 8px !important;
    padding: 7px 10px !important;
    font-size: 8px !important;
    white-space: nowrap !important;
}
.clock-block {
    flex: 0 0 auto !important;
    min-width: 82px !important;
    padding-left: 12px !important;
    border-left: 1px solid #d9e5f0 !important;
    text-align: right !important;
}
.clock-time {
    display: block !important;
    font-size: 14px !important;
    line-height: 1.25 !important;
    letter-spacing: .7px !important;
    font-variant-numeric: tabular-nums !important;
}
.clock-date {
    display: block !important;
    margin-top: 4px !important;
    font-size: 8px !important;
    white-space: nowrap !important;
}
@media (max-width: 700px) {
    .topbar {
        min-height: 54px !important;
        padding: 8px 13px !important;
        gap: 10px !important;
    }
    .panasonic-block {
        min-width: 0 !important;
        flex: 1 1 180px !important;
    }
    .panasonic-logo { width: 145px !important; }
    .panasonic-caption {
        font-size: 6px !important;
        margin-top: 3px !important;
    }
    .topbar-heading { display: none !important; }
    .online-state { display: none !important; }
    .clock-block {
        min-width: 82px !important;
        padding-left: 12px !important;
    }
    .clock-time { font-size: 13px !important; }
    .clock-date { font-size: 7px !important; }
}


/* NAVIGATION BUTTON — EXACTLY MATCH SUMMARY */
.navigation {
    display: flex !important;
    justify-content: flex-start !important;
    align-items: center !important;
    gap: 12px !important;
    margin: 14px 0 16px !important;
    flex-wrap: wrap !important;
}
.back-button {
    display: inline-flex !important;
    align-items: center !important;
    gap: 8px !important;
    padding: 9px 13px !important;
    border: 1px solid #d7e0e6 !important;
    border-radius: 4px !important;
    background: #fff !important;
    color: #425d72 !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    letter-spacing: .55px !important;
    line-height: normal !important;
    text-decoration: none !important;
    transition: .18s ease !important;
    box-shadow: none !important;
}
.back-button:hover {
    border-color: #9bb6cc !important;
    color: #0041c0 !important;
    background: #fafdff !important;
}


/* UREA BACK BUTTON */
.urea-back-button:hover {
    border-color: #9bb6cc !important;
    color: #0041c0 !important;
    background: #fafdff !important;
}



/* FOTO GUDANG UREA: hanya mengisi sisi kanan kotak hero */
.hero {
    position: relative;
    overflow: hidden;
}
.hero-photo {
    position: absolute;
    top: 0;
    right: 0;
    z-index: 1;
    display: block;
    width: 42%;
    height: 100%;
    object-fit: cover;
    object-position: center;
    pointer-events: none;
    -webkit-mask-image: linear-gradient(90deg, transparent 0%, rgba(0,0,0,.55) 12%, #000 35%);
    mask-image: linear-gradient(90deg, transparent 0%, rgba(0,0,0,.55) 12%, #000 35%);
}
.hero-copy {
    position: relative;
    z-index: 4;
}
.hero:before,
.hero:after {
    z-index: 2;
}
@media (max-width: 700px) {
    .hero-photo {
        width: 48%;
        opacity: .72;
        -webkit-mask-image: linear-gradient(90deg, transparent 0%, #000 45%);
        mask-image: linear-gradient(90deg, transparent 0%, #000 45%);
    }
}


/* ============================================================
   CHART UPGRADE: stacked hourly columns, shared hover readout,
   summary strip. Header, hero, and export styles are untouched.
============================================================ */
#live-tooltip, #history-trend-tip {
    pointer-events: none;
    white-space: normal;
    min-width: 190px;
    max-width: 280px;
    font-variant-numeric: tabular-nums;
}
.tt-h { font-weight: 700; margin-bottom: 6px; }
.tt-r { display: flex; align-items: center; gap: 8px; padding: 1px 0; }
.tt-r i { width: 10px; height: 3px; border-radius: 2px; flex: none; }
.tt-r .n { flex: 1; min-width: 0; opacity: .82; overflow-wrap: anywhere; }
.tt-r .v { font-weight: 700; white-space: nowrap; }
.tt-sep { border-top: 1px solid rgba(255,255,255,.2); margin: 6px 0; }
.tt-more { opacity: .7; padding: 2px 0; }
.chart-legend > span.lg-bar > i { width: 12px !important; height: 12px !important; border-radius: 3px !important; }
.chart-legend > span.lg-line > i { width: 22px !important; height: 2px !important; }
#history-trend-chart { cursor: crosshair; }

.live-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr)) minmax(280px, 1.4fr);
    gap: 1px;
    flex: none;
    margin: 14px 20px 0;
    border: 1px solid #e5ebf1;
    border-radius: 10px;
    background: #e5ebf1;
    overflow: hidden;
}
.ls-cell { background: #fff; padding: 14px 16px; min-width: 0; }
.ls-k {
    margin-bottom: 6px;
    color: #718096;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .12em;
    text-transform: uppercase;
}
.ls-hero, .ls-big {
    color: #172b40;
    font-weight: 650;
    line-height: 1.1;
    letter-spacing: -.03em;
    overflow-wrap: anywhere;
}
.ls-hero { font-size: 30px; }
.ls-big { font-size: 26px; }
.ls-sub { margin-top: 4px; color: #718096; font-size: 12px; }
.ls-shift + .ls-shift { margin-top: 10px; }
.ls-shift-top { display: flex; justify-content: space-between; gap: 10px; color: #355571; font-size: 12px; }
.ls-shift-top small { margin-left: 6px; color: #8095aa; font-size: 11px; }
.ls-shift-top b { color: #172b40; font-variant-numeric: tabular-nums; text-align: right; }
.ls-bar { height: 6px; margin-top: 5px; border-radius: 4px; background: #e6edf4; overflow: hidden; }
.ls-bar span { display: block; height: 100%; border-radius: 4px; background: #0041c0; }
.section:fullscreen .live-summary { margin: 12px 30px 0; }
@media (max-width: 1100px) {
    .live-summary { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .ls-shifts { grid-column: 1 / -1; }
}
@media (max-width: 700px) {
    .live-summary { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); margin: 9px 10px 0; }
    .ls-cell:nth-child(3) { grid-column: 1 / -1; }
    .ls-hero { font-size: 24px; }
    .ls-big { font-size: 22px; }
}
@media (max-width: 700px) {
    .chart-stage { min-height: 0; }
}

/* History chart: legend berbentuk kotak seperti grafik Live */
.history-trend-legend button i { width:12px; height:12px; border-radius:3px; }
.history-trend-stage svg { cursor:crosshair; }

/* Master Urea Standard: additional isolated section */
#urea-master .um-form-panel[hidden]{display:none!important}
#urea-master .um-toggle{margin:0 0 15px}
#urea-master .um-form-panel{border:1px solid var(--line);border-radius:10px;padding:16px;background:#fbfdff;margin-bottom:20px}
#urea-master .um-form-panel .drawer-title{margin-top:0}
#urea-master .um-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}
#urea-master .um-field label{display:block;font-size:12px;font-weight:700;margin-bottom:6px;color:#50657a}
#urea-master .um-field input{width:100%;border:1px solid #cbd8e5;border-radius:8px;padding:11px;background:white}
#urea-master .um-body{padding:18px 26px 26px}
#urea-master .um-actions{display:flex;gap:9px;margin:18px 0 24px}
#urea-master .um-scroll{overflow-x:auto;border:1px solid #e2edf6;border-radius:10px}
#urea-master table{width:100%;border-collapse:collapse;min-width:700px}
#urea-master th,#urea-master td{text-align:left;padding:12px;border-bottom:1px solid #e6edf4}
#urea-master th{background:#eaf4ff;color:#476581;font-size:11px}
#urea-master .um-message{padding:12px;margin-bottom:15px;border-radius:8px;background:#e8f8ef;color:#176a43}
#urea-master .um-message.error{background:#fff0f0;color:#aa3434}
@media(max-width:650px){#urea-master .um-grid{grid-template-columns:1fr}#urea-master .um-body{padding:15px}}
</style>
</head>
<body>
<header class="topbar">
    <a class="panasonic-block" href="index.php" aria-label="Return to Panasonic dashboard">
        <span>
            <img src="images.png" alt="Panasonic" class="panasonic-logo">
            <span class="panasonic-caption" style="display:block">Panasonic Gobel Life Solutions Manufacturing Indonesia</span>
        </span>
    </a>
    <div class="topbar-heading">
        <strong>Smart Production Node</strong>
    </div>
    <div class="topbar-space"></div>
    <div class="online-state" id="connection-badge" aria-live="polite">
        <span class="online-dot" aria-hidden="true"></span>
        <span id="connection-badge-label">Connecting</span>
    </div>
    <div class="clock-block" aria-label="Western Indonesia Time">
        <strong class="clock-time" id="dashboard-clock">--:--:--</strong>
        <span class="clock-date" id="dashboard-date">WIB</span>
    </div>
    <span id="connection" class="api-connection-sr" aria-live="polite"><span id="connection-label">CONNECTING</span></span>
</header>
<main class="shell">
    <section class="hero hero-clickable" aria-label="Click to return to the dashboard" role="link" tabindex="0" onclick="window.location.href='index.php'" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location.href='index.php'}">
        <div class="hero-copy">
            <div class="hero-kicker"> MATERIAL CONTROL</div>
            <h1>UREA</h1>
        </div>
        <img class="hero-photo" src="urea-warehouse.jpeg" alt="UREA warehouse">

    </section>

    <div class="urea-back-row" style="display:flex!important;visibility:visible!important;position:relative!important;z-index:20!important;justify-content:flex-start!important;align-items:center!important;margin:14px 0 16px!important;min-height:36px!important;">
        <a href="index.php" class="urea-back-button" style="display:inline-flex!important;visibility:visible!important;align-items:center!important;gap:8px!important;padding:9px 13px!important;border:1px solid #d7e0e6!important;border-radius:4px!important;background:#fff!important;color:#425d72!important;font-size:9px!important;font-weight:800!important;letter-spacing:.55px!important;line-height:normal!important;text-decoration:none!important;box-shadow:none!important;">
            ← KEMBALI KE DASHBOARD UTAMA
        </a>
    </div>

    <section class="section chart-section" id="live-panel" aria-labelledby="live-title">
        <div class="section-head">
            <div>
                <div class="section-kicker">LIVE</div>
                <h2 class="section-title" id="live-title">Today's Material Outflow</h2>
                
            </div>
            <div class="chart-actions">
                <span class="live-pill" id="live-pill">LIVE</span>
                <button class="btn icon" id="refresh-live" title="Refresh data" aria-label="Refresh chart">↻</button>
                <button class="btn primary" id="fullscreen" type="button" aria-label="Show chart full screen">⛶ Full screen</button>
            </div>
        </div>
        <div class="notice" id="live-notice">Loading UREA data…</div>
<div class="chart-stage" id="live-stage">
            <svg id="live-chart" viewBox="0 0 1180 390" role="img" aria-label="Hourly UREA material outflow trend"></svg>
            <div class="chart-tooltip" id="live-tooltip" hidden></div>
        </div>
        <div class="live-summary" id="live-summary">
            <div class="ls-cell">
                <div class="ls-k">Total outflow today</div>
                <div class="ls-hero" id="ls-total">0</div>
                <div class="ls-sub" id="ls-total-sub">&nbsp;</div>
            </div>
            <div class="ls-cell">
                <div class="ls-k">Transactions</div>
                <div class="ls-big" id="ls-trx">0</div>
                <div class="ls-sub" id="ls-trx-sub">completed</div>
            </div>
            <div class="ls-cell">
                <div class="ls-k">Busiest hour</div>
                <div class="ls-big" id="ls-peak">–</div>
                <div class="ls-sub" id="ls-peak-sub">&nbsp;</div>
            </div>
            <div class="ls-cell ls-shifts">
                <div class="ls-k">By shift</div>
                <div id="ls-shifts"></div>
            </div>
        </div>
        <div class="chart-foot">
            <div class="chart-legend"><i></i><span id="live-legend">Each color represents a material · hourly outflow</span></div>
            <span id="live-meta">Waiting for data…</span>
        </div>
    </section>
    <section class="section" aria-label="Analytics and transaction history">
        <div class="action-strip">
            <div class="action-caption"><strong>Transaction History</strong></div>
            <button class="btn primary" id="toggle-filter" aria-expanded="false" aria-controls="filter-drawer">⌕ Filters</button>
            <button class="btn" id="toggle-history" aria-expanded="false" aria-controls="history-drawer">▤ History</button>
            <a class="btn" href="#urea-master">▣ Master Urea Standard</a>
        </div>
        <div class="drawer" id="filter-drawer">
            <h3 class="drawer-title">Filters</h3>
            <div class="filter-grid">
                <div class="field combo" id="material-combo">
                    <label for="material-search">Material name or code</label>
                    <div class="combo-control">
                        <input id="material-search" autocomplete="off" placeholder="All materials · type to search">
                        <button class="combo-toggle" id="material-toggle" aria-label="Show material list" type="button">⌄</button>
                    </div>
                    <div class="combo-options" id="material-options" role="listbox" hidden></div>
                    
                </div>
                <div class="field">
                    <label for="date-start">Start date</label>
                    <input id="date-start" type="date" value="<?= ureaEsc($today) ?>">
                </div>
                <div class="field">
                    <label for="date-end">End date</label>
                    <input id="date-end" type="date" value="<?= ureaEsc($today) ?>">
                </div>
                <div class="field">
                    <label for="detail-time-start">Start time</label>
                    <input id="detail-time-start" type="time" value="00:00">
                </div>
                <div class="field">
                    <label for="detail-time-end">End time</label>
                    <input id="detail-time-end" type="time" value="23:59">
                </div>
                <div class="field">
                    <label for="detail-group">Trend interval</label>
                    <select id="detail-group">
                        <option value="auto">Automatic</option>
                        <option value="hour">Hourly</option>
                        
                        <option value="day">Daily</option>
                        <option value="month">Monthly</option>
                    </select>
                </div>
            </div>
            <div class="filter-actions">
                <button class="btn" id="reset-detail" type="button">Reset</button>
                <button class="btn primary" id="apply-detail" type="button">Show trend</button>
            </div>
        </div>
        <div class="drawer" id="history-drawer">
            <h3 class="drawer-title">Transaction History</h3>
            <div class="history-date-toolbar" aria-label="UREA History date filter">
                <label for="history-date-start">Start date
                    <input id="history-date-start" type="date" value="<?= ureaEsc($historyStart) ?>">
                </label>
                <label for="history-date-end">End date
                    <input id="history-date-end" type="date" value="<?= ureaEsc($today) ?>">
                </label>
                <button class="btn primary" id="history-apply" type="button">⌕ Apply dates</button>
                <button class="btn" id="history-reset" type="button">Reset dates</button>
            </div>
            <div class="history-tools">
                <input id="history-search" type="search" placeholder="Search material, PIC, status, or source..." aria-label="Search History">
                <button class="btn" id="history-refresh">↻ Refresh</button>
                <button class="btn" id="history-csv">↓ Export CSV</button>
            </div>
            <section class="history-trend-panel" aria-labelledby="history-trend-title">
                <div class="history-trend-head">
                    <div>
                        <h4 id="history-trend-title">Material Outflow Trend</h4>
                        <div class="history-trend-meta" id="history-trend-meta">Based on the selected History date range</div>
                    </div>
                </div>
                <div class="history-trend-stage" id="history-trend-stage">
                    <svg id="history-trend-chart" viewBox="0 0 1180 340" role="img" aria-label="UREA outflow trend by material"></svg>
                </div>
                <div class="history-trend-legend" id="history-trend-legend" aria-label="Select materials on the chart"></div>
                <div class="history-trend-foot">
                    <span id="history-trend-info">Select a date range to view the trend.</span>
                    <span>Hover a column to see every material at that time.</span>
                </div>
            </section>
            <div class="history-scroll">
                <table class="history-table">
                    <thead><tr><th>Date & Time</th><th>Material</th><th>Outflow</th><th>PIC</th><th>Status</th><th>Source</th></tr></thead>
                    <tbody id="history-body"><tr><td colspan="6" class="empty">Open History to load records.</td></tr></tbody>
                </table>
            </div>
            <div class="history-footer">
                <span id="history-info">Waiting for data</span>
                <div class="history-pagination">
                    <button class="btn" id="history-prev">← Previous</button>
                    <button class="btn" id="history-next">Next →</button>
                </div>
            </div>
        </div>
    </section>
    <footer class="footer">
        <span>Panasonic · UREA Material Control</span>
    </footer>

<section class="section" id="urea-master" aria-label="Master Urea Standard">
 <div class="section-head"><div><div class="section-kicker">PRODUCT MANAGEMENT</div><h2 class="section-title">Master Urea Standard</h2><p class="section-subtitle">Add Produk Baru dan daftar standar produk</p></div></div>
 <div class="um-body">
 <?php if ($error !== ''): ?><div class="um-message error"><?= ureaMasterEsc($error) ?></div><?php endif; ?>
 <?php if ($success !== ''): ?><div class="um-message"><?= ureaMasterEsc($success) ?></div><?php endif; ?>
 <button class="btn primary um-toggle" type="button" id="um-add-toggle" aria-expanded="false" aria-controls="um-form-panel">+ Add Produk Baru</button>
 <div class="um-form-panel" id="um-form-panel" hidden>
 <h3 class="drawer-title">Add Produk Baru</h3>
 <form method="post" action="#urea-master" autocomplete="off"><input type="hidden" name="csrf" value="<?= ureaMasterEsc($_SESSION['urea_master_csrf']) ?>">
 <div class="um-grid">
 <div class="um-field"><label for="um-code">Kode Produk / Material</label><input id="um-code" name="code" maxlength="60" required placeholder="Masukkan kode produk" value="<?= ureaMasterEsc($_POST['code'] ?? '') ?>"></div>
 <div class="um-field"><label for="um-name">Nama Produk</label><input id="um-name" name="name" maxlength="200" required placeholder="Masukkan nama produk" value="<?= ureaMasterEsc($_POST['name'] ?? '') ?>"></div>
 </div><div class="um-actions"><button class="btn primary" type="submit">+ Simpan Produk Baru</button><button class="btn" type="reset">Reset</button></div></form>
 </div>
 <h3 class="drawer-title">Daftar Master Urea Standard (<?= count($products) ?> Produk)</h3>
 <div class="um-scroll"><table><thead><tr><th>No.</th><th>Kode Produk</th><th>Nama Produk</th><th>Ditambahkan</th><th>Aksi</th></tr></thead><tbody>
 <?php if (!$products): ?><tr><td colspan="5" style="text-align:center">Belum ada produk.</td></tr><?php else: foreach ($products as $i=>$p): ?><tr><td><?= $i+1 ?></td><td><?= ureaMasterEsc($p['code']??'') ?></td><td><?= ureaMasterEsc($p['name']??'') ?></td><td><?= ureaMasterEsc($p['created_at']??'') ?></td><td><form method="post" action="#urea-master" onsubmit="return confirm('Hapus produk ini dari Master UREA? Riwayat transaksi tidak akan dihapus.')" style="margin:0"><input type="hidden" name="csrf" value="<?= ureaMasterEsc($_SESSION['urea_master_csrf']) ?>"><input type="hidden" name="action" value="delete_product"><input type="hidden" name="delete_code" value="<?= ureaMasterEsc($p['code']??'') ?>"><button class="btn" type="submit" style="color:#b4232c;border-color:#efc5c8;padding:7px 11px">Hapus</button></form></td></tr><?php endforeach; endif; ?>
 </tbody></table></div></div>
</section>
</main>
<script>
(() => {
 const toggle = document.getElementById('um-add-toggle');
 const panel = document.getElementById('um-form-panel');
 if (!toggle || !panel) return;
 const open = (show) => { panel.hidden = !show; toggle.setAttribute('aria-expanded', String(show)); toggle.textContent = show ? '− Tutup Form Produk' : '+ Add Produk Baru'; };
 toggle.addEventListener('click', () => open(panel.hidden));
 if (<?= ($error !== '' || $success !== '') ? 'true' : 'false' ?>) open(true);
})();
</script>
<script>
(() => {
    const timeEl = document.getElementById('dashboard-clock');
    const dateEl = document.getElementById('dashboard-date');
    const zone = 'Asia/Jakarta';
    function updateDashboardClock() {
        const now = new Date();
        const time = new Intl.DateTimeFormat('en-US', {
            timeZone: zone, hour: '2-digit', minute: '2-digit', second: '2-digit',
            hourCycle: 'h23'
        }).format(now).replace(/:/g, '.');
        const date = new Intl.DateTimeFormat('en-US', {
            timeZone: zone, day: '2-digit', month: 'short', year: 'numeric'
        }).format(now);
        timeEl.textContent = time;
        dateEl.textContent = date + ' · WIB';
    }
    updateDashboardClock();
    setInterval(updateDashboardClock, 1000);
})();
</script>
<script>
(() => {
    'use strict';
    const API = 'api/urea_data.php';
    const REFRESH_MS = 5000;
    const HISTORY_PAGE_SIZE = 100;
    const $ = id => document.getElementById(id);
    const number = n => new Intl.NumberFormat('en-US', {maximumFractionDigits:3}).format(Number(n) || 0);
    const clean = value => String(value == null ? '' : value);
    const esc = value => clean(value).replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    const state = {
        today: <?= json_encode($today) ?>,
        material: '',
        materials: [],
        start: $('date-start').value,
        end: $('date-end').value,
        grouping: 'auto',
        historyPage: 0,
        historyRows: [],
        historyCount: 0,
        historyQuery: '',
        historyStart: $('history-date-start').value,
        historyEnd: $('history-date-end').value,
        lastLiveHash: '',
        lastLiveRows: [],
        isLoadingLive: false,
        isLoadingDetail: false,
        isLoadingHistory: false,
        isLoadingHistoryTrend: false,
        historyTrendRequestNumber: 0,
        historyTrendRows: [],
        historyTrendGrouping: 'day',
        historyTrendTimeStart: '00:00',
        historyTrendTimeEnd: '23:59',
        detailOpened: false,
        historyOpened: false,
        liveError: false,
        lastSuccessAt: null,
        liveRequestNumber: 0,
        currentTooltip: null
    };
    function query(action, params = {}) {
        const url = new URL(API, location.href);
        url.searchParams.set('action', action);
        Object.entries(params).forEach(([key,value]) => {
            if (value !== null && value !== undefined && value !== '') {
                url.searchParams.set(key, String(value));
            }
        });
        return url;
    }
    async function fetchData(action, params = {}) {
        const response = await fetch(query(action,params), {
            method: 'GET',
            headers: {'Accept':'application/json'},
            cache: 'no-store',
            credentials: 'same-origin'
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || payload.success !== true) {
            throw new Error(payload.message || payload.error || `HTTP ${response.status}`);
        }
        return payload;
    }
    function setConnection(ok, message) {
        $('connection').classList.toggle('online', ok);
        $('connection').classList.toggle('offline', !ok);
        $('connection-label').textContent = message;
        const badge = $('connection-badge');
        if (badge) {
            badge.classList.toggle('online', ok);
            badge.classList.toggle('offline', !ok);
            $('connection-badge-label').textContent =
                ok ? 'Connected' : (message === 'CONNECTING' ? 'Connecting' : 'Data unavailable');
        }
    }
    function setNotice(message, error = false) {
        $('live-notice').textContent = message;
        $('live-notice').classList.toggle('error',error);
    }
    function dayString(date = new Date()) {
        const y = date.getFullYear();
        const m = String(date.getMonth()+1).padStart(2,'0');
        const d = String(date.getDate()).padStart(2,'0');
        return `${y}-${m}-${d}`;
    }
    function formatTime(value) {
        const v = clean(value);
        return v.length >= 19 ? v.slice(11,19) : v;
    }
    function formatDate(value) {
        const v = clean(value);
        if (v.length < 10) return v;
        return `${v.slice(5,7)}/${v.slice(8,10)}/${v.slice(0,4)}`;
    }
    function formatTimestamp(value) {
        return `${formatDate(value)} ${formatTime(value)}`;
    }
    function parseRecordedAt(value) {
        const raw = clean(value).trim();
        if (!raw) return NaN;
        const normalized = raw.includes('T') ? raw : raw.replace(' ', 'T');
        const stamp = new Date(normalized).getTime();
        return Number.isFinite(stamp) ? stamp : NaN;
    }
    function done(row) {
        return ['completed','complete','success','selesai'].includes(clean(row.status).toLowerCase());
    }
    function toQty(row) {
        return Number(row.quantity) || 0;
    }
    function displayUnit(value) {
        const unit = clean(value || 'bag').trim();
        return unit.toLowerCase() === 'karung' ? 'bag' : (unit || 'unit');
    }
    function displayStatus(value) {
        const status = clean(value || '—').trim();
        const normalized = status.toLowerCase();
        if (['selesai','completed','complete','success'].includes(normalized)) return 'Completed';
        if (['waiting','pending'].includes(normalized)) return 'Pending';
        if (['dibatalkan','cancelled','canceled'].includes(normalized)) return 'Cancelled';
        return status;
    }
    function validDate(value) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
        const date = new Date(value + 'T00:00:00');
        return !Number.isNaN(date.getTime()) &&
            date.getFullYear() === Number(value.slice(0,4)) &&
            date.getMonth() + 1 === Number(value.slice(5,7)) &&
            date.getDate() === Number(value.slice(8,10));
    }
    function validateRange() {
        if (!validDate(state.start) || !validDate(state.end)) {
            throw new Error('Start and end dates must be valid.');
        }
        if (state.start > state.end) {
            throw new Error('The start date cannot be after the end date.');
        }
        const a = new Date(state.start+'T00:00:00');
        const b = new Date(state.end+'T00:00:00');
        if ((b-a) / 86400000 > 366) {
            throw new Error('The maximum date range is 366 days.');
        }
    }
    function chooseGroup(rows, start, end, requested) {
        const diff = (new Date(end+'T00:00:00') - new Date(start+'T00:00:00'))/86400000;
        if (requested === 'hour') return diff > 30 ? (diff > 90 ? 'month' : 'day') : 'hour';
        if (requested === 'day') return diff > 365 ? 'month' : 'day';
        if (requested === 'month') return 'month';
        if (start === end) return 'hour';
        return diff > 90 ? 'month' : 'day';
    }
    function calculateScale(values) {
        const maximum = Math.max(0,...values);
        if (!maximum) return {maximum:1,step:.25};
        const rough = maximum / 4;
        const power = Math.pow(10,Math.floor(Math.log10(rough)));
        const normalized = rough / power;
        const step = (normalized<=1?1:normalized<=2?2:normalized<=5?5:10)*power;
        const top = Math.ceil(maximum/step)*step;
        return {maximum:top,step};
    }
    function svgNode(name, attrs = {}, text = '') {
        const node = document.createElementNS('http://www.w3.org/2000/svg',name);
        Object.entries(attrs).forEach(([key,value]) => node.setAttribute(key,String(value)));
        if (text !== '') node.textContent = text;
        return node;
    }
    const materialCurveColors = [
        // The first eight follow a colour-blind-checked order: blue, orange, aqua, yellow, magenta, green, violet, red.
        '#2a78d6','#eb6834','#1baf7a','#eda100','#e87ba4','#008300','#6250d6','#e34948',
        // Extra colours for pages with many materials.
        '#0891b2','#64748b','#65a30d','#c2410c','#4f46e5','#be185d','#0f766e','#9333ea',
        '#b45309','#0369a1','#a21caf','#4d7c0f','#be123c','#4338ca','#047857','#a16207'
    ];
    const colorAssigned = new Map();
    // Garis tren mengikuti referensi Compression Monitoring:
    // setiap titik dihubungkan dengan segmen lurus, tanpa smoothing Bézier.
    function curvePath(points) {
        if (!points.length) return '';
        if (points.length === 1) return `M ${points[0].x} ${points[0].y}`;
        return points.map((point, index) =>
            `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`
        ).join(' ');
    }
    // Combo chart: grouped production bars + stepped total-output line.
    // No NG or inventory series are fabricated when those fields are unavailable.
    function drawGroupedProductionChart(svg, materials, categories, config = {}) {
        const W=config.width||1180, H=config.height||390;
        const L=76, R=config.right||70, T=28, B=config.bottom||54;
        const PW=W-L-R, PH=H-T-B;
        svg.replaceChildren();
        svg.setAttribute('viewBox',`0 0 ${W} ${H}`);
        svg.setAttribute('preserveAspectRatio','none');
        if(!materials.length||!categories.length){
            svg.append(svgNode('text',{x:W/2,y:H/2,'text-anchor':'middle',fill:'#8197ad','font-size':'14'},'No production data to display.'));
            return;
        }
        const totals=categories.map(cat=>materials.reduce((sum,m)=>sum+(m.values.get(cat.key)||0),0));
        const maximum=Math.max(0,...totals,...materials.flatMap(m=>categories.map(c=>m.values.get(c.key)||0)));
        const scale=calculateScale([maximum]);
        const top=Math.max(scale.maximum,1);
        const y=value=>T+PH-(Math.max(0,value)/top)*PH;
        const groupStep=PW/categories.length;
        const groupWidth=Math.min(groupStep*.72,58);
        const seriesCount=Math.max(1,materials.length);
        const barGap=seriesCount>5?1.5:3;
        const barWidth=Math.max(2,Math.min(18,(groupWidth-(seriesCount-1)*barGap)/seriesCount));
        const totalBarWidth=barWidth*seriesCount+barGap*(seriesCount-1);
        const centers=categories.map((cat,i)=>L+groupStep*(i+.5));

        for(let i=0;i<=4;i++){
            const value=top*i/4,py=y(value);
            svg.append(svgNode('line',{x1:L,y1:py,x2:W-R,y2:py,stroke:'#dfe6eb','stroke-width':'1'}));
            svg.append(svgNode('text',{x:L-11,y:py+4,'text-anchor':'end',fill:'#687985','font-size':'11'},number(value)));
        }
        const labelEvery=Math.max(1,Math.ceil(categories.length/(config.labelCount||10)));
        categories.forEach((cat,i)=>{
            if(i%labelEvery!==0&&i!==categories.length-1)return;
            const cx=centers[i];
            svg.append(svgNode('line',{x1:cx,y1:T,x2:cx,y2:T+PH,stroke:'#edf1f3','stroke-width':'1'}));
            svg.append(svgNode('text',{x:cx,y:H-22,'text-anchor':'middle',fill:'#687985','font-size':config.labelFont||'10'},cat.label));
        });
        svg.append(svgNode('text',{x:L,y:15,fill:'#687985','font-size':'11','font-weight':'600'},config.axisLabel||'Production quantity'));

        materials.forEach((material,seriesIndex)=>{
            const color=materialColor(material.name);
            const group=svgNode('g',{'data-series-index':seriesIndex,'data-material-name':material.name});
            categories.forEach((cat,i)=>{
                const value=material.values.get(cat.key)||0;
                const barX=centers[i]-totalBarWidth/2+seriesIndex*(barWidth+barGap);
                const barY=y(value),barH=Math.max(0,T+PH-barY);
                const rect=svgNode('rect',{x:barX,y:barY,width:barWidth,height:barH,rx:1.5,fill:color,opacity:'.9',tabindex:'0',role:'img'});
                const tooltipText=`${material.name}\n${cat.label}\n${number(value)} ${displayUnit(material.unit)}`;
                rect.append(svgNode('title',{},tooltipText));
                group.append(rect);
            });
            svg.append(group);
        });

        // Total output line uses a true step shape (horizontal, then vertical).
        const stepPoints=centers.map((cx,i)=>({x:cx,y:y(totals[i]),value:totals[i],category:categories[i]}));
        if(stepPoints.length){
            let d=`M ${stepPoints[0].x} ${stepPoints[0].y}`;
            for(let i=1;i<stepPoints.length;i++) d+=` H ${stepPoints[i].x} V ${stepPoints[i].y}`;
            const lineGroup=svgNode('g',{'data-series-index':materials.length,'data-total-line':'true'});
            lineGroup.append(svgNode('path',{d,fill:'none',stroke:'#174f9b','stroke-width':'2.8','stroke-linejoin':'miter','stroke-linecap':'square'}));
            stepPoints.forEach((point,i)=>{
                const circle=svgNode('circle',{cx:point.x,cy:point.y,r:'3.2',fill:'#fff',stroke:'#174f9b','stroke-width':'2',tabindex:'0'});
                circle.append(svgNode('title',{},`Total output\n${point.category.label}\n${number(point.value)}`));
                lineGroup.append(circle);
                if(categories.length<=16){
                    lineGroup.append(svgNode('text',{x:point.x,y:Math.max(T+10,point.y-8),'text-anchor':'middle',fill:'#174f9b','font-size':'9','font-weight':'800','paint-order':'stroke','stroke':'#fff','stroke-width':'3'},number(point.value)));
                }
            });
            svg.append(lineGroup);
        }
        return {totals,materials};
    }
    // Letakkan angka dekat titik terakhir. Jika bertabrakan, geser sedikit secara vertikal.
    // Tidak membuat garis horizontal tambahan dan tidak mengubah nilai titik.
    function placeEndValues(labels, top, bottom) {
        const used=[];
        labels.slice().sort((a,b)=>a.y-b.y).forEach(label=>{
            const tries=[0,-15,15,-30,30,-45,45];
            let best=label.y, penalty=Infinity;
            for(const shift of tries){
                const yy=Math.max(top,Math.min(bottom,label.y+shift));
                const nearby=used.reduce((acc,u)=>acc+((Math.abs(yy-u.y)<15 && Math.abs(label.x-u.x)<90)?1:0),0);
                const score=nearby*100+Math.abs(yy-label.y);
                if(score<penalty){penalty=score;best=yy;}
                if(score===0)break;
            }
            label.labelY=best; used.push({x:label.x,y:best});
        });
        return labels;
    }
    function materialColor(name) {
        // A material keeps the colour it received first, so toggling the legend or
        // refreshing never repaints the other materials. Colours follow a fixed order.
        const key = String(name).toLocaleLowerCase('en-US');
        if (!colorAssigned.has(key)) {
            colorAssigned.set(key, materialCurveColors[colorAssigned.size % materialCurveColors.length]);
        }
        return colorAssigned.get(key);
    }
        function addPointTooltip(circle, stageId, htmlText) {
        const tip=$(stageId==='live-stage'?'live-tooltip':'detail-tooltip');
        if(!tip) return;
        if (!tip.dataset.hoverBound) {
            tip.addEventListener('pointerleave', () => { tip.hidden = true; });
            tip.dataset.hoverBound = '1';
        }
        const show=(event)=>{
            tip.textContent=htmlText;
            tip.hidden=false;
            const stage=$(stageId), rect=stage.getBoundingClientRect();
            let x=(event && Number.isFinite(event.clientX)?event.clientX:rect.left+rect.width/2)-rect.left+12;
            let y=(event && Number.isFinite(event.clientY)?event.clientY:rect.top+rect.height/2)+12-rect.top;
            const tipWidth=Math.min(tip.offsetWidth||280,rect.width-16);
            const tipHeight=Math.min(tip.offsetHeight||100,rect.height-16);
            tip.style.left=`${Math.max(8,Math.min(x,rect.width-tipWidth-8))}px`;
            tip.style.top=`${Math.max(8,Math.min(y,rect.height-tipHeight-8))}px`;
        };
        circle.addEventListener('pointerenter',show);
        circle.addEventListener('pointermove',show);
        circle.addEventListener('pointerleave',event=>{
            if (event.relatedTarget && tip.contains(event.relatedTarget)) return;
            tip.hidden=true;
        });
        circle.addEventListener('focus',()=>show(null));
        circle.addEventListener('blur',()=>{tip.hidden=true;});
    }
    // ================================================================
    // LIVE CHART: stacked hourly columns per material, one hover readout for
    // every material at that hour, a legend that rescales the axis, and a
    // summary strip with a per-shift breakdown.
    // Adjust SHIFTS and HOURLY_CAPACITY below to match the plant.
    // ================================================================
    const SHIFTS = [
        {name:'Shift 1', from:'06:55', to:'16:00'},
        {name:'Shift 2', from:'16:00', to:'23:30'},
        {name:'Shift 3', from:'23:30', to:'06:55'}   // runs past midnight
    ];
    const HOURLY_CAPACITY = 0;             // 0 = hide the capacity line; set a number to draw it
    const live = {materials:[], entries:[], hours:1, hidden:new Set(), hover:null, band:null, geo:null, legendSig:'', cancelled:0, pending:0};
    const LC = {ink:'#122b46', muted:'#687985', grid:'#e3e9ee', axis:'#b9c4cf', band:'rgba(0,65,192,.07)'};
    const pad2 = n => String(n).padStart(2,'0');
    const toMinutes = t => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };
    const inShift = (minute, s) => {
        const a = toMinutes(s.from), b = toMinutes(s.to);
        return a < b ? (minute >= a && minute < b) : (minute >= a || minute < b);
    };
    function fmtUnits(map) {
        const parts = Array.from(map.entries()).filter(([, v]) => v > 0).map(([u, v]) => `${number(v)} ${u}`);
        return parts.length ? parts.join(' + ') : '0';
    }
    function roundedColumn(x, y, w, h, r) {
        r = Math.max(0, Math.min(r, h / 2, w / 2));
        return `M${x},${y + h}V${y + r}a${r},${r} 0 0 1 ${r},${-r}H${x + w - r}a${r},${r} 0 0 1 ${r},${r}V${y + h}Z`;
    }

    function drawAllMaterialCurves(records, all = []) {
        buildLiveModel(records.filter(done), all);
        renderLiveLegend();
        renderLiveChart();
        renderLiveSummary();
    }

    function buildLiveModel(rows, all) {
        const jakartaHour = Number(new Intl.DateTimeFormat('en-GB', {
            timeZone:'Asia/Jakarta', hour:'2-digit', hourCycle:'h23'
        }).format(new Date()));
        const parsed = [];
        rows.forEach(row => {
            const raw = clean(row.recorded_at).replace('T', ' ');
            const hour = Number(raw.slice(11, 13));
            if (raw.slice(0, 10) !== state.today || !Number.isInteger(hour) || hour < 0 || hour > 23) return;
            const name = clean(row.item_type || 'Unnamed material').trim() || 'Unnamed material';
            parsed.push({name, key:name.toLocaleLowerCase('en-US'), unit:displayUnit(row.unit || 'bag'), hour, minute:hour * 60 + (Number(raw.slice(14, 16)) || 0), qty:toQty(row)});
        });
        const hours = Math.max(1, jakartaHour + 1, ...parsed.map(p => p.hour + 1));
        const map = new Map();
        parsed.forEach(p => {
            if (!map.has(p.key)) {
                map.set(p.key, {key:p.key, name:p.name, unit:p.unit, values:Array(hours).fill(0), counts:Array(hours).fill(0), total:0, count:0});
            }
            const m = map.get(p.key);
            m.values[p.hour] += p.qty;
            m.counts[p.hour] += 1;
            m.total += p.qty;
            m.count += 1;
        });
        live.hours = hours;
        live.entries = parsed;
        live.materials = Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name, 'en-US'));
        live.cancelled = all.filter(r => displayStatus(r.status) === 'Cancelled').length;
        live.pending = all.filter(r => displayStatus(r.status) === 'Pending').length;
        if (live.hover != null && live.hover >= hours) live.hover = null;
    }

    function visibleLive() {
        let vis = live.materials.filter(m => !live.hidden.has(m.key));
        if (!vis.length && live.materials.length) { live.hidden.clear(); vis = live.materials.slice(); }
        return vis;
    }

    function renderLiveChart() {
        const svg = $('live-chart'), stage = $('live-stage');
        const W = Math.floor(stage.clientWidth);
        const H = Math.floor(svg.getBoundingClientRect().height) || 390;
        if (W < 240) return;
        svg.replaceChildren();
        svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
        svg.setAttribute('preserveAspectRatio', 'xMinYMin meet');
        live.band = null;
        live.geo = null;

        if (!live.materials.length) {
            svg.append(svgNode('text', {x:W / 2, y:H / 2 - 8, 'text-anchor':'middle', fill:'#365979', 'font-size':'18', 'font-weight':'700'}, 'No completed outflow today'));
            svg.append(svgNode('text', {x:W / 2, y:H / 2 + 19, 'text-anchor':'middle', fill:'#8197ad', 'font-size':'12'}, 'The chart will update when transactions are synced.'));
            return;
        }

        const vis = visibleLive();
        const hours = live.hours;
        const totals = Array.from({length:hours}, (_, h) => vis.reduce((s, m) => s + m.values[h], 0));
        const scale = calculateScale([Math.max(0, ...totals, HOURLY_CAPACITY)]);
        const L = Math.max(40, number(scale.maximum).length * 7 + 20), R = 14, T = 28, B = 30;
        const PW = W - L - R, PH = H - T - B;
        const stepX = PW / hours;
        const bw = Math.max(4, Math.min(30, stepX * 0.7));
        const y = v => T + PH - Math.max(0, v) / scale.maximum * PH;
        const cx = h => L + stepX * (h + 0.5);
        live.geo = {L, R, T, PH, W, H, stepX, hours, cx};

        const units = Array.from(new Set(vis.map(m => m.unit)));
        svg.append(svgNode('text', {x:L, y:14, fill:LC.muted, 'font-size':'11', 'font-weight':'600'},
            `Outflow per hour · ${units.length === 1 ? units[0] : 'mixed units'}`));

        const ticks = Math.max(1, Math.round(scale.maximum / scale.step));
        for (let i = 0; i <= ticks; i++) {
            const v = i * scale.step, py = y(v);
            svg.append(svgNode('line', {x1:L, x2:W - R, y1:py, y2:py, stroke:i === 0 ? LC.axis : LC.grid, 'stroke-width':'1'}));
            svg.append(svgNode('text', {x:L - 9, y:py + 4, 'text-anchor':'end', fill:LC.muted, 'font-size':'11'}, number(v)));
        }
        const every = Math.max(1, Math.ceil(34 / stepX));
        for (let h = 0; h < hours; h += every) {
            svg.append(svgNode('text', {x:cx(h), y:H - 9, 'text-anchor':'middle', fill:LC.muted, 'font-size':'11'}, `${pad2(h)}:00`));
        }

        live.band = svgNode('rect', {x:L, y:T, width:stepX, height:PH, fill:LC.band, visibility:'hidden', 'pointer-events':'none'});
        svg.append(live.band);

        for (let h = 0; h < hours; h++) {
            let cum = 0;
            const parts = vis.map(m => ({m, v:m.values[h]})).filter(p => p.v > 0);
            parts.forEach((p, idx) => {
                const yTop = y(cum + p.v);
                const yBot = y(cum) - (idx > 0 ? 2 : 0);   // 2px gap between segments
                const hh = yBot - yTop;
                cum += p.v;
                if (hh <= 0.5) return;
                const x = cx(h) - bw / 2;
                const isTop = idx === parts.length - 1;
                svg.append(svgNode('path', {
                    d:isTop ? roundedColumn(x, yTop, bw, hh, 4) : `M${x},${yTop}h${bw}v${hh}h${-bw}Z`,
                    fill:materialColor(p.m.name)
                }));
            });
        }

        if (HOURLY_CAPACITY > 0) {
            svg.append(svgNode('line', {x1:L, x2:W - R, y1:y(HOURLY_CAPACITY), y2:y(HOURLY_CAPACITY), stroke:LC.muted, 'stroke-width':'1.5'}));
            svg.append(svgNode('text', {x:W - R - 2, y:y(HOURLY_CAPACITY) - 6, 'text-anchor':'end', fill:LC.ink, 'font-size':'11', 'font-weight':'600'}, `Max capacity ${number(HOURLY_CAPACITY)}`));
        }

        // Label only the busiest hour and the latest hour.
        const peakV = Math.max(0, ...totals);
        if (peakV > 0) {
            const peak = totals.indexOf(peakV);
            const putLabel = h => svg.append(svgNode('text', {
                x:cx(h), y:Math.max(T - 4, y(totals[h]) - 6), 'text-anchor':'middle',
                fill:LC.ink, 'font-size':'11', 'font-weight':'700'
            }, number(totals[h])));
            putLabel(peak);
            const last = hours - 1;
            if (last !== peak && totals[last] > 0 && Math.abs(last - peak) * stepX > 46) putLabel(last);
        }

        if (live.hover != null) {
            live.band.setAttribute('x', L + stepX * live.hover);
            live.band.setAttribute('width', stepX);
            live.band.setAttribute('visibility', 'visible');
            if (!$('live-tooltip').hidden) buildLiveTip(live.hover);
        }
    }

    function buildLiveTip(h) {
        const tip = $('live-tooltip');
        tip.replaceChildren();
        const add = (cls, text, parent) => {
            const el = document.createElement('div');
            el.className = cls;
            if (text != null) el.textContent = text;
            (parent || tip).append(el);
            return el;
        };
        add('tt-h', `${pad2(h)}:00 – ${pad2(h)}:59`);
        const vis = visibleLive();
        const rows = vis.map(m => ({m, v:m.values[h]})).filter(r => r.v > 0).sort((a, b) => b.v - a.v);
        if (!rows.length) { add('tt-r', 'No completed outflow'); return; }
        rows.slice(0, 10).forEach(r => {
            const row = add('tt-r');
            const key = document.createElement('i');
            key.style.background = materialColor(r.m.name);
            const name = document.createElement('span');
            name.className = 'n';
            name.textContent = r.m.name;
            const val = document.createElement('span');
            val.className = 'v';
            val.textContent = `${number(r.v)} ${r.m.unit}`;
            row.append(key, name, val);
        });
        if (rows.length > 10) add('tt-more', `+${rows.length - 10} more`);
        add('tt-sep');
        const byUnit = new Map();
        let trx = 0;
        rows.forEach(r => { byUnit.set(r.m.unit, (byUnit.get(r.m.unit) || 0) + r.v); trx += r.m.counts[h]; });
        const total = add('tt-r');
        const tn = document.createElement('span'); tn.className = 'n'; tn.textContent = 'Total';
        const tv = document.createElement('span'); tv.className = 'v'; tv.textContent = fmtUnits(byUnit);
        total.append(tn, tv);
        const tr = add('tt-r');
        const rn = document.createElement('span'); rn.className = 'n'; rn.textContent = 'Transactions';
        const rv = document.createElement('span'); rv.className = 'v'; rv.textContent = String(trx);
        tr.append(rn, rv);
    }

    function setLiveHover(h, e) {
        live.hover = h;
        const tip = $('live-tooltip'), g = live.geo;
        if (live.band) {
            if (h == null || !g) live.band.setAttribute('visibility', 'hidden');
            else {
                live.band.setAttribute('x', g.L + g.stepX * h);
                live.band.setAttribute('visibility', 'visible');
            }
        }
        if (h == null || !g) { tip.hidden = true; return; }
        buildLiveTip(h);
        tip.hidden = false;
        const sr = $('live-stage').getBoundingClientRect();
        let x = (e ? e.clientX - sr.left : g.cx(h)) + 14;
        const y = e ? e.clientY - sr.top + 14 : g.T + 8;
        const tw = tip.offsetWidth, th = tip.offsetHeight;
        if (x + tw > sr.width - 6) x -= tw + 28;
        tip.style.left = `${Math.max(6, x)}px`;
        tip.style.top = `${Math.max(6, Math.min(y, sr.height - th - 6))}px`;
    }

    function renderLiveLegend() {
        const root = document.querySelector('.chart-foot .chart-legend');
        if (!root) return;
        const sig = live.materials.map(m => m.key).join('|') + '#' + Array.from(live.hidden).sort().join('|') + '#' + HOURLY_CAPACITY;
        if (sig === live.legendSig) return;
        live.legendSig = sig;
        root.replaceChildren();
        if (!live.materials.length) {
            const text = document.createElement('span');
            text.textContent = 'No data to display.';
            root.append(text);
            return;
        }
        live.materials.forEach(m => {
            const item = document.createElement('span');
            item.className = 'lg-bar';
            item.dataset.key = m.key;
            item.setAttribute('role', 'button');
            item.tabIndex = 0;
            item.setAttribute('aria-pressed', live.hidden.has(m.key) ? 'false' : 'true');
            item.title = 'Show or hide this material';
            const swatch = document.createElement('i');
            swatch.style.background = materialColor(m.name);
            const label = document.createElement('span');
            label.textContent = m.name;
            item.append(swatch, label);
            const toggle = () => {
                if (live.hidden.has(m.key)) live.hidden.delete(m.key);
                else if (live.materials.length - live.hidden.size > 1) live.hidden.add(m.key);
                else return;
                renderLiveLegend();
                renderLiveChart();
                renderLiveSummary();
                const again = Array.from(root.children).find(el => el.dataset && el.dataset.key === m.key);
                if (again) again.focus();
            };
            item.addEventListener('click', toggle);
            item.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggle(); }
            });
            root.append(item);
        });
        if (HOURLY_CAPACITY > 0) {
            const cap = document.createElement('span');
            cap.className = 'lg-line';
            cap.style.cursor = 'default';
            const swatch = document.createElement('i');
            swatch.style.background = LC.muted;
            const label = document.createElement('span');
            label.textContent = 'Max capacity per hour';
            cap.append(swatch, label);
            root.append(cap);
        }
    }

    function renderLiveSummary() {
        const vis = visibleLive();
        const hours = live.hours;
        const byUnit = new Map();
        const hourTotals = Array(hours).fill(0);
        let trx = 0, grand = 0;
        vis.forEach(m => {
            byUnit.set(m.unit, (byUnit.get(m.unit) || 0) + m.total);
            trx += m.count;
            grand += m.total;
            m.values.forEach((v, h) => { hourTotals[h] += v; });
        });
        const unitLabel = byUnit.size === 1 ? Array.from(byUnit.keys())[0] : '';

        $('ls-total').textContent = fmtUnits(byUnit);
        $('ls-total-sub').textContent = `${vis.length} material${vis.length === 1 ? '' : 's'}`;

        $('ls-trx').textContent = number(trx);
        const extra = [];
        if (live.cancelled > 0) extra.push(`${number(live.cancelled)} cancelled`);
        if (live.pending > 0) extra.push(`${number(live.pending)} pending`);
        $('ls-trx-sub').textContent = ['completed', ...extra].join(' · ');

        const peakV = Math.max(0, ...hourTotals);
        if (peakV > 0) {
            $('ls-peak').textContent = `${pad2(hourTotals.indexOf(peakV))}:00`;
            $('ls-peak-sub').textContent = `${number(peakV)} ${unitLabel}`.trim();
        } else {
            $('ls-peak').textContent = '–';
            $('ls-peak-sub').textContent = 'no outflow yet';
        }

        const root = $('ls-shifts');
        root.replaceChildren();
        SHIFTS.forEach(s => {
            const sUnit = new Map();
            let sTotal = 0;
            // Shift totals use each transaction's exact minute, so 06:55 and 23:30 cut correctly.
            const visKeys = new Set(vis.map(m => m.key));
            const unitOf = new Map(vis.map(m => [m.key, m.unit]));
            live.entries.forEach(e => {
                if (e.qty > 0 && visKeys.has(e.key) && inShift(e.minute, s)) {
                    const u = unitOf.get(e.key);
                    sUnit.set(u, (sUnit.get(u) || 0) + e.qty);
                    sTotal += e.qty;
                }
            });
            const row = document.createElement('div');
            row.className = 'ls-shift';
            const top = document.createElement('div');
            top.className = 'ls-shift-top';
            const name = document.createElement('span');
            name.textContent = s.name;
            const hoursText = document.createElement('small');
            hoursText.textContent = `${s.from}–${s.to}`;
            name.append(hoursText);
            const qty = document.createElement('b');
            qty.textContent = fmtUnits(sUnit);
            top.append(name, qty);
            const bar = document.createElement('div');
            bar.className = 'ls-bar';
            const fill = document.createElement('span');
            fill.style.width = `${grand > 0 ? (sTotal / grand * 100).toFixed(1) : 0}%`;
            bar.append(fill);
            row.append(top, bar);
            root.append(row);
        });
    }

    function bindLiveChart() {
        const svg = $('live-chart'), stage = $('live-stage');
        svg.setAttribute('tabindex', '0');
        const indexAt = e => {
            const g = live.geo;
            if (!g) return null;
            const r = svg.getBoundingClientRect();
            const h = Math.floor((e.clientX - r.left - g.L) / g.stepX);
            return h >= 0 && h < g.hours ? h : null;
        };
        svg.addEventListener('pointermove', e => setLiveHover(indexAt(e), e));
        svg.addEventListener('pointerleave', () => setLiveHover(null));
        svg.addEventListener('blur', () => setLiveHover(null));
        svg.addEventListener('keydown', e => {
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            e.preventDefault();
            const base = live.hover == null ? live.hours - 1 : live.hover;
            setLiveHover(Math.max(0, Math.min(live.hours - 1, base + (e.key === 'ArrowRight' ? 1 : -1))), null);
        });
        if (window.ResizeObserver) {
            let w = 0, h = 0;
            new ResizeObserver(() => {
                const nw = Math.floor(stage.clientWidth), nh = Math.floor(svg.getBoundingClientRect().height);
                if (nw !== w || nh !== h) { w = nw; h = nh; renderLiveChart(); }
            }).observe(stage);
        } else {
            window.addEventListener('resize', renderLiveChart);
        }
    }
    function renderCurveLegend(materials, chart='live') {
        const root=chart==='live' ? document.querySelector('.chart-foot .chart-legend') : $('detail-legend');
        if(!root) return;
        root.replaceChildren();
        root.style.flexWrap='wrap';
        if(!materials.length){const text=document.createElement('span');text.textContent='No data to display.';root.append(text);return;}
        materials.forEach((material,index)=>{
            const item=document.createElement('span');
            item.setAttribute('role','button');item.setAttribute('tabindex','0');item.setAttribute('aria-pressed','true');item.title='Select to show or hide this material bar series';
            item.style.cssText='display:inline-flex;align-items:center;gap:7px;padding:6px 9px;border:1px solid #dce8f3;border-radius:8px;background:#f8fbff;font-size:11px;color:#355571;white-space:normal;overflow-wrap:anywhere;cursor:pointer;';
            const swatch=document.createElement('i');swatch.style.cssText=`display:inline-block;width:22px;height:4px;border-radius:5px;background:${materialColor(material.name)};flex:none;`;
            const label=document.createElement('span');label.textContent=material.name;item.append(swatch,label);
            const toggle=()=>{
                const hidden=item.getAttribute('aria-pressed')==='false';
                item.setAttribute('aria-pressed',hidden?'true':'false');
                const svg=$(chart==='live'?'live-chart':'detail-chart');
                const series=svg.querySelector(`[data-series-index="${index}"]`);
                if(series) series.style.display=hidden?'':'none';
            };
            item.addEventListener('click',toggle);item.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();toggle();}});
            root.append(item);
        });
    }

    // The filtered detail chart displays grouped material columns and a stepped total-output line.
    function drawDetailPolygons(records, grouping, selectedMaterial='') {
        const svg=$('detail-chart'),legend=$('detail-legend');
        svg.replaceChildren();legend.replaceChildren();
        const W=1180,H=300,L=76,R=95,T=25,B=52,PW=W-L-R,PH=H-T-B;
        svg.setAttribute('preserveAspectRatio','none');
        const rows=records.filter(done).slice().sort((a,b)=>clean(a.recorded_at).localeCompare(clean(b.recorded_at)));
        const materialsMap=new Map(),categories=new Map();
        rows.forEach((row,index)=>{
            const name=clean(row.item_type||'Unnamed material').trim()||'Unnamed material';
            if(selectedMaterial&&name.toLocaleLowerCase('en-US')!==selectedMaterial.toLocaleLowerCase('en-US'))return;
            const key=name.toLocaleLowerCase('en-US');if(!materialsMap.has(key))materialsMap.set(key,{name,unit:displayUnit(row.unit||'bag'),values:new Map()});
            const raw=clean(row.recorded_at);let keyTime,label;
            if(grouping==='month'){keyTime=raw.slice(0,7);label=keyTime}
            else if(grouping==='hour'){keyTime=raw.slice(0,13);label=raw.slice(11,13)+':00'}
            else{keyTime=raw.slice(0,10);label=formatDate(keyTime)}
            if(!categories.has(keyTime))categories.set(keyTime,{key:keyTime,label});
            const series=materialsMap.get(key);series.values.set(keyTime,(series.values.get(keyTime)||0)+toQty(row));
        });
        // Fill missing intervals so the trend shows zero activity instead of skipping empty periods.
        const rangeStart = state.start;
        const rangeEnd = state.end;
        if (grouping === 'hour') {
            const startAt = new Date(`${rangeStart}T${$('detail-time-start').value || '00:00'}:00`);
            const endAt = new Date(`${rangeEnd}T${$('detail-time-end').value || '23:59'}:00`);
            if (Number.isFinite(startAt.getTime()) && Number.isFinite(endAt.getTime()) && endAt >= startAt) {
                const cursor = new Date(startAt);
                let guard = 0;
                while (cursor <= endAt && guard < 745) {
                    const key = `${cursor.getFullYear()}-${String(cursor.getMonth()+1).padStart(2,'0')}-${String(cursor.getDate()).padStart(2,'0')} ${String(cursor.getHours()).padStart(2,'0')}`;
                    if (!categories.has(key)) categories.set(key,{key,label:rangeStart===rangeEnd?`${key.slice(11,13)}:00`:`${key.slice(5,10)} ${key.slice(11,13)}:00`});
                    cursor.setHours(cursor.getHours()+1);
                    guard++;
                }
            }
        } else if (grouping === 'month') {
            const cursor = new Date(`${rangeStart.slice(0,7)}-01T12:00:00`);
            const endMonth = rangeEnd.slice(0,7);
            let guard = 0;
            while (dayString(cursor).slice(0,7) <= endMonth && guard < 366) {
                const key = dayString(cursor).slice(0,7);
                if (!categories.has(key)) categories.set(key,{key,label:new Intl.DateTimeFormat('en-US',{month:'short',year:'numeric',timeZone:'Asia/Jakarta'}).format(cursor)});
                cursor.setMonth(cursor.getMonth()+1);
                guard++;
            }
        } else {
            const cursor = new Date(`${rangeStart}T12:00:00`);
            const endAt = new Date(`${rangeEnd}T12:00:00`);
            let guard = 0;
            while (cursor <= endAt && guard < 367) {
                const key = dayString(cursor);
                if (!categories.has(key)) categories.set(key,{key,label:formatDate(key)});
                cursor.setDate(cursor.getDate()+1);
                guard++;
            }
        }
        const visibleCategories=Array.from(categories.values()).sort((a,b)=>a.key.localeCompare(b.key));
        const materials=Array.from(materialsMap.values()).sort((a,b)=>a.name.localeCompare(b.name,'en-US'));
        if(!materials.length||!visibleCategories.length){svg.append(svgNode('text',{x:W/2,y:H/2,'text-anchor':'middle',fill:'#8197ad','font-size':'14'},'No data matches these filters.'));return;}
        const categoriesForChart=visibleCategories.map(cat=>({key:cat.key,label:cat.label.slice(0,15)}));
        drawGroupedProductionChart(svg,materials,categoriesForChart,{width:W,height:H,right:R,bottom:B,labelCount:10,axisLabel:'Production quantity'});
        renderCurveLegend(materials,'detail');
        const totalLegend=document.createElement('span');
        totalLegend.style.cssText='display:inline-flex;align-items:center;gap:7px;padding:6px 9px;border:1px solid #dce8f3;border-radius:8px;background:#f8fbff;font-size:11px;color:#355571;';
        const totalSwatch=document.createElement('i');totalSwatch.style.cssText='display:inline-block;width:22px;height:3px;background:#174f9b;flex:none;';
        const totalLabel=document.createElement('span');totalLabel.textContent='Total output · step line';
        totalLegend.append(totalSwatch,totalLabel);legend.append(totalLegend);
    }

    async function loadLive() {
        if(state.isLoadingLive || document.hidden) return;
        state.isLoadingLive = true;
        const seq = ++state.liveRequestNumber;
        try {
            const today = dayString();
            if (today !== state.today) {
                state.today = today;
                $('date-start').value = today;
                $('date-end').value = today;
            }
            const data = await fetchData('live', {date: state.today});
            if (seq !== state.liveRequestNumber) return;
            const rows = (data.records || []).filter(done);
            state.lastLiveRows = rows;
            drawAllMaterialCurves(rows, data.records || []);
            state.lastSuccessAt = new Date();
            state.liveError = false;
            setConnection(true, 'API CONNECTED');
            const count = rows.length;
            const totalsByUnit = new Map();
            rows.forEach(row => {
                const unit = displayUnit(row.unit || 'bag');
                totalsByUnit.set(unit, (totalsByUnit.get(unit) || 0) + toQty(row));
            });
            const quantitySummary = Array.from(totalsByUnit.entries())
                .map(([unit, total]) => `${number(total)} ${unit}`)
                .join(' · ');
            $('live-meta').textContent = `${count} completed transactions${quantitySummary ? ' · ' + quantitySummary : ''} · Updated ${formatTime(data.server_time || '')} WIB`;
            setNotice(count ? `Monitoring ${count} completed transactions today. Refreshes every 5 seconds.` : 'No completed transactions today.');
        } catch (error) {
            state.liveError = true;
            setConnection(false, 'DATA UNAVAILABLE');
            setNotice(`Unable to load today's data: ${error.message}. Check the LAN server and API configuration.`, true);
        } finally {
            state.isLoadingLive = false;
        }
    }
    function toggleDrawer(id,buttonId) {
        const drawer = $(id);
        const button = $(buttonId);
        const opened = drawer.classList.toggle('open');
        button.setAttribute('aria-expanded',opened?'true':'false');
        return opened;
    }
    function renderMaterialOptions() {
        const root = $('material-options');
        const query = $('material-search').value.toLowerCase().trim();
        const options = ['All materials',...state.materials];
        const matched = options.filter(item => item.toLowerCase().includes(query));
        root.replaceChildren();
        matched.slice(0,300).forEach(item => {
            const button = document.createElement('button');
            button.type = 'button';
            button.role = 'option';
            button.textContent = item;
            button.classList.toggle('active',item === state.material);
            button.addEventListener('click',() => {
                state.material = item === 'All materials' ? '' : item;
                $('material-search').value = state.material;
                root.hidden = true;
            });
            root.append(button);
        });
        if (!matched.length) {
            const empty = document.createElement('div');
            empty.className = 'empty';
            empty.textContent = 'No materials found.';
            root.append(empty);
        }
        root.hidden = false;
    }
    async function loadMaterials() {
        try {
            const result = await fetchData('materials');
            state.materials = result.items || [];
        } catch (error) {
            state.materials = [];
        }
    }
    function applyFilterValues() {
        state.start = $('date-start').value;
        state.end = $('date-end').value;
        state.grouping = $('detail-group').value;
        const input = $('material-search').value.trim();
        state.material = input.toLowerCase() === 'all materials' ? '' : input;
        validateRange();
    }
    async function showFilteredTrend() {
        const button = $('apply-detail');
        if (button.disabled) return;
        button.disabled = true;
        try {
            applyFilterValues();
            const timeStart = $('detail-time-start').value || '00:00';
            const timeEnd = $('detail-time-end').value || '23:59';
            if (state.start === state.end && timeStart > timeEnd) {
                throw new Error('The start time cannot be later than the end time on the same date.');
            }

            state.historyStart = state.start;
            state.historyEnd = state.end;
            state.historyTrendGrouping = chooseGroup([], state.start, state.end, state.grouping);
            state.historyTrendTimeStart = timeStart;
            state.historyTrendTimeEnd = timeEnd;
            state.historyPage = 0;
            $('history-date-start').value = state.historyStart;
            $('history-date-end').value = state.historyEnd;

            state.historyOpened = true;
            if (!$('history-drawer').classList.contains('open')) {
                toggleDrawer('history-drawer', 'toggle-history');
            }
            if ($('filter-drawer').classList.contains('open')) {
                toggleDrawer('filter-drawer', 'toggle-filter');
            }
            await loadHistory();
        } catch (error) {
            $('history-info').textContent = `Unable to display trend: ${error.message}`;
        } finally {
            button.disabled = false;
        }
    }
    function buildHistoryRow(row) {
        const tr = document.createElement('tr');
        const values = [
            formatTimestamp(row.recorded_at),
            clean(row.item_type||'—'),
            `${number(row.quantity)} ${displayUnit(row.unit||'bag')}`,
            clean(row.pic||'—'),
            displayStatus(row.status),
            clean(row.source_name||'—')
        ];
        values.forEach((value,index) => {
            const td = document.createElement('td');
            td.textContent = value;
            if (index===1) td.className='material';
            if (index===2) td.className='qty';
            tr.append(td);
        });
        return tr;
    }
    function renderHistory(rows) {
        const body = $('history-body');
        body.replaceChildren();
        if (!rows.length) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 6;
            td.className = 'empty';
            td.textContent = 'No transactions match your search.';
            tr.append(td);
            body.append(tr);
        } else {
            rows.forEach(row => body.append(buildHistoryRow(row)));
        }
        $('history-info').textContent = `${number(state.historyCount)} records · page ${state.historyPage+1} · showing ${rows.length} transactions`;
        $('history-prev').disabled = state.historyPage===0;
        $('history-next').disabled = (state.historyPage+1)*HISTORY_PAGE_SIZE >= state.historyCount;
    }

    // ================================================================
    // HISTORY TREND: same style as the Live chart — stacked columns per
    // material, one shared hover readout, a legend that rescales the axis,
    // and a label only on the busiest interval.
    // ================================================================
    const hist = {hidden:new Set(), model:null};

    function renderHistoryTrend(rows, truncated = false) {
        const svg = $('history-trend-chart');
        const legend = $('history-trend-legend');
        const meta = $('history-trend-meta');
        const info = $('history-trend-info');
        const W = 1180, H = 340;
        const showEmpty = (text, metaText, infoText) => {
            hist.model = null;
            svg.replaceChildren();
            legend.replaceChildren();
            svg.style.width = '';
            svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
            svg.append(svgNode('text', {x:W / 2, y:H / 2, 'text-anchor':'middle', fill:'#8197ad', 'font-size':'14', 'font-weight':'600'}, text));
            meta.textContent = metaText;
            info.textContent = infoText;
        };

        if (!rows.length) {
            showEmpty('No data in this date range.', 'No transactions match these filters.', 'The trend will appear when data is available.');
            return;
        }

        const rowDates = rows.map(row => clean(row.recorded_at).slice(0, 10)).filter(validDate).sort();
        let start = (state.historyStart && validDate(state.historyStart)) ? state.historyStart : rowDates[0];
        let end = (state.historyEnd && validDate(state.historyEnd)) ? state.historyEnd : rowDates[rowDates.length - 1];
        if (!start || !end || start > end) {
            showEmpty('Select a valid date range.', 'Select a valid date range.', 'The start date must be on or before the end date.');
            return;
        }

        // Keep the chart readable over very long ranges.
        const dayMs = 86400000;
        const startDate0 = new Date(`${start}T12:00:00`);
        const endDate0 = new Date(`${end}T12:00:00`);
        if (Math.floor((endDate0 - startDate0) / dayMs) + 1 > 366) {
            start = dayString(new Date(endDate0.getTime() - 365 * dayMs));
        }

        let grouping = state.historyTrendGrouping || 'day';
        const rangeDays = Math.floor((new Date(`${end}T12:00:00`) - new Date(`${start}T12:00:00`)) / dayMs) + 1;
        if (grouping === 'hour' && rangeDays > 31) grouping = rangeDays > 90 ? 'month' : 'day';
        if (grouping === 'day' && rangeDays > 366) grouping = 'month';
        const timeStart = state.historyTrendTimeStart || '00:00';
        const timeEnd = state.historyTrendTimeEnd || '23:59';
        const startStamp = parseRecordedAt(`${start} ${timeStart}:00`);
        const endStamp = parseRecordedAt(`${end} ${timeEnd}:59`);
        if (!Number.isFinite(startStamp) || !Number.isFinite(endStamp) || startStamp > endStamp) {
            showEmpty('Select a valid time range.', 'Invalid time range.', 'The selected start time must be before the end time.');
            return;
        }

        // Categories (X axis). Empty intervals stay visible as zero.
        const categories = new Map();
        const addCategory = (key, label) => { if (!categories.has(key)) categories.set(key, {key, label}); };
        const keyOf = d => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
        if (grouping === 'hour') {
            const cursor = new Date(`${start}T${timeStart}:00`);
            const last = new Date(`${end}T${timeEnd}:59`);
            cursor.setMinutes(0, 0, 0);
            let guard = 0;
            while (cursor <= last && guard < 745) {
                const key = `${keyOf(cursor)} ${pad2(cursor.getHours())}`;
                addCategory(key, start === end ? `${key.slice(11, 13)}:00` : `${key.slice(5, 10)} ${key.slice(11, 13)}:00`);
                cursor.setHours(cursor.getHours() + 1);
                guard++;
            }
        } else if (grouping === 'month') {
            const cursor = new Date(`${start.slice(0, 7)}-01T12:00:00`);
            const lastMonth = end.slice(0, 7);
            let guard = 0;
            while (keyOf(cursor).slice(0, 7) <= lastMonth && guard < 366) {
                const key = keyOf(cursor).slice(0, 7);
                addCategory(key, new Intl.DateTimeFormat('en-US', {month:'short', year:'numeric', timeZone:'Asia/Jakarta'}).format(cursor));
                cursor.setMonth(cursor.getMonth() + 1);
                guard++;
            }
        } else {
            const cursor = new Date(`${start}T12:00:00`);
            const last = new Date(`${end}T12:00:00`);
            let guard = 0;
            while (cursor <= last && guard < 367) {
                const key = keyOf(cursor);
                addCategory(key, `${key.slice(5, 7)}/${key.slice(8, 10)}`);
                cursor.setDate(cursor.getDate() + 1);
                guard++;
            }
        }

        // Group by material.
        const materialMap = new Map();
        const filteredRows = rows.filter(row => {
            if (!done(row)) return false;
            const stamp = parseRecordedAt(row.recorded_at);
            return Number.isFinite(stamp) && stamp >= startStamp && stamp <= endStamp;
        });
        filteredRows.forEach(row => {
            const raw = clean(row.recorded_at).replace('T', ' ');
            const key = grouping === 'hour' ? raw.slice(0, 13) : grouping === 'month' ? raw.slice(0, 7) : raw.slice(0, 10);
            if (!categories.has(key)) return;
            const name = clean(row.item_type || 'Unnamed material').trim() || 'Unnamed material';
            const mk = name.toLocaleLowerCase('en-US');
            if (!materialMap.has(mk)) {
                materialMap.set(mk, {key:mk, name, unit:displayUnit(row.unit || 'bag'), total:0, values:new Map(), counts:new Map()});
            }
            const m = materialMap.get(mk);
            const qty = toQty(row);
            m.total += qty;
            m.values.set(key, (m.values.get(key) || 0) + qty);
            m.counts.set(key, (m.counts.get(key) || 0) + 1);
        });

        const cats = Array.from(categories.values()).sort((a, b) => a.key.localeCompare(b.key));
        const materials = Array.from(materialMap.values()).sort((a, b) => a.name.localeCompare(b.name, 'en-US'));
        if (!materials.length || !cats.length) {
            showEmpty('No completed transactions to chart.', `${formatDate(start)} – ${formatDate(end)} · ${grouping} trend`, 'No completed data matches the selected date and time range.');
            return;
        }

        hist.model = {materials, cats, grouping};
        meta.textContent = `${formatDate(start)} – ${formatDate(end)} · ${materials.length} material · ${grouping} trend`;
        info.textContent = `${number(filteredRows.length)} completed transactions reviewed${truncated ? ' · trend limited to the latest 10,000 records' : ''}. Hover a column for details.`;
        drawHistoryTrend();
    }

    function drawHistoryTrend() {
        const mdl = hist.model;
        if (!mdl) return;
        const {materials, cats, grouping} = mdl;
        const svg = $('history-trend-chart');
        const legend = $('history-trend-legend');
        const stage = $('history-trend-stage');

        // Visible materials; at least one must stay on.
        hist.hidden = new Set(Array.from(hist.hidden).filter(k => materials.some(m => m.key === k)));
        if (hist.hidden.size >= materials.length) hist.hidden.clear();
        const vis = materials.filter(m => !hist.hidden.has(m.key));

        const n = cats.length;
        const H = 340, T = 28, B = 34, R = 18;
        const totals = cats.map(c => vis.reduce((s, m) => s + (m.values.get(c.key) || 0), 0));
        const scale = calculateScale([Math.max(0, ...totals)]);
        const L = Math.max(40, number(scale.maximum).length * 7 + 20);
        const W = Math.max(1180, n * 18 + L + R);
        const PW = W - L - R, PH = H - T - B;
        const stepX = PW / n;
        const bw = Math.max(3, Math.min(30, stepX * 0.7));
        const y = v => T + PH - Math.max(0, v) / scale.maximum * PH;
        const cx = i => L + stepX * (i + 0.5);

        svg.replaceChildren();
        svg.style.width = W > 1180 ? `${W}px` : '';
        svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
        svg.setAttribute('preserveAspectRatio', 'xMinYMin meet');

        const units = Array.from(new Set(vis.map(m => m.unit)));
        const unitText = units.length === 1 ? units[0] : 'mixed units';
        svg.append(svgNode('text', {x:L, y:14, fill:LC.muted, 'font-size':'11', 'font-weight':'600'},
            `Outflow per ${grouping} · ${unitText}`));

        const ticks = Math.max(1, Math.round(scale.maximum / scale.step));
        for (let i = 0; i <= ticks; i++) {
            const v = i * scale.step, py = y(v);
            svg.append(svgNode('line', {x1:L, x2:W - R, y1:py, y2:py, stroke:i === 0 ? LC.axis : LC.grid, 'stroke-width':'1'}));
            svg.append(svgNode('text', {x:L - 9, y:py + 4, 'text-anchor':'end', fill:LC.muted, 'font-size':'11'}, number(v)));
        }
        const every = Math.max(1, Math.ceil(54 / stepX));
        cats.forEach((c, i) => {
            if (i % every !== 0) return;
            svg.append(svgNode('text', {x:cx(i), y:H - 11, 'text-anchor':'middle', fill:LC.muted, 'font-size':'10'}, c.label));
        });

        const band = svgNode('rect', {x:L, y:T, width:stepX, height:PH, fill:LC.band, visibility:'hidden', 'pointer-events':'none'});
        svg.append(band);

        // Stacked columns: 2px gap between segments, rounded top corners.
        cats.forEach((c, i) => {
            let cum = 0;
            const parts = vis.map(m => ({m, v:m.values.get(c.key) || 0})).filter(p => p.v > 0);
            parts.forEach((p, idx) => {
                const yTop = y(cum + p.v);
                const yBot = y(cum) - (idx > 0 ? 2 : 0);
                const hh = yBot - yTop;
                cum += p.v;
                if (hh <= 0.5) return;
                const x = cx(i) - bw / 2;
                const isTop = idx === parts.length - 1;
                svg.append(svgNode('path', {
                    d:isTop ? roundedColumn(x, yTop, bw, hh, 4) : `M${x},${yTop}h${bw}v${hh}h${-bw}Z`,
                    fill:materialColor(p.m.name)
                }));
            });
        });

        // Label only the busiest interval.
        const peakV = Math.max(0, ...totals);
        if (peakV > 0) {
            const pi = totals.indexOf(peakV);
            svg.append(svgNode('text', {x:cx(pi), y:Math.max(T - 4, y(peakV) - 6), 'text-anchor':'middle',
                fill:LC.ink, 'font-size':'11', 'font-weight':'700'}, number(peakV)));
        }

        // One shared tooltip listing every material at the hovered interval.
        let tip = $('history-trend-tip');
        if (!tip) {
            tip = document.createElement('div');
            tip.id = 'history-trend-tip';
            tip.className = 'chart-tooltip';
            stage.append(tip);
        }
        tip.hidden = true;
        const hide = () => { band.setAttribute('visibility', 'hidden'); tip.hidden = true; };
        const buildTip = i => {
            tip.replaceChildren();
            const add = cls => { const el = document.createElement('div'); el.className = cls; tip.append(el); return el; };
            const line = (parent, name, value, color) => {
                if (color) { const k = document.createElement('i'); k.style.background = color; parent.append(k); }
                const a = document.createElement('span'); a.className = 'n'; a.textContent = name;
                const b = document.createElement('span'); b.className = 'v'; b.textContent = value;
                parent.append(a, b);
            };
            add('tt-h').textContent = cats[i].label;
            const rowsAt = vis.map(m => ({m, v:m.values.get(cats[i].key) || 0}))
                .filter(r => r.v > 0).sort((a, b) => b.v - a.v);
            if (!rowsAt.length) { add('tt-r').textContent = 'No completed outflow'; return; }
            rowsAt.slice(0, 10).forEach(r => line(add('tt-r'), r.m.name, `${number(r.v)} ${r.m.unit}`, materialColor(r.m.name)));
            if (rowsAt.length > 10) add('tt-more').textContent = `+${rowsAt.length - 10} more`;
            add('tt-sep');
            const byUnit = new Map();
            let trx = 0;
            rowsAt.forEach(r => { byUnit.set(r.m.unit, (byUnit.get(r.m.unit) || 0) + r.v); trx += r.m.counts.get(cats[i].key) || 0; });
            line(add('tt-r'), 'Total', fmtUnits(byUnit));
            line(add('tt-r'), 'Transactions', String(trx));
        };
        svg.onpointermove = e => {
            const ctm = svg.getScreenCTM();
            if (!ctm) return;
            const pt = svg.createSVGPoint();
            pt.x = e.clientX; pt.y = e.clientY;
            const p = pt.matrixTransform(ctm.inverse());
            const i = Math.floor((p.x - L) / stepX);
            if (i < 0 || i >= n) { hide(); return; }
            band.setAttribute('x', L + stepX * i);
            band.setAttribute('width', stepX);
            band.setAttribute('visibility', 'visible');
            buildTip(i);
            tip.hidden = false;
            const sr = stage.getBoundingClientRect();
            let tx = e.clientX - sr.left + stage.scrollLeft + 14;
            const ty = e.clientY - sr.top + 14;
            const tw = tip.offsetWidth, th = tip.offsetHeight;
            if (tx + tw > stage.scrollLeft + stage.clientWidth - 6) tx = e.clientX - sr.left + stage.scrollLeft - tw - 14;
            tip.style.left = `${Math.max(4, tx)}px`;
            tip.style.top = `${Math.max(4, Math.min(ty, stage.clientHeight - th - 4))}px`;
        };
        svg.onpointerleave = hide;

        // Legend: click to hide/show; the Y axis rescales.
        legend.replaceChildren();
        materials.forEach(m => {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.key = m.key;
            button.setAttribute('aria-pressed', hist.hidden.has(m.key) ? 'false' : 'true');
            button.title = `Show/hide ${m.name}`;
            const swatch = document.createElement('i');
            swatch.style.background = materialColor(m.name);
            const label = document.createElement('span');
            label.textContent = m.name;
            button.append(swatch, label);
            button.addEventListener('click', () => {
                if (hist.hidden.has(m.key)) hist.hidden.delete(m.key);
                else if (materials.length - hist.hidden.size > 1) hist.hidden.add(m.key);
                else return;
                drawHistoryTrend();
                const again = Array.from($('history-trend-legend').children).find(el => el.dataset.key === m.key);
                if (again) again.focus();
            });
            legend.append(button);
        });
    }

    async function loadHistoryTrend() {
        const requestNumber = ++state.historyTrendRequestNumber;
        const svg = $('history-trend-chart');
        const info = $('history-trend-info');
        svg.replaceChildren();
        svg.append(svgNode('text', {
            x:590, y:170, 'text-anchor':'middle',
            fill:'#8197ad', 'font-size':'13'
        }, 'Loading trend…'));
        info.textContent = 'Loading data for the selected History filters.';

        try {
            const allRows = [];
            let offset = 0;
            let total = 0;
            const maxRows = 10000;
            do {
                const data = await fetchData('history', {
                    start:state.historyStart,
                    end:state.historyEnd,
                    item:state.material,
                    q:state.historyQuery,
                    limit:HISTORY_PAGE_SIZE,
                    offset
                });
                if (requestNumber !== state.historyTrendRequestNumber) return;
                const batch = data.records || [];
                total = Number(data.count || 0);
                allRows.push(...batch);
                offset += batch.length;
                if (!batch.length || offset >= total || offset >= maxRows) break;
            } while (offset < total && offset < maxRows);

            if (requestNumber !== state.historyTrendRequestNumber) return;
            state.historyTrendRows = allRows;
            renderHistoryTrend(allRows, total > allRows.length);
        } catch (error) {
            if (requestNumber !== state.historyTrendRequestNumber) return;
            svg.replaceChildren();
            svg.append(svgNode('text', {
                x:590, y:170, 'text-anchor':'middle',
                fill:'#b54747', 'font-size':'13'
            }, 'Unable to load trend.'));
            info.textContent = error.message;
        }
    }

    async function loadHistory() {
        if (state.isLoadingHistory) return;
        state.isLoadingHistory = true;
        try {
            if ((state.historyStart && !validDate(state.historyStart)) ||
                (state.historyEnd && !validDate(state.historyEnd)) ||
                (state.historyStart && state.historyEnd && state.historyStart > state.historyEnd)) {
                throw new Error('Invalid History date range. The start date must be on or before the end date.');
            }
            const data = await fetchData('history',{
                start:state.historyStart,
                end:state.historyEnd,
                item:state.material,
                q:state.historyQuery,
                limit:HISTORY_PAGE_SIZE,
                offset:state.historyPage*HISTORY_PAGE_SIZE
            });
            state.historyRows = data.records || [];
            state.historyCount = Number(data.count || 0);
            renderHistory(state.historyRows);
            loadHistoryTrend();
        } catch (error) {
            $('history-info').textContent = `Unable to load History: ${error.message}`;
        } finally {
            state.isLoadingHistory = false;
        }
    }
    function csvCell(value) {
        const raw = clean(value);
        const safe = /^[=+@\-]/.test(raw) ? "'"+raw : raw;
        return '"'+safe.replace(/"/g,'""')+'"';
    }
    async function exportHistoryCsv() {
        const button = $('history-csv');
        if (button.disabled) return;
        button.disabled = true;
        const oldLabel = button.textContent;
        button.textContent = 'Preparing CSV…';
        try {
            const allRows = [];
            let offset = 0;
            let total = state.historyCount;
            do {
                const data = await fetchData('history', {
                    start: state.historyStart,
                    end: state.historyEnd,
                    item: state.material,
                    q: state.historyQuery,
                    limit: HISTORY_PAGE_SIZE,
                    offset
                });
                const pageRows = data.records || [];
                total = Number(data.count || 0);
                allRows.push(...pageRows);
                offset += pageRows.length;
                if (!pageRows.length || offset >= total) break;
            } while (offset < total);

            if (!allRows.length) {
                $('history-info').textContent = 'No data to export.';
                return;
            }
            const header = ['Date & Time','Material','Quantity','Unit','PIC','Status','Source'];
            const rows = allRows.map(r => [r.recorded_at,r.item_type,r.quantity,displayUnit(r.unit),r.pic,displayStatus(r.status),r.source_name]);
            const text = '\uFEFF'+[header,...rows].map(row => row.map(csvCell).join(',')).join('\r\n');
            const blob = new Blob([text],{type:'text/csv;charset=utf-8'});
            const url = URL.createObjectURL(blob);
            const anchor = document.createElement('a');
            anchor.href = url;
            anchor.download = `UREA_History_${state.historyStart || 'all'}_${state.historyEnd || 'all'}.csv`;
            document.body.append(anchor);
            anchor.click();
            anchor.remove();
            setTimeout(() => URL.revokeObjectURL(url),5000);
            $('history-info').textContent = `${number(allRows.length)} records exported to CSV.`;
        } catch (error) {
            $('history-info').textContent = `CSV export failed: ${error.message}`;
        } finally {
            button.disabled = false;
            button.textContent = oldLabel;
        }
    }
    async function toggleFullscreen() {
        const panel = $('live-panel');
        if (document.fullscreenElement) {
            await document.exitFullscreen();
        } else if (panel.requestFullscreen) {
            await panel.requestFullscreen();
        } else {
            setNotice('This browser does not support full screen mode.',true);
        }
    }
    function bindEvents() {
        $('fullscreen').addEventListener('click',toggleFullscreen);
        document.addEventListener('fullscreenchange',() => {
            $('fullscreen').textContent = document.fullscreenElement ? '✕ Exit full screen' : '⛶ Full screen';
        });
        $('refresh-live').addEventListener('click',loadLive);
        $('toggle-filter').addEventListener('click',async () => {
            if (toggleDrawer('filter-drawer','toggle-filter')) {
                await loadMaterials();
            }
        });
        $('toggle-history').addEventListener('click',() => {
            if (toggleDrawer('history-drawer','toggle-history')) {
                state.historyOpened = true;
                loadHistory();
            }
        });
        $('material-search').addEventListener('focus',renderMaterialOptions);
        $('material-search').addEventListener('input',renderMaterialOptions);
        $('material-toggle').addEventListener('click',() => {
            if (!$('material-options').hidden) $('material-options').hidden = true;
            else renderMaterialOptions();
        });
        document.addEventListener('click',event => {
            if (!$('material-combo').contains(event.target)) {
                $('material-options').hidden = true;
            }
        });
        $('apply-detail').addEventListener('click', showFilteredTrend);
        $('reset-detail').addEventListener('click',() => {
            state.material = '';
            $('material-search').value = '';
            $('date-start').value = state.today;
            $('date-end').value = state.today;
            $('detail-group').value = 'auto';
            $('detail-time-start').value = '00:00';
            $('detail-time-end').value = '23:59';
            $('material-options').hidden = true;
            state.historyPage = 0;
            if (state.historyOpened) loadHistory();
        });
        $('history-refresh').addEventListener('click',loadHistory);
        $('history-apply').addEventListener('click', () => {
            const start = $('history-date-start').value;
            const end = $('history-date-end').value;
            if ((start && !validDate(start)) || (end && !validDate(end)) || (start && end && start > end)) {
                $('history-info').textContent = 'Invalid date range: the start date must be on or before the end date.';
                return;
            }
            state.historyStart = start;
            state.historyEnd = end;
            state.historyTrendGrouping = 'day';
            state.historyTrendTimeStart = '00:00';
            state.historyTrendTimeEnd = '23:59';
            state.historyPage = 0;
            loadHistory();
        });
        $('history-reset').addEventListener('click', () => {
            $('history-date-start').value = '';
            $('history-date-end').value = '';
            state.historyStart = '';
            state.historyEnd = '';
            state.historyTrendGrouping = 'day';
            state.historyTrendTimeStart = '00:00';
            state.historyTrendTimeEnd = '23:59';
            state.historyPage = 0;
            loadHistory();
        });
        ['history-date-start', 'history-date-end'].forEach(id => {
            $(id).addEventListener('keydown', event => {
                if (event.key === 'Enter') $('history-apply').click();
            });
        });
        $('history-search').addEventListener('input',() => {
            state.historyQuery = $('history-search').value.trim();
            state.historyPage = 0;
            clearTimeout(bindEvents.historyDebounce);
            bindEvents.historyDebounce = setTimeout(loadHistory,350);
        });
        $('history-prev').addEventListener('click',() => {
            if (state.historyPage > 0) {
                state.historyPage--;
                loadHistory();
            }
        });
        $('history-next').addEventListener('click',() => {
            if ((state.historyPage+1)*HISTORY_PAGE_SIZE < state.historyCount) {
                state.historyPage++;
                loadHistory();
            }
        });
        $('history-csv').addEventListener('click',exportHistoryCsv);
        document.addEventListener('visibilitychange',() => {
            if (!document.hidden) loadLive();
        });
    }
    function boot() {
        bindEvents();
        drawAllMaterialCurves([]);
        bindLiveChart();
        loadLive();
        setInterval(loadLive,REFRESH_MS);
    }
    boot();
})();
</script>



</body>
</html>