<?php
date_default_timezone_set('Asia/Jakarta');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Compression Monitoring | Panasonic</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://unpkg.com/mqtt/dist/mqtt.min.js"></script>

<style>
:root {
    --navy:#102d4c;
    --blue:#0755b5;
    --blue2:#1675d1;
    --light:#edf5fc;
    --white:#fff;
    --text:#193b5c;
    --muted:#7c91a8;
    --border:#d9e6f2;
    --green:#21a675;
    --red:#e46c68;
    --orange:#e5a33d;
}

* { box-sizing:border-box; }

body {
    margin:0;
    background:#edf5fc;
    font-family:"Segoe UI",Arial,sans-serif;
    color:var(--text);
}

.header {
    height:90px;
    background:#fff;
    border-bottom:1px solid var(--border);
    display:flex;
    align-items:center;
    padding:0 35px;
    gap:28px;
}

.logo {
    width:315px;
    color:#0645b8;
    font-size:35px;
    font-weight:900;
    letter-spacing:-2px;
    line-height:1;
}

.logo small {
    display:block;
    font-size:9px;
    letter-spacing:0;
    color:#8298ae;
    font-weight:600;
    margin-top:5px;
}

.header-title {
    border-left:1px solid var(--border);
    padding-left:28px;
    font-size:17px;
    font-weight:750;
}

.header-right {
    margin-left:auto;
    display:flex;
    align-items:center;
    gap:25px;
}

.connection {
    border:1px solid var(--border);
    padding:11px 17px;
    border-radius:12px;
    font-size:10px;
    font-weight:800;
    letter-spacing:1px;
}

.dot {
    display:inline-block;
    width:9px;
    height:9px;
    background:#aaa;
    border-radius:50%;
    margin-right:8px;
}

.dot.connected { background:#20b47c; }
.dot.disconnected { background:#e46c68; }

.clock {
    border-left:1px solid var(--border);
    padding-left:25px;
    font-size:23px;
    font-weight:800;
}

.clock small {
    display:block;
    text-align:center;
    color:var(--muted);
    font-size:10px;
    font-weight:500;
}

main {
    max-width:1900px;
    margin:auto;
    padding:28px 35px 55px;
}

.hero-link {
    display:block;
    color:inherit;
    text-decoration:none;
    border-radius:22px;
    outline-offset:5px;
}
.hero-link:focus-visible {
    outline:3px solid #1675d1;
}
.hero-link .hero {
    transition:transform .2s ease, box-shadow .2s ease;
}
.hero-link:hover .hero {
    transform:translateY(-2px);
    box-shadow:0 20px 40px #123b6330;
}
.hero {
    position:relative;
    overflow:hidden;
    min-height:230px;
    padding:38px;
    border-radius:22px;
    color:#fff;
    background:linear-gradient(115deg,#0759aa,#102b4b);
    box-shadow:0 16px 35px #123b6320;
}

.hero:after {
    content:"";
    position:absolute;
    width:400px;
    height:400px;
    right:7%;
    top:-250px;
    border:1px solid #ffffff30;
    border-radius:50%;
    box-shadow:0 0 0 30px #ffffff09,
               0 0 0 65px #ffffff08;
}

.kicker {
    font-size:11px;
    font-weight:850;
    letter-spacing:2px;
    color:#b9dcff;
}

.hero h1 {
    font-size:43px;
    margin:18px 0 10px;
    letter-spacing:-1.5px;
}

.hero p {
    font-size:14px;
    color:#d8eaff;
    line-height:1.7;
}

.hero-info {
    margin-top:22px;
    font-size:10px;
    letter-spacing:1px;
    font-weight:800;
    color:#c6e2ff;
}

.toolbar {
    display:flex;
    align-items:center;
    justify-content:space-between;
    flex-wrap:wrap;
    gap:15px;
    margin:25px 0;
}

.filters {
    display:flex;
    gap:8px;
    flex-wrap:wrap;
    align-items:center;
}
.machine-picker {
    display:flex;
    align-items:center;
    gap:10px;
    padding:5px;
    border:1px solid var(--border);
    border-radius:11px;
    background:#fff;
}
.machine-picker button {
    width:36px;
    height:36px;
    border:0;
    border-radius:8px;
    background:#edf5fc;
    color:var(--blue);
    font-size:20px;
    font-weight:800;
    cursor:pointer;
}
.machine-picker button:hover { background:#dcecff; }
.machine-current {
    min-width:155px;
    text-align:center;
    line-height:1.25;
}
.machine-current strong {
    display:block;
    color:var(--navy);
    font-size:12px;
    letter-spacing:.5px;
}
.machine-current small {
    color:var(--muted);
    font-size:10px;
}
.shift-summary {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:14px;
    margin:0 0 22px;
}
.shift-card {
    background:#fff;
    border:1px solid var(--border);
    border-radius:13px;
    padding:17px 19px;
}
.shift-card h3 {
    margin:0 0 12px;
    font-size:13px;
    color:var(--navy);
}
.shift-card .shift-values {
    display:grid;
    grid-template-columns:repeat(5,1fr);
    gap:8px;
}
.shift-card span {
    display:block;
    color:var(--muted);
    font-size:9px;
    font-weight:800;
    letter-spacing:.5px;
}
.shift-card strong {
    display:block;
    margin-top:5px;
    color:var(--navy);
    font-size:17px;
}
.shift-card strong.ach-good { color:var(--green) !important; }
.shift-card strong.ach-mid  { color:var(--orange) !important; }
.shift-card strong.ach-low  { color:var(--red) !important; }
.machine-empty {
    margin:0 0 18px;
    color:var(--muted);
    font-size:11px;
}

.filter {
    border:1px solid var(--border);
    padding:12px 20px;
    border-radius:9px;
    background:white;
    color:var(--text);
    font-weight:750;
    cursor:pointer;
}

.filter.active {
    background:var(--blue);
    color:white;
    border-color:var(--blue);
}

.status-text {
    color:var(--muted);
    font-size:11px;
}

.summary {
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:16px;
    margin-bottom:22px;
}

.summary-card {
    background:white;
    border:1px solid var(--border);
    border-radius:14px;
    padding:21px;
    box-shadow:0 5px 20px #123b6308;
}

.summary-card span {
    display:block;
    color:var(--muted);
    font-size:10px;
    font-weight:850;
    letter-spacing:1px;
}

.summary-card strong {
    display:block;
    margin-top:12px;
    font-size:29px;
    font-weight:850;
    color:var(--navy);
}

.summary-card small {
    display:block;
    margin-top:6px;
    color:var(--muted);
    font-size:10px;
}

.panel {
    background:white;
    border:1px solid var(--border);
    border-radius:16px;
    padding:23px;
    margin-bottom:20px;
    box-shadow:0 6px 22px #123b6308;
}

.panel-heading {
    display:flex;
    align-items:center;
    justify-content:space-between;
    margin-bottom:20px;
    gap:15px;
}

.panel-heading h2 {
    margin:0;
    font-size:17px;
    color:var(--navy);
}

.panel-heading p {
    color:var(--muted);
    font-size:11px;
    margin:6px 0 0;
}

.chart-large {
    height:370px;
    position:relative;
}

.chart-medium {
    height:290px;
    position:relative;
}

.chart-grid {
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:20px;
}

.history-head {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
    flex-wrap:wrap;
}

.btn {
    border:0;
    border-radius:9px;
    padding:12px 19px;
    color:white;
    background:var(--blue);
    font-weight:800;
    cursor:pointer;
}

.btn:hover { background:#03458f; }

.history-wrap {
    overflow-x:auto;
    margin-top:20px;
}

table {
    border-collapse:collapse;
    width:100%;
    min-width:850px;
    font-size:12px;
}

th {
    background:#0755b5;
    color:white;
    padding:15px;
    text-align:left;
    white-space:nowrap;
}

td {
    padding:13px 15px;
    border-bottom:1px solid #e6edf5;
}

tbody tr:hover { background:#f4f9ff; }

.empty {
    padding:35px;
    text-align:center;
    color:var(--muted);
}

.footer {
    text-align:center;
    color:#8da0b3;
    font-size:10px;
    padding:25px;
}

@media(max-width:1000px) {
    .summary { grid-template-columns:repeat(2,1fr); }
    .chart-grid { grid-template-columns:1fr; }
    .shift-summary { grid-template-columns:1fr; }
}

@media(max-width:600px) {
    .header { padding:15px; height:auto; flex-wrap:wrap; }
    .logo { width:100%; }
    .header-title { display:none; }
    .clock { font-size:17px; }
    main { padding:15px; }
    .hero { padding:25px; }
    .hero h1 { font-size:30px; }
    .summary { grid-template-columns:1fr 1fr; }
    .summary-card { padding:14px; }
    .summary-card strong { font-size:23px; }
    .machine-picker { width:100%; justify-content:space-between; }
    .machine-current { flex:1; }
    .filters { width:100%; }
    .shift-card .shift-values { grid-template-columns:repeat(3,1fr); }
}


/* =========================================================
   PANASONIC SHARED DESIGN SYSTEM — MATCH INDEX DASHBOARD
   Header dimensions, typography, spacing and brand treatment
   ========================================================= */
:root {
    --panasonic-blue: #0056a6;
    --panasonic-deep: #073b75;
    --panasonic-bright: #1688e8;
    --blue-soft: #eaf5ff;
    --ink: #122b46;
    --muted: #6e8299;
    --line: #d8e5f2;
}
html, body, button, input, select, textarea {
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
body {
    color: var(--ink) !important;
    background: linear-gradient(135deg, #ffffff 0%, #f5faff 54%, #eaf4ff 100%) !important;
}
.topbar {
    position: relative !important;
    isolation: isolate !important;
    width: 100% !important;
    min-height: 58px !important;
    height: auto !important;
    display: flex !important;
    align-items: center !important;
    flex-wrap: nowrap !important;
    gap: 18px !important;
    padding: 8px clamp(16px, 2.2vw, 30px) !important;
    background: linear-gradient(90deg, rgba(255,255,255,.99), rgba(248,252,255,.96)) !important;
    border: 0 !important;
    border-bottom: 1px solid rgba(0,86,166,.13) !important;
    box-shadow: 0 5px 24px rgba(12,65,115,.045) !important;
}
.topbar::after {
    content: "" !important;
    position: absolute !important;
    z-index: -1 !important;
    left: 0 !important;
    right: 0 !important;
    bottom: -1px !important;
    height: 1px !important;
    background: linear-gradient(90deg, transparent, rgba(22,136,232,.32) 18%, rgba(22,136,232,.08) 50%, rgba(22,136,232,.32) 82%, transparent) !important;
}
.panasonic-block {
    display: flex !important;
    align-items: center !important;
    flex: 0 0 210px !important;
    min-width: 210px !important;
    gap: 9px !important;
    padding: 0 !important;
    border: 0 !important;
    background: transparent !important;
    text-decoration: none !important;
}
.panasonic-block > span { display: block !important; }
.panasonic-logo {
    display: block !important;
    width: 168px !important;
    max-width: 100% !important;
    height: auto !important;
    max-height: none !important;
    object-fit: contain !important;
}
.panasonic-caption {
    display: block !important;
    margin-top: 3px !important;
    color: #7890a8 !important;
    font-size: 7px !important;
    line-height: 1.3 !important;
    font-weight: 700 !important;
    letter-spacing: .13px !important;
    white-space: nowrap !important;
}
.topbar-heading {
    min-height: 0 !important;
    display: flex !important;
    align-items: center !important;
    flex: 0 1 auto !important;
    padding: 0 0 0 16px !important;
    border: 0 !important;
    border-left: 1px solid #d9e5f0 !important;
    background: transparent !important;
}
.topbar-heading strong {
    color: #193956 !important;
    font-size: 11px !important;
    line-height: 1.2 !important;
    font-weight: 750 !important;
    letter-spacing: .2px !important;
    text-transform: uppercase !important;
    white-space: nowrap !important;
}
.topbar-space { flex: 1 1 auto !important; min-width: 8px !important; }
.online-state {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 8px !important;
    margin: 0 !important;
    padding: 7px 10px !important;
    border: 0 !important;
    border-radius: 999px !important;
    background: transparent !important;
    color: #56748f !important;
    font-size: 8px !important;
    line-height: 1.2 !important;
    font-weight: 800 !important;
    letter-spacing: .08em !important;
    white-space: nowrap !important;
}
.online-dot, .dot {
    display: inline-block !important;
    width: 6px !important;
    height: 6px !important;
    flex: 0 0 6px !important;
    margin: 0 !important;
    border: 0 !important;
    border-radius: 50% !important;
    background: #26946f !important;
    box-shadow: 0 0 0 4px rgba(38,148,111,.10) !important;
}
.dot.disconnected { background: #e46c68 !important; box-shadow: 0 0 0 4px rgba(228,108,104,.10) !important; }
.dot.connected { background: #26946f !important; box-shadow: 0 0 0 4px rgba(38,148,111,.10) !important; }
.clock-block {
    display: block !important;
    flex: 0 0 82px !important;
    min-width: 82px !important;
    margin: 0 !important;
    padding: 0 0 0 12px !important;
    border: 0 !important;
    border-left: 1px solid #d9e5f0 !important;
    background: transparent !important;
    text-align: left !important;
}
.clock-time {
    display: block !important;
    color: #173a5b !important;
    font-size: 14px !important;
    line-height: 1.25 !important;
    font-weight: 700 !important;
    letter-spacing: .4px !important;
    font-variant-numeric: tabular-nums !important;
}
.clock-date {
    display: block !important;
    margin-top: 2px !important;
    color: #8194a8 !important;
    font-size: 8px !important;
    line-height: 1.2 !important;
    font-weight: 500 !important;
    white-space: nowrap !important;
    text-align: left !important;
}
main {
    max-width: 1900px !important;
    padding: clamp(16px, 2vw, 28px) !important;
}
.kicker, .hero-info, .summary-card span, .shift-card span {
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
.hero {
    border-radius: 10px !important;
}
.panel, .summary-card, .shift-card, .machine-picker {
    border-color: #d8e5f2 !important;
}
.panel-heading h2, .shift-card h3, .summary-card strong, .machine-current strong {
    color: #122b46 !important;
}
.filter, .btn, .machine-picker button, table, th, td {
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
@media (max-width: 900px) {
    .topbar { gap: 16px !important; }
    .panasonic-block { min-width: 190px !important; flex-basis: 190px !important; }
    .topbar-heading { padding-left: 14px !important; }
}
@media (max-width: 700px) {
    .topbar {
        min-height: 54px !important;
        height: auto !important;
        flex-wrap: nowrap !important;
        gap: 10px !important;
        padding: 8px 13px !important;
    }
    .panasonic-block {
        min-width: 0 !important;
        flex: 1 1 180px !important;
    }
    .panasonic-logo { width: 145px !important; }
    .panasonic-caption { font-size: 6px !important; }
    .topbar-heading { display: none !important; }
    .online-state { display: none !important; }
    .clock-block {
        flex: 0 0 82px !important;
        min-width: 82px !important;
        margin-left: auto !important;
        padding-left: 10px !important;
    }
    .clock-time { font-size: 13px !important; }
    .clock-date { font-size: 7px !important; }
    main { padding: 14px 12px 24px !important; }
}



/* COMPRESSION HERO — SAME COMPACT TREATMENT AS INDEX / UREA / SUMMARY */
.hero-link {
    display: block !important;
    margin: 0 0 14px !important;
    border-radius: 10px !important;
}
.hero {
    position: relative !important;
    display: flex !important;
    flex-direction: column !important;
    justify-content: center !important;
    align-items: flex-start !important;
    min-height: 110px !important;
    height: 110px !important;
    margin: 0 !important;
    padding: 14px 26px !important;
    border-radius: 10px !important;
    overflow: hidden !important;
    color: #fff !important;
    background: linear-gradient(112deg, #07569b 0%, #103f6b 58%, #172b40 100%) !important;
    box-shadow: 0 7px 18px rgba(10,45,78,.10) !important;
}
.hero:after {
    width: 330px !important;
    height: 330px !important;
    right: 7% !important;
    top: -225px !important;
    opacity: .45 !important;
}
.kicker {
    position: relative !important;
    z-index: 1 !important;
    margin: 0 0 7px !important;
    font-size: 7px !important;
    line-height: 1.2 !important;
    font-weight: 800 !important;
    letter-spacing: 1.4px !important;
    color: #b9dcff !important;
}
.hero h1 {
    position: relative !important;
    z-index: 1 !important;
    margin: 0 !important;
    font-size: clamp(24px, 2.4vw, 34px) !important;
    line-height: 1.05 !important;
    font-weight: 750 !important;
    letter-spacing: -.9px !important;
    color: #fff !important;
}
.compression-back-row {
    display: flex !important;
    visibility: visible !important;
    position: relative !important;
    z-index: 20 !important;
    justify-content: flex-start !important;
    align-items: center !important;
    margin: 0 0 16px !important;
    min-height: 36px !important;
}
.compression-back-button {
    display: inline-flex !important;
    visibility: visible !important;
    align-items: center !important;
    gap: 8px !important;
    padding: 9px 13px !important;
    border: 1px solid #d7e0e6 !important;
    border-radius: 4px !important;
    background: #fff !important;
    color: #425d72 !important;
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    letter-spacing: .55px !important;
    line-height: normal !important;
    text-decoration: none !important;
    transition: .18s ease !important;
    box-shadow: none !important;
}
.compression-back-button:hover {
    border-color: #9bb6cc !important;
    color: #0041c0 !important;
    background: #fafdff !important;
}
@media (max-width: 700px) {
    .hero-link { margin-bottom: 12px !important; }
    .hero {
        min-height: 95px !important;
        height: 95px !important;
        padding: 12px 18px !important;
        border-radius: 8px !important;
    }
    .hero h1 { font-size: clamp(22px, 5vw, 30px) !important; }
    .compression-back-row { margin-bottom: 12px !important; }
}



/* COMPRESSION HEADER PHOTO: same split layout as UREA */
.hero {
    isolation: isolate !important;
    background: linear-gradient(112deg, #07569b 0%, #103f6b 58%, #172b40 100%) !important;
}
.hero::before {
    content: "" !important;
    position: absolute !important;
    z-index: 0 !important;
    top: 0 !important;
    right: 0 !important;
    width: 43% !important;
    height: 100% !important;
    background-image:
        linear-gradient(90deg,
            #103f6b 0%,
            rgba(16, 63, 107, .78) 10%,
            rgba(16, 63, 107, .22) 36%,
            rgba(16, 63, 107, 0) 62%),
        url("compression.jpeg") !important;
    background-size: cover !important;
    background-position: center 40% !important;
    background-repeat: no-repeat !important;
    pointer-events: none !important;
}
.hero .kicker,
.hero h1,
.hero p,
.hero .hero-info {
    position: relative !important;
    z-index: 2 !important;
}
.hero::after {
    z-index: 1 !important;
    pointer-events: none !important;
    opacity: .22 !important;
}
@media (max-width: 700px) {
    .hero::before {
        width: 48% !important;
        background-position: center 30% !important;
        background-image:
            linear-gradient(90deg,
                #103f6b 0%,
                rgba(16, 63, 107, .70) 18%,
                rgba(16, 63, 107, .12) 66%,
                rgba(16, 63, 107, 0) 100%),
            url("compression.jpeg") !important;
    }
}

</style>
</head>

<body>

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
    <div class="online-state" aria-live="polite">
        <span class="online-dot dot disconnected" id="mqttDot" aria-hidden="true"></span>
        <span id="mqttStatus">DISCONNECTED</span>
    </div>
    <div class="clock-block">
        <strong class="clock-time" id="clock">00:00:00</strong>
        <span class="clock-date" id="date">Loading...</span>
    </div>
</header>

<main>

<a class="hero-link" href="index.php" aria-label="Kembali ke dashboard utama">
    <section class="hero">
        <div class="kicker">PRODUCTION DATA / LIVE ANALYTICS</div>
        <h1>COMPRESSION MONITORING</h1>
    </section>
</a>

<div class="compression-back-row">
    <a href="index.php" class="compression-back-button">
        ← KEMBALI KE DASHBOARD UTAMA
    </a>
</div>

<div class="toolbar">
    <div class="filters">
        <button class="filter active" data-period="today">TODAY</button>
        <button class="filter" data-period="weekly">WEEKLY</button>
        <button class="filter" data-period="monthly">MONTHLY</button>
    </div>

    <div class="machine-picker" aria-label="Pilih mesin compression">
        <button type="button" id="previousMachine" aria-label="Mesin sebelumnya">‹</button>
        <div class="machine-current">
            <strong id="selectedMachineLabel">COMPRESSION-1</strong>
            <small id="selectedMachineIndex">MACHINE 01 / 34</small>
        </div>
        <button type="button" id="nextMachine" aria-label="Mesin berikutnya">›</button>
    </div>

    <div class="status-text">
        Last update: <strong id="lastUpdate">No data</strong>
    </div>
</div>

<section class="summary">

    <div class="summary-card">
        <span>TOTAL PLAN</span>
        <strong id="totalPlan">0</strong>
        <small>Planned production</small>
    </div>

    <div class="summary-card">
        <span>TOTAL ACTUAL</span>
        <strong id="totalActual">0</strong>
        <small>Actual production</small>
    </div>

    <div class="summary-card">
        <span>TOTAL NG</span>
        <strong id="totalNG">0</strong>
        <small>Non-good production</small>
    </div>

    <div class="summary-card">
        <span>AVERAGE EFFICIENCY</span>
        <strong id="totalEfficiency">0%</strong>
        <small>Production efficiency</small>
    </div>

</section>

<section class="shift-summary" id="shiftSummary">
    <article class="shift-card">
        <h3>SHIFT 1 <span style="font-weight:400;color:#8296aa">06:55–16:00</span></h3>
        <div class="shift-values">
            <div><span>PLAN</span><strong id="shift1Plan">0</strong></div>
            <div><span>ACTUAL</span><strong id="shift1Actual">0</strong></div>
            <div><span>NG</span><strong id="shift1NG">0</strong></div>
            <div><span>ACHIEV.</span><strong id="shift1Achievement">0%</strong></div>
            <div><span>EFF.</span><strong id="shift1Efficiency">0%</strong></div>
        </div>
    </article>
    <article class="shift-card">
        <h3>SHIFT 2 <span style="font-weight:400;color:#8296aa">16:00–23:30</span></h3>
        <div class="shift-values">
            <div><span>PLAN</span><strong id="shift2Plan">0</strong></div>
            <div><span>ACTUAL</span><strong id="shift2Actual">0</strong></div>
            <div><span>NG</span><strong id="shift2NG">0</strong></div>
            <div><span>ACHIEV.</span><strong id="shift2Achievement">0%</strong></div>
            <div><span>EFF.</span><strong id="shift2Efficiency">0%</strong></div>
        </div>
    </article>
    <article class="shift-card">
        <h3>SHIFT 3 <span style="font-weight:400;color:#8296aa">23:30–06:55</span></h3>
        <div class="shift-values">
            <div><span>PLAN</span><strong id="shift3Plan">0</strong></div>
            <div><span>ACTUAL</span><strong id="shift3Actual">0</strong></div>
            <div><span>NG</span><strong id="shift3NG">0</strong></div>
            <div><span>ACHIEV.</span><strong id="shift3Achievement">0%</strong></div>
            <div><span>EFF.</span><strong id="shift3Efficiency">0%</strong></div>
        </div>
    </article>
</section>

<!-- MAIN PRODUCTION CHART -->

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Daily Production Achievement</h2>
            <p>Plan, Actual, NG, Maximum Capacity and Inventory</p>
        </div>
    </div>

    <div class="chart-large">
        <canvas id="productionChart"></canvas>
    </div>
</section>

<!-- SHIFT CHART -->

<section class="panel">
    <div class="panel-heading">
        <div>
            <h2>Production Achievement by Shift</h2>
            <p>Comparison of production across three shifts</p>
        </div>
    </div>

    <div class="chart-medium">
        <canvas id="shiftChart"></canvas>
    </div>
</section>

<!-- EFFICIENCY AND NG -->

<section class="chart-grid">

    <div class="panel">
        <div class="panel-heading">
            <div>
                <h2>Efficiency Trend</h2>
                <p>Production efficiency percentage</p>
            </div>
        </div>

        <div class="chart-medium">
            <canvas id="efficiencyChart"></canvas>
        </div>
    </div>

    <div class="panel">
        <div class="panel-heading">
            <div>
                <h2>NG Production Trend</h2>
                <p>Non-good quantity monitoring</p>
            </div>
        </div>

        <div class="chart-medium">
            <canvas id="ngChart"></canvas>
        </div>
    </div>

</section>

<!-- HISTORY -->

<section class="panel">

    <div class="history-head">
        <div>
            <h2>Production History</h2>
            <p style="font-size:11px;color:#8296aa">
                Historical records received from MQTT
            </p>
        </div>

        <button class="btn" onclick="exportExcel()">
            ↓ EXPORT EXCEL
        </button>
    </div>

    <div class="history-wrap">
        <table>
            <thead>
                <tr>
                    <th>DATE / TIME</th>
                    <th>MACHINE</th>
                    <th>PRODUCT</th>
                    <th>SHIFT</th>
                    <th>PLAN</th>
                    <th>ACTUAL</th>
                    <th>NG</th>
                    <th>EFFICIENCY</th>
                    <th>CYCLE TIME</th>
                    <th>INVENTORY</th>
                </tr>
            </thead>

            <tbody id="historyBody">
                <tr>
                    <td colspan="10" class="empty">
                        Waiting for DAQ Master data...
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

</section>

<div class="footer">
    PANASONIC · SMART PRODUCTION NODE · COMPRESSION MONITORING
</div>

</main>

<script>

// ==================================================
// 1. MQTT CONFIGURATION
// ==================================================

// Isi menggunakan alamat MQTT WebSocket DAQ Master.
// Port MQTT TCP dan WebSocket biasanya berbeda.
// Jangan isi port TCP biasa di sini jika tidak mendukung WebSocket.

const MQTT_CONFIG = {
    host: "ws://192.168.0.250:9001",
    username: "",
    password: "",
    topic: "compression/#",
    clientId: "panasonic_compression_dashboard"
};

// Ganti host, port, dan topic sesuai konfigurasi DAQ Master.

// ==================================================
// 2. APPLICATION DATA
// ==================================================

let records = [];

let selectedPeriod = "today";
let selectedMachine = 1;
const TOTAL_MACHINES = 34;

let productionChart;
let shiftChart;
let efficiencyChart;
let ngChart;

const MAX_RECORDS = 10000;

const numberFormat = value =>
    Number(value || 0).toLocaleString("id-ID");

function nowString() {
    return new Date().toLocaleString("id-ID");
}

// ==================================================
// 3. CLOCK
// ==================================================

function updateClock() {
    const now = new Date();

    document.getElementById("clock").textContent =
        now.toLocaleTimeString("id-ID", {
            hour12:false
        });

    document.getElementById("date").textContent =
        now.toLocaleDateString("id-ID", {
            day:"2-digit",
            month:"short",
            year:"numeric"
        }) + " · WIB";
}

setInterval(updateClock, 1000);
updateClock();

// ==================================================
// 4. MQTT CONNECTION
// ==================================================

let mqttClient = null;

function setConnection(connected) {

    const dot = document.getElementById("mqttDot");
    const status = document.getElementById("mqttStatus");

    dot.className = connected
        ? "dot connected"
        : "dot disconnected";

    status.textContent = connected
        ? "MQTT CONNECTED"
        : "DISCONNECTED";
}

function connectMQTT() {

    if (!window.mqtt) {
        console.error("MQTT.js library unavailable.");
        return;
    }

    mqttClient = mqtt.connect(MQTT_CONFIG.host, {
        username: MQTT_CONFIG.username || undefined,
        password: MQTT_CONFIG.password || undefined,
        clientId: MQTT_CONFIG.clientId,
        clean:true,
        connectTimeout:10000,
        reconnectPeriod:5000
    });

    mqttClient.on("connect", function() {

        setConnection(true);

        mqttClient.subscribe(
            MQTT_CONFIG.topic,
            { qos:0 },
            function(error) {
                if (error) console.error(error);
            }
        );

    });

    mqttClient.on("reconnect", function() {
        setConnection(false);
    });

    mqttClient.on("close", function() {
        setConnection(false);
    });

    mqttClient.on("error", function(error) {
        console.error("MQTT:", error);
        setConnection(false);
    });

    mqttClient.on("message", function(topic, message) {

        try {

            const payload = JSON.parse(
                message.toString()
            );

            processMQTT(payload, topic);

        } catch(error) {

            console.error(
                "Invalid MQTT JSON:",
                error
            );

        }

    });
}

// ==================================================
// 5. NORMALIZE DAQ MASTER PAYLOAD
// ==================================================

// Contoh payload yang didukung:
//
// {
//   "machine": "COMPRESSION-1",
//   "product": "COVER W55-3",
//   "plan": 3150,
//   "actual": 2652,
//   "ng": 12,
//   "efficiency": 84.2,
//   "cycle_time": 67.5,
//   "max_capacity": 4000,
//   "inventory": 200,
//   "shift": 1,
//   "timestamp": "2026-11-03 08:00:00"
// }
//
// Sesuaikan pemetaan field jika format DAQ berbeda.

function getValue(data, keys, fallback = 0) {

    for (const key of keys) {

        if (
            data[key] !== undefined &&
            data[key] !== null
        ) {
            return data[key];
        }

    }

    return fallback;
}

function normalizeMachineNumber(value) {
    const text = String(value ?? "").toUpperCase();
    const match = text.match(/(?:COMPRESSION\s*[-_ ]?\s*)?(\d{1,2})/);
    if (!match) return null;
    const number = Number(match[1]);
    return number >= 1 && number <= TOTAL_MACHINES ? number : null;
}

function normalizeMachineName(value) {
    const number = normalizeMachineNumber(value);
    return number ? "COMPRESSION-" + number : String(value ?? "").trim();
}

function normalizeData(data, topic) {

    const machine =
        getValue(data, [
            "machine",
            "machine_id",
            "machine_name",
            "compression"
        ], topic.split("/").pop());

    const actual = Number(getValue(data, [
        "actual",
        "output",
        "production",
        "total_output"
    ], 0));

    const plan = Number(getValue(data, [
        "plan",
        "target",
        "planned"
    ], 0));

    const ng = Number(getValue(data, [
        "ng",
        "reject",
        "defect",
        "total_ng"
    ], 0));

    const efficiency = Number(getValue(data, [
        "efficiency",
        "eff",
        "achievement"
    ], plan > 0 ? actual / plan * 100 : 0));

    const timestamp = getValue(data, [
        "timestamp",
        "datetime",
        "time",
        "created_at"
    ], new Date().toISOString());

    return {

        timestamp:timestamp,

        machine:normalizeMachineName(machine),
        machine_number:normalizeMachineNumber(machine),

        product:getValue(data, [
            "product",
            "product_name",
            "item"
        ], "-"),

        plan:plan,

        actual:actual,

        ng:ng,

        efficiency:Number(efficiency),

        cycle_time:Number(getValue(data, [
            "cycle_time",
            "cycle",
            "ct"
        ], 0)),

        max_capacity:Number(getValue(data, [
            "max_capacity",
            "capacity"
        ], 0)),

        inventory:Number(getValue(data, [
            "inventory",
            "stock"
        ], 0)),

        shift:getValue(data, [
            "shift"
        ], null)

    };
}

// ==================================================
// 6. PROCESS MQTT DATA
// ==================================================

function processMQTT(data, topic) {

    // Support array payload.
    if (Array.isArray(data)) {
        data.forEach(item => processMQTT(item, topic));
        return;
    }

    const record = normalizeData(data, topic);

    if (!record.machine) return;

    records.push(record);

    if (records.length > MAX_RECORDS) {
        records.shift();
    }

    try {
        localStorage.setItem(
            "compression_history",
            JSON.stringify(records)
        );
    } catch(error) {
        console.warn("Local storage limit reached.");
    }

    document.getElementById("lastUpdate").textContent =
        nowString();

    renderDashboard();
}

// ==================================================
// 7. RESTORE LOCAL HISTORY
// ==================================================

function restoreHistory() {

    try {

        const saved = localStorage.getItem(
            "compression_history"
        );

        if (saved) {
            records = JSON.parse(saved);
        }

    } catch(error) {

        records = [];

    }

}

// ==================================================
// 8. SHIFT DETECTION
// ==================================================

function detectShift(dateValue) {

    if (!dateValue) return "-";

    const date = new Date(dateValue);

    if (isNaN(date.getTime())) return "-";

    const minutes =
        date.getHours() * 60 +
        date.getMinutes();

    // Shift 1: 06:55 - 16:00
    if (minutes >= 415 && minutes < 960) {
        return 1;
    }

    // Shift 2: 16:00 - 23:30
    if (minutes >= 960 && minutes < 1410) {
        return 2;
    }

    // Shift 3: 23:30 - 06:55
    return 3;
}

// ==================================================
// 9. DATE FILTER
// ==================================================

function getFilteredRecords() {

    const now = new Date();

    return records.filter(record => {

        const machineNumber = record.machine_number ??
            normalizeMachineNumber(record.machine);
        if (machineNumber !== selectedMachine) return false;

        const date = new Date(record.timestamp);

        if (isNaN(date.getTime())) return false;

        if (selectedPeriod === "today") {

            return date.toDateString() ===
                now.toDateString();

        }

        if (selectedPeriod === "weekly") {

            const start = new Date(now);
            start.setDate(now.getDate() - 6);
            start.setHours(0,0,0,0);

            return date >= start && date <= now;

        }

        if (selectedPeriod === "monthly") {

            return date.getMonth() === now.getMonth()
                && date.getFullYear() === now.getFullYear();

        }

        return true;

    });

}

// ==================================================
// 10. AGGREGATE DATA
// ==================================================

function aggregateRecords(list) {

    const result = {};

    list.forEach(record => {

        const date = new Date(record.timestamp);

        if (isNaN(date.getTime())) return;

        const key = date.toLocaleDateString("id-ID", {
            day:"2-digit",
            month:"short"
        });

        if (!result[key]) {

            result[key] = {
                plan:0,
                actual:0,
                ng:0,
                capacity:0,
                inventory:0,
                efficiencySum:0,
                count:0
            };

        }

        result[key].plan += record.plan;
        result[key].actual += record.actual;
        result[key].ng += record.ng;
        result[key].capacity += record.max_capacity;
        result[key].inventory += record.inventory;

        result[key].efficiencySum += record.efficiency;
        result[key].count++;

    });

    return result;

}

// ==================================================
// 11. SUMMARY
// ==================================================

function renderSummary(list) {

    const totals = list.reduce((a,r) => {

        a.plan += r.plan;
        a.actual += r.actual;
        a.ng += r.ng;

        a.efficiency += r.efficiency;
        a.count++;

        return a;

    }, {
        plan:0,
        actual:0,
        ng:0,
        efficiency:0,
        count:0
    });

    document.getElementById("totalPlan").textContent =
        numberFormat(totals.plan);

    document.getElementById("totalActual").textContent =
        numberFormat(totals.actual);

    document.getElementById("totalNG").textContent =
        numberFormat(totals.ng);

    document.getElementById("totalEfficiency").textContent =
        (totals.count
            ? (totals.efficiency / totals.count).toFixed(1)
            : "0"
        ) + "%";

}

function renderShiftSummary(list) {
    const totals = [1, 2, 3].map(shift => {
        const rows = list.filter(record =>
            Number(record.shift || detectShift(record.timestamp)) === shift
        );
        const plan = rows.reduce((sum, row) => sum + Number(row.plan || 0), 0);
        const actual = rows.reduce((sum, row) => sum + Number(row.actual || 0), 0);
        const ng = rows.reduce((sum, row) => sum + Number(row.ng || 0), 0);
        // Achievement production = Actual / Plan x 100%
        const achievement = plan > 0 ? (actual / plan) * 100 : 0;
        const efficiency = rows.length
            ? rows.reduce((sum, row) => sum + Number(row.efficiency || 0), 0) / rows.length
            : 0;
        return { plan, actual, ng, achievement, efficiency };
    });

    totals.forEach((item, index) => {
        const shift = index + 1;
        document.getElementById(`shift${shift}Plan`).textContent = numberFormat(item.plan);
        document.getElementById(`shift${shift}Actual`).textContent = numberFormat(item.actual);
        document.getElementById(`shift${shift}NG`).textContent = numberFormat(item.ng);
        document.getElementById(`shift${shift}Efficiency`).textContent = item.efficiency.toFixed(1) + "%";

        const ach = document.getElementById(`shift${shift}Achievement`);
        ach.textContent = item.achievement.toFixed(1) + "%";
        ach.classList.remove("ach-good", "ach-mid", "ach-low");
        if (item.plan > 0) {
            ach.classList.add(
                item.achievement >= 100 ? "ach-good" :
                item.achievement >= 80  ? "ach-mid"  : "ach-low"
            );
        }
    });
}

function updateMachinePicker() {
    document.getElementById("selectedMachineLabel").textContent =
        "COMPRESSION-" + selectedMachine;
    document.getElementById("selectedMachineIndex").textContent =
        "MACHINE " + String(selectedMachine).padStart(2, "0") + " / " + TOTAL_MACHINES;
}

document.getElementById("previousMachine").addEventListener("click", () => {
    selectedMachine = selectedMachine <= 1 ? TOTAL_MACHINES : selectedMachine - 1;
    updateMachinePicker();
    renderDashboard();
});

document.getElementById("nextMachine").addEventListener("click", () => {
    selectedMachine = selectedMachine >= TOTAL_MACHINES ? 1 : selectedMachine + 1;
    updateMachinePicker();
    renderDashboard();
});

// ==================================================
// 12. CHART CONFIGURATION
// ==================================================

const commonOptions = {

    responsive:true,

    maintainAspectRatio:false,

    interaction:{
        mode:"index",
        intersect:false
    },

    plugins:{
        legend:{
            position:"top",
            labels:{
                usePointStyle:true,
                padding:20,
                font:{
                    size:11,
                    weight:"600"
                }
            }
        }
    },

    scales:{
        x:{
            grid:{
                display:false
            }
        },
        y:{
            beginAtZero:true,
            grid:{
                color:"#edf2f7"
            }
        }
    }

};

// ==================================================
// 13. PRODUCTION CHART
// ==================================================

function drawProductionChart(data) {

    const labels = Object.keys(data);

    const datasets = [

        {
            label:"Plan",
            data:labels.map(k => data[k].plan),
            backgroundColor:"#1d2735",
            borderRadius:3
        },

        {
            label:"Actual",
            data:labels.map(k => data[k].actual),
            backgroundColor:"#2494df",
            borderRadius:3
        },

        {
            label:"NG",
            data:labels.map(k => data[k].ng),
            type:"line",
            borderColor:"#df5757",
            backgroundColor:"#df5757",
            borderWidth:2,
            tension:.3,
            yAxisID:"y"
        },

        {
            label:"Max Capacity",
            data:labels.map(k => data[k].capacity),
            type:"line",
            borderColor:"#183f87",
            backgroundColor:"#183f87",
            borderWidth:2,
            tension:.2
        },

        {
            label:"Inventory",
            data:labels.map(k => data[k].inventory),
            type:"line",
            borderColor:"#e3a52e",
            backgroundColor:"#e3a52e",
            borderWidth:2,
            tension:.3
        }

    ];

    if (productionChart) {
        productionChart.destroy();
    }

    productionChart = new Chart(
        document.getElementById("productionChart"),
        {
            type:"bar",
            data:{
                labels:labels,
                datasets:datasets
            },
            options:commonOptions
        }
    );

}

// ==================================================
// 14. SHIFT CHART
// ==================================================

function drawShiftChart(list) {

    const shifts = [1,2,3];

    const actual = [0,0,0];
    const plan = [0,0,0];
    const ng = [0,0,0];

    list.forEach(record => {

        const shift = Number(
            record.shift || detectShift(record.timestamp)
        );

        if (shift >= 1 && shift <= 3) {

            actual[shift-1] += record.actual;
            plan[shift-1] += record.plan;
            ng[shift-1] += record.ng;

        }

    });

    if (shiftChart) shiftChart.destroy();

    shiftChart = new Chart(
        document.getElementById("shiftChart"),
        {
            type:"bar",

            data:{
                labels:[
                    "Shift 1",
                    "Shift 2",
                    "Shift 3"
                ],

                datasets:[
                    {
                        label:"Plan",
                        data:plan,
                        backgroundColor:"#1b3453"
                    },
                    {
                        label:"Actual",
                        data:actual,
                        backgroundColor:"#2588d5"
                    },
                    {
                        label:"NG",
                        data:ng,
                        backgroundColor:"#e36c68"
                    }
                ]
            },

            options:commonOptions
        }
    );

}

// ==================================================
// 15. EFFICIENCY CHART
// ==================================================

function drawEfficiencyChart(data) {

    const labels = Object.keys(data);

    const values = labels.map(key => {

        const item = data[key];

        return item.count
            ? item.efficiencySum / item.count
            : 0;

    });

    if (efficiencyChart) {
        efficiencyChart.destroy();
    }

    efficiencyChart = new Chart(
        document.getElementById("efficiencyChart"),
        {
            type:"line",

            data:{
                labels:labels,

                datasets:[{
                    label:"Efficiency (%)",
                    data:values,
                    borderColor:"#20a675",
                    backgroundColor:"#20a67525",
                    fill:true,
                    tension:.35,
                    borderWidth:3
                }]
            },

            options:{
                ...commonOptions,
                scales:{
                    ...commonOptions.scales,
                    y:{
                        beginAtZero:true,
                        suggestedMax:100
                    }
                }
            }
        }
    );

}

// ==================================================
// 16. NG CHART
// ==================================================

function drawNGChart(data) {

    const labels = Object.keys(data);

    const values = labels.map(
        key => data[key].ng
    );

    if (ngChart) ngChart.destroy();

    ngChart = new Chart(
        document.getElementById("ngChart"),
        {
            type:"line",

            data:{
                labels:labels,

                datasets:[{
                    label:"NG Quantity",
                    data:values,
                    borderColor:"#e36c68",
                    backgroundColor:"#e36c6820",
                    fill:true,
                    tension:.35,
                    borderWidth:3
                }]
            },

            options:commonOptions
        }
    );

}

// ==================================================
// 17. HISTORY TABLE
// ==================================================

function renderHistory(list) {

    const body = document.getElementById("historyBody");

    if (!list.length) {

        body.innerHTML = `
            <tr>
                <td colspan="10" class="empty">
                    No production data available.
                </td>
            </tr>
        `;

        return;

    }

    body.innerHTML = [...list]
        .reverse()
        .slice(0,200)
        .map(record => {

            const shift =
                record.shift || detectShift(record.timestamp);

            return `
                <tr>
                    <td>${escapeHTML(record.timestamp)}</td>
                    <td>${escapeHTML(record.machine)}</td>
                    <td>${escapeHTML(record.product)}</td>
                    <td>Shift ${escapeHTML(shift)}</td>
                    <td>${numberFormat(record.plan)}</td>
                    <td>${numberFormat(record.actual)}</td>
                    <td>${numberFormat(record.ng)}</td>
                    <td>${Number(record.efficiency).toFixed(1)}%</td>
                    <td>${Number(record.cycle_time).toFixed(2)}</td>
                    <td>${numberFormat(record.inventory)}</td>
                </tr>
            `;

        }).join("");

}

function escapeHTML(value) {

    return String(value ?? "").replace(
        /[&<>"']/g,
        char => ({
            "&":"&amp;",
            "<":"&lt;",
            ">":"&gt;",
            '"':"&quot;",
            "'":"&#039;"
        })[char]
    );

}

// ==================================================
// 18. RENDER DASHBOARD
// ==================================================

function renderDashboard() {

    const filtered = getFilteredRecords();

    const aggregated = aggregateRecords(filtered);

    document.querySelector(".panel h2").textContent =
        "Daily Production Achievement · COMPRESSION-" + selectedMachine;

    renderSummary(filtered);
    renderShiftSummary(filtered);

    drawProductionChart(aggregated);

    drawShiftChart(filtered);

    drawEfficiencyChart(aggregated);

    drawNGChart(aggregated);

    renderHistory(filtered);

}

// ==================================================
// 19. PERIOD FILTER
// ==================================================

document.querySelectorAll(".filter").forEach(button => {

    button.addEventListener("click", function() {

        document.querySelectorAll(".filter")
            .forEach(item => item.classList.remove("active"));

        this.classList.add("active");

        selectedPeriod = this.dataset.period;

        renderDashboard();

    });

});

// ==================================================
// 20. EXCEL EXPORT
// ==================================================

function exportExcel() {

    const list = getFilteredRecords();

    if (!list.length) {
        alert("Belum ada data produksi untuk diekspor.");
        return;
    }

    const headers = [
        "Timestamp",
        "Machine",
        "Product",
        "Shift",
        "Plan",
        "Actual",
        "NG",
        "Efficiency",
        "Cycle Time",
        "Max Capacity",
        "Inventory"
    ];

    const rows = list.map(r => [
        r.timestamp,
        r.machine,
        r.product,
        r.shift || detectShift(r.timestamp),
        r.plan,
        r.actual,
        r.ng,
        r.efficiency,
        r.cycle_time,
        r.max_capacity,
        r.inventory
    ]);

    const csv = [
        headers,
        ...rows
    ].map(row =>
        row.map(value =>
            `"${String(value ?? "").replace(/"/g,'""')}"`
        ).join(";")
    ).join("\r\n");

    const blob = new Blob(
        ["\uFEFF" + csv],
        {type:"text/csv;charset=utf-8;"}
    );

    const url = URL.createObjectURL(blob);

    const link = document.createElement("a");

    link.href = url;
    link.download =
        "Compression_Production_" +
        new Date().toISOString().slice(0,10) +
        ".csv";

    link.click();

    URL.revokeObjectURL(url);
restoreHistory();

updateMachinePicker();
renderDashboard();

connectMQTT();

</script>

</body>
</html>