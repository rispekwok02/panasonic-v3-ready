<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');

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

$dataDir = __DIR__ . '/data';
$dataFile = $dataDir . '/finished_goods_production_planning.json';

function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function validDate(string $v): bool {
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v;
}

function loadPlans(string $file, string $date, array $products): array {
    $empty = [];
    foreach ($products as $i => $p) {
        $empty[(string)$i] = [
            'shift1' => 0,
            'shift2' => 0,
            'shift3' => 0
        ];
    }

    if (!is_file($file)) {
        return $empty;
    }

    $all = json_decode((string)file_get_contents($file), true);

    if (!is_array($all) || !isset($all[$date]) || !is_array($all[$date])) {
        return $empty;
    }

    foreach ($all[$date] as $index => $values) {
        if (!isset($empty[(string)$index]) || !is_array($values)) {
            continue;
        }

        foreach (['shift1', 'shift2', 'shift3'] as $shift) {
            $value = $values[$shift] ?? 0;
            $empty[(string)$index][$shift] =
                is_numeric($value) && (int)$value >= 0 ? (int)$value : 0;
        }
    }

    return $empty;
}

$today = date('Y-m-d');
$date = (string)($_GET['date'] ?? $_POST['date'] ?? $today);

if (!validDate($date)) {
    $date = $today;
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $posted = $_POST['qty'] ?? [];
    $clean = [];

    foreach ($products as $i => $product) {
        $key = (string)$i;
        $clean[$key] = [];

        foreach (['shift1', 'shift2', 'shift3'] as $shift) {
            $raw = (string)($posted[$key][$shift] ?? '0');

            if ($raw === '') {
                $raw = '0';
            }

            if (!preg_match('/^\d+$/', $raw) || (int)$raw > 100000000) {
                $error = 'Nilai planning harus berupa bilangan bulat 0 sampai 100.000.000.';
                break 2;
            }

            $clean[$key][$shift] = (int)$raw;
        }
    }

    if ($error === '') {
        if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
            $error = 'Folder data tidak dapat dibuat. Periksa permission folder.';
        } else {
            $fp = fopen($dataFile, 'c+');

            if (!$fp) {
                $error = 'File penyimpanan tidak dapat dibuka.';
            } else {
                flock($fp, LOCK_EX);
                $raw = stream_get_contents($fp);
                $all = json_decode($raw ?: '{}', true);

                if (!is_array($all)) {
                    $all = [];
                }

                $all[$date] = $clean;

                rewind($fp);
                ftruncate($fp, 0);

                $written = fwrite(
                    $fp,
                    json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                );

                fflush($fp);
                flock($fp, LOCK_UN);
                fclose($fp);

                if ($written === false) {
                    $error = 'Gagal menyimpan planning.';
                } else {
                    $message = 'Planning berhasil disimpan untuk ' . date('d-m-Y', strtotime($date)) . '.';
                }
            }
        }
    }
}

$plans = loadPlans($dataFile, $date, $products);

$totals = [
    'shift1' => 0,
    'shift2' => 0,
    'shift3' => 0
];

foreach ($products as $i => $product) {
    foreach (['shift1', 'shift2', 'shift3'] as $shift) {
        $totals[$shift] += $plans[(string)$i][$shift];
    }
}

$totalAll = array_sum($totals);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0056a6">
<title>Finished Goods Production Planning | Panasonic</title>

<style>
/* ============================================================
   HEADER, HERO & LAYOUT: disamakan dengan halaman NG WEIGHT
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
/* Foto hero (tetap dipakai, di sisi kanan) */
.hero{isolation:isolate}
.hero:before{
    content:"";
    position:absolute;
    z-index:-1;
    top:0;right:0;
    width:43%;height:100%;
    background-image:
        linear-gradient(90deg,
            #103f6b 0%,
            rgba(16,63,107,.82) 9%,
            rgba(16,63,107,.18) 34%,
            rgba(16,63,107,0) 58%),
        url("finished_goods_production_planning.jpeg");
    background-size:cover;
    background-position:center;
    background-repeat:no-repeat;
}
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
   KONTEN PRODUCTION PLANNING
   ============================================================ */
.panel {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 13px;
    box-shadow: 0 8px 24px rgba(27,78,124,.05);
    overflow: hidden;
}

.panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    padding: 17px 20px;
    border-bottom: 1px solid #e7eef5;
}

.panel-head h2 {
    margin: 0;
    font-size: 16px;
}

.panel-head p {
    margin: 5px 0 0;
    color: var(--muted);
    font-size: 10px;
}

.toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 14px 20px;
}

.toolbar label {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #60778e;
    font-size: 10px;
    font-weight: 800;
}

.toolbar input {
    height: 34px;
    padding: 0 9px;
    border: 1px solid var(--line);
    border-radius: 6px;
    color: var(--ink);
}

.search {
    min-width: 260px;
}

.btn {
    height: 34px;
    padding: 0 13px;
    border: 1px solid #cbdff2;
    border-radius: 6px;
    background: #fff;
    color: #0756a4;
    font-size: 10px;
    font-weight: 800;
    cursor: pointer;
}

.primary {
    background: #0756a4;
    color: #fff;
    border-color: #0756a4;
}

.status {
    margin-left: auto;
    font-size: 10px;
    color: #168348;
    font-weight: 700;
}

.error-message {
    margin: 0 20px 12px;
    padding: 10px 12px;
    background: #fff2f2;
    color: #b4232e;
    border: 1px solid #f1cccc;
    border-radius: 6px;
    font-size: 11px;
}

.table-wrap {
    overflow: auto;
    padding: 0 20px 20px;
    max-height: calc(100vh - 340px);
}

table {
    width: 100%;
    min-width: 920px;
    border-collapse: separate;
    border-spacing: 0;
}

thead th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: #edf5fc;
    color: #4f6c86;
    font-size: 9px;
    letter-spacing: .6px;
    text-align: left;
    padding: 12px 10px;
    border-bottom: 1px solid #dce7f1;
}

tbody td, tfoot td {
    padding: 7px 10px;
    border-bottom: 1px solid #edf1f5;
    font-size: 11px;
}

tbody tr:hover td {
    background: #f8fbff;
}

.num {
    text-align: center;
    color: #8a9bad;
    width: 45px;
}

.code {
    font-family: Consolas, monospace;
    color: #59718a;
    font-size: 10px;
    white-space: nowrap;
}

.product {
    font-weight: 700;
    min-width: 230px;
}

.qty {
    width: 100%;
    min-width: 90px;
    height: 31px;
    border: 1px solid #dce7f1;
    border-radius: 5px;
    padding: 0 8px;
    text-align: right;
    color: #173b60;
    font-variant-numeric: tabular-nums;
}

.qty:focus {
    outline: 2px solid #b9d8f4;
    border-color: #1688e8;
}

tfoot td {
    position: sticky;
    bottom: 0;
    background: #eaf3fb;
    font-weight: 900;
    color: #173a5d;
    border-top: 1px solid #d5e4f1;
}

.total {
    text-align: right;
    font-variant-numeric: tabular-nums;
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
    .hero:before{
        width:48%;
        background-image:
            linear-gradient(90deg,
                #103f6b 0%,
                rgba(16,63,107,.72) 18%,
                rgba(16,63,107,.12) 62%,
                rgba(16,63,107,0) 100%),
            url("finished_goods_production_planning.jpeg");
    }

    .panel-head, .toolbar {
        padding-left: 13px;
        padding-right: 13px;
    }

    .search {
        min-width: 180px;
        width: 100%;
    }

    .table-wrap {
        padding: 0 10px 14px;
        max-height: calc(100vh - 300px);
    }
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
  <div class="topbar-heading"><strong>Smart Production Node</strong></div>
  <div class="topbar-space"></div>
  <div class="online-state" aria-label="Production planning">
    <span class="online-dot" aria-hidden="true"></span>PRODUCTION PLANNING
  </div>
  <div class="clock-block">
    <strong class="clock-time" id="clock">--:--:--</strong>
    <span class="clock-date" id="date-label">WIB</span>
  </div>
</header>

<main class="container">

  <!-- =====================================================
       HERO
  ===================================================== -->
  <section class="hero">
    <div class="hero-label">Room 01 / Manufacturing</div>
    <h1>FINISHED GOODS PRODUCTION PLANNING</h1>
  </section>

  <!-- =====================================================
       NAVIGATION
  ===================================================== -->
  <div class="navigation">
    <a href="index.php" class="back-button">← KEMBALI KE DASHBOARD UTAMA</a>
    <span style="font-size:11px;color:#8195aa;font-weight:700">PRODUCTION PLANNING</span>
  </div>

<section class="panel">

    <div class="panel-head">
        <div>
            <h2>Production Planning by Shift</h2>
            <p>Atur target jumlah barang yang direncanakan untuk diproduksi pada setiap shift.</p>
        </div>

        <div class="status"><?= count($products) ?> MASTER PRODUCTS</div>
    </div>

    <form method="post" id="plan-form">

        <div class="toolbar">

            <label>
                PLANNING DATE
                <input type="date" name="date" value="<?= h($date) ?>">
            </label>

            <label>
                SEARCH
                <input class="search" type="search" id="search" placeholder="Cari nama produk atau kode...">
            </label>

            <button class="btn" type="button" id="clear-filter">RESET SEARCH</button>

            <button class="btn primary" type="submit" name="action" value="save">
                SIMPAN PLANNING
            </button>

            <?php if ($message !== ''): ?>
                <span class="status"><?= h($message) ?></span>
            <?php endif; ?>

        </div>

        <?php if ($error !== ''): ?>
            <div class="error-message"><?= h($error) ?></div>
        <?php endif; ?>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th style="width:45px">NO.</th>
                        <th>PRODUCT NAME</th>
                        <th>PRODUCT CODE</th>
                        <th>SHIFT 1 (PCS)</th>
                        <th>SHIFT 2 (PCS)</th>
                        <th>SHIFT 3 (PCS)</th>
                        <th>TOTAL PLAN</th>
                    </tr>
                </thead>

                <tbody id="product-body">

                    <?php foreach ($products as $i => $product): ?>
                        <?php $q = $plans[(string)$i]; ?>

                        <tr data-search="<?= h(strtolower($product['name'] . ' ' . $product['code'])) ?>">

                            <td class="num"><?= $i + 1 ?></td>

                            <td class="product">
                                <?= h($product['name']) ?>
                            </td>

                            <td class="code">
                                <?= h($product['code']) ?>
                            </td>

                            <?php foreach (['shift1', 'shift2', 'shift3'] as $shift): ?>

                                <td>
                                    <input
                                        class="qty"
                                        type="number"
                                        min="0"
                                        max="100000000"
                                        step="1"
                                        name="qty[<?= $i ?>][<?= $shift ?>]"
                                        value="<?= $q[$shift] ?>"
                                    >
                                </td>

                            <?php endforeach; ?>

                            <td class="total" data-row-total>0</td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

                <tfoot>
                    <tr>
                        <td colspan="3">TOTAL PRODUCTION PLAN</td>
                        <td class="total" id="sum1">0</td>
                        <td class="total" id="sum2">0</td>
                        <td class="total" id="sum3">0</td>
                        <td class="total" id="sumall">0</td>
                    </tr>
                </tfoot>

            </table>

        </div>

    </form>

</section>

</main>

<script>
(() => {

    const fmt = number =>
        Number(number || 0).toLocaleString('id-ID');

    function calculateTotals() {

        let sums = [0, 0, 0];

        document.querySelectorAll('#product-body tr').forEach(row => {

            const inputs = [...row.querySelectorAll('.qty')];

            const values = inputs.map(input =>
                Math.max(0, Number(input.value) || 0)
            );

            const rowTotal = values.reduce((a, b) => a + b, 0);

            row.querySelector('[data-row-total]').textContent =
                fmt(rowTotal);

            values.forEach((value, index) => {
                sums[index] += value;
            });

        });

        document.getElementById('sum1').textContent = fmt(sums[0]);
        document.getElementById('sum2').textContent = fmt(sums[1]);
        document.getElementById('sum3').textContent = fmt(sums[2]);

        document.getElementById('sumall').textContent =
            fmt(sums.reduce((a, b) => a + b, 0));
    }

    const body = document.getElementById('product-body');

    body.addEventListener('input', event => {
        if (event.target.classList.contains('qty')) {
            calculateTotals();
        }
    });

    const search = document.getElementById('search');

    search.addEventListener('input', () => {

        const keyword = search.value.toLowerCase().trim();

        document.querySelectorAll('#product-body tr').forEach(row => {

            row.hidden = !row.dataset.search.includes(keyword);

        });

    });

    document.getElementById('clear-filter').addEventListener('click', () => {

        search.value = '';
        search.dispatchEvent(new Event('input'));

    });

    function updateClock() {

        const now = new Date();

        document.getElementById('clock').textContent =
            new Intl.DateTimeFormat('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: false,
                timeZone: 'Asia/Jakarta'
            }).format(now);

        document.getElementById('date-label').textContent =
            new Intl.DateTimeFormat('id-ID', {
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                timeZone: 'Asia/Jakarta'
            }).format(now) + ' · WIB';

    }

    calculateTotals();
    updateClock();

    setInterval(updateClock, 1000);

})();
</script>

</body>
</html>