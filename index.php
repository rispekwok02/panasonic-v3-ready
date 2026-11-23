<?php
/**
 * Panasonic Smart Production Node — Panasonic Blue / Interactive Bulb Edition
 * Dashboard navigasi area. Visual lampu hanya animasi antarmuka, bukan telemetri perangkat.
 */
date_default_timezone_set('Asia/Jakarta');

// Local-only policy: no external internet resources or connections from this page.
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
$now = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
$areas = [
    ['id' => 'finished_goods_production_planning', 'no' => '01', 'name' => 'PART PRODUCTION PLANNING', 'icon' => '▦', 'accent' => 'teal', 'node_code' => 'PNC-FG-01'],
    ['id' => 'urea', 'no' => '02', 'name' => 'UREA STORAGE', 'icon' => '◈', 'accent' => 'gold', 'node_code' => 'PNC-UR-02'],
    ['id' => 'compression', 'no' => '03', 'name' => 'COMPRESSION MACHINE', 'icon' => '⌁', 'accent' => 'lime', 'node_code' => 'PNC-CP-03'],
    ['id' => 'wip', 'no' => '04', 'name' => 'WIP STOCK MONITORING', 'icon' => '▤', 'accent' => 'blue', 'node_code' => 'PNC-WP-04'],
    ['id' => 'transfer', 'no' => '05', 'name' => 'WIP TRANSFER', 'icon' => '⇄', 'accent' => 'violet', 'node_code' => 'PNC-TR-05'],
];
function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0056a6">
    <meta name="description" content="Panasonic Smart Production Node — navigasi empat area produksi Panasonic.">
    <title>Panasonic — Smart Production Node</title>
    <style>
        :root {
            color-scheme: light;
            --panasonic-blue: #0056a6;
            --panasonic-deep: #073b75;
            --panasonic-bright: #1688e8;
            --blue-soft: #eaf5ff;
            --ink: #122b46;
            --muted: #6e8299;
            --line: #d8e5f2;
            --gold: #e6a62e;
            --lime: #78b82a;
            --sky: #178be2;
            --violet: #8a6bd1;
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
            color: var(--ink);
            overflow-x: hidden;
            background: linear-gradient(135deg, #ffffff 0%, #f5faff 54%, #eaf4ff 100%);
            font-family: Inter, "Segoe UI", Arial, sans-serif;
        }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            opacity: .42;
            background-image: linear-gradient(rgba(0,86,166,.035) 1px, transparent 1px), linear-gradient(90deg, rgba(0,86,166,.035) 1px, transparent 1px);
            background-size: 36px 36px;
            mask-image: linear-gradient(to bottom, #000, transparent 92%);
        }
        a {
            color: inherit;
            text-decoration: none;
        }
        button, a {
            -webkit-tap-highlight-color: transparent;
        }
        .skip-link {
            position: fixed;
            top: 8px;
            left: 8px;
            
            transform: translateY(-150%);
            padding: 10px 14px;
            border-radius: 8px;
            background: #fff;
            color: var(--panasonic-deep);
            box-shadow: 0 5px 20px #1232;
        }
        .skip-link:focus {
            transform: translateY(0);
        }
        .app-shell {
            min-height: 100vh;
        }
        .topbar {
            
            display: flex;
            align-items: center;
            
            padding: 14px clamp(18px, 3vw, 48px);
            background: rgba(255,255,255,.94);
            border-bottom: 1px solid #d9e7f4;
            box-shadow: 0 5px 20px rgba(15,66,112,.045);
        }
        .panasonic-block {
            display: flex;
            align-items: center;
            
            
        }
        .brand-symbol {
            display: grid;
            place-items: center;
            width: 42px;
            height: 42px;
            border-radius: 12px;
            color: #fff;
            background: linear-gradient(145deg, #0877d4, #003f84);
            box-shadow: 0 6px 15px rgba(0,86,166,.2);
            font-size: 22px;
            font-weight: 950;
        }
        .panasonic-name {
            color: var(--panasonic-blue);
            font-size: 20px;
            line-height: 1;
            font-weight: 950;
            letter-spacing: -.7px;
        }
        .panasonic-caption {
            
            color: #7890a8;
            
            font-weight: 700;
            letter-spacing: .75px;
        }
        .topbar-heading {
            
            border-left: 1px solid #d9e5f0;
            display: grid;
            gap: 5px;
        }
        .topbar-heading strong {
            color: #193956;
            
            letter-spacing: .3px;
        }
        .topbar-heading span {
            color: #7c90a5;
            font-size: 9px;
            letter-spacing: .65px;
            text-transform: uppercase;
        }
        .topbar-space {
            flex: 1;
        }
        .online-state {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #56748f;
            font-size: 8px;
            font-weight: 900;
            letter-spacing: 1px;
            white-space: nowrap;
            padding: 9px 12px;
            border: 1px solid #d9e7f4;
            border-radius: 9px;
            background: #f8fbff;
        }
        .online-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #2694df;
            box-shadow: 0 0 0 4px rgba(38,148,223,.1);
        }
        .clock-block {
            
            
            border-left: 1px solid #d9e5f0;
            text-align: right;
        }
        .clock-time {
            display: block;
            color: #173a5b;
            font-variant-numeric: tabular-nums;
            
            letter-spacing: .7px;
        }
        .clock-date {
            display: block;
            margin-top: 4px;
            color: #8194a8;
            
        }
        .dashboard-content {
            width: min(1600px, 100%);
            margin: 0 auto;
            padding: clamp(18px, 2.6vw, 38px);
        }
        .hero {
            --cursor-x: 78%;
            --cursor-y: 48%;
            position: relative;
            isolation: isolate;
            overflow: hidden;
            
            
            
            
            
            padding: clamp(28px, 3.5vw, 48px);
            
            border-radius: 20px;
            color: #fff;
            background: linear-gradient(112deg, #075ba9 0%, #064985 49%, #092f5a 100%);
            box-shadow: 0 20px 42px rgba(0,75,145,.19), inset 0 1px rgba(255,255,255,.17);
        }
        .hero::before, .hero::after {
            content: "";
            position: absolute;
            z-index: -1;
            border: 1px solid rgba(255,255,255,.09);
            border-radius: 50%;
            pointer-events: none;
        }
        .hero::before {
            
            
            
            
        }
        .hero::after {
            
            
            
            
        }
        .hero-cursor-glow {
            position: absolute;
            z-index: -1;
            left: var(--cursor-x);
            top: var(--cursor-y);
            
            
            border-radius: 50%;
            transform: translate(-50%,-50%);
            pointer-events: none;
            opacity: 0;
            background: radial-gradient(circle, rgba(255,210,88,.28) 0%, rgba(255,198,55,.13) 28%, rgba(98,185,255,.08) 48%, transparent 72%);
            transition: opacity .18s ease;
        }
        .hero.is-light-active .hero-cursor-glow {
            
        }
        .hero-copy {
            
            flex: 1 1 auto;
            position: relative;
            z-index: 1;
        }
        .hero-kicker {
            display: flex;
            align-items: center;
            gap: 10px;
            
            color: #b8e3ff;
            
            font-weight: 900;
            
        }
        .hero-kicker::before {
            content: "";
            width: 22px;
            height: 3px;
            border-radius: 3px;
            background: #8fe14b;
            box-shadow: 0 0 10px rgba(143,225,75,.4);
        }
        .hero h1 {
            margin: 0;
            
            
            
            
        }
        .hero p {
            margin: 16px 0 0;
            
            
            
            
        }
        .hero-bulb-zone {
            position: relative;
            z-index: 1;
            flex: 0 0 clamp(245px, 29%, 340px);
            
            display: grid;
            place-items: center;
        }
        .hero-bulb-zone .bulb-scene {
            
            
        }
        .hero-bulb-zone .bulb-glow {
            
            
        }
        .hero-bulb-zone .bulb-beam {
            
            
        }
        .hero-bulb-zone .light-status {
            position: absolute;
            
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            align-items: center;
            gap: 7px;
            color: #d1e5f8;
            
            font-weight: 850;
            
            white-space: nowrap;
        }
        .hero-bulb-zone .light-status::before {
            content: "";
            width: 6px;
            height: 6px;
            flex: 0 0 6px;
            border-radius: 50%;
            background: #8db6d9;
            transition: background .25s ease, box-shadow .25s ease;
        }
        .hero.is-light-active .hero-bulb-zone .light-status {
            color: #ffe49a;
        }
        .hero.is-light-active .hero-bulb-zone .light-status::before {
            background: #ffc343;
            box-shadow: 0 0 12px rgba(255,190,49,.95);
        }
        .section-heading {
            display: flex;
            align-items: end;
            justify-content: space-between;
            gap: 18px;
            margin: 0 0 14px;
        }
        .section-kicker {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 7px;
            color: var(--panasonic-blue);
            font-size: 8px;
            font-weight: 900;
            letter-spacing: 1.8px;
        }
        .section-kicker::before {
            content: "";
            width: 17px;
            height: 2px;
            background: #8bd53f;
            border-radius: 2px;
        }
        .section-heading h2 {
            margin: 0;
            color: #183b5d;
            font-size: clamp(20px, 2vw, 25px);
            line-height: 1.15;
            letter-spacing: -.5px;
        }
        .area-count {
            padding: 8px 11px;
            color: #47708f;
            background: #f7fbff;
            border: 1px solid #d5e5f4;
            border-radius: 8px;
            font-size: 8px;
            font-weight: 900;
            letter-spacing: 1px;
            white-space: nowrap;
        }

        .module-shortcuts-heading {
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:14px;
            margin-bottom:18px;
        }
        .module-shortcuts {
            display:flex;
            align-items:center;
            gap:10px;
            flex-wrap:wrap;
        }
        .module-shortcut-button {
            display:inline-flex;
            align-items:center;
            justify-content:center;
            gap:9px;
            min-height:38px;
            padding:8px 14px;
            border:1px solid #cbdff2;
            border-radius:9px;
            background:linear-gradient(180deg,#fff 0%,#f1f7fd 100%);
            color:#0756a4;
            box-shadow:0 4px 12px rgba(15,75,130,.07);
            font-size:10px;
            font-weight:800;
            letter-spacing:.65px;
            text-decoration:none;
            transition:all .18s ease;
        }
        .module-shortcut-button:hover {
            background:#e8f4ff;
            border-color:#8dbbe5;
            transform:translateY(-1px);
        }
        .module-shortcut-ng {min-width:76px;}
        .module-shortcut-summary {
            color:#08764f;
            border-color:#bfe5d5;
            background:linear-gradient(180deg,#fff 0%,#effaf5 100%);
        }
        .module-shortcut-summary:hover {
            background:#e4f7ee;
            border-color:#82c9a8;
        }
        .module-shortcut-button:focus-visible {
            outline:2px solid #1688e8;
            outline-offset:3px;
        }
        @media(max-width:560px) {
            .module-shortcuts-heading {align-items:flex-start;flex-direction:column;}
        }

        .room-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            
        }
        .room-card {
            --accent: var(--sky);
            position: relative;
            isolation: isolate;
            overflow: hidden;
            
            display: flex;
            flex-direction: column;
            padding: 19px 19px 15px;
            border: 1px solid #d2e1ef;
            border-radius: 14px;
            background: linear-gradient(150deg, #fff 0%, #f9fcff 100%);
            box-shadow: 0 9px 22px rgba(27,78,124,.065), inset 0 1px #fff;
            transition: transform .24s ease, border-color .24s ease, box-shadow .24s ease;
        }
        .room-card.gold {
            --accent: var(--gold);
        }
        .room-card.lime {
            --accent: var(--lime);
        }
        .room-card.blue {
            --accent: var(--sky);
        }
        .room-card.violet {
            --accent: var(--violet);
        }
        .room-card.teal { --accent: #159b9a; }
        .room-name.long { font-size: clamp(15px, 1.15vw, 19px); line-height: 1.2; letter-spacing: -.45px; }
        @media (max-width: 1450px) { .room-name.long { font-size: 15px; } }
        .room-card::before {
            content: "";
            position: absolute;
            z-index: -1;
            inset: 0;
            opacity: .3;
            pointer-events: none;
            background: radial-gradient(circle at 88% 85%, color-mix(in srgb, var(--accent) 19%, transparent), transparent 43%);
            transition: opacity .25s ease;
        }
        .room-card:hover, .room-card:focus-visible {
            transform: translateY(-4px);
            outline: none;
            border-color: color-mix(in srgb, var(--accent) 70%, #c8dff3);
            box-shadow: 0 17px 34px rgba(21,82,139,.13), 0 0 0 3px color-mix(in srgb, var(--accent) 10%, transparent);
        }
        .room-card:hover::before, .room-card:focus-visible::before {
            opacity: .8;
        }
        .card-shine {
            position: absolute;
            z-index: 2;
            inset: -60% auto -60% -70%;
            width: 42%;
            pointer-events: none;
            opacity: 0;
            transform: skewX(-20deg);
            background: linear-gradient(90deg, transparent, rgba(255,255,255,.95), rgba(153,216,255,.45), transparent);
        }
        .room-card:hover .card-shine, .room-card:focus-visible .card-shine {
            opacity: .9;
            animation: cardShimmer .8s ease-out both;
        }
        @keyframes cardShimmer {
            from {
                left: -70%;
            }
            to {
                left: 145%;
            }
        }
        .room-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 14px;
            border-bottom: 1px solid #e2ebf4;
        }
        .room-number {
            color: var(--accent);
            font-size: 8px;
            font-weight: 950;
            letter-spacing: 1.7px;
        }
        .room-symbol {
            display: grid;
            place-items: center;
            width: 37px;
            height: 37px;
            border: 1px solid color-mix(in srgb, var(--accent) 30%, #d7e4f0);
            border-radius: 11px;
            color: var(--accent);
            background: color-mix(in srgb, var(--accent) 7%, #fff);
            font-size: 21px;
            transition: transform .25s ease, box-shadow .25s ease;
        }
        .room-name {
            margin: auto 0;
            padding: 21px 0 17px;
            color: #173a5c;
            
            font-weight: 950;
            letter-spacing: -1px;
        }
        .room-bottom {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            margin-top: auto;
            padding-top: 12px;
            border-top: 1px solid #e2ebf4;
        }
        .room-enter {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: #315c80;
            font-size: 9px;
            font-weight: 850;
        }
        .room-enter-arrow {
            display: grid;
            place-items: center;
            width: 27px;
            height: 27px;
            border: 1px solid color-mix(in srgb, var(--accent) 35%, #d4e2ef);
            border-radius: 8px;
            color: var(--panasonic-blue);
            background: #f4f9ff;
            transition: transform .2s ease, background .2s ease, box-shadow .2s ease;
        }
        .room-card:hover .room-symbol, .room-card:focus-visible .room-symbol {
            transform: rotate(-5deg) scale(1.06);
            box-shadow: 0 0 18px color-mix(in srgb, var(--accent) 30%, transparent);
        }
        .room-card:hover .room-enter-arrow {
            transform: translate(2px, -2px);
            background: #e5f3ff;
            box-shadow: 0 0 14px color-mix(in srgb, var(--accent) 22%, transparent);
        }
        /* Bohlam 3D berada di sisi kanan banner; respons global mengikuti pointer seluruh halaman. */
        .bulb-scene {
            position: relative;
            width: min(100%, 480px);
            height: 340px;
            display: flex;
            align-items: center;
            justify-content: center;
            
            pointer-events: none;
        }
        .bulb-model {
            position: relative;
            width: 210px;
            height: 300px;
            
            transform-style: preserve-3d;
            filter: drop-shadow(0 18px 17px rgba(22,65,103,.13));
            transition: transform .35s ease, filter .35s ease;
        }
        .bulb-model::after {
            content: "";
            position: absolute;
            left: 50%;
            bottom: 0;
            width: 160px;
            height: 24px;
            border-radius: 50%;
            transform: translateX(-50%) rotateX(65deg);
            background: rgba(30,91,143,.12);
            filter: blur(9px);
            transition: background .35s ease, box-shadow .35s ease;
        }
        .bulb-diffuser {
            position: absolute;
            z-index: 3;
            left: 50%;
            top: 17px;
            width: 166px;
            height: 166px;
            transform: translateX(-50%) rotateY(-9deg);
            border: 1px solid #d6e0e8;
            border-radius: 49% 49% 44% 44%;
            background: radial-gradient(ellipse at 31% 19%, #fff 0%, #fff 18%, #f9fbfd 40%, #e8eef2 78%, #d5e0e8 100%);
            box-shadow: inset 8px 7px 17px rgba(255,255,255,.98), inset -12px -14px 24px rgba(124,151,171,.17), 0 8px 20px rgba(32,73,108,.1);
            transition: background .3s ease, box-shadow .35s ease, border-color .3s ease;
        }
        .bulb-diffuser::before {
            content: "";
            position: absolute;
            left: 23%;
            top: 12%;
            width: 29%;
            height: 9%;
            border-radius: 50%;
            transform: rotate(18deg);
            background: rgba(255,255,255,.95);
            filter: blur(3px);
            box-shadow: 46px 8px 0 -2px rgba(255,255,255,.7);
        }
        .bulb-diffuser::after {
            content: "";
            position: absolute;
            inset: 10px 13px 18px;
            border-radius: inherit;
            border-top: 1px solid rgba(255,255,255,.95);
        }
        .bulb-neck {
            position: absolute;
            z-index: 2;
            left: 50%;
            top: 147px;
            width: 125px;
            height: 87px;
            transform: translateX(-50%);
            clip-path: polygon(0 0,100% 0,82% 100%,18% 100%);
            border: 1px solid #d6e1e8;
            background: linear-gradient(90deg, #d8e1e6 0%, #fff 18%, #f6f9fb 47%, #e7eef2 76%, #c9d7e0 100%);
            box-shadow: inset 8px 0 12px rgba(255,255,255,.9), inset -8px 0 12px rgba(105,137,158,.12);
            transition: background .35s ease, filter .35s ease;
        }
        .bulb-brand {
            position: absolute;
            z-index: 4;
            left: 50%;
            top: 191px;
            transform: translateX(-50%);
            color: #1e3e57;
            font-size: 7px;
            font-weight: 950;
            letter-spacing: -.25px;
            white-space: nowrap;
            opacity: .72;
        }
        .bulb-screw {
            position: absolute;
            z-index: 4;
            left: 50%;
            top: 224px;
            width: 56px;
            height: 53px;
            transform: translateX(-50%);
            border-radius: 7px 7px 12px 12px;
            background: linear-gradient(90deg, #788a97, #e9eef1 18%, #9baab4 36%, #f6f8f9 52%, #8798a5 76%, #d5dfe5);
            box-shadow: inset 0 2px 4px rgba(255,255,255,.8), 0 3px 5px rgba(28,67,97,.14);
        }
        .bulb-rib {
            position: absolute;
            left: 0;
            right: 0;
            height: 5px;
            border-radius: 3px;
            border-top: 1px solid rgba(255,255,255,.95);
            border-bottom: 1px solid rgba(71,91,105,.3);
            background: linear-gradient(90deg, #81919d, #e5eaed 23%, #9eacb5 50%, #f7f9fa 70%, #8797a2);
        }
        .bulb-rib:nth-child(1) {
            top: 7px;
        }
        .bulb-rib:nth-child(2) {
            top: 16px;
        }
        .bulb-rib:nth-child(3) {
            top: 25px;
        }
        .bulb-rib:nth-child(4) {
            top: 34px;
        }
        .bulb-rib:nth-child(5) {
            top: 43px;
        }
        .bulb-tip {
            position: absolute;
            z-index: 3;
            left: 50%;
            top: 270px;
            width: 28px;
            height: 13px;
            transform: translateX(-50%);
            border-radius: 0 0 9px 9px;
            background: linear-gradient(90deg, #9aa8b2, #f0f4f6 45%, #8595a0);
        }
        .bulb-glow {
            position: absolute;
            z-index: 1;
            left: 50%;
            top: 23px;
            width: 255px;
            height: 265px;
            transform: translateX(-50%) translateZ(-25px);
            border-radius: 50%;
            opacity: 0;
            background: radial-gradient(ellipse, rgba(255,201,70,.6) 0%, rgba(255,211,103,.28) 33%, rgba(255,224,151,.1) 53%, transparent 73%);
            filter: blur(15px);
            transition: opacity .35s ease;
        }
        .bulb-beam {
            position: absolute;
            z-index: 0;
            left: 50%;
            top: 145px;
            width: 300px;
            height: 180px;
            transform: translateX(-50%);
            clip-path: polygon(32% 0,68% 0,100% 100%,0 100%);
            background: linear-gradient(180deg, rgba(255,205,78,.22), rgba(255,221,133,.11) 48%, transparent);
            filter: blur(8px);
            opacity: 0;
            transition: opacity .35s ease;
        }
        .bulb-scene.is-lit .bulb-model {
            
            
        }
        .bulb-scene.is-lit .bulb-diffuser {
            border-color: #ffe6a1;
            background: radial-gradient(ellipse at 31% 19%, #fff 0%, #fffef5 15%, #fff5c8 39%, #ffe69a 70%, #f4c957 100%);
            box-shadow: inset 8px 7px 17px #fff, inset -12px -14px 24px rgba(228,166,47,.25), 0 0 18px rgba(255,208,78,.72), 0 0 44px rgba(255,204,67,.5), 0 0 82px rgba(255,205,75,.26);
        }
        .bulb-scene.is-lit .bulb-neck {
            background: linear-gradient(90deg, #f0e5bd 0%, #fffef1 18%, #fff7dc 47%, #f8e7b7 76%, #e6d19b 100%);
            filter: drop-shadow(0 0 11px rgba(255,208,79,.28));
        }
        .bulb-scene.is-lit .bulb-glow, .bulb-scene.is-lit .bulb-beam {
            opacity: 1;
        }
        .bulb-scene.is-lit .bulb-model::after {
            background: rgba(255,198,63,.25);
            box-shadow: 0 0 30px rgba(255,192,41,.35);
        }
        .light-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 11px 4px 0;
            color: #6f8aa4;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .8px;
        }
        @media (max-width: 1120px) {
            .room-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 700px) {
            .topbar {
                flex-wrap: wrap;
                gap: 12px;
                padding: 13px 16px;
            }
            .panasonic-block {
                min-width: 0;
                flex: 1 1 220px;
            }
            .topbar-heading {
                display: none;
            }
            .online-state {
                order: 3;
            }
            .clock-block {
                margin-left: auto;
            }
            .dashboard-content {
                padding: 16px;
            }
            .hero {
                align-items: flex-start;
                flex-direction: column;
                min-height: 0;
                gap: 8px;
                padding: 25px 24px 18px;
            }
            .hero h1 {
                font-size: clamp(31px, 7vw, 43px);
            }
            .hero-bulb-zone {
                align-self: center;
                flex: 0 0 auto;
                width: 100%;
                height: 265px;
                margin-top: -2px;
            }
            .hero-bulb-zone .bulb-scene {
                transform: scale(.82);
                transform-origin: center center;
            }
            .hero-bulb-zone .light-status {
                bottom: -2px;
            }
            .section-heading {
                align-items: flex-start;
            }
            .room-grid {
                gap: 11px;
            }
            .room-card {
                min-height: 164px;
                padding: 14px;
            }
            .room-card-top {
                padding-bottom: 10px;
            }
            .room-symbol {
                width: 32px;
                height: 32px;
            }
            .room-name {
                padding: 16px 0 12px;
                font-size: 22px;
            }
        }
        @media (max-width: 420px) {
            .room-grid {
                grid-template-columns: 1fr;
            }
            .room-card {
                min-height: 150px;
            }
            .hero h1 {
                font-size: 27px;
                letter-spacing: -.8px;
            }
            .hero p {
                font-size: 10px;
            }
            .hero-bulb-zone {
                height: 235px;
            }
            .hero-bulb-zone .bulb-scene {
                transform: scale(.72);
            }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                transition-duration: .01ms !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
            }
        }
        /* ================================================================
        PANASONIC MOTION SYSTEM
        The hero is intentionally 25% shorter than the previous version.
        All motion remains decorative and does not represent live telemetry.
        ================================================================ */
        :root {
            --panasonic-blue-deep: #003d78;
            --panasonic-blue-mid: #075ba9;
            --panasonic-blue-light: #56b8ff;
            --panasonic-white: #ffffff;
            --panasonic-ice: #f2f8ff;
            --panasonic-border: rgba(17, 94, 160, 0.15);
            --panasonic-shadow: rgba(0, 65, 128, 0.12);
            --panasonic-glass: rgba(255, 255, 255, 0.12);
            --lamp-yellow: #ffd15c;
            --lamp-amber: #ffb92e;
            --lamp-white: #fff7d6;
            --motion-fast: 140ms;
            --motion-medium: 260ms;
            --motion-slow: 520ms;
            --motion-ease: cubic-bezier(0.2, 0.75, 0.25, 1);
            --motion-spring: cubic-bezier(0.18, 0.9, 0.25, 1.3);
            --card-radius: 15px;
            --hero-radius: 18px;
            --focus-ring: 0 0 0 3px rgba(22, 136, 232, 0.22);
            --deep-shadow: 0 22px 52px rgba(0, 54, 109, 0.17);
            --soft-shadow: 0 10px 26px rgba(13, 74, 128, 0.08);
            --pointer-x: 50vw;
            --pointer-y: 40vh;
            --pointer-opacity: 0;
            --bulb-tilt-x: 0deg;
            --bulb-tilt-y: 0deg;
        }
        /* Global cursor illumination stays subtle outside the hero. */
        .global-cursor-aura {
            position: fixed;
            z-index: 40;
            top: 0;
            left: 0;
            width: 340px;
            height: 340px;
            border-radius: 50%;
            pointer-events: none;
            opacity: var(--pointer-opacity);
            transform: translate3d(calc(var(--pointer-x) - 50%), calc(var(--pointer-y) - 50%), 0);
            background: radial-gradient(
                circle,
                rgba(255, 220, 124, 0.12) 0%,
                rgba(80, 174, 245, 0.075) 22%,
                rgba(80, 174, 245, 0.025) 44%,
                transparent 72%
            );
            mix-blend-mode: screen;
            transition: opacity 180ms ease;
            will-change: transform, opacity;
        }
        .global-cursor-aura::before {
            content: "";
            position: absolute;
            inset: 28%;
            border: 1px solid rgba(255, 209, 92, 0.12);
            border-radius: 50%;
            transform: scale(0.8);
            opacity: 0;
            transition: opacity 180ms ease, transform 260ms ease;
        }
        body.pointer-active .global-cursor-aura::before {
            opacity: 1;
            transform: scale(1.18);
        }
        body.pointer-active .global-cursor-aura {
            opacity: 0.95;
        }
        body.pointer-idle .global-cursor-aura {
            opacity: 0;
        }
        .cursor-particles {
            position: fixed;
            z-index: 41;
            inset: 0;
            overflow: hidden;
            pointer-events: none;
            contain: strict;
        }
        .cursor-particle {
            position: absolute;
            display: block;
            width: var(--particle-size, 4px);
            height: var(--particle-size, 4px);
            left: 0;
            top: 0;
            border-radius: 50%;
            background: var(--particle-color, #ffd15c);
            box-shadow: 0 0 5px rgba(255, 211, 100, 0.95),
                0 0 12px rgba(255, 193, 61, 0.55);
            opacity: 0;
            transform: translate3d(var(--particle-x), var(--particle-y), 0) scale(0.4);
            animation: cursorSparkFloat 780ms var(--motion-ease) forwards;
            will-change: transform, opacity;
        }
        .cursor-particle::after {
            content: "";
            position: absolute;
            width: 1px;
            height: 8px;
            left: 50%;
            top: 50%;
            border-radius: 2px;
            background: rgba(255, 244, 204, 0.85);
            transform: translate(-50%, -50%) rotate(45deg);
        }
        .cursor-particle.is-blue {
            background: #7ed0ff;
            box-shadow: 0 0 5px rgba(126, 208, 255, 0.9),
                0 0 12px rgba(66, 163, 232, 0.45);
        }
        .cursor-particle.is-white {
            background: #ffffff;
            box-shadow: 0 0 5px rgba(255, 255, 255, 0.95),
                0 0 11px rgba(171, 222, 255, 0.7);
        }
        @keyframes cursorSparkFloat {
            0% {
                opacity: 0;
                transform: translate3d(var(--particle-x), var(--particle-y), 0) scale(0.25) rotate(0deg);
            }
            15% {
                opacity: 0.95;
            }
            55% {
                opacity: 0.8;
            }
            100% {
                opacity: 0;
                transform: translate3d(
                    calc(var(--particle-x) + var(--particle-dx)),
                    calc(var(--particle-y) + var(--particle-dy)),
                    0
                ) scale(0) rotate(145deg);
            }
        }
        /* Brand header: crisp, light, and slightly animated without distracting. */
        .topbar {
            position: relative;
            isolation: isolate;
            
            background: linear-gradient(90deg, rgba(255, 255, 255, 0.99), rgba(248, 252, 255, 0.96));
            border-bottom-color: rgba(0, 86, 166, 0.13);
            box-shadow: 0 5px 24px rgba(12, 65, 115, 0.045);
        }
        .topbar::after {
            content: "";
            position: absolute;
            z-index: -1;
            left: 0;
            right: 0;
            bottom: -1px;
            height: 1px;
            background: linear-gradient(
                90deg,
                transparent 0%,
                rgba(22, 136, 232, 0.32) 18%,
                rgba(22, 136, 232, 0.08) 50%,
                rgba(22, 136, 232, 0.32) 82%,
                transparent 100%
            );
        }
        .brand-symbol {
            position: relative;
            overflow: hidden;
            isolation: isolate;
            transition: transform var(--motion-medium) var(--motion-spring),
                box-shadow var(--motion-medium) ease;
        }
        .brand-symbol::after {
            content: "";
            position: absolute;
            z-index: -1;
            inset: -50% auto -50% -80%;
            width: 55%;
            transform: skewX(-22deg);
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.8), transparent);
            animation: brandSweep 5.8s ease-in-out infinite;
        }
        .brand-symbol:hover {
            transform: translateY(-2px) rotate(-3deg);
            box-shadow: 0 10px 22px rgba(0, 86, 166, 0.28);
        }
        @keyframes brandSweep {
            0%, 62%, 100% {
                left: -80%;
            }
            78% {
                left: 140%;
            }
        }
        .online-state {
            transition: border-color var(--motion-medium) ease,
                box-shadow var(--motion-medium) ease,
                background var(--motion-medium) ease;
        }
        .online-state:hover {
            border-color: rgba(22, 136, 232, 0.32);
            background: #ffffff;
            box-shadow: 0 0 0 3px rgba(22, 136, 232, 0.06);
        }
        .online-dot {
            animation: onlineBreath 2.6s ease-in-out infinite;
        }
        @keyframes onlineBreath {
            0%, 100% {
                box-shadow: 0 0 0 3px rgba(38, 148, 223, 0.1), 0 0 0 rgba(38, 148, 223, 0);
            }
            50% {
                box-shadow: 0 0 0 5px rgba(38, 148, 223, 0.06), 0 0 13px rgba(38, 148, 223, 0.25);
            }
        }
        /* Hero banner is reduced to approximately three quarters of the old height. */
        .hero {
            
            padding: 24px clamp(26px, 3.1vw, 42px);
            
            gap: 18px;
            border-radius: var(--hero-radius);
            background: radial-gradient(ellipse at 79% 22%, rgba(75, 167, 240, 0.22), transparent 31%),
                linear-gradient(112deg, #075ba9 0%, #064985 49%, #092f5a 100%);
            box-shadow: 0 16px 34px rgba(0, 75, 145, 0.16),
                inset 0 1px rgba(255, 255, 255, 0.2),
                inset 0 -1px rgba(0, 30, 72, 0.18);
            transition: box-shadow var(--motion-medium) ease;
        }
        .hero.is-light-active {
            box-shadow: 0 18px 42px rgba(0, 75, 145, 0.19),
                0 0 0 1px rgba(255, 209, 92, 0.15),
                inset 0 1px rgba(255, 255, 255, 0.22);
        }
        .hero::before {
            width: 360px;
            height: 360px;
            right: 0;
            top: -145px;
            border-color: rgba(255, 255, 255, 0.11);
            box-shadow: 0 0 0 28px rgba(255, 255, 255, 0.012);
            animation: orbitDrift 22s linear infinite;
        }
        .hero::after {
            width: 260px;
            height: 260px;
            right: 4.4%;
            top: -95px;
            border-color: rgba(255, 255, 255, 0.12);
            animation: orbitDriftReverse 28s linear infinite;
        }
        @keyframes orbitDrift {
            from {
                transform: rotate(0deg);
            }
            to {
                transform: rotate(360deg);
            }
        }
        @keyframes orbitDriftReverse {
            from {
                transform: rotate(360deg);
            }
            to {
                transform: rotate(0deg);
            }
        }
        .hero-atmosphere {
            position: absolute;
            z-index: -1;
            inset: 0;
            overflow: hidden;
            pointer-events: none;
            opacity: 0.55;
            background: radial-gradient(ellipse at 18% 110%, rgba(67, 165, 255, 0.22), transparent 36%),
                radial-gradient(ellipse at 93% -10%, rgba(118, 197, 255, 0.18), transparent 38%);
        }
        .hero-atmosphere::before {
            content: "";
            position: absolute;
            inset: -80% -30%;
            background: conic-gradient(
                from 35deg at 50% 50%,
                transparent 0deg,
                rgba(120, 197, 255, 0.08) 48deg,
                transparent 82deg,
                rgba(255, 255, 255, 0.035) 160deg,
                transparent 200deg,
                rgba(120, 197, 255, 0.06) 260deg,
                transparent 310deg
            );
            animation: atmosphereTurn 34s linear infinite;
        }
        @keyframes atmosphereTurn {
            from {
                transform: rotate(0deg);
            }
            to {
                transform: rotate(360deg);
            }
        }
        .hero-grid {
            position: absolute;
            z-index: -1;
            inset: 0;
            pointer-events: none;
            opacity: 0.18;
            background-image: linear-gradient(rgba(255, 255, 255, 0.12) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, 0.12) 1px, transparent 1px);
            background-size: 32px 32px;
            mask-image: linear-gradient(90deg, transparent 0%, black 40%, black 100%);
        }
        .hero-grid::after {
            content: "";
            position: absolute;
            inset: 0;
            opacity: 0.42;
            background: linear-gradient(110deg, transparent 15%, rgba(255, 255, 255, 0.12) 48%, transparent 58%);
            transform: translateX(-100%);
            animation: gridScanner 9s ease-in-out infinite;
        }
        @keyframes gridScanner {
            0%, 45% {
                transform: translateX(-100%);
            }
            75%, 100% {
                transform: translateX(100%);
            }
        }
        .hero-sweep {
            position: absolute;
            z-index: -1;
            top: -40%;
            bottom: -40%;
            left: -45%;
            width: 22%;
            pointer-events: none;
            opacity: 0.2;
            transform: skewX(-22deg);
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.12), transparent);
            animation: heroSweep 12s ease-in-out infinite;
        }
        @keyframes heroSweep {
            0%, 48% {
                left: -45%;
            }
            78%, 100% {
                left: 130%;
            }
        }
        .hero-orbit {
            position: absolute;
            z-index: -1;
            right: 7.2%;
            top: 50%;
            width: 210px;
            height: 210px;
            border: 1px solid rgba(255, 255, 255, 0.09);
            border-radius: 50%;
            pointer-events: none;
            transform: translateY(-50%);
        }
        .hero-orbit--outer {
            width: 246px;
            height: 246px;
            border-style: dashed;
            border-color: rgba(159, 214, 255, 0.18);
            animation: orbitDash 46s linear infinite;
        }
        .hero-orbit--inner {
            width: 160px;
            height: 160px;
            border-color: rgba(255, 255, 255, 0.14);
            box-shadow: 0 0 0 14px rgba(255, 255, 255, 0.012);
            animation: orbitPulse 5.2s ease-in-out infinite;
        }
        @keyframes orbitDash {
            from {
                transform: translateY(-50%) rotate(0deg);
            }
            to {
                transform: translateY(-50%) rotate(360deg);
            }
        }
        @keyframes orbitPulse {
            0%, 100% {
                opacity: 0.55;
                scale: 0.96;
            }
            50% {
                opacity: 1;
                scale: 1.04;
            }
        }
        .hero-energy-line {
            position: absolute;
            z-index: -1;
            right: 4%;
            top: 50%;
            width: 42%;
            height: 1px;
            pointer-events: none;
            opacity: 0.32;
            background: linear-gradient(90deg, transparent, rgba(134, 207, 255, 0.8), transparent);
            transform: translateY(-50%);
        }
        .hero-energy-line::after {
            content: "";
            position: absolute;
            top: -2px;
            left: -10%;
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: #c3e9ff;
            box-shadow: 0 0 9px rgba(160, 219, 255, 0.95);
            animation: energyTravel 5.5s ease-in-out infinite;
        }
        @keyframes energyTravel {
            0%, 100% {
                left: -2%;
                opacity: 0;
            }
            15%, 85% {
                opacity: 1;
            }
            50% {
                left: 98%;
            }
        }
        .hero-particles {
            position: absolute;
            z-index: -1;
            inset: 0;
            overflow: hidden;
            pointer-events: none;
        }
        .hero-particle {
            position: absolute;
            width: var(--particle-size, 3px);
            height: var(--particle-size, 3px);
            left: var(--particle-left, 50%);
            bottom: -12px;
            border-radius: 50%;
            opacity: 0;
            background: rgba(202, 235, 255, 0.95);
            box-shadow: 0 0 9px rgba(109, 194, 255, 0.65);
            animation: heroParticleRise var(--particle-duration, 7s) linear infinite;
            animation-delay: var(--particle-delay, 0s);
        }
        @keyframes heroParticleRise {
            0% {
                opacity: 0;
                transform: translate3d(0, 0, 0) scale(0.5);
            }
            12% {
                opacity: 0.65;
            }
            72% {
                opacity: 0.28;
            }
            100% {
                opacity: 0;
                transform: translate3d(var(--particle-drift, 24px), -320px, 0) scale(1.2);
            }
        }
        .hero-copy {
            
            padding: 2px 0;
        }
        .hero-kicker {
            
            
            
        }
        .hero h1 {
            max-width: 720px;
            
            line-height: 1.02;
            
            text-wrap: balance;
            text-shadow: 0 2px 16px rgba(0, 25, 57, 0.12);
        }
        .hero p {
            
            max-width: 620px;
            
            line-height: 1.6;
            color: rgba(225, 241, 255, 0.86);
        }
        .hero-bulb-zone {
            flex-basis: clamp(200px, 26%, 300px);
            height: 250px;
            margin-right: 2px;
            perspective: 850px;
        }
        .hero-bulb-zone .bulb-scene {
            width: 240px;
            height: 250px;
            transform: scale(0.76);
            transform-origin: center center;
        }
        .hero-bulb-zone .bulb-glow {
            width: 286px;
            height: 270px;
            top: 18px;
        }
        .hero-bulb-zone .bulb-beam {
            width: 270px;
            height: 165px;
            top: 135px;
        }
        .hero-bulb-zone .light-status {
            bottom: -1px;
            font-size: 7px;
            letter-spacing: 0.85px;
        }
        .hero-cursor-glow {
            width: 420px;
            height: 420px;
            background: radial-gradient(
                circle,
                rgba(255, 213, 94, 0.31) 0%,
                rgba(255, 197, 61, 0.15) 24%,
                rgba(98, 185, 255, 0.1) 45%,
                transparent 72%
            );
            filter: blur(1px);
            transition: opacity 180ms ease;
        }
        .hero.is-light-active .hero-cursor-glow {
            opacity: 1;
        }
        .hero.is-light-active .hero-copy {
            text-shadow: 0 0 18px rgba(255, 225, 153, 0.035);
        }
        /* The lamp keeps its physical bulb silhouette and gains layered light. */
        .bulb-scene {
            perspective: 950px;
            isolation: isolate;
            transform-style: preserve-3d;
            --lamp-power: 0;
        }
        .bulb-model {
            transform: translateY(-1px)
                rotateX(calc(-2deg + var(--bulb-tilt-y, 0deg)))
                rotateY(var(--bulb-tilt-x, 0deg));
            transform-origin: 50% 42%;
            transition: transform 260ms var(--motion-ease),
                filter 320ms ease;
        }
        .bulb-diffuser {
            overflow: hidden;
            transform-style: preserve-3d;
            background: radial-gradient(ellipse at 30% 16%, #ffffff 0%, #ffffff 16%, #f8fbfd 39%, #e8eff3 76%, #d6e1e8 100%);
        }
        .bulb-reflection {
            position: absolute;
            z-index: 5;
            display: block;
            pointer-events: none;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.92);
            filter: blur(3px);
            transition: opacity 220ms ease, transform 420ms ease;
        }
        .bulb-reflection--large {
            top: 17%;
            left: 24%;
            width: 33%;
            height: 8%;
            transform: rotate(17deg);
            opacity: 0.95;
        }
        .bulb-reflection--small {
            top: 26%;
            right: 19%;
            width: 12%;
            height: 5%;
            transform: rotate(20deg);
            opacity: 0.72;
        }
        .bulb-core {
            position: absolute;
            z-index: 1;
            inset: 16% 14% 15%;
            display: block;
            border-radius: 50%;
            opacity: 0;
            background: radial-gradient(ellipse, rgba(255, 255, 237, 0.92), rgba(255, 223, 115, 0.2) 42%, transparent 72%);
            filter: blur(12px);
            transition: opacity 260ms ease;
        }
        .bulb-filament {
            position: absolute;
            z-index: 4;
            left: 50%;
            top: 48%;
            width: 21%;
            height: 28%;
            display: block;
            opacity: 0;
            transform: translate(-50%, -50%);
            border: 1px solid rgba(255, 242, 187, 0.85);
            border-top-color: transparent;
            border-bottom-color: transparent;
            border-radius: 45%;
            filter: drop-shadow(0 0 5px rgba(255, 240, 161, 0.95));
            transition: opacity 180ms ease;
        }
        .bulb-filament::before {
            content: "";
            position: absolute;
            top: 18%;
            bottom: 18%;
            left: 50%;
            width: 1px;
            background: #fff9d9;
            box-shadow: 0 0 6px rgba(255, 241, 169, 0.9);
            transform: translateX(-50%);
        }
        .bulb-filament::after {
            content: "";
            position: absolute;
            top: 50%;
            left: 18%;
            right: 18%;
            height: 1px;
            background: rgba(255, 247, 207, 0.92);
            box-shadow: 0 0 5px rgba(255, 241, 169, 0.85);
        }
        .bulb-light-ring {
            position: absolute;
            z-index: 0;
            left: 50%;
            top: 22px;
            width: 206px;
            height: 206px;
            border: 1px solid rgba(255, 211, 105, 0.0);
            border-radius: 50%;
            opacity: 0;
            transform: translateX(-50%) scale(0.72);
            box-shadow: 0 0 0 12px rgba(255, 211, 105, 0.0);
            transition: opacity 300ms ease,
                transform 420ms var(--motion-ease),
                border-color 300ms ease,
                box-shadow 300ms ease;
        }
        .bulb-rays {
            position: absolute;
            z-index: 0;
            left: 50%;
            top: 3px;
            width: 260px;
            height: 260px;
            opacity: 0;
            transform: translateX(-50%) rotate(0deg);
            transition: opacity 250ms ease;
            animation: rayOrbit 30s linear infinite;
        }
        .bulb-rays i {
            position: absolute;
            left: calc(50% - 1px);
            top: -3px;
            width: 2px;
            height: 25px;
            border-radius: 2px;
            background: linear-gradient(to bottom, rgba(255, 230, 148, 0.9), transparent);
            transform-origin: 50% 133px;
        }
        .bulb-rays i:nth-child(1) {
            transform: rotate(0deg);
        }
        .bulb-rays i:nth-child(2) {
            transform: rotate(45deg);
        }
        .bulb-rays i:nth-child(3) {
            transform: rotate(90deg);
        }
        .bulb-rays i:nth-child(4) {
            transform: rotate(135deg);
        }
        .bulb-rays i:nth-child(5) {
            transform: rotate(180deg);
        }
        .bulb-rays i:nth-child(6) {
            transform: rotate(225deg);
        }
        .bulb-rays i:nth-child(7) {
            transform: rotate(270deg);
        }
        .bulb-rays i:nth-child(8) {
            transform: rotate(315deg);
        }
        @keyframes rayOrbit {
            from {
                rotate: 0deg;
            }
            to {
                rotate: 360deg;
            }
        }
        .bulb-scene.is-lit {
            --lamp-power: 1;
        }
        .bulb-scene.is-lit .bulb-model {
            transform: translateY(-3px)
                rotateX(calc(-2deg + var(--bulb-tilt-y, 0deg)))
                rotateY(calc(4deg + var(--bulb-tilt-x, 0deg)));
            filter: drop-shadow(0 18px 23px rgba(255, 183, 42, 0.24));
        }
        .bulb-scene.is-lit .bulb-core {
            opacity: 1;
        }
        .bulb-scene.is-lit .bulb-filament {
            opacity: 0.65;
        }
        .bulb-scene.is-lit .bulb-reflection--large {
            transform: translate(-2px, -2px) rotate(17deg) scale(1.08);
            opacity: 1;
        }
        .bulb-scene.is-lit .bulb-reflection--small {
            transform: translate(2px, -1px) rotate(20deg) scale(1.1);
            opacity: 0.92;
        }
        .bulb-scene.is-lit .bulb-light-ring {
            opacity: 0.85;
            transform: translateX(-50%) scale(1.02);
            border-color: rgba(255, 211, 105, 0.42);
            box-shadow: 0 0 0 12px rgba(255, 211, 105, 0.035), 0 0 34px rgba(255, 211, 105, 0.16);
        }
        .bulb-scene.is-lit .bulb-rays {
            opacity: 0.62;
        }
        .bulb-scene.is-lit .bulb-glow {
            animation: lampGlowPulse 2.8s ease-in-out infinite;
        }
        .bulb-scene.is-lit .bulb-beam {
            animation: beamBreath 2.4s ease-in-out infinite;
        }
        @keyframes lampGlowPulse {
            0%, 100% {
                filter: blur(14px);
                transform: translateX(-50%) translateZ(-25px) scale(0.96);
            }
            50% {
                filter: blur(18px);
                transform: translateX(-50%) translateZ(-25px) scale(1.05);
            }
        }
        @keyframes beamBreath {
            0%, 100% {
                opacity: 0.75;
            }
            50% {
                opacity: 1;
            }
        }
        .bulb-scene.is-lit .bulb-diffuser {
            background: radial-gradient(ellipse at 30% 15%, #ffffff 0%, #fffef6 14%, #fff8d9 32%, #ffeaa8 60%, #f5ca60 100%);
        }
        .bulb-scene.is-lit .bulb-neck {
            background: linear-gradient(
                90deg,
                #f0e5bd 0%,
                #fffef1 18%,
                #fff7dc 47%,
                #f8e7b7 76%,
                #e6d19b 100%
            );
        }
        .bulb-scene.is-lit .bulb-model::after {
            background: rgba(255, 198, 63, 0.25);
            box-shadow: 0 0 30px rgba(255, 192, 41, 0.35);
        }
        .bulb-scene.is-lit .bulb-brand {
            color: #25465e;
            text-shadow: 0 0 5px rgba(255, 242, 199, 0.6);
        }
        .light-status {
            transition: color 200ms ease, letter-spacing 200ms ease;
        }
        .light-status::before {
            transition: background 200ms ease, box-shadow 200ms ease, transform 200ms ease;
        }
        .hero.is-light-active .light-status {
            letter-spacing: 1.1px;
        }
        .hero.is-light-active .light-status::before {
            transform: scale(1.18);
        }
        /* Cards have a localized spotlight, polished focus ring, and gentle 3D response. */
        .room-card {
            --card-pointer-x: 50%;
            --card-pointer-y: 50%;
            --card-tilt-x: 0deg;
            --card-tilt-y: 0deg;
            border-radius: var(--card-radius);
            transform-style: preserve-3d;
            backface-visibility: hidden;
        }
        .room-card::after {
            content: "";
            position: absolute;
            z-index: -1;
            inset: 0;
            border-radius: inherit;
            pointer-events: none;
            opacity: 0;
            background: radial-gradient(
                circle at var(--card-pointer-x) var(--card-pointer-y),
                rgba(255, 255, 255, 0.98) 0%,
                color-mix(in srgb, var(--accent) 10%, transparent) 20%,
                transparent 56%
            );
            transition: opacity 180ms ease;
        }
        .room-card:hover::after,
        .room-card:focus-visible::after {
            opacity: 0.88;
        }
        .room-card:hover {
            transform: perspective(950px)
                translateY(-4px)
                rotateX(var(--card-tilt-x))
                rotateY(var(--card-tilt-y));
        }
        .room-card:focus-visible {
            box-shadow: var(--focus-ring), 0 15px 34px rgba(21, 82, 139, 0.12);
        }
        .room-card-top,
        .room-name,
        .room-bottom {
            transform: translateZ(8px);
        }
        .room-number {
            transition: letter-spacing 200ms ease, color 200ms ease;
        }
        .room-card:hover .room-number {
            letter-spacing: 2px;
        }
        .room-symbol {
            position: relative;
            overflow: hidden;
            isolation: isolate;
        }
        .room-symbol::after {
            content: "";
            position: absolute;
            z-index: -1;
            inset: -30%;
            opacity: 0;
            border-radius: 50%;
            background: radial-gradient(circle, color-mix(in srgb, var(--accent) 28%, transparent), transparent 68%);
            transition: opacity 200ms ease;
        }
        .room-card:hover .room-symbol::after,
        .room-card:focus-visible .room-symbol::after {
            opacity: 1;
        }
        .room-name {
            transition: color 200ms ease, letter-spacing 200ms ease, transform 200ms ease;
        }
        .room-card:hover .room-name {
            color: var(--panasonic-blue-deep);
            letter-spacing: -0.65px;
        }
        .room-enter {
            transition: color 200ms ease, gap 200ms ease;
        }
        .room-card:hover .room-enter {
            color: var(--panasonic-blue);
            gap: 12px;
        }
        .room-enter-arrow {
            position: relative;
            overflow: hidden;
        }
        .room-enter-arrow::after {
            content: "";
            position: absolute;
            inset: 0;
            border-radius: inherit;
            border: 1px solid rgba(22, 136, 232, 0.0);
            transition: border-color 200ms ease;
        }
        .room-card:hover .room-enter-arrow::after {
            border-color: rgba(22, 136, 232, 0.2);
        }
        .room-card:active {
            transform: translateY(-1px) scale(0.995);
            transition-duration: 80ms;
        }
        .room-card.is-selected {
            border-color: rgba(0, 86, 166, 0.42);
            box-shadow: 0 0 0 3px rgba(0, 86, 166, 0.08), 0 18px 38px rgba(0, 86, 166, 0.12);
        }
        .room-card.is-selected::before {
            opacity: 0.9;
        }
        .room-card.is-selected .room-symbol {
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 10%, transparent);
        }
        .room-grid .room-card:nth-child(1) {
            animation-delay: 60ms;
        }
        .room-grid .room-card:nth-child(2) {
            animation-delay: 120ms;
        }
        .room-grid .room-card:nth-child(3) {
            animation-delay: 180ms;
        }
        .room-grid .room-card:nth-child(4) {
            animation-delay: 240ms;
        }
        .room-card {
            animation: cardEntrance 600ms var(--motion-ease) both;
        }
        @keyframes cardEntrance {
            from {
                opacity: 0;
                transform: translateY(14px) scale(0.99);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        .section-heading {
            position: relative;
            animation: sectionReveal 520ms var(--motion-ease) both;
        }
        @keyframes sectionReveal {
            from {
                opacity: 0;
                transform: translateY(8px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .section-kicker::before {
            box-shadow: 0 0 9px rgba(139, 213, 63, 0.24);
        }
        .area-count {
            transition: border-color 200ms ease, background 200ms ease, transform 200ms ease;
        }
        .area-count:hover {
            transform: translateY(-1px);
            border-color: rgba(0, 86, 166, 0.25);
            background: #ffffff;
        }
        /* Fine detail: consistent selection, keyboard focus, and clean text rendering. */
        ::selection {
            color: #ffffff;
            background: #075ba9;
        }
        :focus-visible {
            outline: 2px solid #1688e8;
            outline-offset: 3px;
        }
        .skip-link {
            z-index: 100;
            transition: transform 180ms ease;
        }
        .dashboard-content {
            position: relative;
            isolation: isolate;
        }
        .area-section {
            position: relative;
            z-index: 1;
        }
        .area-section::before {
            content: "";
            position: absolute;
            z-index: -1;
            top: -24px;
            left: -16px;
            right: -16px;
            height: 1px;
            opacity: 0.6;
            background: linear-gradient(90deg, transparent, rgba(0, 86, 166, 0.12), transparent);
        }
        .room-card .card-shine {
            mix-blend-mode: screen;
            filter: blur(0.25px);
        }
        .room-card:hover .card-shine {
            animation-duration: 720ms;
        }
        .room-card.gold:hover {
            box-shadow: 0 17px 34px rgba(21, 82, 139, 0.12), 0 0 24px rgba(230, 166, 46, 0.09);
        }
        .room-card.lime:hover {
            box-shadow: 0 17px 34px rgba(21, 82, 139, 0.12), 0 0 24px rgba(120, 184, 42, 0.09);
        }
        .room-card.blue:hover {
            box-shadow: 0 17px 34px rgba(21, 82, 139, 0.12), 0 0 24px rgba(23, 139, 226, 0.09);
        }
        .room-card.violet:hover {
            box-shadow: 0 17px 34px rgba(21, 82, 139, 0.12), 0 0 24px rgba(138, 107, 209, 0.09);
        }
        .room-card.teal:hover { box-shadow: 0 17px 34px rgba(21,82,139,.12), 0 0 24px rgba(21,155,154,.10); }
        .room-card.teal .room-symbol { background: linear-gradient(145deg,#eafffd,#fff); }
        .room-card.gold .room-symbol {
            background: linear-gradient(145deg, #fffaf0, #ffffff);
        }
        .room-card.lime .room-symbol {
            background: linear-gradient(145deg, #f7ffed, #ffffff);
        }
        .room-card.blue .room-symbol {
            background: linear-gradient(145deg, #eef8ff, #ffffff);
        }
        .room-card.violet .room-symbol {
            background: linear-gradient(145deg, #f6f1ff, #ffffff);
        }
        .room-card.gold .room-number {
            text-shadow: 0 0 8px rgba(230, 166, 46, 0.1);
        }
        .room-card.lime .room-number {
            text-shadow: 0 0 8px rgba(120, 184, 42, 0.1);
        }
        .room-card.blue .room-number {
            text-shadow: 0 0 8px rgba(23, 139, 226, 0.1);
        }
        .room-card.violet .room-number {
            text-shadow: 0 0 8px rgba(138, 107, 209, 0.1);
        }
        .room-card.teal .room-number { text-shadow: 0 0 8px rgba(21,155,154,.12); }
        /* Layout tuning for laptop and desktop widths. */
        @media (min-width: 1500px) {
            .dashboard-content {
                padding: 30px 42px 42px;
            }
            .hero {
                min-height: 262px;
                padding-top: 24px;
                padding-bottom: 24px;
            }
            .hero h1 {
                font-size: 47px;
            }
            .room-grid {
                gap: 17px;
            }
            .room-card {
                min-height: 184px;
            }
        }
        @media (max-width: 1280px) {
            .hero {
                gap: 12px;
                padding-right: 30px;
                padding-left: 30px;
            }
            .hero-copy {
                max-width: 68%;
            }
            .hero-bulb-zone {
                flex-basis: 245px;
            }
            .hero h1 {
                font-size: clamp(30px, 3.4vw, 43px);
            }
            .room-grid {
                gap: 13px;
            }
            .room-card {
                padding-right: 16px;
                padding-left: 16px;
            }
        }
        @media (max-width: 1120px) {
            .hero {
                min-height: 250px;
            }
            .hero-bulb-zone {
                flex-basis: 225px;
                height: 230px;
            }
            .hero-bulb-zone .bulb-scene {
                transform: scale(0.7);
            }
            .hero-orbit--outer {
                right: 5%;
            }
            .hero-orbit--inner {
                right: 8%;
            }
        }
        @media (max-width: 900px) {
            .topbar {
                gap: 16px;
            }
            .panasonic-block {
                min-width: 225px;
            }
            .topbar-heading {
                padding-left: 16px;
            }
            .hero {
                min-height: 245px;
                padding-right: 24px;
                padding-left: 24px;
            }
            .hero-copy {
                max-width: 65%;
            }
            .hero h1 {
                font-size: clamp(29px, 4.1vw, 39px);
            }
            .hero p {
                max-width: 470px;
                font-size: 10px;
            }
            .hero-bulb-zone {
                flex-basis: 200px;
                height: 220px;
            }
            .hero-bulb-zone .bulb-scene {
                transform: scale(0.64);
            }
            .hero-energy-line {
                width: 34%;
            }
            .room-card {
                min-height: 176px;
            }
        }
        @media (max-width: 700px) {
            .hero {
                align-items: center;
                flex-direction: row;
                min-height: 0;
                padding: 24px 18px;
                gap: 8px;
            }
            .hero-copy {
                max-width: 70%;
                flex: 1 1 70%;
            }
            .hero-kicker {
                margin-bottom: 9px;
                font-size: 7px;
                letter-spacing: 1.1px;
            }
            .hero h1 {
                font-size: clamp(25px, 5vw, 34px);
                letter-spacing: -0.8px;
            }
            .hero p {
                margin-top: 9px;
                font-size: 9px;
                line-height: 1.5;
            }
            .hero-bulb-zone {
                flex: 0 0 30%;
                width: 30%;
                height: 190px;
                margin: 0;
            }
            .hero-bulb-zone .bulb-scene {
                transform: scale(0.5);
            }
            .hero-bulb-zone .light-status {
                bottom: -2px;
                font-size: 6px;
                letter-spacing: 0.3px;
            }
            .hero-orbit--outer {
                width: 170px;
                height: 170px;
                right: 1%;
            }
            .hero-orbit--inner {
                width: 115px;
                height: 115px;
                right: 7%;
            }
            .hero-energy-line {
                right: 0;
                width: 34%;
            }
            .room-card {
                min-height: 160px;
            }
        }
        @media (max-width: 520px) {
            .topbar {
                min-height: 66px;
                gap: 10px;
                padding: 10px 13px;
            }
            .panasonic-block {
                gap: 9px;
                flex-basis: 180px;
            }
            .brand-symbol {
                width: 36px;
                height: 36px;
                border-radius: 10px;
                font-size: 19px;
            }
            .panasonic-name {
                font-size: 17px;
            }
            .panasonic-caption {
                max-width: 190px;
                font-size: 6px;
                letter-spacing: 0.35px;
            }
            .online-state {
                display: none;
            }
            .clock-block {
                min-width: 74px;
                padding-left: 10px;
            }
            .clock-time {
                font-size: 13px;
            }
            .clock-date {
                font-size: 7px;
            }
            .dashboard-content {
                padding: 14px 12px 24px;
            }
            .hero {
                margin-bottom: 20px;
                padding: 19px 14px;
                border-radius: 14px;
            }
            .hero-copy {
                max-width: 72%;
            }
            .hero-kicker {
                max-width: 100%;
                font-size: 6px;
                letter-spacing: 0.7px;
            }
            .hero h1 {
                font-size: clamp(21px, 5.2vw, 28px);
                line-height: 1.08;
                letter-spacing: -0.65px;
            }
            .hero p {
                max-width: 100%;
                font-size: 8px;
            }
            .hero-bulb-zone {
                flex-basis: 28%;
                width: 28%;
                height: 155px;
            }
            .hero-bulb-zone .bulb-scene {
                transform: scale(0.42);
            }
            .hero-bulb-zone .light-status {
                max-width: 100%;
                font-size: 5px;
                letter-spacing: 0;
            }
            .hero-bulb-zone .light-status::before {
                width: 4px;
                height: 4px;
                flex-basis: 4px;
            }
            .section-heading {
                gap: 10px;
                margin-bottom: 11px;
            }
            .section-heading h2 {
                font-size: 19px;
            }
            .section-kicker {
                font-size: 7px;
                letter-spacing: 1.2px;
            }
            .area-count {
                padding: 7px 8px;
                font-size: 6px;
            }
            .room-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }
            .room-card {
                min-height: 142px;
                padding: 12px 11px 10px;
                border-radius: 11px;
            }
            .room-card-top {
                padding-bottom: 9px;
            }
            .room-number {
                font-size: 6px;
                letter-spacing: 1px;
            }
            .room-symbol {
                width: 28px;
                height: 28px;
                border-radius: 8px;
                font-size: 17px;
            }
            .room-name {
                padding: 15px 0 12px;
                font-size: 19px;
                letter-spacing: -0.5px;
            }
            .room-bottom {
                padding-top: 9px;
            }
            .room-enter {
                gap: 6px;
                font-size: 7px;
            }
            .room-enter-arrow {
                width: 23px;
                height: 23px;
                border-radius: 7px;
            }
            .global-cursor-aura {
                width: 250px;
                height: 250px;
            }
        }
        @media (max-width: 360px) {
            .panasonic-caption {
                display: none !important;
            }
            .hero {
                padding: 16px 10px;
                gap: 4px;
            }
            .hero-copy {
                max-width: 74%;
            }
            .hero h1 {
                font-size: 20px;
            }
            .hero p {
                font-size: 7px;
            }
            .hero-bulb-zone {
                flex-basis: 25%;
                width: 25%;
                height: 138px;
            }
            .hero-bulb-zone .bulb-scene {
                transform: scale(0.35);
            }
            .room-grid {
                gap: 8px;
            }
            .room-card {
                padding-right: 9px;
                padding-left: 9px;
            }
            .room-name {
                font-size: 17px;
            }
        }
        @media (hover: none), (pointer: coarse) {
            .global-cursor-aura {
                display: none;
            }
            .cursor-particles {
                display: none;
            }
            .room-card:hover {
                transform: none;
            }
            .room-card .card-shine {
                display: none;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .hero-atmosphere::before,
            .hero-grid::after,
            .hero-sweep,
            .hero-orbit,
            .hero-energy-line::after,
            .hero-particle,
            .bulb-rays,
            .online-dot,
            .brand-symbol::after {
                animation: none !important;
            }
            .cursor-particles {
                display: none !important;
            }
            .room-card {
                animation: none !important;
            }
        }
    
        /* API data badges: compact and visually aligned with the Panasonic card system. */
        .room-api-stats {
            display: grid;
            grid-template-columns: auto 1fr;
            align-items: center;
            gap: 2px 8px;
            margin: 7px 0 5px;
            padding: 5px 8px;
            border: 1px solid rgba(0, 86, 166, .13);
            border-radius: 7px;
            background: linear-gradient(115deg, rgba(234,245,255,.92), rgba(255,255,255,.78));
            min-height: 34px;
        }
        .room-api-label {
            color: #70859c;
            font-size: 6.5px;
            line-height: 1.2;
            font-weight: 800;
            letter-spacing: .1em;
            grid-column: 1 / -1;
        }
        .room-api-value {
            color: #0056a6;
            font-size: 13px;
            line-height: 1;
            font-weight: 850;
            font-variant-numeric: tabular-nums;
        }
        .room-api-detail {
            color: #6d8197;
            font-size: 7px;
            line-height: 1.25;
            font-weight: 600;
            overflow-wrap: anywhere;
        }
        .room-api-stats.is-connected { border-color: rgba(22,136,72,.2); }
        .room-api-stats.is-connected .room-api-value { color: #168348; }
        .room-api-stats.is-error { border-color: rgba(190,75,75,.22); }
        .room-api-stats.is-error .room-api-value { color: #a33b3b; }
        @media (max-width: 760px) {
            .room-api-stats { margin: 6px 0 4px; padding: 5px 7px; min-height: 32px; }
            .room-api-value { font-size: 12px; }
            .room-api-detail { font-size: 6.5px; }
        }
.panasonic-logo {
    display: block;
    
    max-width: 100%;
    height: auto;
    object-fit: contain;
}
        /* FINAL CLEAN INDUSTRIAL LAYOUT */
        .topbar { min-height: 58px; padding: 8px clamp(16px, 2.2vw, 30px); gap: 18px; }
        .panasonic-block { min-width: 210px; gap: 9px; }
        .panasonic-logo { width: 168px; }
        .panasonic-caption { font-size: 7px; margin-top: 3px; }
        .topbar-heading { padding-left: 16px; }
        .topbar-heading strong { font-size: 11px; }
        .online-state { padding: 7px 10px; }
        .clock-block { min-width: 82px; padding-left: 12px; }
        .clock-time { font-size: 14px; }
        .clock-date { font-size: 8px; }
        .dashboard-content { padding: clamp(16px, 2vw, 28px); }
        .hero {
            min-height: 110px !important;
            height: 110px;
            margin-bottom: 14px;
            padding: 14px 26px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            background: linear-gradient(112deg, #07569b 0%, #103f6b 58%, #172b40 100%);
            box-shadow: 0 7px 18px rgba(10,45,78,.10);
        }
        .hero-copy { max-width: 900px; }
        .hero-kicker { margin-bottom: 7px; font-size: 7px; letter-spacing: 1.4px; }
        .hero h1 { font-size: clamp(24px, 2.4vw, 34px); line-height: 1.05; letter-spacing: -0.9px; }
        .hero p { margin-top: 9px; font-size: 11px; }
        .hero::before, .hero::after { opacity: .45; }
        .hero-cursor-glow, .hero-bulb-zone, .bulb-scene, .light-status,
        .global-cursor-aura, .cursor-particles, .hero-particles { display: none !important; }
        .room-grid { gap: 12px; }
        .room-card { min-height: 166px; padding: 15px; border-radius: 11px; box-shadow: 0 5px 15px rgba(27,78,124,.045); }
        .room-name { font-size: clamp(20px, 1.7vw, 25px); padding: 16px 0 13px; }
        @media (max-width: 700px) {
            .topbar { min-height: 54px; padding: 8px 13px; }
            .panasonic-logo { width: 145px; }
            .hero {
                min-height: 95px !important;
                height: 95px;
                padding: 12px 18px;
                margin-bottom: 12px;
            }
            .hero h1 { font-size: clamp(22px, 5vw, 30px); }
        }
    

/* FOTO WAREHOUSE UREA PADA KARTU AREA 02 */
.room-card[data-area-id="urea"] {
    position: relative;
    isolation: isolate;
    overflow: hidden;
}
.room-card[data-area-id="urea"] .urea-card-photo {
    position: absolute;
    z-index: 0;
    inset: 0;
    display: block;
    pointer-events: none;
    background-image:
        linear-gradient(90deg,
            rgba(255,255,255,.98) 0%,
            rgba(255,255,255,.91) 30%,
            rgba(255,255,255,.58) 67%,
            rgba(255,255,255,.38) 100%),
        url("urea-warehouse.jpeg");
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    opacity: .92;
}
.room-card[data-area-id="urea"] > :not(.urea-card-photo) {
    position: relative;
    z-index: 1;
}
.room-card[data-area-id="urea"] .card-shine {
    z-index: 2;
}
.room-card[data-area-id="urea"] .room-api-stats {
    background: rgba(255,255,255,.82);
    backdrop-filter: blur(3px);
}
@media (max-width: 700px) {
    .room-card[data-area-id="urea"] .urea-card-photo {
        background-position: center right;
    }
}



/* FOTO COMPRESSION PADA KARTU AREA 03 */
.room-card[data-area-id="compression"] {
    position: relative;
    isolation: isolate;
    overflow: hidden;
}
.room-card[data-area-id="compression"] .compression-card-photo {
    position: absolute;
    z-index: 0;
    inset: 0;
    display: block;
    pointer-events: none;
    background-image:
        linear-gradient(90deg,
            rgba(255,255,255,.98) 0%,
            rgba(255,255,255,.91) 30%,
            rgba(255,255,255,.58) 67%,
            rgba(255,255,255,.38) 100%),
        url("compression.jpeg");
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    opacity: .92;
}
.room-card[data-area-id="compression"] > :not(.compression-card-photo) {
    position: relative;
    z-index: 1;
}
.room-card[data-area-id="compression"] .card-shine {
    z-index: 2;
}
.room-card[data-area-id="compression"] .room-api-stats {
    background: rgba(255,255,255,.82);
    backdrop-filter: blur(3px);
}
@media (max-width: 700px) {
    .room-card[data-area-id="compression"] .compression-card-photo {
        background-position: center right;
    }
}



/* FOTO WIP PADA KARTU AREA 04 */
.room-card[data-area-id="wip"] {
    position: relative;
    isolation: isolate;
    overflow: hidden;
}
.room-card[data-area-id="wip"] .wip-card-photo {
    position: absolute;
    z-index: 0;
    inset: 0;
    display: block;
    pointer-events: none;
    background-image:
        linear-gradient(90deg,
            rgba(255,255,255,.98) 0%,
            rgba(255,255,255,.91) 30%,
            rgba(255,255,255,.58) 67%,
            rgba(255,255,255,.38) 100%),
        url("wip.jpeg");
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    opacity: .92;
}
.room-card[data-area-id="wip"] > :not(.wip-card-photo) {
    position: relative;
    z-index: 1;
}
.room-card[data-area-id="wip"] .card-shine {
    z-index: 2;
}
.room-card[data-area-id="wip"] .room-api-stats {
    background: rgba(255,255,255,.82);
    backdrop-filter: blur(3px);
}
@media (max-width: 700px) {
    .room-card[data-area-id="wip"] .wip-card-photo {
        background-position: center right;
    }
}



/* FOTO FINISHED GOODS PRODUCTION PLANNING PADA KARTU AREA 01 */
.room-card[data-area-id="finished_goods_production_planning"] {
    position: relative;
    isolation: isolate;
    overflow: hidden;
}
.room-card[data-area-id="finished_goods_production_planning"] .finished-goods-card-photo {
    position: absolute;
    z-index: 0;
    inset: 0;
    display: block;
    pointer-events: none;
    background-image:
        linear-gradient(90deg,
            rgba(255,255,255,.98) 0%,
            rgba(255,255,255,.91) 30%,
            rgba(255,255,255,.58) 67%,
            rgba(255,255,255,.38) 100%),
        url("finished_goods_production_planning.jpeg");
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    opacity: .92;
}
.room-card[data-area-id="finished_goods_production_planning"] > :not(.finished-goods-card-photo) {
    position: relative;
    z-index: 1;
}
.room-card[data-area-id="finished_goods_production_planning"] .card-shine {
    z-index: 2;
}
.room-card[data-area-id="finished_goods_production_planning"] .room-api-stats {
    background: rgba(255,255,255,.82);
    backdrop-filter: blur(3px);
}

/* FOTO TRANSFER PADA KARTU AREA 05 */
.room-card[data-area-id="transfer"] {
    position: relative;
    isolation: isolate;
    overflow: hidden;
}
.room-card[data-area-id="transfer"] .transfer-card-photo {
    position: absolute;
    z-index: 0;
    inset: 0;
    display: block;
    pointer-events: none;
    background-image:
        linear-gradient(90deg,
            rgba(255,255,255,.98) 0%,
            rgba(255,255,255,.91) 30%,
            rgba(255,255,255,.58) 67%,
            rgba(255,255,255,.38) 100%),
        url("Transfer.jpeg");
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    opacity: .92;
}
.room-card[data-area-id="transfer"] > :not(.transfer-card-photo) {
    position: relative;
    z-index: 1;
}
.room-card[data-area-id="transfer"] .card-shine {
    z-index: 2;
}
.room-card[data-area-id="transfer"] .room-api-stats {
    background: rgba(255,255,255,.82);
    backdrop-filter: blur(3px);
}
@media (max-width: 700px) {
    .room-card[data-area-id="finished_goods_production_planning"] .finished-goods-card-photo,
    .room-card[data-area-id="transfer"] .transfer-card-photo {
        background-position: center right;
    }
}

</style>
    
</head>
<body>
    <a class="skip-link" href="#main-content">Lewati navigasi, langsung ke konten</a>
    <div class="app-shell">
        <header class="topbar">
            <a class="panasonic-block" href="index.php" aria-label="Kembali ke dashboard Panasonic">
                <span>
                    <img src="images.png" alt="Panasonic" class="panasonic-logo">
                    <span class="panasonic-caption" style="display:block">Panasonic Gobel Life Solutions Manufacturing Indonesia</span>
                </span>
            </a>
            <div class="topbar-heading">
                <strong>Smart Production Node</strong>
            </div>
            <div class="topbar-space"></div>
            <div class="online-state" aria-label="Mode antarmuka lokal"><span class="online-dot" aria-hidden="true"></span>Connected</div>
            <div class="clock-block">
                <strong class="clock-time" id="jam" aria-label="Jam zona waktu WIB"><?= e($now->format('H:i:s')) ?></strong>
                <span class="clock-date" id="tanggal"><?= e($now->format('d M Y')) ?> · WIB</span>
            </div>
        </header>

        <main class="dashboard-content" id="main-content">
            <section class="hero" id="hero-banner" aria-labelledby="hero-title">
                <span class="hero-cursor-glow" aria-hidden="true"></span>
                <span class="hero-atmosphere" aria-hidden="true"></span>
                <span class="hero-grid" aria-hidden="true"></span>
                <span class="hero-sweep" aria-hidden="true"></span>
                <span class="hero-orbit hero-orbit--outer" aria-hidden="true"></span>
                <span class="hero-orbit hero-orbit--inner" aria-hidden="true"></span>
                <span class="hero-energy-line" aria-hidden="true"></span>
                <div class="hero-particles" id="hero-particles" aria-hidden="true"></div>
                <div class="hero-copy">
                    <div class="hero-kicker">ZONE OPERATIONS HUB</div>
                    <h1 id="hero-title">Flow Process Compression</h1>
                </div>
            </section>

            <section class="area-section" id="area-directory" aria-labelledby="judul-area">
                <div class="section-heading module-shortcuts-heading" aria-label="Navigasi database Compression, NG, dan Summary">
                    <div class="module-shortcuts">
                        
                        <a class="module-shortcut-button" href="compression_database.php">
                            COMPRESSION DATABASE <span aria-hidden="true">↗</span>
                        </a>
                        <a class="module-shortcut-button module-shortcut-ng" href="ng.php">
                            Summary NG <span aria-hidden="true">↗</span>
                        </a>
                        <a class="module-shortcut-button module-shortcut-summary" href="summary.php">
                            SUMMARY <span aria-hidden="true">↗</span>
                        </a>
                    </div>
                    <div class="area-count">5 DARI 5 AREA</div>
                </div>
                <div class="room-grid" id="room-grid">
                    <?php foreach ($areas as $area): ?>
                        <a class="room-card <?= e($area['accent']) ?>" data-area-id="<?= e($area['id']) ?>" data-area-name="<?= e($area['name']) ?>" data-area-code="<?= e($area['node_code']) ?>" data-number="<?= e($area['no']) ?>"
                          href="<?= e($area['id'] . '.php') ?>">
                            <span class="card-shine" aria-hidden="true"></span>
                            <?php if ($area['id'] === 'urea'): ?>
                                <span class="urea-card-photo" aria-hidden="true"></span>
                            <?php elseif ($area['id'] === 'compression'): ?>
                                <span class="compression-card-photo" aria-hidden="true"></span>
                            <?php elseif ($area['id'] === 'wip'): ?>
                                <span class="wip-card-photo" aria-hidden="true"></span>
                            <?php elseif ($area['id'] === 'finished_goods_production_planning'): ?>
                                <span class="finished-goods-card-photo" aria-hidden="true"></span>
                            <?php elseif ($area['id'] === 'transfer'): ?>
                                <span class="transfer-card-photo" aria-hidden="true"></span>
                            <?php endif; ?>
                            <div class="room-card-top">
                                <span class="room-number">AREA / <?= e($area['no']) ?></span>
                                <span class="room-symbol" aria-hidden="true"><?= e($area['icon']) ?></span>
                            </div>
                            <h3 class="room-name <?= $area['id'] === 'finished_goods_production_planning' ? 'long' : '' ?>"><?= e($area['name']) ?></h3>
                            <?php if ($area['id'] === 'finished_goods_production_planning'): ?>
                                <div class="room-api-stats" style="grid-template-columns:1fr 1fr 1fr;text-align:center">
                                    <span class="room-api-label" style="grid-column:1/-1">PRODUCTION SHIFT</span>
                                    <strong class="room-api-detail">SHIFT 1</strong>
                                    <strong class="room-api-detail">SHIFT 2</strong>
                                    <strong class="room-api-detail">SHIFT 3</strong>
                                </div>
                            <?php else: ?>
                                <div class="room-api-stats" data-api-area="<?= e(strtoupper($area['id'])) ?>" aria-live="polite">
                                    <span class="room-api-label">TRANSAKSI HARI INI</span>
                                    <strong class="room-api-value" data-api-count>—</strong>
                                    <span class="room-api-detail" data-api-detail>Menunggu koneksi API</span>
                                </div>
                            <?php endif; ?>
                            <div class="room-bottom">
                                <span class="room-enter">Masuk area <span class="room-enter-arrow" aria-hidden="true">↗</span></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>

        </main>
    </div>

    <script>
        (() => {
            "use strict";

            const clockTime = document.getElementById("jam");
            const clockDate = document.getElementById("tanggal");
            const roomCards = Array.from(document.querySelectorAll(".room-card"));
            const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

            const timeOptions = {
                hour: "2-digit", minute: "2-digit", second: "2-digit",
                hour12: false, timeZone: "Asia/Jakarta"
            };
            const dateOptions = {
                day: "2-digit", month: "short", year: "numeric",
                timeZone: "Asia/Jakarta"
            };

            function updateClock() {
                const now = new Date();
                if (clockTime) clockTime.textContent = new Intl.DateTimeFormat("id-ID", timeOptions).format(now);
                if (clockDate) clockDate.textContent = new Intl.DateTimeFormat("id-ID", dateOptions).format(now) + " · WIB";
            }

            function bindCardInteractions(card) {
                card.addEventListener("focus", () => card.classList.add("is-selected"));
                card.addEventListener("blur", () => card.classList.remove("is-selected"));
            }

            async function refreshDashboardData() {
                const badges = Array.from(document.querySelectorAll("[data-api-area]"));
                if (!badges.length) return;
                try {
                    const response = await fetch("api/api.php?action=summary", {
                        method: "GET", headers: { "Accept": "application/json" }, cache: "no-store"
                    });
                    if (!response.ok) throw new Error("HTTP " + response.status);
                    const payload = await response.json();
                    if (!payload || payload.success !== true || !payload.areas) throw new Error("Respons API tidak sesuai");

                    badges.forEach((badge) => {
                        const area = String(badge.dataset.apiArea || "").toUpperCase();
                        const data = payload.areas[area];
                        const countEl = badge.querySelector("[data-api-count]");
                        const detailEl = badge.querySelector("[data-api-detail]");
                        if (!data) {
                            badge.classList.remove("is-connected"); badge.classList.add("is-error");
                            if (countEl) countEl.textContent = "—";
                            if (detailEl) detailEl.textContent = "Data area tidak tersedia";
                            return;
                        }
                        badge.classList.remove("is-error"); badge.classList.add("is-connected");
                        if (countEl) countEl.textContent = Number(data.transactions_today || 0).toLocaleString("id-ID");
                        if (detailEl) {
                            const latest = data.latest;
                            if (!latest) detailEl.textContent = "Belum ada transaksi tersimpan";
                            else {
                                const qty = Number(latest.quantity || 0).toLocaleString("id-ID", { maximumFractionDigits: 3 });
                                const unit = latest.unit || "";
                                const time = latest.recorded_at ? String(latest.recorded_at).slice(11, 16) : "";
                                detailEl.textContent = (latest.item_type || "Transaksi") + " · " + qty + " " + unit + (time ? " · " + time : "");
                            }
                        }
                    });
                } catch (error) {
                    badges.forEach((badge) => {
                        badge.classList.remove("is-connected"); badge.classList.add("is-error");
                        const countEl = badge.querySelector("[data-api-count]");
                        const detailEl = badge.querySelector("[data-api-detail]");
                        if (countEl) countEl.textContent = "—";
                        if (detailEl) detailEl.textContent = "  ";
                    });
                }
            }

            function initialize() {
                updateClock(); refreshDashboardData();
                window.setInterval(refreshDashboardData, 15000);
                window.setInterval(updateClock, 1000);
                roomCards.forEach(bindCardInteractions);
                if (reducedMotion.matches) document.body.classList.add("reduced-motion-enabled");
            }
            initialize();
        })();
    </script>
</body>
</html>