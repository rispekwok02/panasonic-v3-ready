<?php
/**
 * PANASONIC SMART PRODUCTION NODE
 * NG WEIGHT COMPARISON
 * Membandingkan berat output setelah UREA/sebelum WIP dengan output setelah WIP.
 * Berat produk diambil otomatis dari Master Standard KOMPRESI:
 * berat per pcs (kg) = BOM (gram) / Cavity / 1000.
 * Konversi kemasan: 1 sak = 25 kg.
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');

const NG_KG_PER_SAK = 25.0; // 1 sak = 25 kg

function compressionProducts(): array
{
    static $products = null;
    if ($products === null) {
        $products = [
            ['name' => '021 COVER Black', 'code' => '61102191807'],
            ['name' => '021 COVER White', 'code' => '61102110109'],
            ['name' => '022 COVER Black', 'code' => '61102291806'],
            ['name' => '022 COVER White', 'code' => '61102210108'],
            ['name' => '026 BODY Black', 'code' => '61002691802'],
            ['name' => '026 BODY White', 'code' => '61002610504'],
            ['name' => '177 COVER Black', 'code' => '62117790705'],
            ['name' => '177 COVER White', 'code' => '62117715806'],
            ['name' => '221 BODY Black', 'code' => '62022190705'],
            ['name' => '221 BODY White', 'code' => '62022115805'],
            ['name' => '6911C-BOX', 'code' => '60A00612301'],
            ['name' => '6911C-BOX- 2', 'code' => '60A00612301'],
            ['name' => '994 BUTTON', 'code' => '61399412401'],
            ['name' => 'BODY 032', 'code' => '60A032123021'],
            ['name' => 'BODY 035', 'code' => '60A03512301'],
            ['name' => 'Body 175 Gray', 'code' => '62017592206'],
            ['name' => 'Body 175 White', 'code' => '62017515406'],
            ['name' => 'BODY 184 Black', 'code' => '62018491806'],
            ['name' => 'BODY 184 Gray', 'code' => '62018492206'],
            ['name' => 'BODY 184 White', 'code' => '62018415406'],
            ['name' => 'BODY 185 Black', 'code' => '62018591806'],
            ['name' => 'BODY 185 Gray', 'code' => '62018592206'],
            ['name' => 'BODY 185 White', 'code' => '62018515406'],
            ['name' => 'BODY 207 - 1', 'code' => '60A20711302'],
            ['name' => 'BODY 207 - 2', 'code' => '60A20711302'],
            ['name' => 'BODY 207 - 3', 'code' => '60A20711302'],
            ['name' => 'BODY 207 - 4', 'code' => '60A20711302'],
            ['name' => 'BODY 208', 'code' => '60A20811202'],
            ['name' => 'BODY 256 Black', 'code' => '61025691708'],
            ['name' => 'BODY 256 Ivory', 'code' => '61025612402'],
            ['name' => 'BODY 290', 'code' => '60A29010802'],
            ['name' => 'BODY 290 Gray', 'code' => '60A29091502'],
            ['name' => 'BODY 296BL', 'code' => '60A29690701'],
            ['name' => 'BODY 296W', 'code' => '60A29611201'],
            ['name' => 'BODY 298', 'code' => '60A29812401'],
            ['name' => 'BODY 306 ABOX', 'code' => '60A30612401'],
            ['name' => 'BODY 306 ABOX White', 'code' => '60A30611201'],
            ['name' => 'BODY G06-2', 'code' => '600G0612402'],
            ['name' => 'BODY G07', 'code' => '600G0711304'],
            ['name' => 'Body P08 Black', 'code' => '600P0891803'],
            ['name' => 'Body P08 White', 'code' => '600P0815403'],
            ['name' => 'BODY P10 -  3', 'code' => '600P1012401'],
            ['name' => 'BODY P27 - 3', 'code' => '600P2712402'],
            ['name' => 'BODY P27 - 4', 'code' => '600P2712402'],
            ['name' => 'BODY P27 - 5', 'code' => '600P2712402'],
            ['name' => 'BODY P27 - 6', 'code' => '600P2712402'],
            ['name' => 'BODY P27 - 7', 'code' => '600P2712402'],
            ['name' => 'BODY Q88 - 1', 'code' => '600Q8812402'],
            ['name' => 'BODY Q88 - 3', 'code' => '600Q8812402'],
            ['name' => 'BODY R74', 'code' => '600R7412401'],
            ['name' => 'BODY T27', 'code' => '600T2712401'],
            ['name' => 'CENTER MOVE 026 Black - 3', 'code' => '62902691801'],
            ['name' => 'CENTER MOVE 026 Black - 4', 'code' => '62902691801'],
            ['name' => 'CENTER MOVE 026 White - 3', 'code' => '62902610501'],
            ['name' => 'CENTER MOVE 026 White - 4', 'code' => '62902610501'],
            ['name' => 'COVER 140 gray', 'code' => '62114092205'],
            ['name' => 'COVER 140 White', 'code' => '62114015404'],
            ['name' => 'COVER 150 Black', 'code' => '62115091807'],
            ['name' => 'COVER 150 Gray', 'code' => '62115092207'],
            ['name' => 'COVER 150 White', 'code' => '62115015407'],
            ['name' => 'COVER 151 Black', 'code' => '62115191808'],
            ['name' => 'COVER 151 Gray', 'code' => '62115192208'],
            ['name' => 'COVER 151 White', 'code' => '62115115408'],
            ['name' => 'COVER 267', 'code' => '60C26712401'],
            ['name' => 'COVER 284', 'code' => '60128411304'],
            ['name' => 'COVER 306 Black', 'code' => '61130691708'],
            ['name' => 'COVER 306 Gray', 'code' => '61130692004N'],
            ['name' => 'COVER 306 Ivory', 'code' => '61130612401'],
            ['name' => 'COVER 306 White', 'code' => '61130612301N'],
            ['name' => 'COVER 657 - 2', 'code' => '60165712401'],
            ['name' => 'COVER 657 Gray', 'code' => '60165792006N'],
            ['name' => 'COVER 657 W White', 'code' => '60165712506N'],
            ['name' => 'COVER 973BL', 'code' => '60B97390702'],
            ['name' => 'COVER 973W', 'code' => '60B97311202'],
            ['name' => 'COVER N05 Gray', 'code' => '601N0591504'],
            ['name' => 'COVER N61 - 2  White', 'code' => '601N6112301'],
            ['name' => 'COVER N61 - 3 White', 'code' => '601N6112301'],
            ['name' => 'COVER N61 - 5 White', 'code' => '601N6112301'],
            ['name' => 'COVER N61 Gray', 'code' => '601N6191502'],
            ['name' => 'COVER PLATE 097', 'code' => '60B09710501'],
            ['name' => 'COVER PLATE 938', 'code' => '60B93812401'],
            ['name' => 'COVER Q84 Black', 'code' => '601Q8491804'],
            ['name' => 'COVER Q84 White', 'code' => '601Q8415404'],
            ['name' => 'COVER S63 - 1', 'code' => '601S6312401'],
            ['name' => 'COVER S63 - 3', 'code' => '601S6312401'],
            ['name' => 'COVER S64', 'code' => '601S6412401'],
            ['name' => 'COVER W55 - 2', 'code' => '601W5512301'],
            ['name' => 'COVER W55 - 3', 'code' => '601W5512301'],
            ['name' => 'COVER W55 - 4', 'code' => '601W5512301'],
            ['name' => 'COVER W55 - 6', 'code' => '601W5512301'],
            ['name' => 'COVER Y03', 'code' => '601Y0312401'],
            ['name' => 'COVER Y07 Gray', 'code' => '603Y0791503'],
            ['name' => 'COVER Y07 White', 'code' => '603Y0791501'],
            ['name' => 'COVER Y12 White', 'code' => '601Y1212301'],
            ['name' => 'COVER Y12 New White', 'code' => '601Y1212301'],
            ['name' => 'HANDLE 187', 'code' => '60B18712401'],
            ['name' => 'HANDLE 342', 'code' => '60334211304'],
            ['name' => 'HANDLE 838', 'code' => '60483810603'],
            ['name' => 'HANDLE 926', 'code' => '60492612301'],
            ['name' => 'Handle E26', 'code' => '604E2612401'],
            ['name' => 'INNER HANDLE 924 - 2', 'code' => '60492412401'],
            ['name' => 'INNER HANDLE 924 - 7', 'code' => '60492412401'],
            ['name' => 'INNER HANDLE 924 - 5', 'code' => '60492412401'],
            ['name' => 'INNER HANDLE 924 - 6', 'code' => '60492412401'],
            ['name' => 'INNER HANDLE F09', 'code' => '604F0911301'],
            ['name' => 'Release BUTTON 965- 3', 'code' => '61396512401'],
            ['name' => 'Release BUTTON 965- 4', 'code' => '61396512401'],
            ['name' => 'TOBIRA 088 Ivory', 'code' => '61908810502'],
            ['name' => 'TOBIRA 088 White', 'code' => '61908812302'],
            ['name' => 'TOBIRA 089 Ivory', 'code' => '61908910502'],
            ['name' => 'TOBIRA 089 White', 'code' => '61908912302'],
            ['name' => '331 BODY', 'code' => '60A33112401'],
            ['name' => '293 COVER', 'code' => '60C29312401'],
            ['name' => 'F41 Inner Handle', 'code' => '604F4111301'],
            ['name' => '362 Switch Body', 'code' => '60A36211301'],
            ['name' => '363 Switch Body', 'code' => '60A36311301'],
            ['name' => '621 Body', 'code' => '60962112301'],
        ];
    }
    return $products;
}

function ngEsc($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function ngNum($value, int $decimals = 2): string {
    return number_format((float)$value, $decimals, ',', '.');
}
/** Konversi kg ke jumlah sak (1 sak = 25 kg). */
function ngSak($kg, int $decimals = 2): string {
    return number_format(((float)$kg) / NG_KG_PER_SAK, $decimals, ',', '.');
}
function ngHomeUrl(): string {
    $dir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/panasonic-v3-ready/ng.php')));
    return ($dir === '/' ? '' : rtrim($dir, '/')) . '/index.php';
}
function ngDatabase(): PDO {
    $bootstrap = __DIR__ . '/api/bootstrap.php';
    if (is_file($bootstrap)) {
        require_once $bootstrap;
        if (function_exists('db_or_throw')) {
            $pdo = db_or_throw();
            if ($pdo instanceof PDO) return $pdo;
        }
        if (function_exists('db')) {
            $pdo = db();
            if ($pdo instanceof PDO) return $pdo;
        }
    }
    return new PDO(
        'mysql:host=127.0.0.1;dbname=panasonic;charset=utf8mb4',
        'root',
        '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}
function ngLoadMasterStandards(): array {
    $file = __DIR__ . DIRECTORY_SEPARATOR . 'compression_product_database.json';
    if (!is_file($file)) return [];
    $saved = json_decode((string)file_get_contents($file), true);
    if (!is_array($saved)) return [];

    $products = compressionProducts();
    $map = [];
    foreach ($products as $index => $product) {
        $row = $saved[$index] ?? [];
        if (!is_array($row)) continue;
        $name = trim((string)($product['name'] ?? ''));
        $bom = isset($row['bom']) && is_numeric(str_replace(',', '.', (string)$row['bom']))
            ? (float)str_replace(',', '.', (string)$row['bom']) : 0.0;
        $cavity = isset($row['cavity']) && is_numeric(str_replace(',', '.', (string)$row['cavity']))
            ? (float)str_replace(',', '.', (string)$row['cavity']) : 0.0;
        if ($name === '') continue;
        $map[mb_strtolower($name)] = [
            'name' => $name,
            'bom_g' => $bom,
            'cavity' => $cavity,
            'kg_per_piece' => ($bom > 0 && $cavity > 0) ? ($bom / $cavity / 1000) : null,
        ];
    }
    return $map;
}
function ngFetchGrouped(PDO $pdo, string $sql, array $params): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $name = trim((string)($row['produk'] ?? ''));
        if ($name === '') continue;
        $rows[$name] = (int)($row['qty'] ?? 0);
    }
    return $rows;
}

$nowJakarta = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$defaultProductionDay = $nowJakarta->format('H:i:s') < '06:55:00'
    ? $nowJakarta->modify('-1 day')->format('Y-m-d')
    : $nowJakarta->format('Y-m-d');
$selectedDate = (string)($_GET['date'] ?? $defaultProductionDay);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) $selectedDate = $defaultProductionDay;
// Mengikuti kalender produksi Panasonic: 06:55 sampai 06:55 hari berikutnya.
$productionStart = new DateTimeImmutable($selectedDate . ' 06:55:00', new DateTimeZone('Asia/Jakarta'));
$startAt = $productionStart->format('Y-m-d H:i:s');
$endAt = $productionStart->modify('+1 day')->format('Y-m-d H:i:s');

$dbError = '';
$pdo = null;
$beforeWip = [];
$afterWip = [];
$master = ngLoadMasterStandards();

try {
    $pdo = ngDatabase();
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') $pdo->exec("SET time_zone = '+07:00'");

    // Tahap setelah UREA/sebelum WIP direpresentasikan oleh output KOMPRESI selesai.
    $beforeWip = ngFetchGrouped(
        $pdo,
        "SELECT produk, COALESCE(SUM(qty),0) AS qty
         FROM kompresi_transaksi
         WHERE UPPER(TRIM(status)) = 'SELESAI'
           AND selesai_at >= ? AND selesai_at < ?
         GROUP BY produk ORDER BY produk",
        [$startAt, $endAt]
    );

    // Tahap setelah WIP menggunakan transaksi WIP yang tercatat pada tanggal terpilih.
    $afterWip = ngFetchGrouped(
        $pdo,
        "SELECT produk, COALESCE(SUM(qty),0) AS qty
         FROM wip_transaksi
         WHERE detected_at >= ? AND detected_at < ?
         GROUP BY produk ORDER BY produk",
        [$startAt, $endAt]
    );
} catch (Throwable $e) {
    $dbError = 'Koneksi atau pembacaan database gagal. Periksa api/bootstrap.php dan tabel kompresi_transaksi serta wip_transaksi.';
    error_log('NG weight comparison: ' . $e->getMessage());
}

$beforeRows = [];
$afterRows = [];
$beforeTotalKg = 0.0;
$afterTotalKg = 0.0;
$beforeUnmapped = 0;
$afterUnmapped = 0;

foreach ($beforeWip as $product => $qty) {
    $standard = $master[mb_strtolower($product)] ?? null;
    $kgPerPiece = $standard['kg_per_piece'] ?? null;
    $weight = $kgPerPiece !== null ? $qty * $kgPerPiece : null;
    if ($weight !== null) $beforeTotalKg += $weight; else $beforeUnmapped++;
    $beforeRows[] = ['product'=>$product, 'qty'=>$qty, 'standard'=>$standard, 'kg'=>$weight];
}
foreach ($afterWip as $product => $qty) {
    $standard = $master[mb_strtolower($product)] ?? null;
    $kgPerPiece = $standard['kg_per_piece'] ?? null;
    $weight = $kgPerPiece !== null ? $qty * $kgPerPiece : null;
    $beforeQty = (int)($beforeWip[$product] ?? 0);
    $beforeWeight = $kgPerPiece !== null ? $beforeQty * $kgPerPiece : null;
    if ($weight !== null) $afterTotalKg += $weight; else $afterUnmapped++;
    $afterRows[] = [
        'product'=>$product, 'qty'=>$qty, 'standard'=>$standard,
        'kg'=>$weight,
        'delta'=>($weight !== null && $beforeWeight !== null) ? $weight - $beforeWeight : null
    ];
}
$weightDifference = $afterTotalKg - $beforeTotalKg;
$beforeQtyTotal = array_sum($beforeWip);
$afterQtyTotal = array_sum($afterWip);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0056a6">
<title>NG Weight Comparison | Panasonic Smart Production Node</title>
<style>
/* ============================================================
   HEADER, HERO & LAYOUT: disamakan dengan halaman SUMMARY
   ============================================================ */
:root{
    --panasonic-blue:#0041C0;
    --blue:#0757ad;
    --deep:#092b50;
    --ink:#243746;
    --muted:#8292a0;
    --line:#dfe6ec;
    --bg:#f3f5f6;
    --white:#fff;
    --green:#16845a;
    --orange:#bd812b;
}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{
    margin:0;
    background:var(--bg);
    color:var(--ink);
    font-family:Inter,"Segoe UI",Arial,sans-serif;
    font-size:13px;
    -webkit-font-smoothing:antialiased;
}
a{color:inherit;text-decoration:none}
button,input,select{font:inherit}

/* ---------- TOPBAR ---------- */
.topbar{
    min-height:58px;
    display:flex;
    align-items:center;
    gap:18px;
    padding:8px clamp(16px,2.2vw,30px);
    background:#fff;
    border-bottom:1px solid #d9e5f0;
}
.panasonic-block{
    display:flex;
    align-items:center;
    flex:0 0 210px;
    min-width:210px;
    gap:9px;
}
.panasonic-block > span{display:block}
.panasonic-logo{display:block;width:168px;max-width:100%;height:auto;object-fit:contain}
.panasonic-caption{
    display:block;
    margin-top:3px;
    color:#7890a8;
    font-size:7px;
    line-height:1.3;
    font-weight:650;
    letter-spacing:.13px;
    white-space:nowrap;
}
.topbar-heading{
    display:flex;
    align-items:center;
    padding-left:16px;
    border-left:1px solid #d9e5f0;
}
.topbar-heading strong{
    color:#193956;
    font-size:11px;
    line-height:1.2;
    font-weight:700;
    letter-spacing:.2px;
    text-transform:uppercase;
    white-space:nowrap;
}
.topbar-space{flex:1 1 auto}
.online-state{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:7px 10px;
    color:#56748f;
    font-size:8px;
    font-weight:800;
    letter-spacing:.08em;
    white-space:nowrap;
}
.online-dot{
    width:6px;height:6px;border-radius:50%;
    background:#26946f;
    box-shadow:0 0 0 4px rgba(38,148,111,.1);
}
.clock-block{
    flex:0 0 auto;
    min-width:82px;
    padding-left:12px;
    border-left:1px solid #d9e5f0;
    text-align:left;
}
.clock-time{
    display:block;
    color:#173a5b;
    font-size:14px;
    line-height:1.25;
    font-weight:700;
    letter-spacing:.4px;
    font-variant-numeric:tabular-nums;
}
.clock-date{display:block;margin-top:2px;color:#8194a8;font-size:8px;line-height:1.2;white-space:nowrap}

/* ---------- LAYOUT ---------- */
.container{
    width:min(1600px,calc(100% - 64px));
    margin:26px auto 42px;
}
.hero{
    position:relative;
    min-height:110px;
    height:110px;
    margin:0 0 16px;
    padding:15px 27px;
    display:flex;
    flex-direction:column;
    justify-content:center;
    overflow:hidden;
    border-radius:9px;
    color:#fff;
    background:linear-gradient(112deg,#07569b 0%,#103f6b 58%,#172b40 100%);
    box-shadow:0 7px 18px rgba(10,45,78,.10);
}
.hero:after{
    content:"";
    position:absolute;
    width:230px;height:230px;
    right:7%;top:-145px;
    border:1px solid rgba(255,255,255,.11);
    border-radius:50%;
    box-shadow:0 0 0 18px rgba(255,255,255,.025),0 0 0 38px rgba(255,255,255,.02);
    pointer-events:none;
}
.hero-label{
    position:relative;z-index:1;
    margin:0 0 6px;
    color:#d7e8f8;
    font-size:8px;
    font-weight:800;
    letter-spacing:1.5px;
    text-transform:uppercase;
}
.hero-label:before{
    content:"";
    display:inline-block;
    width:17px;height:2px;
    margin-right:9px;
    vertical-align:middle;
    border-radius:3px;
    background:#91db46;
}
.hero h1{
    position:relative;z-index:1;
    margin:0;
    font-size:clamp(23px,2.2vw,31px);
    line-height:1.05;
    font-weight:750;
    letter-spacing:-.8px;
}
.hero p{position:relative;z-index:1;margin:5px 0 0;color:#d9eaff;font-size:10px}
.navigation{
    display:flex;justify-content:space-between;align-items:center;
    gap:12px;margin:14px 0 16px;flex-wrap:wrap
}
.back-button{
    display:inline-flex;align-items:center;gap:8px;
    padding:9px 13px;border:1px solid #d7e0e6;border-radius:4px;
    background:#fff;color:#425d72;font-size:9px;font-weight:800;letter-spacing:.55px;
    transition:.18s ease
}
.back-button:hover{border-color:#9bb6cc;color:var(--blue);background:#fafdff}

/* ============================================================
   KONTEN NG WEIGHT
   ============================================================ */
.ng-filter{display:flex;align-items:end;gap:8px;flex-wrap:wrap;background:#fff;border:1px solid #dce4ec;border-radius:11px;padding:12px;margin-bottom:14px}
.ng-filter label{display:grid;gap:5px;color:#718096;font-size:10px;font-weight:800;letter-spacing:.5px}
.ng-filter input{height:36px;padding:7px 10px;border:1px solid #dce4ec;border-radius:7px;color:#172b40;font:inherit}
.ng-btn{height:36px;padding:0 15px;border:0;border-radius:7px;background:#0754ad;color:#fff;font-size:11px;font-weight:800;cursor:pointer}
.ng-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));background:#fff;border:1px solid #dce4ec;border-radius:11px;margin-bottom:15px;overflow:hidden}
.ng-stat{padding:17px 19px;border-right:1px solid #e2e9f0}
.ng-stat:last-child{border-right:0}
.ng-stat-label{font-size:10px;font-weight:850;letter-spacing:.7px;color:#8193a8}
.ng-stat-value{font-size:27px;line-height:1.2;font-weight:850;color:#172b40;margin-top:5px}
.ng-stat-sak{font-size:15px;line-height:1.3;font-weight:800;color:#0754ad;margin-top:3px}
.ng-stat-note{font-size:11px;color:#8193a8;margin-top:4px}
.ng-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px;align-items:start}
.ng-panel{min-width:0;background:#fff;border:1px solid #dce4ec;border-radius:11px;overflow:hidden;box-shadow:0 5px 16px rgba(19,43,66,.035)}
.ng-panel-head{padding:15px 17px;border-bottom:1px solid #e5ebf2;display:flex;justify-content:space-between;gap:10px;align-items:center}
.ng-panel-head h2{font-size:14px;margin:0;color:#172b40;font-weight:850}
.ng-panel-head p{font-size:10px;color:#8193a8;margin:4px 0 0}
.ng-tag{font-size:9px;font-weight:850;letter-spacing:.5px;color:#0754ad;background:#edf5ff;border:1px solid #d9eaff;padding:6px 8px;border-radius:6px;white-space:nowrap}
.ng-table-wrap{overflow:auto;max-height:62vh}
.ng-table{width:100%;border-collapse:collapse;white-space:nowrap}
.ng-table th{position:sticky;top:0;background:#0754ad;color:white;text-align:left;padding:11px 10px;font-size:9px;letter-spacing:.35px;z-index:1}
.ng-table td{padding:10px;border-bottom:1px solid #e8eef4;font-size:11px;color:#334e68}
.ng-table tbody tr:nth-child(even){background:#f8fbfe}
.ng-table td.num{text-align:right;font-variant-numeric:tabular-nums;font-weight:700}
.ng-table td.product{font-weight:800;color:#193956}
.ng-table tfoot td{background:#edf5ff;color:#123d69;font-weight:900;border-top:2px solid #d5e5f5}
.ng-missing{color:#b7791f;font-size:9px;font-weight:850}
.ng-delta-up{color:#c0392b!important}
.ng-delta-down{color:#16835b!important}
.ng-note{margin:13px 0 0;padding:11px 13px;border:1px solid #dce9f5;border-radius:8px;background:#f6faff;color:#627b94;font-size:10px;line-height:1.6}
.ng-alert{padding:12px 14px;margin-bottom:14px;border:1px solid #f0caca;background:#fff5f5;color:#a12c2c;border-radius:8px;font-size:12px}
.ng-empty{text-align:center!important;padding:26px!important;color:#8193a8!important}

@media(max-width:980px){.ng-grid{grid-template-columns:1fr}}
@media(max-width:700px){
    .topbar{min-height:54px;padding:8px 13px;gap:10px}
    .panasonic-block{min-width:0;flex:1 1 180px}
    .panasonic-logo{width:145px}
    .panasonic-caption{font-size:6px}
    .topbar-heading,.online-state{display:none}
    .clock-block{min-width:75px;padding-left:10px}
    .clock-time{font-size:13px}
    .clock-date{font-size:7px}
    .container{width:calc(100% - 24px);margin:14px auto 25px}
    .hero{height:95px;min-height:95px;padding:12px 16px;border-radius:6px}
    .hero h1{font-size:23px}
    .hero p{font-size:8px}
}
@media(max-width:620px){.ng-stats{grid-template-columns:1fr}.ng-stat{border-right:0;border-bottom:1px solid #e2e9f0}.ng-stat:last-child{border-bottom:0}}
</style>
</head>
<body>

<!-- =====================================================
     TOPBAR
===================================================== -->
<header class="topbar">
  <a class="panasonic-block" href="<?= ngEsc(ngHomeUrl()) ?>" aria-label="Kembali ke dashboard Panasonic">
    <span>
      <img src="images.png" alt="Panasonic" class="panasonic-logo">
      <span class="panasonic-caption">Panasonic Gobel Life Solutions Manufacturing Indonesia</span>
    </span>
  </a>
  <div class="topbar-heading"><strong>Smart Production Node</strong></div>
  <div class="topbar-space"></div>
  <div class="online-state" aria-label="NG weight monitoring">
    <span class="online-dot" aria-hidden="true"></span>NG WEIGHT MONITORING
  </div>
  <div class="clock-block">
    <strong class="clock-time" id="clock">--:--:--</strong>
    <span class="clock-date" id="tanggal">WIB</span>
  </div>
</header>

<main class="container">

  <!-- =====================================================
       HERO
  ===================================================== -->
  <section class="hero">
    <div class="hero-label">Production Data / NG Weight</div>
    <h1>NG WEIGHT COMPARISON</h1>
    <p>Perbandingan berat output setelah UREA/sebelum WIP dan setelah proses WIP.</p>
  </section>

  <!-- =====================================================
       NAVIGATION
  ===================================================== -->
  <div class="navigation">
    <a href="<?= ngEsc(ngHomeUrl()) ?>" class="back-button">← KEMBALI KE DASHBOARD UTAMA</a>
    <span style="font-size:11px;color:#8195aa;font-weight:700">NG WEIGHT REPORT</span>
  </div>

  <form class="ng-filter" method="get">
    <label>TANGGAL PRODUKSI<input type="date" name="date" value="<?= ngEsc($selectedDate) ?>"></label>
    <button class="ng-btn" type="submit">TAMPILKAN DATA</button>
  </form>

  <?php if ($dbError !== ''): ?><div class="ng-alert"><?= ngEsc($dbError) ?></div><?php endif; ?>

  <section class="ng-stats">
    <div class="ng-stat">
      <div class="ng-stat-label">BERAT SETELAH UREA / SEBELUM WIP</div>
      <div class="ng-stat-value"><?= ngNum($beforeTotalKg) ?> KG</div>
      <div class="ng-stat-sak">≈ <?= ngSak($beforeTotalKg) ?> SAK</div>
      <div class="ng-stat-note"><?= ngNum($beforeQtyTotal,0) ?> PCS · <?= count($beforeRows) ?> produk · 1 SAK = <?= ngNum(NG_KG_PER_SAK,0) ?> KG</div>
    </div>
    <div class="ng-stat">
      <div class="ng-stat-label">BERAT SETELAH WIP</div>
      <div class="ng-stat-value"><?= ngNum($afterTotalKg) ?> KG</div>
      <div class="ng-stat-sak">≈ <?= ngSak($afterTotalKg) ?> SAK</div>
      <div class="ng-stat-note"><?= ngNum($afterQtyTotal,0) ?> PCS · <?= count($afterRows) ?> produk · 1 SAK = <?= ngNum(NG_KG_PER_SAK,0) ?> KG</div>
    </div>
    <div class="ng-stat">
      <div class="ng-stat-label">SELISIH BERAT</div>
      <div class="ng-stat-value"><?= ngNum($weightDifference) ?> KG</div>
      <div class="ng-stat-sak">≈ <?= ngSak($weightDifference) ?> SAK</div>
      <div class="ng-stat-note"><?= $weightDifference > 0 ? 'Berat setelah WIP lebih besar' : ($weightDifference < 0 ? 'Berat setelah WIP lebih kecil' : 'Tidak ada selisih berat terhitung') ?></div>
    </div>
  </section>

  <section class="ng-grid">
    <article class="ng-panel">
      <div class="ng-panel-head"><div><h2>AFTER UREA · BEFORE WIP</h2><p>Output KOMPRESI selesai sebagai tahap sebelum WIP.</p></div><span class="ng-tag">BERAT KG · SAK</span></div>
      <div class="ng-table-wrap">
        <table class="ng-table">
          <thead><tr><th>NO.</th><th>PRODUCT</th><th>QTY (PCS)</th><th>BOM (G)</th><th>CAVITY</th><th>KG / PCS</th><th>TOTAL (KG)</th><th>TOTAL (SAK)</th></tr></thead>
          <tbody>
          <?php if (!$beforeRows): ?><tr><td colspan="8" class="ng-empty">Belum ada data KOMPRESI selesai pada tanggal ini.</td></tr>
          <?php else: $i=1; foreach ($beforeRows as $row): $std=$row['standard']; ?>
            <tr><td><?= $i++ ?></td><td class="product"><?= ngEsc($row['product']) ?></td><td class="num"><?= ngNum($row['qty'],0) ?></td>
              <td class="num"><?= $std && $std['bom_g']>0 ? ngNum($std['bom_g']) : '<span class="ng-missing">NOT FOUND</span>' ?></td>
              <td class="num"><?= $std && $std['cavity']>0 ? ngNum($std['cavity'],0) : '<span class="ng-missing">NOT FOUND</span>' ?></td>
              <td class="num"><?= $std && $std['kg_per_piece']!==null ? ngNum($std['kg_per_piece'],5) : '<span class="ng-missing">NOT FOUND</span>' ?></td>
              <td class="num"><?= $row['kg']!==null ? ngNum($row['kg']) : '<span class="ng-missing">WEIGHT NOT FOUND</span>' ?></td>
              <td class="num"><?= $row['kg']!==null ? ngSak($row['kg']) : '<span class="ng-missing">NOT FOUND</span>' ?></td></tr>
          <?php endforeach; endif; ?>
          </tbody>
          <tfoot><tr><td colspan="6">TOTAL BERAT TERHITUNG</td><td class="num"><?= ngNum($beforeTotalKg) ?> KG</td><td class="num"><?= ngSak($beforeTotalKg) ?> SAK</td></tr></tfoot>
        </table>
      </div>
    </article>

    <article class="ng-panel">
      <div class="ng-panel-head"><div><h2>AFTER WIP</h2><p>Output transaksi WIP dengan standar berat produk yang sama.</p></div><span class="ng-tag">BERAT KG · SAK</span></div>
      <div class="ng-table-wrap">
        <table class="ng-table">
          <thead><tr><th>NO.</th><th>PRODUCT</th><th>QTY (PCS)</th><th>KG / PCS</th><th>TOTAL (KG)</th><th>TOTAL (SAK)</th><th>SELISIH VS BEFORE WIP</th></tr></thead>
          <tbody>
          <?php if (!$afterRows): ?><tr><td colspan="7" class="ng-empty">Belum ada data WIP pada tanggal ini.</td></tr>
          <?php else: $i=1; foreach ($afterRows as $row): ?>
            <tr><td><?= $i++ ?></td><td class="product"><?= ngEsc($row['product']) ?></td><td class="num"><?= ngNum($row['qty'],0) ?></td>
              <td class="num"><?= $row['standard'] && $row['standard']['kg_per_piece']!==null ? ngNum($row['standard']['kg_per_piece'],5) : '<span class="ng-missing">NOT FOUND</span>' ?></td>
              <td class="num"><?= $row['kg']!==null ? ngNum($row['kg']) : '<span class="ng-missing">WEIGHT NOT FOUND</span>' ?></td>
              <td class="num"><?= $row['kg']!==null ? ngSak($row['kg']) : '<span class="ng-missing">NOT FOUND</span>' ?></td>
              <td class="num <?= $row['delta']===null ? '' : ($row['delta']>0 ? 'ng-delta-up' : ($row['delta']<0 ? 'ng-delta-down' : '')) ?>"><?= $row['delta']!==null ? (($row['delta']>0?'+':'').ngNum($row['delta']).' KG · '.($row['delta']>0?'+':'').ngSak($row['delta']).' SAK') : '<span class="ng-missing">NOT COMPARABLE</span>' ?></td></tr>
          <?php endforeach; endif; ?>
          </tbody>
          <tfoot><tr><td colspan="4">TOTAL BERAT TERHITUNG</td><td class="num"><?= ngNum($afterTotalKg) ?> KG</td><td class="num"><?= ngSak($afterTotalKg) ?> SAK</td><td class="num"><?= ngNum($weightDifference) ?> KG · <?= ngSak($weightDifference) ?> SAK</td></tr></tfoot>
        </table>
      </div>
    </article>
  </section>

  <div class="ng-note">
    <strong>Sumber dan rumus berat:</strong> Master Standard pada file <code>compression_product_database.json</code>.
    Berat per PCS dihitung otomatis dari BOM (gram) ÷ Cavity ÷ 1.000. Total berat = Qty PCS × berat per PCS.
    Konversi kemasan: 1 SAK = <?= ngNum(NG_KG_PER_SAK,0) ?> KG, sehingga jumlah SAK = total KG ÷ <?= ngNum(NG_KG_PER_SAK,0) ?>.
    Output sebelum WIP diambil dari transaksi KOMPRESI berstatus SELESAI. Output setelah WIP diambil dari <code>wip_transaksi</code>.
    Produk yang tidak memiliki BOM/Cavity atau tidak cocok dengan nama produk Master Standard ditandai WEIGHT NOT FOUND dan tidak dimasukkan ke total berat.
    <?php if ($beforeUnmapped || $afterUnmapped): ?> Belum termapping: <?= (int)$beforeUnmapped ?> produk sebelum WIP dan <?= (int)$afterUnmapped ?> produk setelah WIP.<?php endif; ?>
  </div>
</main>

<script>
(function(){
  const clock=document.getElementById('clock');
  const date=document.getElementById('tanggal');
  function tick(){
    const now=new Date();
    if(clock) clock.textContent=now.toLocaleTimeString('id-ID',{timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false});
    if(date) date.textContent=now.toLocaleDateString('id-ID',{timeZone:'Asia/Jakarta',day:'2-digit',month:'short',year:'numeric'})+' · WIB';
  }
  tick(); setInterval(tick,1000);
})();
</script>
</body>
</html>