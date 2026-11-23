<?php
/**
 * PANASONIC PRODUCTION INTELLIGENCE
 * MODULE : SUMMARY
 * PHP 7.4+ | MySQL / MariaDB
 */

date_default_timezone_set('Asia/Jakarta');

/* =========================================================
   01. DATABASE BOOTSTRAP
========================================================= */

$bootstrapFile = __DIR__ . '/api/bootstrap.php';
$error = '';
$pdo = null;

if (!is_file($bootstrapFile)) {
    $error = 'File api/bootstrap.php tidak ditemukan. Pastikan SUMMARY berada di folder utama panasonic-v3-ready.';
} else {
    try {
        require_once $bootstrapFile;

        /*
         * db_or_throw() melempar exception saat koneksi gagal,
         * sehingga alasan asli tampil di kotak merah halaman ini
         * (bukan JSON mentah dari db()).
         */
        if (!function_exists('db_or_throw')) {
            throw new RuntimeException(
                'Fungsi db_or_throw() belum ada. Ganti api/bootstrap.php dengan versi terbaru.'
            );
        }

        $pdo = db_or_throw();

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec("SET time_zone = '+07:00'");
        }
    } catch (Throwable $e) {
        $error = 'Koneksi database gagal: ' . $e->getMessage();
        $pdo = null;
    }
}

/*
 * Berat satu karung UREA (KG).
 * Sesuaikan dengan berat aktual material.
 */
$UREA_BAG_KG = 50;

/*
 * Berat produk dalam KG per PCS.
 * Isi berdasarkan berat aktual masing-masing produk.
 * Contoh format:  'NAMA PRODUK' => 0.25,
 * Nama harus sama persis dengan isi kolom produk / item_type di database.
 */
$PRODUCT_KG_PER_PCS = [
    // 'BODY T27' => 0.25,
    // 'COVER 150' => 0.18,
];

/* =========================================================
   02. HELPER FUNCTIONS
========================================================= */

function sh($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sn($value, $decimal = 2)
{
    return number_format((float)$value, $decimal, ',', '.');
}

function tableExists(PDO $pdo, $table)
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?");
    } else {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
            AND table_name = ?
        ");
    }

    $stmt->execute([$table]);

    return (int)$stmt->fetchColumn() > 0;
}

function getRows(PDO $pdo, $sql, $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function shiftCondition($column, $shift)
{
    if ($shift === '1') {
        return "TIME($column) >= '06:55:00' AND TIME($column) < '16:00:00'";
    }

    if ($shift === '2') {
        return "TIME($column) >= '16:00:00' AND TIME($column) < '23:30:00'";
    }

    if ($shift === '3') {
        return "(TIME($column) >= '23:30:00' OR TIME($column) < '06:55:00')";
    }

    return '1=1';
}

/* =========================================================
   03. FILTER
========================================================= */

/*
 * 'period' dikirim oleh tombol TODAY/WEEKLY/MONTHLY/APPLY.
 * 'period_keep' dikirim saat dropdown shift diganti (tanpa tombol),
 * supaya periode yang sedang aktif tidak kembali ke TODAY.
 */
$period = $_GET['period'] ?? ($_GET['period_keep'] ?? 'today');
$shift = $_GET['shift'] ?? 'all';

if (!in_array($period, ['today', 'weekly', 'monthly', 'custom'], true)) {
    $period = 'today';
}

$today = date('Y-m-d');

$startDate = $today;
$endDate = $today;

if ($period === 'weekly') {
    $startDate = date('Y-m-d', strtotime('monday this week'));
    $endDate = $today;
}

if ($period === 'monthly') {
    $startDate = date('Y-m-01');
    $endDate = $today;
}

if ($period === 'custom') {
    $startDate = $_GET['start'] ?? $today;
    $endDate = $_GET['end'] ?? $today;

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        $startDate = $today;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $endDate = $today;
    }
}

if ($startDate > $endDate) {
    $endDate = $startDate;
}

if (!in_array($shift, ['all', '1', '2', '3'], true)) {
    $shift = 'all';
}

/* =========================================================
   04. DATA STORAGE
========================================================= */

$summary = [];
$ureaData = [];

$totals = [
    'urea_bags' => 0,
    'urea_kg' => 0,
    'compression_pcs' => 0,
    'compression_kg' => 0,
    'wip_pcs' => 0,
    'wip_kg' => 0,
    'transfer_pcs' => 0,
    'transfer_kg' => 0,
    'remaining_wip' => 0
];

$sourceStatus = [
    'urea' => false,
    'compression' => false,
    'wip' => false,
    'transfer' => false
];

/* =========================================================
   05. READ DATABASE
========================================================= */

if ($pdo) {

    try {

        $startDateTime = $startDate . ' 00:00:00';
        $endDateTime = date('Y-m-d H:i:s', strtotime($endDate . ' +1 day'));

        /*
         * UREA
         * Penggunaan dihitung dari event OUT yang belum dibatalkan.
         */
        if (tableExists($pdo, 'urea_events')) {

            $sourceStatus['urea'] = true;

            $sql = "
                SELECT item_type, COUNT(*) AS total_bags
                FROM urea_events
                WHERE kind = 'OUT'
                AND cancelled = 0
                AND recorded_at >= ?
                AND recorded_at < ?
            ";

            $params = [$startDateTime, $endDateTime];

            if ($shift !== 'all') {
                $sql .= " AND " . shiftCondition('recorded_at', $shift);
            }

            $sql .= " GROUP BY item_type ORDER BY item_type";

            $ureaData = getRows($pdo, $sql, $params);

            foreach ($ureaData as $row) {
                $bags = (int)$row['total_bags'];
                $totals['urea_bags'] += $bags;
                $totals['urea_kg'] += $bags * $UREA_BAG_KG;
            }
        }

        /*
         * COMPRESSION (qty dalam PCS)
         */
        if (tableExists($pdo, 'kompresi_transaksi')) {

            $sourceStatus['compression'] = true;

            $sql = "
                SELECT produk, SUM(qty) AS total_qty
                FROM kompresi_transaksi
                WHERE status = 'SELESAI'
                AND selesai_at >= ?
                AND selesai_at < ?
            ";

            $params = [$startDateTime, $endDateTime];

            if ($shift !== 'all') {
                $sql .= " AND " . shiftCondition('selesai_at', $shift);
            }

            $sql .= " GROUP BY produk";

            foreach (getRows($pdo, $sql, $params) as $row) {

                $product = $row['produk'];
                $qty = (int)$row['total_qty'];

                if (!isset($summary[$product])) {
                    $summary[$product] = [];
                }

                $summary[$product]['compression_pcs'] = $qty;

                $weight = $PRODUCT_KG_PER_PCS[$product] ?? null;

                $summary[$product]['compression_kg'] = $weight !== null ? $qty * $weight : null;

                $totals['compression_pcs'] += $qty;

                if ($weight !== null) {
                    $totals['compression_kg'] += $qty * $weight;
                }
            }
        }

        /*
         * WIP (qty dalam PCS)
         */
        if (tableExists($pdo, 'wip_transaksi')) {

            $sourceStatus['wip'] = true;

            $sql = "
                SELECT produk, SUM(qty) AS total_qty
                FROM wip_transaksi
                WHERE detected_at >= ?
                AND detected_at < ?
            ";

            $params = [$startDateTime, $endDateTime];

            if ($shift !== 'all') {
                $sql .= " AND " . shiftCondition('detected_at', $shift);
            }

            $sql .= " GROUP BY produk";

            foreach (getRows($pdo, $sql, $params) as $row) {

                $product = $row['produk'];
                $qty = (int)$row['total_qty'];

                if (!isset($summary[$product])) {
                    $summary[$product] = [];
                }

                $summary[$product]['wip_pcs'] = $qty;

                $weight = $PRODUCT_KG_PER_PCS[$product] ?? null;

                $summary[$product]['wip_kg'] = $weight !== null ? $qty * $weight : null;

                $totals['wip_pcs'] += $qty;

                if ($weight !== null) {
                    $totals['wip_kg'] += $qty * $weight;
                }
            }
        }

        /*
         * TRANSFER (unit KG atau PCS)
         */
        if (tableExists($pdo, 'transfer_transactions')) {

            $sourceStatus['transfer'] = true;

            $sql = "
                SELECT item_type, unit, SUM(quantity) AS total_qty
                FROM transfer_transactions
                WHERE area_code = 'TRANSFER'
                AND UPPER(status) IN ('COMPLETED', 'SUCCESS', 'SELESAI')
                AND recorded_at >= ?
                AND recorded_at < ?
            ";

            $params = [$startDateTime, $endDateTime];

            if ($shift !== 'all') {
                $sql .= " AND " . shiftCondition('recorded_at', $shift);
            }

            $sql .= " GROUP BY item_type, unit";

            foreach (getRows($pdo, $sql, $params) as $row) {

                $product = $row['item_type'];
                $qty = (float)$row['total_qty'];
                $unit = strtoupper(trim((string)$row['unit']));

                if (!isset($summary[$product])) {
                    $summary[$product] = [];
                }

                $weight = $PRODUCT_KG_PER_PCS[$product] ?? null;

                if ($unit === 'KG') {
                    $kg = $qty;
                    $pcs = null;
                } elseif ($unit === 'PCS') {
                    $pcs = $qty;
                    $kg = $weight !== null ? $qty * $weight : null;
                } else {
                    $pcs = null;
                    $kg = null;
                }

                $summary[$product]['transfer_pcs'] =
                    ($summary[$product]['transfer_pcs'] ?? 0) + ($pcs ?? 0);

                if ($kg !== null) {
                    $summary[$product]['transfer_kg'] =
                        ($summary[$product]['transfer_kg'] ?? 0) + $kg;

                    $totals['transfer_kg'] += $kg;
                }

                if ($pcs !== null) {
                    $totals['transfer_pcs'] += $pcs;
                }
            }
        }

        /*
         * SISA WIP = WIP - TRANSFER (KG)
         */
        foreach ($summary as $product => &$row) {

            $row['compression_pcs'] = $row['compression_pcs'] ?? 0;
            $row['wip_pcs'] = $row['wip_pcs'] ?? 0;
            $row['transfer_pcs'] = $row['transfer_pcs'] ?? 0;

            $row['compression_kg'] = $row['compression_kg'] ?? null;
            $row['wip_kg'] = $row['wip_kg'] ?? null;
            $row['transfer_kg'] = $row['transfer_kg'] ?? null;

            $row['remaining_wip'] =
                ($row['wip_kg'] !== null && $row['transfer_kg'] !== null)
                    ? $row['wip_kg'] - $row['transfer_kg']
                    : null;

            if ($row['remaining_wip'] !== null) {
                $totals['remaining_wip'] += $row['remaining_wip'];
            }
        }

        unset($row);

        ksort($summary);

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

/* =========================================================
   06. CSV EXPORT (dibuka di Excel)
========================================================= */

if (isset($_GET['export']) && $_GET['export'] === 'excel') {

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Panasonic_Summary_' . date('Ymd_His') . '.csv');

    echo "\xEF\xBB\xBF";

    $output = fopen('php://output', 'w');

    fputcsv($output, [
        'PRODUCT',
        'COMPRESSION PCS',
        'COMPRESSION KG',
        'WIP PCS',
        'WIP KG',
        'TRANSFER PCS',
        'TRANSFER KG',
        'REMAINING WIP KG'
    ], ';');

    foreach ($summary as $product => $row) {
        fputcsv($output, [
            $product,
            $row['compression_pcs'],
            $row['compression_kg'] ?? '',
            $row['wip_pcs'],
            $row['wip_kg'] ?? '',
            $row['transfer_pcs'],
            $row['transfer_kg'] ?? '',
            $row['remaining_wip'] ?? ''
        ], ';');
    }

    fclose($output);
    exit;
}

$weightsEmpty = empty($PRODUCT_KG_PER_PCS);

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>SUMMARY | Panasonic Production Intelligence</title>

<style>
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

/* ---------- TOPBAR (ukuran kompak, sama dengan index.php) ---------- */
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
.filter-panel{
    display:flex;justify-content:space-between;align-items:center;gap:12px;
    flex-wrap:wrap;margin-bottom:16px;padding:11px 13px;
    border:1px solid var(--line);border-radius:5px;background:#fff;
}
.filter-left,.filter-right{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.filter-button{
    padding:8px 12px;border:1px solid #dce4e9;border-radius:4px;
    background:#fff;color:#526575;font-size:9px;font-weight:800;letter-spacing:.45px;cursor:pointer
}
.filter-button.active{background:#0041C0;border-color:#0041C0;color:#fff}
select,input[type=date]{
    min-height:32px;padding:6px 9px;border:1px solid #dce4e9;border-radius:4px;
    background:#fff;color:#425667;font-size:10px;outline:none
}
.export-button{
    display:inline-flex;align-items:center;gap:7px;padding:8px 12px;
    border:1px solid #cfe5d9;border-radius:4px;background:#f4faf6;
    color:#16845a;font-size:9px;font-weight:800
}
.cards{
    display:grid;grid-template-columns:repeat(4,minmax(0,1fr));
    gap:11px;margin-bottom:16px
}
.stat-card{
    min-width:0;padding:15px 16px;border:1px solid var(--line);
    border-radius:5px;background:#fff;box-shadow:0 3px 12px rgba(20,45,65,.025)
}
.stat-top{display:flex;justify-content:space-between;align-items:center}
.stat-title{color:#8493a0;font-size:9px;font-weight:800;letter-spacing:.8px}
.stat-icon{
    width:27px;height:27px;display:grid;place-items:center;
    border:1px solid #dbe5ed;border-radius:4px;background:#f7faff;
    color:#0757ad;font-size:12px;font-weight:800
}
.stat-value{margin-top:11px;color:#183b5b;font-size:25px;line-height:1.1;font-weight:750;letter-spacing:-.6px;overflow-wrap:anywhere}
.stat-unit{margin-top:4px;color:#8795a0;font-size:9px}
.table-panel{
    margin-bottom:15px;overflow:hidden;border:1px solid var(--line);
    border-radius:5px;background:#fff;box-shadow:0 3px 12px rgba(20,45,65,.025)
}
.panel-heading{
    display:flex;align-items:center;justify-content:space-between;gap:12px;
    padding:13px 16px;border-bottom:1px solid #e7ecef
}
.panel-heading h2{margin:0;color:#203b52;font-size:13px;font-weight:750;letter-spacing:-.15px}
.panel-heading p{margin:4px 0 0;color:#8997a2;font-size:9px}
.table-wrap{width:100%;overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:850px}
thead{background:#0041C0;color:#fff}
th{text-align:left;padding:11px 13px;font-size:9px;font-weight:800;letter-spacing:.45px;white-space:nowrap}
td{padding:10px 13px;border-bottom:1px solid #edf1f3;color:#4a5b68;font-size:10px;font-weight:550;white-space:nowrap}
tbody tr:nth-child(even){background:#f8fafb}
tbody tr:hover{background:#f0f6fb}
.product-name{color:#174d83;font-weight:750}
.number{font-variant-numeric:tabular-nums}
.kg-value{color:#0757ad;font-weight:750}
.pending{color:#bd812b;font-size:9px;font-weight:750}
.total-row{background:#edf4fb!important;font-weight:800}
.total-row td{color:#073b75;border-top:1px solid #c8ddf5;font-weight:800}
.material-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;padding:14px}
.material-item{padding:12px;border:1px solid #e1e9ee;border-radius:4px;background:#f8fafb}
.material-item span{display:block;color:#8493a0;font-size:9px}
.material-item strong{display:block;margin-top:6px;color:#24445f;font-size:16px;font-weight:750}
.material-item small{display:block;margin-top:3px;color:#0757ad;font-size:9px}
.system-status{display:flex;flex-wrap:wrap;gap:8px;padding:14px}
.status-item{
    display:flex;align-items:center;gap:7px;padding:8px 10px;
    border:1px solid #e1e9ee;border-radius:4px;background:#f8fafb;
    color:#586a78;font-size:9px;font-weight:750
}
.dot{width:6px;height:6px;border-radius:50%;background:#c6d1dc}
.dot.online{background:#18a56a;box-shadow:0 0 0 3px #18a56a18}
.dot.offline{background:#e6a13a}
.notice{
    margin-bottom:12px;padding:11px 13px;border:1px solid #f1dfb9;
    border-radius:4px;background:#fffaf1;color:#95621a;font-size:10px;line-height:1.6
}
.error{
    margin-bottom:14px;padding:11px 13px;border:1px solid #ffd0d0;
    border-radius:4px;background:#fff5f5;color:#a32626;font-size:11px;line-height:1.6
}
.footer{padding:14px 4px;text-align:center;color:#8b98a2;font-size:8px;letter-spacing:.8px}

@media(max-width:1000px){
    .cards{grid-template-columns:repeat(2,minmax(0,1fr))}
    .material-list{grid-template-columns:repeat(2,minmax(0,1fr))}
}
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
    .filter-panel{align-items:stretch}
    .filter-left,.filter-right{width:100%}
    .filter-right>*{flex:1}
    .cards{gap:8px}
    .stat-card{padding:11px}
    .stat-value{font-size:20px}
    .material-list{grid-template-columns:1fr}
}
</style>
</head>

<body>

<!-- =====================================================
     TOPBAR
===================================================== -->

<header class="topbar">
    <a class="panasonic-block" href="index.php" aria-label="Kembali ke dashboard Panasonic">
        <span>
            <img src="images.png" alt="Panasonic" class="panasonic-logo">
            <span class="panasonic-caption">Panasonic Gobel Life Solutions Manufacturing Indonesia</span>
        </span>
    </a>
    <div class="topbar-heading">
        <strong>Smart Production Node</strong>
    </div>
    <div class="topbar-space"></div>
    <div class="online-state" aria-label="Mode antarmuka lokal">
        <span class="online-dot" aria-hidden="true"></span>MODE ANTARMUKA
    </div>
    <div class="clock-block">
        <strong class="clock-time" id="clock">--:--:--</strong>
        <span class="clock-date" id="date"></span>
    </div>
</header>

<main class="container">

<!-- =====================================================
     HERO
===================================================== -->

<section class="hero">
    <div class="hero-label">Production Data / Summary</div>
    <h1>SUMMARY</h1>
    <p>Rekap penggunaan material dan hasil produksi.</p>
</section>

<!-- =====================================================
     NAVIGATION
===================================================== -->

<div class="navigation">
    <a href="index.php" class="back-button">← KEMBALI KE DASHBOARD UTAMA</a>
    <span style="font-size:11px;color:#8195aa;font-weight:700">PRODUCTION REPORT</span>
</div>

<?php if ($error): ?>
    <div class="error">
        <?= sh($error) ?>
        <?php if (!$pdo): ?>
            <br><small>Periksa host, port, nama database, user, dan password di <b>config.php</b>, lalu pastikan MySQL/MariaDB sudah berjalan.</small>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- =====================================================
     FILTER
===================================================== -->

<form method="GET" class="filter-panel">

    <div class="filter-left">

        <?php
        $periods = [
            'today' => 'TODAY',
            'weekly' => 'WEEKLY',
            'monthly' => 'MONTHLY'
        ];
        ?>

        <?php foreach ($periods as $key => $label): ?>
            <button
                type="submit"
                name="period"
                value="<?= sh($key) ?>"
                class="filter-button <?= $period === $key ? 'active' : '' ?>"
            >
                <?= sh($label) ?>
            </button>
        <?php endforeach; ?>

        <!-- Menjaga periode aktif saat dropdown shift diganti -->
        <input type="hidden" name="period_keep" value="<?= sh($period) ?>">

        <select name="shift" onchange="this.form.submit()">
            <option value="all" <?= $shift === 'all' ? 'selected' : '' ?>>ALL SHIFT</option>
            <option value="1" <?= $shift === '1' ? 'selected' : '' ?>>SHIFT 1</option>
            <option value="2" <?= $shift === '2' ? 'selected' : '' ?>>SHIFT 2</option>
            <option value="3" <?= $shift === '3' ? 'selected' : '' ?>>SHIFT 3</option>
        </select>

    </div>

    <div class="filter-right">

        <input type="date" name="start" value="<?= sh($startDate) ?>">
        <input type="date" name="end" value="<?= sh($endDate) ?>">

        <button
            type="submit"
            name="period"
            value="custom"
            class="filter-button <?= $period === 'custom' ? 'active' : '' ?>"
        >
            APPLY
        </button>

        <a
            href="?<?= sh(http_build_query([
                'period' => $period,
                'shift' => $shift,
                'start' => $startDate,
                'end' => $endDate,
                'export' => 'excel'
            ])) ?>"
            class="export-button"
        >
            ↓ EXPORT EXCEL
        </a>

    </div>

</form>

<?php if ($weightsEmpty): ?>
    <div class="notice">
        <strong>Berat produk belum diisi.</strong>
        Kolom KG untuk Compression, WIP, dan Transfer (satuan PCS) akan menampilkan
        "SET WEIGHT" sampai array <code>$PRODUCT_KG_PER_PCS</code> di bagian atas
        SUMMARY.php diisi dengan berat aktual per produk.
    </div>
<?php endif; ?>

<!-- =====================================================
     TOTAL CARDS
===================================================== -->

<section class="cards">

    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-title">UREA USAGE</span>
            <span class="stat-icon">U</span>
        </div>
        <div class="stat-value"><?= sn($totals['urea_kg'], 0) ?></div>
        <div class="stat-unit">KG · <?= sn($totals['urea_bags'], 0) ?> karung keluar</div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-title">COMPRESSION OUTPUT</span>
            <span class="stat-icon">C</span>
        </div>
        <div class="stat-value"><?= sn($totals['compression_kg']) ?></div>
        <div class="stat-unit">KG · <?= sn($totals['compression_pcs'], 0) ?> PCS</div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-title">WIP INVENTORY</span>
            <span class="stat-icon">W</span>
        </div>
        <div class="stat-value"><?= sn($totals['wip_kg']) ?></div>
        <div class="stat-unit">KG · <?= sn($totals['wip_pcs'], 0) ?> PCS</div>
    </div>

    <div class="stat-card">
        <div class="stat-top">
            <span class="stat-title">TRANSFER OUTPUT</span>
            <span class="stat-icon">T</span>
        </div>
        <div class="stat-value"><?= sn($totals['transfer_kg']) ?></div>
        <div class="stat-unit">KG · <?= sn($totals['transfer_pcs'], 0) ?> PCS</div>
    </div>

</section>

<!-- =====================================================
     MAIN SUMMARY TABLE
===================================================== -->

<section class="table-panel">

    <div class="panel-heading">
        <div>
            <h2>Production Flow Summary</h2>
            <p>Rekap hasil produksi berdasarkan produk.</p>
        </div>
        <span style="font-size:11px;color:#8195aa;font-weight:800">UNIT : KG</span>
    </div>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>NO</th>
                    <th>PRODUCT</th>
                    <th>COMPRESSION (KG)</th>
                    <th>WIP (KG)</th>
                    <th>TRANSFER (KG)</th>
                    <th>REMAINING WIP (KG)</th>
                </tr>
            </thead>

            <tbody>

            <?php if (empty($summary)): ?>

                <tr>
                    <td colspan="6" style="text-align:center;padding:35px;color:#8195aa">
                        Belum ada transaksi pada periode ini.
                    </td>
                </tr>

            <?php else: ?>

                <?php $no = 1; ?>

                <?php foreach ($summary as $product => $row): ?>

                    <tr>
                        <td><?= $no++ ?></td>

                        <td class="product-name"><?= sh($product) ?></td>

                        <td class="number kg-value">
                            <?= $row['compression_kg'] !== null
                                ? sn($row['compression_kg'])
                                : '<span class="pending">SET WEIGHT</span>' ?>
                        </td>

                        <td class="number">
                            <?= $row['wip_kg'] !== null
                                ? sn($row['wip_kg'])
                                : '<span class="pending">SET WEIGHT</span>' ?>
                        </td>

                        <td class="number">
                            <?= $row['transfer_kg'] !== null
                                ? sn($row['transfer_kg'])
                                : '<span class="pending">SET WEIGHT</span>' ?>
                        </td>

                        <td class="number kg-value">
                            <?= $row['remaining_wip'] !== null
                                ? sn($row['remaining_wip'])
                                : '<span class="pending">CHECK DATA</span>' ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

            <tfoot>
                <tr class="total-row">
                    <td colspan="2">TOTAL</td>
                    <td><?= sn($totals['compression_kg']) ?></td>
                    <td><?= sn($totals['wip_kg']) ?></td>
                    <td><?= sn($totals['transfer_kg']) ?></td>
                    <td><?= sn($totals['remaining_wip']) ?></td>
                </tr>
            </tfoot>

        </table>

    </div>

</section>

<!-- =====================================================
     UREA MATERIAL DETAIL
===================================================== -->

<section class="table-panel">

    <div class="panel-heading">
        <div>
            <h2>UREA Material Usage</h2>
            <p>Rincian material yang keluar melalui RFID.</p>
        </div>
        <span style="font-size:11px;color:#0757ad;font-weight:900">RFID DATA</span>
    </div>

    <?php if (empty($ureaData)): ?>

        <div style="padding:25px;text-align:center;color:#8195aa;font-size:12px">
            Belum ada data penggunaan UREA.
        </div>

    <?php else: ?>

        <div class="material-list">

            <?php foreach ($ureaData as $material): ?>

                <div class="material-item">
                    <span><?= sh($material['item_type']) ?></span>
                    <strong><?= sn($material['total_bags'], 0) ?> Bags</strong>
                    <small><?= sn($material['total_bags'] * $UREA_BAG_KG, 0) ?> KG</small>
                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</section>

<!-- =====================================================
     CONNECTION STATUS
===================================================== -->

<section class="table-panel">

    <div class="panel-heading">
        <div>
            <h2>Data Connection</h2>
            <p>Status sumber data SUMMARY.</p>
        </div>
    </div>

    <div class="system-status">

        <?php
        $statusLabels = [
            'urea' => 'UREA RFID',
            'compression' => 'COMPRESSION',
            'wip' => 'WIP',
            'transfer' => 'TRANSFER'
        ];
        ?>

        <?php foreach ($sourceStatus as $key => $ready): ?>

            <div class="status-item">
                <span class="dot <?= $ready ? 'online' : 'offline' ?>"></span>
                <?= sh($statusLabels[$key]) ?>
                <?= $ready ? 'CONNECTED' : 'TABLE NOT FOUND' ?>
            </div>

        <?php endforeach; ?>

    </div>

</section>

<div class="notice">
    <strong>Catatan konversi:</strong>
    UREA dihitung dari event RFID OUT dikalikan berat per karung.
    Compression dan WIP disimpan dalam PCS sehingga membutuhkan berat
    per PCS produk. Transfer membaca unit KG secara langsung atau
    mengonversi PCS menggunakan berat produk. Sisa WIP dihitung dari
    WIP dikurangi Transfer. Pastikan transaksi memiliki periode dan
    identitas produk yang sesuai.
</div>

<footer class="footer">
    PANASONIC PRODUCTION INTELLIGENCE &nbsp; · &nbsp; SUMMARY REPORT
</footer>

</main>

<script>
function updateClock() {
    const now = new Date();

    document.getElementById('clock').textContent =
        now.toLocaleTimeString('id-ID', { hour12: false });

    document.getElementById('date').textContent =
        now.toLocaleDateString('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric'
        }) + ' · WIB';
}

updateClock();
setInterval(updateClock, 1000);
</script>

</body>
</html>