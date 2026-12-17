<?php
/**
 * PANASONIC · PRODUCTION INTELLIGENCE
 * Module: Work In Progress (WIP)
 * PHP 7.4+ / MySQL
 */

// API dan halaman WIP memakai katalog serta koneksi yang sama.
define('WIP_CATALOG_ONLY', true);
require_once __DIR__ . '/api/ingest_wip.php';
date_default_timezone_set('Asia/Jakarta');
$wipSource = WipCatalog::SOURCE;
$movementSource = WipCatalog::movements();

function wipStockKey($name)
{
    $clean = trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', (string) $name));
    return function_exists('mb_strtoupper') ? mb_strtoupper($clean, 'UTF-8') : strtoupper($clean);
}

function wipStockRows(array $catalog, array $totals)
{
    $rows = [];
    foreach ($catalog as $name) {
        $rows[wipStockKey($name)] = ['produk' => $name, 'qty' => 0];
    }
    foreach ($totals as $item) {
        $name = (string) $item['produk'];
        $key = wipStockKey($name);
        if (!isset($rows[$key])) {
            $rows[$key] = ['produk' => $key === '' ? '(Unnamed product)' : $name, 'qty' => 0];
        }
        $rows[$key]['qty'] += (int) $item['qty'];
    }
    return array_values($rows);
}

if (($_GET['api'] ?? '') === 'receipt') {
    $secret = (string)cfg('api_key', '');
    if ($secret === '' || !hash_equals($secret, (string)($_SERVER['HTTP_X_API_KEY'] ?? ''))) fail('API key salah.', 401);
    $uid = strtolower((string)($_GET['event'] ?? ''));
    if (!preg_match('/^[a-f0-9]{32}$/D', $uid)) fail('ID tidak valid.', 400);
    try {
        $pdo = db_or_throw();
        $st = $pdo->prepare("SELECT e.kind, e.transaksi_id, t.id, t.qty, t.status, x.active_id,
            EXISTS(SELECT 1 FROM wip_rfid_events u WHERE u.transaksi_id=e.transaksi_id AND u.kind='UNDO') undone
            FROM wip_rfid_events e LEFT JOIN wip_transaksi t ON t.id=e.transaksi_id
            LEFT JOIN wip_transfer_log x ON x.active_id=t.id WHERE e.event_uid=?");
        $st->execute([$uid]);
        $r = $st->fetch();
        if (!$r) $state = 'missing';
        elseif ($r['kind'] === 'UNDO' || $r['undone']) $state = 'undo';
        elseif (!$r['id']) $state = 'removed';
        elseif ($r['active_id']) $state = 'transferred';
        elseif ($r['status'] !== 'SIAP TRANSFER') $state = 'inactive';
        else $state = 'stock';
        json_out(['success'=>true, 'receipt'=>$state, 'event'=>$uid, 'tx'=>(int)($r['transaksi_id'] ?? 0), 'qty'=>(int)($r['qty'] ?? 0)]);
    } catch (Throwable $e) {
        error_log('WIP receipt: '.$e->getMessage());
        fail('Gagal membaca transaksi WIP.',503);
    }
}

function wipLatestScans(PDO $pdo): array
{
    try {
        return $pdo->query("SELECT t.id, t.detected_at, COALESCE(m.produk,t.produk) AS produk, t.qty,
        CASE WHEN x.active_id IS NOT NULL THEN 'TRANSFER' ELSE t.status END AS status
        FROM (SELECT id,detected_at,produk,qty,status FROM wip_transaksi
              WHERE pic='RFID WIP' ORDER BY id DESC LIMIT 5) t
        LEFT JOIN wip_product_names n ON n.produk=CONVERT(t.produk USING utf8mb4) COLLATE utf8mb4_unicode_ci
        LEFT JOIN wip_master_products m ON m.code=n.code
        LEFT JOIN wip_transfer_log x ON x.active_id=t.id ORDER BY t.id DESC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('WIP scan: '.$e->getMessage());
        return ['error'=>true];
    }
}

// ---- Live JSON endpoint: wip.php?api=live ----
if (isset($_GET['api']) && $_GET['api'] === 'live') {
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function wipLiveOut(array $data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function wipLiveValidDate($value)
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

$today = date('Y-m-d');

$date = isset($_GET['date']) ? (string) $_GET['date'] : $today;
if (!wipLiveValidDate($date)) {
    $date = $today;
}
$from = isset($_GET['from']) ? (string) $_GET['from'] : $date;
$to   = isset($_GET['to'])   ? (string) $_GET['to']   : $date;
if (!wipLiveValidDate($from)) { $from = $date; }
if (!wipLiveValidDate($to))   { $to = $date; }
if ($from > $to) { $from = $to; }

// Batasi rentang maksimal 366 hari agar ringan.
$minFrom = (new DateTimeImmutable($to))->modify('-366 days')->format('Y-m-d');
if ($from < $minFrom) {
    $from = $minFrom;
}

$product = isset($_GET['product']) ? trim((string) $_GET['product']) : '';
$q = isset($_GET['q']) ? substr(trim((string) $_GET['q']), 0, 120) : '';

// Filter tambahan (produk + pencarian), dipakai semua query.
$extraSql = '';
$extraArgs = [];
if ($product !== '') {
    $extraSql .= ' AND produk = ?';
    $extraArgs[] = $product;
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $extraSql .= ' AND (produk LIKE ? OR CAST(id AS CHAR) LIKE ? OR status LIKE ?)';
    array_push($extraArgs, $like, $like, $like);
}

try {
    $pdo = db_or_throw();
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    WipCatalog::schema($pdo);
    $activeNames = WipCatalog::active($pdo);
    if ($product !== '') $extraArgs[0] = WipCatalog::resolve($pdo, $product);

    $run = function ($sql, array $args) use ($pdo) {
        $st = $pdo->prepare($sql);
        $st->execute($args);
        return $st;
    };

    $nextDay = function ($ymd) {
        return (new DateTimeImmutable($ymd))->modify('+1 day')->format('Y-m-d 00:00:00');
    };

    $hourly = function ($ymd) use ($run, $extraSql, $extraArgs, $nextDay, $today, $wipSource) {
        $rows = $run(
            "SELECT HOUR(detected_at) AS h, produk, SUM(qty) AS qty, COUNT(*) AS tx
             FROM $wipSource
             WHERE detected_at >= ? AND detected_at < ?" . $extraSql . "
             GROUP BY HOUR(detected_at), produk
             ORDER BY HOUR(detected_at), produk",
            array_merge([$ymd . ' 00:00:00', $nextDay($ymd)], $extraArgs)
        )->fetchAll();
        $byHour = [];
        foreach ($rows as $r) {
            $hour = (int) $r['h'];
            if (!isset($byHour[$hour])) {
                $byHour[$hour] = ['qty' => 0, 'tx' => 0, 'materials' => []];
            }
            $qty = (int) $r['qty'];
            $byHour[$hour]['qty'] += $qty;
            $byHour[$hour]['tx'] += (int) $r['tx'];
            $byHour[$hour]['materials'][(string) $r['produk']] = $qty;
        }
        $lastHour = ($ymd === $today) ? max((int)date('G'), $byHour ? max(array_keys($byHour)) : 0) : 23;
        $points = [];
        for ($h = 0; $h <= $lastHour; $h++) {
            $points[] = [
                'label' => sprintf('%02d:00', $h),
                'qty' => $byHour[$h]['qty'] ?? 0,
                'tx' => $byHour[$h]['tx'] ?? 0,
                'materials' => $byHour[$h]['materials'] ?? [],
            ];
        }
        return $points;
    };

    // ---- Dashboard (tanggal tunggal) ----
    $dashboardPoints = $hourly($date);

    $dArgs = array_merge([$date . ' 00:00:00', $nextDay($date)], $extraArgs);
    $dBase = "FROM $wipSource WHERE detected_at >= ? AND detected_at < ?" . $extraSql;

    $kpi = $run(
        "SELECT COALESCE(SUM(qty),0) AS qty,
                COUNT(*) AS transactions,
                COALESCE(SUM(CASE WHEN status='SIAP TRANSFER' THEN qty ELSE 0 END),0) AS ready_qty
         $dBase",
        $dArgs
    )->fetch();

    $products = [];
    $stockTotals = WipCatalog::stock($pdo);
    $kpi['ready_qty'] = array_sum(array_column($stockTotals, 'qty'));
    $stockRows = wipStockRows($activeNames, $stockTotals);
    foreach ($stockTotals as $r) {
        $products[$r['produk']] = (int) $r['qty'];
    }

    // ---- History (rentang tanggal) ----
    if ($from === $to) {
        $historyMode = 'hour';
        $historyPoints = $hourly($from);
    } else {
        $historyMode = 'day';
        $rows = $run(
            "SELECT DATE(detected_at) AS d, produk, SUM(qty) AS qty, COUNT(*) AS tx
             FROM $wipSource
             WHERE detected_at >= ? AND detected_at < ?" . $extraSql . "
             GROUP BY DATE(detected_at), produk
             ORDER BY DATE(detected_at), produk",
            array_merge([$from . ' 00:00:00', $nextDay($to)], $extraArgs)
        )->fetchAll();
        $byDay = [];
        foreach ($rows as $r) {
            $dayKey = $r['d'];
            if (!isset($byDay[$dayKey])) {
                $byDay[$dayKey] = ['qty' => 0, 'tx' => 0, 'materials' => []];
            }
            $qty = (int) $r['qty'];
            $byDay[$dayKey]['qty'] += $qty;
            $byDay[$dayKey]['tx'] += (int) $r['tx'];
            $byDay[$dayKey]['materials'][(string) $r['produk']] = $qty;
        }
        $historyPoints = [];
        $period = new DatePeriod(
            new DateTimeImmutable($from),
            new DateInterval('P1D'),
            (new DateTimeImmutable($to))->modify('+1 day')
        );
        foreach ($period as $day) {
            $key = $day->format('Y-m-d');
            $historyPoints[] = [
                'label' => $day->format('d/m'),
                'date' => $key,
                'qty' => $byDay[$key]['qty'] ?? 0,
                'tx' => $byDay[$key]['tx'] ?? 0,
                'materials' => $byDay[$key]['materials'] ?? [],
            ];
        }
    }

    $hSummary = $run(
        "SELECT COALESCE(SUM(qty),0) AS qty,
                COUNT(*) AS transactions,
                COUNT(DISTINCT produk) AS products
         FROM $wipSource
         WHERE detected_at >= ? AND detected_at < ?" . $extraSql,
        array_merge([$from . ' 00:00:00', $nextDay($to)], $extraArgs)
    )->fetch();

    // ---- Shifts (by transaction time) ----
    // Shift 3 runs past midnight, so on one calendar day it covers 00:00-06:55 and 23:30-24:00.
    $shiftDefs = [
        ['name' => 'Shift 1', 'from' => '06:55', 'to' => '16:00'],
        ['name' => 'Shift 2', 'from' => '16:00', 'to' => '23:30'],
        ['name' => 'Shift 3', 'from' => '23:30', 'to' => '06:55'],
    ];
    $dashboardShifts = [];
    try {
        $s1 = "TIME(detected_at) >= '06:55:00' AND TIME(detected_at) < '16:00:00'";
        $s2 = "TIME(detected_at) >= '16:00:00' AND TIME(detected_at) < '23:30:00'";
        $s3 = "(TIME(detected_at) >= '23:30:00' OR TIME(detected_at) < '06:55:00')";
        $shiftRow = $run(
            "SELECT
                COALESCE(SUM(CASE WHEN $s1 THEN qty ELSE 0 END),0) AS q1,
                COALESCE(SUM(CASE WHEN $s1 THEN 1 ELSE 0 END),0) AS t1,
                COALESCE(SUM(CASE WHEN $s2 THEN qty ELSE 0 END),0) AS q2,
                COALESCE(SUM(CASE WHEN $s2 THEN 1 ELSE 0 END),0) AS t2,
                COALESCE(SUM(CASE WHEN $s3 THEN qty ELSE 0 END),0) AS q3,
                COALESCE(SUM(CASE WHEN $s3 THEN 1 ELSE 0 END),0) AS t3
             $dBase",
            $dArgs
        )->fetch();
        foreach ([1, 2, 3] as $n) {
            $dashboardShifts[] = ['qty' => (int) $shiftRow['q' . $n], 'tx' => (int) $shiftRow['t' . $n]];
        }
    } catch (Throwable $e) {
        error_log('WIP live shifts: ' . $e->getMessage());
        $dashboardShifts = [];
    }

    // ---- Planning (min / max per produk) ----
    $planning = [];
    try {
        foreach ($pdo->query('SELECT produk, minimum_qty, high_qty FROM wip_production_planning')->fetchAll() as $r) {
            $planning[$r['produk']] = [
                'minimum' => (int) $r['minimum_qty'],
                'high' => (int) $r['high_qty'],
            ];
        }
    } catch (Throwable $e) {
        // Tabel planning belum ada: JS memakai default 3000 / 6000.
    }

    $recentMovements = null;
    if (($_GET['movements'] ?? '') === '1') {
        $recentMovements = $run("SELECT id,produk,qty,pic,status,sumber,detected_at,movement
            FROM $movementSource WHERE detected_at >= ? AND detected_at < ? $extraSql
            ORDER BY detected_at DESC, id DESC, movement DESC LIMIT 500",
            array_merge([$from.' 00:00:00', $nextDay($to)], $extraArgs))->fetchAll();
    }
    wipLiveOut([
        'ok' => true,
        'latest_rfid' => wipLatestScans($pdo),
        'movements' => $recentMovements,
        'server_time' => date('H:i:s'),
        'date' => $date,
        'from' => $from,
        'to' => $to,
        'shift_defs' => $shiftDefs,
        'dashboard' => ['points' => $dashboardPoints, 'shifts' => $dashboardShifts],
        'kpi' => [
            'qty' => (int) $kpi['qty'],
            'transactions' => (int) $kpi['transactions'],
            'ready_qty' => (int) $kpi['ready_qty'],
        ],
        'products' => $products,
        'stock_rows' => $stockRows,
        'active_products' => $activeNames,
        'selected_product' => $product === '' ? '' : $extraArgs[0],
        'planning' => $planning,
        'history' => [
            'mode' => $historyMode,
            'points' => $historyPoints,
            'summary' => [
                'qty' => (int) $hSummary['qty'],
                'transactions' => (int) $hSummary['transactions'],
                'products' => (int) $hSummary['products'],
            ],
        ],
    ]);
} catch (Throwable $e) {
    error_log('WIP live: ' . $e->getMessage());
    wipLiveOut(['ok' => false, 'error' => 'Database unavailable'], 503);
}
}

// Formatting
function wh($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function wip_h($value)
{
    return wh($value);
}

function wn($value)
{
    return number_format((int) $value, 0, ',', '.');
}

function wc($quantity)
{
    if ($quantity <= 3000) {
        return 'red';
    }
    if ($quantity <= 6000) {
        return 'yellow';
    }
    return 'green';
}

function wl($quantity)
{
    if ($quantity <= 3000) {
        return 'LOW';
    }
    if ($quantity <= 6000) {
        return 'MEDIUM';
    }
    return 'HIGH';
}

function wipPlanningColor($quantity, $minimum, $maximum)
{
    $quantity = (int) $quantity;
    $minimum = (int) $minimum;
    $maximum = (int) $maximum;

    if ($quantity <= 0 || $quantity <= $minimum) {
        return 'red';
    }
    if ($quantity <= $maximum) {
        return 'yellow';
    }
    return 'green';
}

function wipPlanningLabel($quantity, $minimum, $maximum)
{
    $quantity = (int) $quantity;
    if ($quantity <= 0) {
        return 'EMPTY';
    }
    if ($quantity <= (int) $minimum) {
        return 'LOW';
    }
    if ($quantity <= (int) $maximum) {
        return 'MEDIUM';
    }
    return 'TARGET REACHED';
}

$products = [];
$historyProducts = [];

// Request filters
$date = isset($_GET['date']) ? (string) $_GET['date'] : date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

$product = isset($_GET['product']) ? trim((string) $_GET['product']) : '';
$q = isset($_GET['q']) ? substr(trim((string) $_GET['q']), 0, 120) : '';

// Rentang tanggal History terpisah dari filter Dashboard.
$historyFrom = isset($_GET['from']) ? (string) $_GET['from'] : $date;
$historyTo = isset($_GET['to']) ? (string) $_GET['to'] : $date;

function validWipDate($value)
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

if (!validWipDate($historyFrom)) {
    $historyFrom = $date;
}
if (!validWipDate($historyTo)) {
    $historyTo = $date;
}
if ($historyFrom > $historyTo) {
    $historyFrom = $historyTo;
}

// CSRF protection
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['wip_csrf'])) {
    $_SESSION['wip_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['wip_csrf'];

// View state
$error = '';
$notice = '';
$rows = [];
$hours = [];
$historyChart = [];
$historySum = ['qty' => 0, 'transactions' => 0, 'products' => 0];
$tops = [];
$sum = [
    'qty' => 0,
    'transactions' => 0,
    'products' => 0,
    'active_items' => 0,
    'ready_qty' => 0,
];
$statuses = ['SIAP TRANSFER'];
$planningTableReady = false;
$planningMessage = isset($_GET['planning_saved']) ? 'Production Planning settings saved successfully.' : '';
$planningError = '';
$planningConfig = [];
$productTotals = [];

try {
    $pdo = db_or_throw();
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    WipCatalog::schema($pdo);
    $products = WipCatalog::active($pdo);
    if ($product !== '') $product = WipCatalog::resolve($pdo, $product);
    $historyProducts = array_values(array_unique(array_merge($products,
        $pdo->query("SELECT DISTINCT produk FROM $wipSource ORDER BY produk")->fetchAll(PDO::FETCH_COLUMN))));
    if ($product !== '' && !in_array($product, $historyProducts, true)) $historyProducts[] = $product;
    $tops = wipStockRows($products, []);
    foreach ($products as $planningProduk) {
        $planningConfig[$planningProduk] = ['minimum' => 3000, 'high' => 6000];
    }

    $planningStmt = $pdo->query("
        SELECT produk, minimum_qty, high_qty
        FROM wip_production_planning
    ");
    foreach ($planningStmt->fetchAll() as $planningRow) {
        if (array_key_exists($planningRow['produk'], $planningConfig)) {
            $planningConfig[$planningRow['produk']] = [
                'minimum' => (int) $planningRow['minimum_qty'],
                'high' => (int) $planningRow['high_qty'],
            ];
        }
    }
    $planningTableReady = true;

    // Transactions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($csrf, (string) ($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Security token mismatch. Reload the page.');
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'save_planning') {
            $planningProduk = trim((string) ($_POST['produk'] ?? ''));
            $rawMinimum = (string) ($_POST['minimum'] ?? '');
            $rawHigh = (string) ($_POST['high'] ?? '');
            $validMinimum = preg_match('/^\\d+$/', $rawMinimum) === 1;
            $validHigh = preg_match('/^\\d+$/', $rawHigh) === 1;

            if (!in_array($planningProduk, $products, true)
                || !$validMinimum
                || !$validHigh
                || (int) $rawMinimum > 100000000
                || (int) $rawHigh > 100000000
                || (int) $rawHigh <= (int) $rawMinimum) {
                $planningError = 'Invalid settings. Ensure 0 ≤ minimum < maximum and neither exceeds 100,000,000.';
            } else {
                try {
                    $savePlanning = $pdo->prepare("
                        INSERT INTO wip_production_planning (produk, minimum_qty, high_qty)
                        VALUES (:produk, :minimum, :high)
                        ON DUPLICATE KEY UPDATE
                            minimum_qty = VALUES(minimum_qty),
                            high_qty = VALUES(high_qty)
                    ");
                    $savePlanning->execute([
                        ':produk' => $planningProduk,
                        ':minimum' => (int) $rawMinimum,
                        ':high' => (int) $rawHigh,
                    ]);
                    $planningDate = (string) ($_POST['date'] ?? $date);
                    if (!validWipDate($planningDate)) {
                        $planningDate = $date;
                    }
                    header('Location: wip.php?room=planning&date=' . rawurlencode($planningDate) . '&planning_saved=1');
                    exit;
                } catch (Throwable $planningSaveException) {
                    error_log('WIP Production Planning save: ' . $planningSaveException->getMessage());
                    $planningError = 'Settings could not be saved. Check database permissions and try again.';
                }
            }
        }

        if ($action === 'add') {
            $p = trim((string) ($_POST['produk'] ?? ''));
            $qty = filter_var($_POST['qty'] ?? null, FILTER_VALIDATE_INT);
            $pic = trim((string) ($_POST['pic'] ?? 'SYSTEM'));
            if ($pic === '') {
                $pic = 'SYSTEM';
            }
            $status = (string) ($_POST['status'] ?? 'SIAP TRANSFER');

            if (!in_array($p, $products, true)) {
                throw new RuntimeException('Select an available product.');
            }
            if ($qty === false || $qty < 1 || $qty > 1000000) {
                throw new RuntimeException('Quantity must be between 1 and 1,000,000.');
            }
            if (strlen($pic) > 120) {
                throw new RuntimeException('Source label is too long.');
            }
            if (!in_array($status, $statuses, true)) {
                throw new RuntimeException('Invalid status.');
            }

            $st = $pdo->prepare("
                INSERT INTO wip_transaksi (produk, qty, pic, status, sumber, detected_at)
                VALUES (?, ?, ?, ?, 'INPUT MANUAL', NOW())
            ");
            $st->execute([$p, $qty, $pic, $status]);
            header('Location: wip.php?date=' . date('Y-m-d') . '&saved=1');
            exit;
        }

        if ($action === 'update_status') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $status = (string) ($_POST['status'] ?? '');
            if (!$id || !in_array($status, $statuses, true)) {
                throw new RuntimeException('Invalid ID or status.');
            }
            $st = $pdo->prepare('UPDATE wip_transaksi SET status=? WHERE id=?');
            $st->execute([$status, $id]);
            header('Location: wip.php?date=' . rawurlencode($date) . '&updated=1');
            exit;
        }

        if ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) {
                throw new RuntimeException('Invalid ID.');
            }
            $st = $pdo->prepare("DELETE FROM wip_transaksi WHERE id=? AND pic<>'RFID WIP'
                AND NOT EXISTS (SELECT 1 FROM wip_transfer_log x WHERE x.transaksi_id=wip_transaksi.id)");
            $st->execute([$id]);
            header('Location: wip.php?room=history&from=' . rawurlencode($historyFrom) . '&to=' . rawurlencode($historyTo) . '&deleted=1');
            exit;
        }
    }

    // Feedback
    if (isset($_GET['saved'])) {
        $notice = 'WIP data saved successfully.';
    }
    if (isset($_GET['deleted'])) {
        $notice = 'WIP transaction deleted successfully.';
    }
    if (isset($_GET['updated'])) {
        $notice = 'WIP status updated successfully.';
    }

    // Filters
    $where = ['DATE(detected_at)=:date'];
    $params = [':date' => $date];

    if ($product !== '') {
        $where[] = 'produk=:product';
        $params[':product'] = $product;
    }
    if ($q !== '') {
        $where[] = '(produk LIKE :q_product OR CAST(id AS CHAR) LIKE :q_id OR status LIKE :q_status)';
        $params[':q_product'] = '%' . $q . '%';
        $params[':q_id'] = '%' . $q . '%';
        $params[':q_status'] = '%' . $q . '%';
    }
    $w = implode(' AND ', $where);

    // Export runs independently of the on-screen 500-row history limit.
    // A database error must never masquerade as a valid CSV download.
    if (($_GET['export'] ?? '') === 'csv') {
        // Range includes the entire end day; never limit exported transactions.
        if ($historyFrom > $historyTo) {
            throw new RuntimeException('Start date cannot be later than end date.');
        }

        $exportConditions = [
            'detected_at >= :export_start',
            'detected_at < :export_end',
        ];
        $exportParams = [
            ':export_start' => $historyFrom . ' 00:00:00',
            ':export_end' => (new DateTimeImmutable($historyTo))
                ->modify('+1 day')
                ->format('Y-m-d H:i:s'),
        ];

        if ($product !== '') {
            $exportConditions[] = 'produk = :export_product';
            $exportParams[':export_product'] = $product;
        }
        if ($q !== '') {
            $exportConditions[] = '(produk LIKE :export_q_product OR CAST(id AS CHAR) LIKE :export_q_id OR status LIKE :export_q_status)';
            $exportParams[':export_q_product'] = '%' . $q . '%';
            $exportParams[':export_q_id'] = '%' . $q . '%';
            $exportParams[':export_q_status'] = '%' . $q . '%';
        }

        $exportWhere = implode(' AND ', $exportConditions);
        $exportQuery = $pdo->prepare("
            SELECT id, detected_at, produk, qty, sumber, status
            FROM $movementSource
            WHERE $exportWhere
            ORDER BY detected_at DESC, id DESC, movement DESC
        ");
        $exportQuery->execute($exportParams);

        // Stream the complete filtered data set without loading all rows into RAM.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="wip_history_' . $historyFrom . '_to_' . $historyTo . '.csv"');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');

        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['ID', 'Time', 'Produk', 'Quantity', 'Source', 'Status']);
        while ($row = $exportQuery->fetch(PDO::FETCH_ASSOC)) {
            // Neutralize spreadsheet formula injection from database strings.
            foreach (['produk', 'sumber', 'status'] as $key) {
                if (preg_match('/^[\s]*[=+@\-]/u', (string) $row[$key])) {
                    $row[$key] = "'" . $row[$key];
                }
            }
            fputcsv($output, [
                $row['id'], $row['detected_at'], $row['produk'],
                $row['qty'], $row['sumber'], $row['status'],
            ]);
        }
        fclose($output);
        exit;
    }

    // History: filter tanggal dan grafik berdiri sendiri dari Dashboard.
    $historyConditions = [
        'detected_at >= :history_start',
        'detected_at < :history_end',
    ];
    $historyParams = [
        ':history_start' => $historyFrom . ' 00:00:00',
        ':history_end' => (new DateTimeImmutable($historyTo))->modify('+1 day')->format('Y-m-d H:i:s'),
    ];
    if ($product !== '') {
        $historyConditions[] = 'produk = :history_product';
        $historyParams[':history_product'] = $product;
    }
    if ($q !== '') {
        $historyConditions[] = '(produk LIKE :history_q_product OR CAST(id AS CHAR) LIKE :history_q_id OR status LIKE :history_q_status)';
        $historyParams[':history_q_product'] = '%' . $q . '%';
        $historyParams[':history_q_id'] = '%' . $q . '%';
        $historyParams[':history_q_status'] = '%' . $q . '%';
    }
    $historyWhere = implode(' AND ', $historyConditions);

    $st = $pdo->prepare("
        SELECT id, produk, qty, pic, status, sumber, detected_at, movement
        FROM $movementSource
        WHERE $historyWhere
        ORDER BY detected_at DESC, id DESC, movement DESC
        LIMIT 500
    ");
    $st->execute($historyParams);
    $rows = $st->fetchAll();

    $st = $pdo->prepare("
        SELECT COALESCE(SUM(qty), 0) qty,
               COUNT(*) transactions,
               COUNT(DISTINCT produk) products
        FROM $wipSource
        WHERE $historyWhere
    ");
    $st->execute($historyParams);
    $historySum = $st->fetch();

    $st = $pdo->prepare("
        SELECT DATE(detected_at) AS day,
               SUM(qty) AS qty,
               COUNT(*) AS transactions
        FROM $wipSource
        WHERE $historyWhere
        GROUP BY DATE(detected_at)
        ORDER BY day ASC
    ");
    $st->execute($historyParams);
    $historyChart = $st->fetchAll();

    // Summary
    $st = $pdo->prepare("
        SELECT COALESCE(SUM(qty), 0) qty,
               COUNT(*) transactions,
               COUNT(DISTINCT produk) products,
               COUNT(DISTINCT produk) active_items,
               SUM(CASE WHEN status='SIAP TRANSFER' THEN qty ELSE 0 END) ready_qty
        FROM $wipSource WHERE $w
    ");
    $st->execute($params);
    $sum = $st->fetch();

    // Produk chart
    $st = $pdo->prepare("
        SELECT produk AS jam, SUM(qty) AS qty
        FROM $wipSource WHERE $w
        GROUP BY produk ORDER BY qty DESC, produk LIMIT 12
    ");
    $st->execute($params);
    $hours = $st->fetchAll();

    // Stok aktual semua tanggal, tidak dipengaruhi filter chart atau History.
    $stockTotals = WipCatalog::stock($pdo);
    $sum['ready_qty'] = array_sum(array_column($stockTotals,'qty'));
    $tops = wipStockRows($products, $stockTotals);
    $productTotals = array_column($tops, 'qty', 'produk');

} catch (Throwable $e) {
    if (($_GET['export'] ?? '') === 'csv') {
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'CSV export failed. Check the WIP database connection and server error log.';
        error_log('WIP CSV export: ' . $e->getMessage());
        exit;
    }

    $error = $e instanceof RuntimeException && !($e instanceof PDOException)
        ? $e->getMessage()
        : 'Database is not connected. Ensure MySQL is running, the panasonic database exists, and the connection settings are correct.';

    if ($e instanceof PDOException || !($e instanceof RuntimeException)) {
        error_log('WIP room: ' . $e->getMessage());
    }
}

// Chart data
$total = (int) ($sum['qty'] ?? 0);
$bar = min(100, $total / 9000 * 100);
$chart = [];
foreach ($hours as $r) {
    $chart[] = ['jam' => $r['jam'], 'qty' => (int) $r['qty']];
}

/**
 * Safety-stock ticks (minimum / maximum) drawn on a stock bar track.
 * Ticks beyond the bar scale are left out.
 */
function wipStockMarksHtml(array $plan, $scaleMax)
{
    $scaleMax = max(1, (int) $scaleMax);
    $html = '';
    foreach (['min' => (int) $plan['minimum'], 'max' => (int) $plan['high']] as $kind => $value) {
        $pct = $value / $scaleMax * 100;
        if ($pct > 0 && $pct <= 100) {
            $html .= '<i class="stock-mark ' . $kind . '" style="left:' . round($pct, 2) . '%"></i>';
        }
    }
    return $html;
}

/**
 * Render a static, offline-friendly SVG trend chart.
 * No charting library, CDN, canvas, animation, or external font is required.
 */
function wipTrendChartHtml(array $points, string $labelKey, string $valueKey, string $ariaLabel, bool $rotateLabels = false, bool $dateLabels = false)
{
    if (!$points) {
        return '<div class="wip-chart-empty"><strong>No data available</strong><span>There is no data for the selected filters.</span></div>';
    }

    $count = count($points);
    $width = max(920, 80 + ($count * 76));
    $height = $rotateLabels ? 405 : 345;
    $left = 72;
    $right = 28;
    $top = 26;
    $bottom = $rotateLabels ? 126 : 54;
    $plotWidth = $width - $left - $right;
    $plotHeight = $height - $top - $bottom;
    $baseline = $top + $plotHeight;
    $maxValue = 1;

    foreach ($points as $point) {
        $maxValue = max($maxValue, (float) ($point[$valueKey] ?? 0));
    }

    $tickStep = max(1, (int) ceil($maxValue / 4));
    $axisMax = $tickStep * 4;
    $coordinates = [];

    foreach ($points as $index => $point) {
        $value = max(0, (float) ($point[$valueKey] ?? 0));
        $x = $count === 1 ? $left + ($plotWidth / 2) : $left + ($index * $plotWidth / ($count - 1));
        $y = $baseline - (($value / $axisMax) * $plotHeight);
        $rawLabel = (string) ($point[$labelKey] ?? '');
        $label = $dateLabels && $rawLabel !== '' ? date('d/m', strtotime($rawLabel)) : $rawLabel;
        $coordinates[] = [
            'x' => round($x, 2),
            'y' => round($y, 2),
            'value' => (int) round($value),
            'label' => $label,
        ];
    }

    $grid = '';
    for ($tick = 0; $tick <= 4; $tick++) {
        $value = $axisMax - ($tick * $tickStep);
        $y = $top + ($tick * $plotHeight / 4);
        $grid .= '<line x1="' . $left . '" y1="' . round($y, 2) . '" x2="' . ($width - $right) . '" y2="' . round($y, 2) . '" class="trend-grid-line"></line>';
        $grid .= '<text x="' . ($left - 12) . '" y="' . round($y + 4, 2) . '" text-anchor="end" class="trend-axis-label">' . wh(number_format($value, 0, ',', '.')) . '</text>';
    }

    // Match the exact smooth Catmull-Rom-to-Bezier curve used by UREA.
    // Neighboring points determine the control handles, keeping the curve
    // natural through every measured value instead of flattening each segment.
    $linePath = 'M ' . $coordinates[0]['x'] . ' ' . $coordinates[0]['y'];
    for ($i = 0; $i < $count - 1; $i++) {
        $previous = $coordinates[max(0, $i - 1)];
        $current = $coordinates[$i];
        $next = $coordinates[$i + 1];
        $following = $coordinates[min($count - 1, $i + 2)];

        $controlOneX = round($current['x'] + (($next['x'] - $previous['x']) / 6), 2);
        $controlOneY = round($current['y'] + (($next['y'] - $previous['y']) / 6), 2);
        $controlTwoX = round($next['x'] - (($following['x'] - $current['x']) / 6), 2);
        $controlTwoY = round($next['y'] - (($following['y'] - $current['y']) / 6), 2);

        $linePath .= ' C ' . $controlOneX . ' ' . $controlOneY
            . ', ' . $controlTwoX . ' ' . $controlTwoY
            . ', ' . $next['x'] . ' ' . $next['y'];
    }

    $first = $coordinates[0];
    $last = $coordinates[$count - 1];
    $areaPath = $linePath . ' L ' . $last['x'] . ' ' . $baseline
        . ' L ' . $first['x'] . ' ' . $baseline . ' Z';

    $labels = '';
    $markers = '';
    $labelEvery = max(1, (int) ceil($count / 12));
    foreach ($coordinates as $index => $point) {
        $showLabel = ($index % $labelEvery === 0) || ($index === $count - 1);
        $showValue = $count <= 12 || $showLabel;
        $markers .= '<circle cx="' . $point['x'] . '" cy="' . $point['y'] . '" r="3.2" class="trend-point"><title>'
            . wh($point['label']) . ' — ' . wh(number_format($point['value'], 0, ',', '.'))
            . ' units</title></circle>';

        if ($showValue) {
            $valueY = max($top + 12, $point['y'] - 12);
            $markers .= '<text x="' . $point['x'] . '" y="' . $valueY . '" text-anchor="middle" class="trend-value-label">'
                . wh(number_format($point['value'], 0, ',', '.')) . '</text>';
        }

        if ($showLabel) {
            $labelY = $baseline + 25;
            if ($rotateLabels) {
                $labels .= '<text x="' . $point['x'] . '" y="' . $labelY . '" transform="rotate(-38 ' . $point['x'] . ' ' . $labelY . ')" text-anchor="end" class="trend-category-label">'
                    . wh($point['label']) . '</text>';
            } else {
                $labels .= '<text x="' . $point['x'] . '" y="' . $labelY . '" text-anchor="middle" class="trend-category-label">'
                    . wh($point['label']) . '</text>';
            }
        }
    }

    return '<div class="wip-trend-scroll"><svg class="wip-trend-svg" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . wh($ariaLabel) . '" width="' . $width . '" height="' . $height . '" style="width:max(100%, ' . $width . 'px);min-width:' . $width . 'px;max-width:none;height:auto" viewBox="0 0 ' . $width . ' ' . $height . '">'
        . '<title>' . wh($ariaLabel) . '</title>'
        . $grid
        . '<line x1="' . $left . '" y1="' . $baseline . '" x2="' . ($width - $right) . '" y2="' . $baseline . '" class="trend-axis-line"></line>'
        . '<path d="' . $areaPath . '" class="trend-area"></path>'
        . '<path d="' . $linePath . '" class="trend-line"></path>'
        . $markers . $labels
        . '</svg></div>';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
<title>WIP ROOM | Panasonic Production Intelligence</title>
<style>
:root {
  color-scheme: light;
  --blue: #0056a6;
  --blue-dark: #073b75;
  --blue-bright: #1688e8;
  --blue-ink: #112d4b;
  --muted: #71869e;
  --line: #dbe7f3;
  --surface: #ffffff;
  --surface-soft: #f7fbff;
  --bg: #f5faff;
  --green: #18855c;
  --amber: #e9b545;
  --red: #c8434c;
  --shadow: 0 16px 50px rgba(8, 58, 105, .075);
  --radius: 20px;
}

*, *::before, *::after { box-sizing: border-box; }
html { min-height: 100%; overflow-x: hidden; scroll-behavior: auto; }
body {
  min-height: 100vh;
  margin: 0;
  color: var(--blue-ink);
  background: radial-gradient(ellipse at 92% 0%, #e8f4ff 0%, transparent 36%), var(--bg);
  font: 14px/1.5 'Segoe UI', Arial, sans-serif;
}
body::before {
  content: '';
  position: fixed;
  inset: 0;
  z-index: -1;
  pointer-events: none;
  background-image: linear-gradient(#075da50a 1px, transparent 1px), linear-gradient(90deg, #075da50a 1px, transparent 1px);
  background-size: 35px 35px;
}
[hidden] { display: none !important; }
a { color: inherit; text-decoration: none; }
button, input, select, textarea, table { font: inherit; }
button { cursor: pointer; }
button:focus-visible, input:focus-visible, select:focus-visible, a:focus-visible, #wip-hero:focus-visible {
  outline: 3px solid #72bafa;
  outline-offset: 3px;
}

/* Header: same proportions, font stack, and fine divider as UREA/KOMPRESI. */
.topbar.panasonic-nav {
  position: sticky;
  top: 0;
  z-index: 50;
  display: flex;
  align-items: center;
  gap: 24px;
  width: 100%;
  min-height: 86px;
  margin: 0;
  padding: 14px clamp(18px, 3vw, 48px);
  background: rgba(255, 255, 255, .97);
  border: 0;
  border-bottom: 1px solid #d9e7f4;
  border-radius: 0;
  box-shadow: 0 5px 20px rgba(15, 66, 112, .045);
  backdrop-filter: blur(14px);
}
.topbar .panasonic-block {
  display: flex;
  align-items: center;
  flex-shrink: 0;
  min-width: 270px;
  margin: 0;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: none;
  box-shadow: none;
}
.topbar .panasonic-block > span { display: block; width: 100%; }
.topbar .panasonic-logo {
  display: block;
  width: 225px;
  max-width: 100%;
  height: auto;
  margin: 0;
  object-fit: contain;
  object-position: left center;
}
.topbar .panasonic-caption {
  display: block;
  margin: 2px 0 0;
  color: #7890a8;
  font: 700 9px/1.3 'Segoe UI', Arial, sans-serif;
  letter-spacing: .13px;
  white-space: nowrap;
}
.topbar .topbar-heading {
  display: grid;
  margin: 0;
  padding: 0 0 0 24px;
  border: 0;
  border-left: 1px solid #d9e5f0;
  background: none;
}
.topbar .topbar-heading strong {
  color: #193956;
  font: 700 14px/1.3 'Segoe UI', Arial, sans-serif;
  letter-spacing: 0;
  white-space: nowrap;
}
.topbar .topbar-space { flex: 1 1 auto; min-width: 12px; }
.topbar .online-state {
  display: inline-flex;
  flex: 0 0 auto;
  align-items: center;
  gap: 8px;
  margin: 0 0 0 4px;
  padding: 9px 12px;
  color: #56748f;
  background: #f8fbff;
  border: 1px solid #d9e7f4;
  border-radius: 9px;
  font: 900 9px/1.2 'Segoe UI', Arial, sans-serif;
  letter-spacing: .7px;
  white-space: nowrap;
}
.topbar .online-dot {
  display: inline-block;
  flex: 0 0 6px;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #2694df;
  box-shadow: 0 0 0 4px rgba(38, 148, 223, .1);
}
.topbar .clock-block {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  justify-content: center;
  min-width: 110px;
  margin: 0;
  padding: 0 0 0 20px;
  border: 0;
  border-left: 1px solid #d9e5f0;
  text-align: right;
  font-variant-numeric: tabular-nums;
}
.topbar .clock-time {
  display: block;
  margin: 0;
  color: #173a5b;
  font: 700 20px/1.25 'Segoe UI', Arial, sans-serif;
  letter-spacing: .7px;
  font-variant-numeric: tabular-nums;
}
.topbar .clock-date {
  display: block;
  margin: 4px 0 0;
  color: #8194a8;
  font: 400 10px/1.25 'Segoe UI', Arial, sans-serif;
  white-space: nowrap;
}

/* Shared hero / room identity. */
.container { width: 100%; max-width: 1680px; margin: 0 auto; padding: 0 30px 46px; }
.hero {
  position: relative;
  isolation: isolate;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  width: 100%;
  min-height: 130px;
  margin: 25px 0 20px;
  padding: 0;
  overflow: hidden;
  color: #fff;
  border: 0;
  border-radius: 13px;
  background: linear-gradient(110deg, #075ba9 0%, #104b7e 62%, #092f5a 100%);
  box-shadow: 0 12px 30px rgba(6, 60, 115, .12);
  cursor: pointer;
}
.hero::before {
  content: '';
  position: absolute;
  z-index: 0;
  inset: 0;
  pointer-events: none;
  background: repeating-linear-gradient(120deg, transparent 0 25px, #ffffff07 25px 26px);
}
.hero::after {
  content: '';
  display: block;
  position: absolute;
  z-index: 1;
  top: 0;
  right: 0;
  width: 43%;
  height: 100%;
  pointer-events: none;
  background-image:
    linear-gradient(90deg, #104b7e 0%, rgba(16,75,126,.78) 10%, rgba(16,75,126,.18) 38%, rgba(16,75,126,0) 65%),
    url("wip.jpeg");
  background-size: cover;
  background-position: center 62%;
  background-repeat: no-repeat;
}
.hero:hover { box-shadow: 0 17px 38px rgba(2, 54, 108, .18); }
.hero:active { box-shadow: 0 10px 26px rgba(2, 54, 108, .14); }
.hero-copy-kompresi {
  position: relative;
  z-index: 4;
  flex: 0 1 60%;
  max-width: 60%;
  padding: 16px 36px;
  text-shadow: 0 2px 15px rgba(3, 29, 60, .2);
}
.hero-copy-kompresi .eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  color: #c4e3ff;
  font: 800 11px/1.4 'Segoe UI', Arial, sans-serif;
  letter-spacing: .17em;
}
.hero-copy-kompresi .eyebrow::before {
  content: '';
  display: inline-block;
  flex: 0 0 20px;
  width: 20px;
  height: 3px;
  border-radius: 4px;
  background: #88c8f9;
}
.hero-copy-kompresi h1 {
  margin: 8px 0;
  color: #fff;
  font-family: 'Segoe UI', Arial, sans-serif;
  font-size: clamp(30px, 3vw, 46px);
  font-weight: 850;
  line-height: 1.1;
  letter-spacing: -.05em;
}
.hero-copy-kompresi p {
  max-width: 510px;
  display: none;
  margin: 0;
  color: #c6e0f5;
  font: 400 13px/1.6 'Segoe UI', Arial, sans-serif;
  letter-spacing: 0;
}

/* Internal navigation: compact like the UREA/KOMPRESI navigation. */
.wip-section-nav {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  min-height: 0;
  margin: 0 0 20px;
  padding: 6px;
  background: rgba(255, 255, 255, .96);
  border: 1px solid var(--line);
  border-radius: 15px;
  box-shadow: 0 8px 24px rgba(8, 58, 105, .045);
}
.wip-section-link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 40px;
  margin: 0;
  padding: 9px 14px;
  color: #45617f;
  background: transparent;
  border: 1px solid transparent;
  border-radius: 10px;
  font: 800 12px/1.3 'Segoe UI', Arial, sans-serif;
  letter-spacing: 0;
  white-space: nowrap;
}
.wip-section-link span { font-size: 16px; line-height: 1; }
.wip-section-link:hover { color: var(--blue); background: #edf6ff; border-color: #d5e8f8; }
.wip-section-link.is-active {
  color: #fff;
  background: linear-gradient(135deg, #0866b8, #073b75);
  border-color: transparent;
  box-shadow: 0 6px 16px rgba(0, 86, 166, .18);
}
.wip-view { scroll-margin-top: 0; animation: none; transform: none; }
.wip-view[hidden], .wip-section-panel[hidden] { display: none !important; }

/* KPI cards. */
.stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin: 0 0 20px; }
.stats.stats-two { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.stat, .panel {
  min-width: 0;
  background: rgba(255, 255, 255, .98);
  border: 1px solid var(--line);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
}
.stat {
  position: relative;
  overflow: hidden;
  padding: 20px 23px 19px;
}
.stat::before {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  left: 0;
  width: 3px;
  background: linear-gradient(180deg, #1688e8, #0056a6);
}
.stats-two .stat:first-child::before { background: linear-gradient(180deg, #20b87a, #13845b); }
.stat-label { color: #657d96; font: 700 12px/1.4 'Segoe UI', Arial, sans-serif; letter-spacing: .01em; }
.stat-value { margin: 9px 0 6px; color: #073b75; font: 700 clamp(27px, 2.5vw, 34px)/1.1 'Segoe UI', Arial, sans-serif; letter-spacing: -.035em; font-variant-numeric: tabular-nums; }
.hint { color: var(--muted); font: 400 12px/1.5 'Segoe UI', Arial, sans-serif; }

/* Shared cards, headings, forms and alerts. */
.panel { margin: 0 0 20px; overflow: hidden; }
.panel-head { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; padding: 20px 24px 12px; }
.panel-head h2 { margin: 0; color: #123b63; font: 700 19px/1.35 'Segoe UI', Arial, sans-serif; letter-spacing: -.025em; }
.panel-head p { margin: 5px 0 0; color: var(--muted); font: 400 12px/1.6 'Segoe UI', Arial, sans-serif; }
.panel-body { padding: 0 23px 20px; }
.notice { margin: 0 0 16px; padding: 11px 14px; color: #176b43; background: #eaf8f0; border: 1px solid #c7ebd6; border-radius: 11px; font-size: 12px; }
.notice.error { color: #a82f39; background: #fff0f0; border-color: #f0c9ce; }
.empty { display: flex; align-items: center; justify-content: center; min-height: 115px; padding: 28px 16px; color: #7d92a8; text-align: center; font-size: 13px; }
.btn, .room-export {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  min-height: 42px;
  padding: 10px 15px;
  color: #fff;
  background: linear-gradient(135deg, #0866b8, #073b75);
  border: 1px solid transparent;
  border-radius: 10px;
  box-shadow: 0 5px 14px rgba(0, 86, 166, .12);
  font: 700 13px/1.35 'Segoe UI', Arial, sans-serif;
  white-space: nowrap;
}
.btn:hover, .room-export:hover { filter: brightness(1.04); box-shadow: 0 7px 18px rgba(0, 86, 166, .17); }
.btn.secondary, .room-export { color: #15528b; background: #fff; border-color: #d5e5f4; box-shadow: none; }
.btn.danger { min-height: 32px; padding: 6px 10px; color: #b72f39; background: #fff1f1; border-color: #f1d1d4; box-shadow: none; font-size: 11px; }

/* Search for product and date. */
.search-product-panel { margin-top: 0; }
.product-search-form {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 158px auto auto;
  align-items: end;
  gap: 12px;
  padding: 14px;
  background: linear-gradient(135deg, #f6faff, #eff6fd);
  border: 1px solid #e0ebf6;
  border-radius: 14px;
}
.product-search-field {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
  min-height: 62px;
  padding: 9px 13px;
  background: #fff;
  border: 1px solid #dbe7f3;
  border-radius: 11px;
}
.product-search-icon { flex: 0 0 auto; color: #547694; font: 400 25px/1 'Segoe UI', Arial, sans-serif; }
.product-search-input-wrap { display: grid; flex: 1; gap: 3px; min-width: 0; }
.product-search-label { color: #24466b; font: 700 11px/1.35 'Segoe UI', Arial, sans-serif; }
.product-search-input-wrap input { width: 100%; min-width: 0; padding: 2px 0; color: #173b60; background: transparent; border: 0; border-radius: 0; outline: 0; font-size: 13px; }
.product-search-input-wrap input::placeholder { color: #7b8fa4; }
.product-search-input-wrap input:focus-visible { outline: 0; box-shadow: none; }
.product-search-date { display: grid; align-content: center; gap: 6px; min-width: 0; color: #647b92; font: 700 11px/1.35 'Segoe UI', Arial, sans-serif; }
.product-search-date input { width: 100%; min-width: 0; min-height: 42px; padding: 9px 10px; color: #173b60; background: #fff; border: 1px solid #dbe7f3; border-radius: 10px; font-size: 12px; }
.product-search-submit, .product-search-reset { align-self: end; min-height: 42px; }

/* Incoming material graph: same panel language as the UREA live graph. */
.wip-live-chart { padding: 0; overflow: hidden; background: #fff; border: 1px solid var(--line); border-radius: var(--radius); box-shadow: var(--shadow); }
.wip-chart-header { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 22px 26px 14px; border-bottom: 1px solid #edf3f9; }
.wip-chart-kicker { display: block; margin-bottom: 6px; color: var(--blue); font: 900 10px/1.4 'Segoe UI', Arial, sans-serif; letter-spacing: .17em; }
.wip-chart-heading h2 { margin: 5px 0 0; color: #173957; font: 700 clamp(18px, 2vw, 23px)/1.3 'Segoe UI', Arial, sans-serif; letter-spacing: -.03em; }
.wip-chart-heading p { margin: 0; color: var(--muted); font-size: 12px; line-height: 1.55; }
.wip-chart-actions { display: flex; align-items: center; justify-content: flex-end; gap: 8px; flex-wrap: wrap; }
.wip-auto-badge { display: inline-flex; align-items: center; gap: 7px; padding: 9px 12px; color: #18784e; background: #e8f8f0; border-radius: 999px; font: 800 10px/1.2 'Segoe UI', Arial, sans-serif; white-space: nowrap; }
.wip-auto-badge i, .wip-chart-footer > span:first-child i { display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: #25a66a; }
.wip-chart-icon-btn, .wip-chart-full-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 40px; border: 1px solid #c9dced; border-radius: 11px; background: #fff; color: #073b75; font: 700 13px/1.35 'Segoe UI', Arial, sans-serif; cursor: pointer; }
.wip-chart-icon-btn { width: 42px; padding: 9px; font-size: 19px; }
.wip-chart-full-btn { padding: 0 15px; color: #fff; background: #0056a6; border-color: #0056a6; }
.wip-chart-icon-btn:hover { background: #eff7ff; }
.wip-chart-full-btn:hover { filter: brightness(1.05); }
.wip-chart-stage { position: relative; display: flex; align-items: stretch; min-height: 390px; margin: 10px 22px 0; padding: 12px 18px; background: linear-gradient(180deg, #fbfdff, #fff); border: 1px solid #e8eff7; border-radius: 14px; }
.wip-chart-empty { display: flex; flex: 1; flex-direction: column; align-items: center; justify-content: center; gap: 8px; min-height: 350px; padding: 28px 20px; text-align: center; }
.wip-chart-empty strong { color: #3c5d7e; font: 700 14px/1.45 'Segoe UI', Arial, sans-serif; }
.wip-chart-empty span { color: #8aa0b6; font-size: 12px; }
.wip-chart-grid { display: flex; flex: 1; align-items: flex-end; gap: 12px; min-height: 350px; overflow-x: auto; padding: 20px 8px 7px; background: repeating-linear-gradient(to bottom, transparent 0, transparent 63px, #e4eef8 64px, #e4eef8 65px); }
.wip-chart-grid .bar-column { display: flex; flex: 1 0 48px; flex-direction: column; align-items: center; justify-content: flex-end; gap: 7px; min-width: 48px; min-height: 310px; }
.wip-chart-grid .bar { width: min(38px, 72%); max-width: none; min-height: 4px; border-radius: 7px 7px 2px 2px; background: linear-gradient(180deg, #4bb7fa 0%, #0875c5 100%); box-shadow: 0 4px 12px rgba(18, 120, 194, .12); }
.wip-chart-grid .bar-value { color: #315c80; font-size: 11px; font-weight: 700; font-variant-numeric: tabular-nums; }
.wip-chart-grid .bar-column small { color: #7189a0; font-size: 11px; }
.wip-chart-footer { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 16px; padding: 16px 26px 20px; color: #8196aa; border-top: 1px solid #edf3f9; font-size: 11px; line-height: 1.5; }
.wip-chart-footer > span:first-child { display: flex; align-items: center; gap: 7px; }
.wip-chart-footer > span:first-child i { background: #1684d0; }

/* Bar-stock room. */
#bar-stok .panel-body, #history .panel-body { padding: 20px 22px; }
.stock-search-wrap { display: flex; align-items: center; gap: 12px; min-width: 0; margin: 0 0 16px; padding: 14px 16px; border: 1px solid #dbe7f3; border-radius: 12px; background: #f7fbff; }
.stock-search-icon { flex: 0 0 auto; color: #547694; font-size: 24px; line-height: 1; }
.stock-search-field { display: grid; flex: 1; gap: 5px; min-width: 0; }
.stock-search-field label { color: #355c7d; font-size: 11px; font-weight: 800; }
.stock-search-wrap input { width: 100%; min-width: 0; min-height: 40px; padding: 9px 12px; color: #173b60; background: #fff; border: 1px solid #d6e4f2; border-radius: 10px; font-size: 13px; }
.stock-search-count { flex: 0 0 auto; padding: 8px 11px; color: #275f91; background: #e3effb; border-radius: 9px; font-size: 11px; font-weight: 800; white-space: nowrap; }
.stock-summary-strip { display: flex; flex-wrap: wrap; gap: 9px; margin: 0 0 18px; }
.stock-summary-strip > span { display: inline-flex; align-items: center; gap: 7px; padding: 8px 11px; color: #647b92; background: #fff; border: 1px solid #e0eaf3; border-radius: 10px; font-size: 11px; }
.stock-summary-strip b { color: #244665; font-weight: 800; }
.status-dot { display: inline-block; flex: 0 0 8px; width: 8px; height: 8px; border-radius: 50%; }
.red-dot { background: #df4851; }
.yellow-dot { background: #e9b832; }
.green-dot { background: #1c9a60; }
.stock-bars, .pic-bars { display: grid; gap: 10px; }
.stock-item { display: grid; gap: 9px; margin: 0; padding: 14px 16px; background: #fff; border: 1px solid #e4edf6; border-radius: 12px; }
.stock-item:hover { border-color: #b8d6f0; box-shadow: 0 5px 14px rgba(20, 63, 105, .045); }
.stock-label, .pic-meta { display: flex; align-items: center; justify-content: space-between; gap: 12px; font-size: 12px; }
.stock-label strong, .pic-meta strong { color: #244665; font-size: 12px; font-weight: 800; }
.stock-label span, .pic-meta span { color: var(--muted); font-size: 11px; font-variant-numeric: tabular-nums; }
.stock-track, .pic-track { height: 10px; overflow: hidden; background: #e9f0f7; border-radius: 999px; }
.stock-fill, .pic-fill { height: 100%; min-width: 3px; border-radius: 999px; }
.stock-fill.red { background: linear-gradient(90deg, #c8434c, #ef747b); }
.stock-fill.yellow { background: linear-gradient(90deg, #d8a21b, #f4cf67); }
.stock-fill.green { background: linear-gradient(90deg, #13834e, #48c58a); }
.pic-fill { background: linear-gradient(90deg, #1688e8, #55b4ff); }
.legend { display: flex; flex-wrap: wrap; gap: 12px 16px; margin-top: 15px; color: var(--muted); font-size: 11px; }
.legend span { display: inline-flex; align-items: center; }
.dot { display: inline-block; width: 8px; height: 8px; margin-right: 6px; border-radius: 50%; }

/* History room: summary, PIC activity, filters and table. */
.wip-room-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 22px 23px 8px; }
.wip-room-heading h2 { margin: 0 0 5px; color: #173a5d; font: 700 22px/1.3 'Segoe UI', Arial, sans-serif; letter-spacing: -.03em; }
.wip-room-heading p { margin: 0; color: #7188a2; font-size: 12px; line-height: 1.5; }
.wip-room-heading .room-export { flex: 0 0 auto; }
.history-summary-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 13px; margin: 12px 22px 20px; }
.history-summary-card { display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 11px; align-items: center; min-width: 0; padding: 16px; background: #fff; border: 1px solid #dbe7f3; border-radius: 14px; box-shadow: 0 5px 16px rgba(20, 63, 105, .035); }
.summary-icon { display: grid; grid-row: span 3; place-items: center; width: 40px; height: 40px; color: #1b65a6; background: #e8f2fc; border-radius: 12px; font-size: 20px; }
.history-summary-card:nth-child(2) .summary-icon { color: #158354; background: #e4f7ed; }
.history-summary-card:nth-child(3) .summary-icon { color: #9b6a12; background: #fff3dd; }
.summary-label { color: #71859b; font-size: 11px; font-weight: 700; }
.history-summary-card strong { color: #163a5d; font-size: 24px; line-height: 1.3; font-weight: 700; font-variant-numeric: tabular-nums; }
.history-summary-card small { color: #8a9aab; font-size: 10px; }
.history-pic-panel { margin: 0 22px 18px; background: #fbfdff; border: 1px solid #e4edf6; border-radius: 14px; box-shadow: none; }
.history-pic-panel > .panel-head { padding: 17px 18px 10px; }
.history-pic-panel .panel-body { padding: 0 18px 18px !important; }
.history-pic-panel .pic-row { display: grid; gap: 8px; margin: 0; padding: 12px 14px; background: #fff; border: 1px solid #e2edf6; border-radius: 11px; }
.history-pic-panel .pic-track { height: 8px; background: #edf2f8; }
.toolbar { display: flex; align-items: end; flex-wrap: wrap; gap: 10px; margin: 0; padding: 15px; background: #f7fbff; border: 1px solid #e0ebf6; border-radius: 13px; }
.field { display: grid; flex: 1 1 150px; gap: 6px; min-width: 140px; color: #5d7289; font-size: 11px; font-weight: 800; }
.field input, .field select { width: 100%; min-width: 0; min-height: 42px; padding: 9px 11px; color: #173b60; background: #fff; border: 1px solid #d7e3ef; border-radius: 10px; font-size: 12px; }
.field input:focus, .field select:focus, .product-search-date input:focus, .stock-search-wrap input:focus { outline: 0; border-color: #1688e8; box-shadow: 0 0 0 3px rgba(22, 136, 232, .1); }
.table-scroll { overflow: auto; margin-top: 18px; border-top: 1px solid #e6eef6; }
table { width: 100%; border-collapse: separate; border-spacing: 0; white-space: nowrap; }
th { padding: 13px 16px; color: #56718c; background: #f2f8fe; border-bottom: 1px solid #e1ebf5; text-align: left; font-size: 10px; font-weight: 850; text-transform: uppercase; letter-spacing: .025em; }
td { padding: 13px 16px; color: #3e5b77; border-bottom: 1px solid #edf2f7; font-size: 12px; }
td strong { color: #173b60; font-weight: 800; }
tbody tr:hover { background: #f8fbff; }
.product-link { color: var(--blue); font-weight: 800; }
.badge { display: inline-flex; align-items: center; padding: 5px 8px; color: #16834a; background: #e8f8ef; border-radius: 7px; font-size: 10px; font-weight: 850; }
.deleteForm { margin: 0; }
.table-scroll > .empty { min-height: 90px; }
.footer { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 24px; padding: 16px 0 8px; color: #8295a9; font: 400 11px/1.5 'Segoe UI', Arial, sans-serif; letter-spacing: 0; border-top: 1px solid #e8eff7; }

.wip-export-range { display:flex; align-items:flex-end; flex-wrap:wrap; justify-content:flex-end; gap:9px; }
.wip-export-date { display:grid; gap:4px; color:#5d7289; font-size:10px; font-weight:800; }
.wip-export-date input { min-height:36px; padding:6px 9px; border:1px solid #d5e5f4; border-radius:9px; background:#fff; color:#173b60; font-size:12px; }
.wip-export-range .room-export { min-height:36px; padding:8px 13px; }
.product-search-field select { width:100%; min-height:40px; padding:9px 34px 9px 12px; border:1px solid #d6e4f2; border-radius:10px; background:#fff; color:#173b60; font:500 14px/1.4 'Segoe UI', Arial, sans-serif; cursor:pointer; }
.history-chart-panel { margin:0 22px 18px; border:1px solid #e0ebf6; border-radius:14px; overflow:hidden; }
.history-chart-panel > .panel-head { padding:17px 18px 10px; }
.history-chart-panel .panel-body { padding:0 18px 18px; }
.history-chart-grid { display:flex; align-items:flex-end; gap:10px; min-height:220px; padding:18px 8px 8px; overflow-x:auto; border-bottom:1px solid #e4edf6; background:repeating-linear-gradient(to bottom,transparent 0,transparent 49px,#e8f0f8 50px,#e8f0f8 51px); }
.history-chart-column { display:flex; flex:1 0 42px; flex-direction:column; align-items:center; justify-content:flex-end; gap:6px; min-height:190px; }
.history-chart-bar { width:min(28px,75%); min-height:4px; border-radius:6px 6px 2px 2px; background:linear-gradient(180deg,#43b4fa,#075aa8); box-shadow:0 3px 9px #0875c51a; }
.history-chart-value { color:#315c80; font-size:10px; font-weight:700; font-variant-numeric:tabular-nums; white-space:nowrap; }
.history-chart-column small { color:#7189a0; font-size:10px; white-space:nowrap; }
.history-filter-body { padding-top:0 !important; padding-bottom:16px !important; }
@media (max-width: 760px) {
  .hero { min-height: 130px; border-radius: 12px; }
  .hero::after {
    width: 48%;
    background-position: center 40%;
    background-image:
      linear-gradient(90deg, #104b7e 0%, rgba(16,75,126,.72) 18%, rgba(16,75,126,.12) 66%, rgba(16,75,126,0) 100%),
      url("wip.jpeg");
  }
  .hero-copy-kompresi { max-width: 68%; padding: 14px 20px; }
  .hero-copy-kompresi h1 { font-size: clamp(28px, 5vw, 40px); }
}

@media(max-width:760px){ .history-chart-panel{margin:0 14px 14px}.wip-room-heading{align-items:flex-start;flex-direction:column}.wip-export-range{width:100%}.wip-export-date{flex:1 1 130px} }
@media(max-width:760px) { .wip-export-range { justify-content:flex-start; width:100%; } }

@media (max-width: 1100px) {
  .container { padding-right: 22px; padding-left: 22px; }
  .hero { min-height: 270px; }
  .hero-copy-kompresi { max-width: 55%; flex-basis: 55%; padding: 24px 26px 42px; }
}
@media (max-width: 950px) {
  .topbar.panasonic-nav { gap: 15px; }
  .topbar .panasonic-block { min-width: 235px; }
  .topbar .panasonic-logo { width: 205px; }
  .topbar .topbar-heading { padding-left: 15px; }
  .topbar .online-state { display: none; }
}
@media (max-width: 760px) {
  .topbar.panasonic-nav { min-height: 74px; padding: 11px 14px; gap: 10px; }
  .topbar .panasonic-block { flex: 1 1 175px; width: auto; min-width: 0; }
  .topbar .panasonic-logo { width: 175px; }
  .topbar .panasonic-caption { font-size: 7px; white-space: normal; }
  .topbar .topbar-heading { display: none; }
  .topbar .clock-block { flex: 0 0 auto; min-width: 75px; padding-left: 10px; }
  .topbar .clock-time { font-size: 14px; letter-spacing: .3px; }
  .topbar .clock-date { font-size: 8px; white-space: normal; }
  .container { padding: 0 14px 32px; }
  .hero { min-height: 235px; margin: 16px 0; border-radius: 18px; }
  .hero-copy-kompresi { flex-basis: 100%; max-width: 100%; padding: 22px 18px 70px; }
  .hero-copy-kompresi h1 { font-size: 29px; }
  .hero-copy-kompresi p { max-width: 260px; font-size: 11px; }
  .wip-section-nav { gap: 5px; padding: 6px; margin-bottom: 16px; }
  .wip-section-link { flex: 0 0 auto; min-height: 38px; padding: 8px 11px; font-size: 12px; }
  .wip-section-link span { font-size: 14px; }
  .stats.stats-two { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
  .stat { padding: 16px 15px 15px; }
  .stat-value { font-size: 25px; }
  .panel-head { padding: 17px 17px 10px; }
  .panel-body { padding: 0 17px 17px; }
  .product-search-form { grid-template-columns: minmax(0, 1fr) 145px; gap: 10px; padding: 11px; }
  .product-search-field { grid-column: 1 / -1; }
  .product-search-submit, .product-search-reset { width: 100%; }
  .wip-chart-header { flex-direction: column; padding: 17px; }
  .wip-chart-actions { justify-content: flex-start; }
  .wip-chart-stage { min-height: 320px; margin: 9px 10px 0; padding: 10px 12px; }
  .wip-chart-empty, .wip-chart-grid { min-height: 280px; }
  .wip-chart-footer { align-items: flex-start; padding: 11px 15px; }
  #bar-stok .panel-body, #history .panel-body { padding: 16px; }
  .history-summary-grid { grid-template-columns: 1fr; gap: 9px; margin: 10px 16px 16px; }
  .history-pic-panel { margin: 0 16px 16px; }
  .wip-room-heading { align-items: flex-start; flex-direction: column; padding: 18px 17px 8px; }
  .toolbar { padding: 11px; }
  .field { flex-basis: 100%; }
  .toolbar .btn, .toolbar .btn.secondary { flex: 1; }
  th, td { padding: 11px 12px; }
  .footer { margin-top: 18px; font-size: 9px; }
}
@media (max-width: 460px) {
  .topbar .panasonic-logo { width: min(155px, 100%); }
  .topbar .panasonic-caption { max-width: 170px; font-size: 6.5px; }
  .topbar .clock-block { flex-basis: auto; min-width: 75px; padding-left: 8px; }
  .topbar .clock-time { font-size: 13px; }
  .stats.stats-two { grid-template-columns: 1fr; }
  .product-search-form { grid-template-columns: 1fr; }
  .product-search-field { grid-column: auto; }
  .product-search-date { width: 100%; }
  .product-search-submit, .product-search-reset { width: 100%; }
  .stock-search-wrap { align-items: flex-start; flex-wrap: wrap; padding: 12px; }
  .stock-search-field { flex-basis: calc(100% - 40px); }
  .stock-search-count { margin-left: 36px; }
  .stock-summary-strip > span { flex: 1 1 100%; }
  .wip-chart-footer { flex-direction: column; gap: 5px; }
}
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; }
}


/* WIP refinement — compact KOMPRESI-style horizontal rows, simple opening layout */
#bar-stok .panel-body { padding: 16px 20px 20px; }
#bar-stok .stock-search-wrap { margin-bottom: 12px; padding: 9px 12px; }
#bar-stok .stock-search-wrap input { min-height: 35px; }
#bar-stok .stock-bars { display: flex; flex-direction: column; gap: 5px; }
#bar-stok .stock-item {
  display: grid; grid-template-columns: minmax(135px, 230px) minmax(60px, 1fr) 105px;
  align-items: center; gap: 14px; min-height: 38px; margin: 0;
  padding: 7px 13px; border: 1px solid #e0e9f3; border-radius: 9px;
  background: #fff; box-shadow: none;
}
#bar-stok .stock-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #173c61; font-size: 12px; font-weight: 750; }
#bar-stok .stock-track { display: block; height: 7px; width: 100%; border-radius: 999px; background: #edf3f9; overflow: hidden; }
#bar-stok .stock-fill { display: block; height: 100%; min-width: 0; border-radius: 999px; }
#bar-stok .stock-quantity { text-align: right; white-space: nowrap; font-size: 13px; font-weight: 750; color: #173c61; font-variant-numeric: tabular-nums; }
#bar-stok .stock-quantity small { color: #71869e; font-size: 10px; font-weight: 500; }
.wip-view .stats { gap: 10px; margin-bottom: 14px; }
.wip-view .stat { padding: 13px 18px; }
.wip-view .stat-value { margin: 5px 0 0; font-size: 28px; }
.wip-view .search-product-panel { margin-bottom: 14px; }
.wip-view .search-product-panel .panel-head { padding-bottom: 6px; }
.wip-view .search-product-panel .panel-body { padding-bottom: 14px; }
.wip-chart-header { padding: 16px 22px 12px; }
@media(max-width:620px) {
  #bar-stok .panel-body { padding: 12px; }
  #bar-stok .stock-item { grid-template-columns: minmax(92px, 36%) minmax(35px, 1fr) 79px; gap: 8px; padding: 7px 9px; }
  #bar-stok .stock-name { font-size: 10px; }
  #bar-stok .stock-quantity { font-size: 11px; }
}

/* WIP 2026 - polished, consistent compact dashboard */
:root { --radius: 16px; --shadow: 0 7px 24px rgba(18, 66, 115, .045); }
.wip-section-nav { border-radius: 13px; box-shadow: 0 3px 16px rgba(15, 64, 112, .035); }
.wip-section-link { border-radius: 9px; }
.wip-view .stat, .wip-view .panel, .wip-section-panel { border-radius: 16px; box-shadow: 0 6px 22px rgba(13, 58, 102, .055); }
.wip-view .stat { border: 1px solid #dce8f4; }
.wip-view .stat::before { width: 4px; }
.wip-view .stat-label { font-size: 11px; }
.wip-view .hint { font-size: 10px; }
#bar-stok .panel-body { padding: 20px 22px 24px; }
#bar-stok .stock-search-wrap { background: #f8fbff; border-radius: 11px; padding: 9px 12px; margin-bottom: 16px; }
#bar-stok .stock-bars { gap: 6px; }
#bar-stok .stock-item {
  grid-template-columns: minmax(145px, 245px) minmax(80px, 1fr) 116px;
  min-height: 42px; padding: 8px 14px; border-radius: 10px;
  border: 1px solid #e1eaf4; background: linear-gradient(110deg, #fff, #fbfdff);
}
#bar-stok .stock-item:hover { background: #f2f8ff; border-color: #a9cdec; box-shadow: 0 3px 9px rgba(12,60,109,.05); }
#bar-stok .stock-track { height: 7px; background: #e9f0f7; }
#bar-stok .stock-name { font-size: 12px; font-weight: 750; }
#bar-stok .stock-quantity { font-size: 13px; }
#bar-stok .stock-quantity small { font-size: 10px; }
@media (max-width: 620px) {
  #bar-stok .panel-body { padding: 12px; }
  #bar-stok .stock-item { grid-template-columns: minmax(96px, 37%) minmax(38px,1fr) 70px; gap: 8px; padding: 8px 9px; }
  #bar-stok .stock-name { font-size: 10px; }
  #bar-stok .stock-quantity { font-size: 11px; }
}
/* Small non-blocking connection notification; bars stay visible below it. */
.wip-db-warning { margin: 0 0 14px; padding: 10px 15px; border: 1px solid #f2dcb3;
  background: #fffaf0; border-radius: 12px; color: #8b6319; font-size: 12px; }

.stock-product-label { display:flex; align-items:center; gap:8px; min-width:0; }
.wip-status-dot { display:inline-block; flex:0 0 9px; width:9px; height:9px; border-radius:50%; box-shadow:0 0 0 3px rgba(220,72,81,.10); }
.wip-status-dot.red { background:#df4851; box-shadow:0 0 0 3px rgba(220,72,81,.12); }
.wip-status-dot.yellow { background:#e9b832; box-shadow:0 0 0 3px rgba(233,184,50,.14); }
.wip-status-dot.green { background:#1c9a60; box-shadow:0 0 0 3px rgba(28,154,96,.12); }
.wip-planning-head { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; flex-wrap:wrap; padding:22px 23px 12px; }
.wip-planning-head h2 { margin:0 0 5px; color:#173a5d; font:700 22px/1.3 'Segoe UI',Arial,sans-serif; letter-spacing:-.03em; }
.wip-planning-head p { margin:0; color:#7188a2; font-size:12px; }
.wip-planning-controls { display:flex; align-items:end; gap:10px; flex-wrap:wrap; padding:0 23px 16px; }
.wip-planning-controls label { display:grid; gap:5px; color:#647b92; font-size:11px; font-weight:800; }
.wip-planning-controls input[type=date] { min-height:40px; padding:8px 10px; border:1px solid #d6e4f2; border-radius:9px; color:#173b60; background:#fff; font:inherit; }
.wip-planning-legend { display:flex; gap:10px 16px; flex-wrap:wrap; margin:0 23px 16px; color:#617991; font-size:11px; }
.wip-planning-legend span { display:inline-flex; align-items:center; gap:7px; }
.wip-planning-table-wrap { overflow-x:auto; padding:0 22px 22px; }
.wip-planning-table { width:100%; min-width:850px; border-collapse:collapse; }
.wip-planning-table th,.wip-planning-table td { padding:11px 12px; border-bottom:1px solid #e8eff6; vertical-align:middle; }
.wip-planning-table th { color:#71869e; background:#f8fbfe; font-size:11px; text-transform:uppercase; letter-spacing:.04em; }
.wip-planning-table td { font-size:12px; }
.wip-planning-table input[type=number] { width:100%; min-width:100px; max-width:150px; min-height:37px; padding:7px 9px; border:1px solid #d0e1ee; border-radius:8px; background:#fff; color:#173b60; font:700 12px/1.3 'Segoe UI',Arial,sans-serif; }
.wip-planning-table .btn { min-height:35px; padding:7px 11px; font-size:11px; }
.wip-planning-qty { font-weight:850; font-variant-numeric:tabular-nums; white-space:nowrap; }
.wip-planning-status { display:inline-flex; align-items:center; gap:7px; padding:5px 8px; border-radius:8px; font-size:10px; font-weight:850; white-space:nowrap; }
.wip-planning-status.red { color:#ad3039; background:#fff0f1; }
.wip-planning-status.yellow { color:#8c690b; background:#fff7dd; }
.wip-planning-status.green { color:#16764c; background:#e8f8ef; }
.wip-db-warning strong { font-weight: 800; }

/* Static, offline Trend Chart. Data is rendered by PHP as inline SVG. */
.wip-chart-stage {
  display: block;
  min-height: 0;
  margin: 10px 22px 0;
  padding: 14px 16px;
  overflow: hidden;
  background: #fbfdff;
}
.wip-trend-scroll { width: 100%; overflow-x: auto; overflow-y: hidden; }
.wip-trend-svg { display: block; width: 100%; min-width: 920px; height: auto; overflow: visible; }
.trend-grid-line { stroke: #e3edf7; stroke-width: 1; }
.trend-axis-line { stroke: #b9cde0; stroke-width: 1.2; }
.trend-axis-label { fill: #7890a8; font: 11px 'Segoe UI', Arial, sans-serif; }
.trend-category-label { fill: #5c7690; font: 11px 'Segoe UI', Arial, sans-serif; }
.trend-value-label { fill: #254f75; font: 700 11px 'Segoe UI', Arial, sans-serif; }
.trend-area { fill: #1688e8; fill-opacity: .10; stroke: none; }
.trend-line { fill: none; stroke: #0879d6; stroke-width: 2.8; stroke-linecap: round; stroke-linejoin: round; }
.trend-point { fill: #fff; stroke: #0879d6; stroke-width: 2; }
.wip-chart-stage .wip-chart-empty { min-height: 300px; }
.hero-copy-kompresi { flex: 1 1 100%; max-width: 100%; }
.hero { cursor: default; }
.hero:hover, .hero:active { box-shadow: 0 20px 55px rgba(6, 60, 115, .17); }
.wip-chart-kicker { letter-spacing: .12em; }
.wip-chart-actions .wip-auto-badge { background: #eef5fb; color: #315b7e; }
.wip-chart-actions .wip-auto-badge i { background: #1684d0; }
@media (max-width: 760px) {
  .wip-chart-stage { margin: 9px 10px 0; padding: 10px; }
  .wip-trend-svg { min-width: 820px; }
}
/* Disable all motion effects throughout this room. */
*, *::before, *::after {
  animation: none !important;
  scroll-behavior: auto !important;
}



/* PANASONIC SHARED DESIGN SYSTEM — MATCH INDEX / UREA / SUMMARY / COMPRESSION */
html, body, button, input, select, textarea, table {
  font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
body {
  color: #122b46 !important;
  background: linear-gradient(135deg, #fff 0%, #f5faff 54%, #eaf4ff 100%) !important;
}
.topbar.panasonic-nav {
  position: relative !important;
  top: auto !important;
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
  border-radius: 0 !important;
  box-shadow: 0 5px 24px rgba(12,65,115,.045) !important;
  backdrop-filter: none !important;
}
.topbar.panasonic-nav::after {
  content: "" !important;
  position: absolute !important;
  z-index: -1 !important;
  left: 0 !important;
  right: 0 !important;
  bottom: -1px !important;
  height: 1px !important;
  background: linear-gradient(90deg, transparent, rgba(22,136,232,.32) 18%, rgba(22,136,232,.08) 50%, rgba(22,136,232,.32) 82%, transparent) !important;
}
.topbar .panasonic-block {
  display: flex !important;
  align-items: center !important;
  flex: 0 0 210px !important;
  min-width: 210px !important;
  gap: 9px !important;
  margin: 0 !important;
  padding: 0 !important;
  border: 0 !important;
  background: transparent !important;
  box-shadow: none !important;
  text-decoration: none !important;
}
.topbar .panasonic-block > span { display: block !important; width: auto !important; }
.topbar .panasonic-logo {
  display: block !important;
  width: 168px !important;
  max-width: 100% !important;
  height: auto !important;
  max-height: none !important;
  object-fit: contain !important;
}
.topbar .panasonic-caption {
  display: block !important;
  margin: 3px 0 0 !important;
  color: #7890a8 !important;
  font: 700 7px/1.3 Inter, "Segoe UI", Arial, sans-serif !important;
  letter-spacing: .13px !important;
  white-space: nowrap !important;
}
.topbar .topbar-heading {
  display: flex !important;
  align-items: center !important;
  flex: 0 1 auto !important;
  margin: 0 !important;
  padding: 0 0 0 20px !important;
  border: 0 !important;
  border-left: 1px solid #d9e5f0 !important;
  background: transparent !important;
}
.topbar .topbar-heading strong {
  color: #193956 !important;
  font: 700 12px/1.3 Inter, "Segoe UI", Arial, sans-serif !important;
  letter-spacing: .15px !important;
  white-space: nowrap !important;
}
.topbar .topbar-space { flex: 1 1 auto !important; min-width: 12px !important; }
.topbar .online-state {
  display: inline-flex !important;
  flex: 0 0 auto !important;
  align-items: center !important;
  gap: 8px !important;
  margin: 0 0 0 4px !important;
  padding: 8px 11px !important;
  color: #56748f !important;
  background: #f8fbff !important;
  border: 1px solid #d9e7f4 !important;
  border-radius: 8px !important;
  font: 800 8px/1.2 Inter, "Segoe UI", Arial, sans-serif !important;
  letter-spacing: .6px !important;
  white-space: nowrap !important;
}
.topbar .online-dot { flex: 0 0 6px !important; width: 6px !important; height: 6px !important; }
.topbar .clock-block {
  display: flex !important;
  flex: 0 0 auto !important;
  flex-direction: column !important;
  justify-content: center !important;
  min-width: 100px !important;
  margin: 0 !important;
  padding: 0 0 0 16px !important;
  border: 0 !important;
  border-left: 1px solid #d9e5f0 !important;
  text-align: right !important;
}
.topbar .clock-time {
  display: block !important;
  margin: 0 !important;
  color: #173a5b !important;
  font: 700 17px/1.2 Inter, "Segoe UI", Arial, sans-serif !important;
  letter-spacing: .5px !important;
}
.topbar .clock-date {
  display: block !important;
  margin: 3px 0 0 !important;
  color: #8194a8 !important;
  font: 400 9px/1.25 Inter, "Segoe UI", Arial, sans-serif !important;
  white-space: nowrap !important;
}
.container { max-width: 1900px !important; padding: 18px 30px 42px !important; }
.hero {
  display: flex !important;
  flex-direction: column !important;
  align-items: flex-start !important;
  justify-content: center !important;
  min-height: 110px !important;
  height: 110px !important;
  margin: 0 0 12px !important;
  padding: 14px 26px !important;
  border-radius: 10px !important;
  background: linear-gradient(112deg, #07569b 0%, #103f6b 58%, #172b40 100%) !important;
  box-shadow: 0 7px 18px rgba(10,45,78,.10) !important;
  cursor: default !important;
}
.hero::before {
  background: repeating-linear-gradient(120deg, transparent 0 25px, #ffffff07 25px 26px) !important;
}
.hero-copy-kompresi { flex: 1 1 100% !important; max-width: 100% !important; padding: 0 !important; text-shadow: none !important; }
.hero-copy-kompresi .eyebrow {
  margin: 0 0 7px !important;
  color: #b9dcff !important;
  font: 800 8px/1.2 Inter, "Segoe UI", Arial, sans-serif !important;
  letter-spacing: 1.4px !important;
}
.hero-copy-kompresi .eyebrow::before { display: none !important; }
.hero-copy-kompresi h1 {
  margin: 0 !important;
  color: #fff !important;
  font: 750 clamp(24px, 2.4vw, 34px)/1.05 Inter, "Segoe UI", Arial, sans-serif !important;
  letter-spacing: -.9px !important;
}
.hero-copy-kompresi p {
  max-width: 100% !important;
  margin: 3px 0 0 !important;
  color: #d8eaff !important;
  font: 400 9px/1.3 Inter, "Segoe UI", Arial, sans-serif !important;
}
.wip-back-row {
  display: flex !important;
  visibility: visible !important;
  position: relative !important;
  z-index: 20 !important;
  justify-content: flex-start !important;
  align-items: center !important;
  margin: 0 0 14px !important;
  min-height: 36px !important;
}
.wip-back-button {
  display: inline-flex !important;
  visibility: visible !important;
  align-items: center !important;
  gap: 8px !important;
  padding: 9px 13px !important;
  border: 1px solid #d7e0e6 !important;
  border-radius: 4px !important;
  background: #fff !important;
  color: #425d72 !important;
  font: 800 9px/normal Inter, "Segoe UI", Arial, sans-serif !important;
  letter-spacing: .55px !important;
  text-decoration: none !important;
  box-shadow: none !important;
  transition: .18s ease !important;
}
.wip-back-button:hover { border-color: #9bb6cc !important; color: #0041c0 !important; background: #fafdff !important; }
@media (max-width: 950px) {
  .topbar.panasonic-nav { gap: 12px !important; }
  .topbar .panasonic-block { flex-basis: 190px !important; min-width: 190px !important; }
  .topbar .panasonic-logo { width: 155px !important; }
}
@media (max-width: 700px) {
  .topbar.panasonic-nav { min-height: 54px !important; height: auto !important; flex-wrap: nowrap !important; gap: 10px !important; padding: 8px 13px !important; }
  .topbar .panasonic-block { min-width: 0 !important; flex: 1 1 180px !important; }
  .topbar .panasonic-logo { width: 145px !important; }
  .topbar .panasonic-caption { font-size: 6px !important; white-space: nowrap !important; }
  .topbar .topbar-heading, .topbar .online-state { display: none !important; }
  .topbar .clock-block { flex: 0 0 82px !important; min-width: 82px !important; margin-left: auto !important; padding-left: 10px !important; }
  .topbar .clock-time { font-size: 13px !important; }
  .topbar .clock-date { font-size: 7px !important; }
  .container { padding: 14px 12px 24px !important; }
  .hero { min-height: 95px !important; height: 95px !important; padding: 12px 18px !important; border-radius: 8px !important; }
  .hero-copy-kompresi h1 { font-size: clamp(22px, 5vw, 30px) !important; }
  .hero-copy-kompresi p { font-size: 8px !important; }
  .wip-back-row { margin-bottom: 12px !important; }
}


/* ============================================================
   CHART UPGRADE (WIP): smooth trend curve, shift bands, hover readout,
   summary strip, safety-stock ticks. Header and hero are untouched.
============================================================ */
.wipc-wrap { position: relative; outline-offset: 3px; }
.wipc-svg { display: block; max-width: none; cursor: crosshair; touch-action: pan-y; }
.wipc-svg text { font-family: 'Segoe UI', Arial, sans-serif; }
.wipc-grid { stroke: #e3edf7; stroke-width: 1; }
.wipc-axis { stroke: #b9cde0; stroke-width: 1.2; }
.wipc-sep { stroke: #cbd9e7; stroke-width: 1; stroke-dasharray: 3 4; }
.wipc-ylab { fill: #7890a8; font-size: 11px; }
.wipc-xlab { fill: #5c7690; font-size: 11px; }
.wipc-band { fill: #8aa0b6; font-size: 9px; font-weight: 800; letter-spacing: .1em; }
.wipc-line { fill: none; stroke: #0b73cc; stroke-width: 2.6; stroke-linecap: round; stroke-linejoin: round; }
.wipc-dot { fill: #fff; stroke: #0b73cc; stroke-width: 1.8; }
.wipc-end { fill: #0b73cc; stroke: #fff; stroke-width: 2.5; }
.wipc-hover { fill: #0b73cc; stroke: #fff; stroke-width: 2.5; pointer-events: none; }
.wipc-val { fill: #173b60; font-size: 11px; font-weight: 700; }
.wipc-guide { stroke: #51697f; stroke-width: 1; pointer-events: none; }

.wipc-tip {
  position: absolute; z-index: 5; pointer-events: none;
  min-width: 190px; max-width: 270px; padding: 10px 12px;
  color: #fff; background: #112d4b; border-radius: 9px;
  box-shadow: 0 10px 28px rgba(0, 0, 0, .25);
  font-size: 12px; line-height: 1.5; font-variant-numeric: tabular-nums;
}
.wipc-tip[hidden] { display: none; }

.wipc-material-legend{display:flex;flex-wrap:wrap;gap:8px 10px;width:100%;padding:12px 2px 2px}
.wipc-material-legend span{display:inline-flex;align-items:center;gap:7px;padding:6px 9px;border:1px solid #dce8f3;border-radius:8px;background:#f8fbff;color:#355571;font-size:11px;line-height:1.3}
.wipc-material-legend i{display:inline-block;width:22px;height:4px;border-radius:5px;flex:none}
.wipc-material-legend b{font-weight:650}
.wipc-wrap{position:relative;display:block;width:100%;overflow-x:auto}
.wipc-wrap .wipc-svg{display:block;max-width:none}

.wipc-th { margin-bottom: 6px; font-weight: 700; }
.wipc-row { display: flex; justify-content: space-between; gap: 14px; padding: 1px 0; }
.wipc-row .n { opacity: .8; }
.wipc-row .v { font-weight: 700; white-space: nowrap; }
.wipc-row.strong { margin-bottom: 4px; padding-bottom: 5px; border-bottom: 1px solid rgba(255, 255, 255, .2); }

.wipc-summary {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(280px, 1.5fr);
  gap: 1px; margin: 14px 22px 18px;
  border: 1px solid #e3ecf5; border-radius: 12px; background: #e3ecf5; overflow: hidden;
}
.wipc-summary[hidden], .wipc-cell[hidden] { display: none !important; }
.wipc-cell { min-width: 0; padding: 14px 16px; background: #fff; }
.wipc-k { margin-bottom: 6px; color: #71869e; font-size: 10px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
.wipc-hero, .wipc-big { color: #173957; font-weight: 700; line-height: 1.1; letter-spacing: -.03em; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
.wipc-hero { font-size: 30px; }
.wipc-big { font-size: 26px; }
.wipc-sub { margin-top: 4px; color: #71869e; font-size: 12px; }
.wipc-shift + .wipc-shift { margin-top: 10px; }
.wipc-shift-top { display: flex; justify-content: space-between; gap: 10px; color: #355571; font-size: 12px; }
.wipc-shift-top small { margin-left: 6px; color: #8095aa; font-size: 11px; }
.wipc-shift-top b { color: #173957; font-variant-numeric: tabular-nums; text-align: right; }
.wipc-bar { height: 6px; margin-top: 5px; border-radius: 4px; background: #e6edf4; overflow: hidden; }
.wipc-bar span { display: block; height: 100%; border-radius: 4px; background: #0b73cc; }

.wip-live-chart:fullscreen { display: flex; flex-direction: column; overflow: auto; border-radius: 0; }
.wip-live-chart:fullscreen .wip-chart-stage { flex: 1 1 auto; margin: 10px 30px 0; }
.wip-live-chart:fullscreen .wipc-summary { margin: 14px 30px 22px; }

@media (max-width: 1000px) {
  .wipc-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  #wips-shift-cell { grid-column: 1 / -1; }
}
@media (max-width: 760px) {
  .wipc-summary { margin: 10px 10px 14px; }
  .wipc-hero { font-size: 24px; }
  .wipc-big { font-size: 22px; }
}

/* Safety-stock ticks on the stock bars */
#bar-stok .stock-track { position: relative; overflow: visible; }
.stock-mark { position: absolute; top: -4px; bottom: -4px; width: 2px; margin-left: -1px; border-radius: 1px; pointer-events: none; }
.stock-mark.min { background: #9fb4c8; }
.stock-mark.max { background: #35597d; }
.stock-key { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 16px; margin: 0 0 10px; color: #6f849a; font-size: 11px; }
.stock-key span { display: inline-flex; align-items: center; gap: 7px; }
.stock-key i { display: inline-block; width: 2px; height: 13px; border-radius: 1px; }
.stock-key i.min { background: #9fb4c8; }
.stock-key i.max { background: #35597d; }

/* ==========================================================
   WIP DASHBOARD — refined visual pass
   Focus: connection notice, KPI cards and Material Search
   ========================================================== */
#wip-dashboard-view {
  --wip-ink: #17324d;
  --wip-muted: #71849a;
  --wip-border: #e3eaf2;
  --wip-blue: #1768ad;
}
#wip-dashboard-view .stats {
  gap: 16px;
  margin: 0 0 18px;
}
#wip-dashboard-view .stat {
  min-height: 100px;
  padding: 17px 22px 16px;
  border: 1px solid #e4ebf3;
  border-radius: 15px;
  background: #fff;
  box-shadow: 0 3px 12px rgba(24, 55, 87, .035);
  transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
}
#wip-dashboard-view .stat:hover {
  border-color: #d3e2f0;
  box-shadow: 0 7px 20px rgba(24, 55, 87, .06);
  transform: translateY(-1px);
}
#wip-dashboard-view .stat::before {
  top: 17px;
  bottom: 17px;
  left: 0;
  width: 3px;
  border-radius: 0 4px 4px 0;
  background: #2b8bca;
}
#wip-dashboard-view .stats-two .stat:first-child::before {
  background: #259a70;
}
#wip-dashboard-view .stat-label {
  color: #71849a;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: .01em;
}
#wip-dashboard-view .stat-value {
  margin: 7px 0 0;
  color: #173d62;
  font-size: clamp(28px, 2.2vw, 34px);
  font-weight: 700;
  line-height: 1.12;
  letter-spacing: -.04em;
}
.wip-db-warning {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0 0 16px;
  padding: 12px 16px;
  color: #80602a;
  background: #fffaf2;
  border: 1px solid #f1e2c8;
  border-radius: 12px;
  box-shadow: 0 2px 8px rgba(104, 78, 28, .025);
  font-size: 12px;
  line-height: 1.55;
}
.wip-db-warning::before {
  content: "";
  flex: 0 0 7px;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #d5a34c;
  box-shadow: 0 0 0 4px rgba(213, 163, 76, .12);
}
.wip-db-warning strong {
  color: #74521b;
  font-weight: 700;
}
#wip-dashboard-view .search-product-panel {
  margin: 0 0 17px;
  border: 1px solid #e3eaf2;
  border-radius: 16px;
  box-shadow: 0 3px 14px rgba(24, 55, 87, .035);
  overflow: hidden;
}
#wip-dashboard-view .search-product-panel .panel-head {
  padding: 19px 23px 12px;
}
#wip-dashboard-view .search-product-panel .panel-head h2 {
  color: #183b5d;
  font-size: 19px;
  font-weight: 700;
  letter-spacing: -.025em;
}
#wip-dashboard-view .search-product-panel .panel-body {
  padding: 0 22px 19px;
}
#wip-dashboard-view .product-search-form {
  display: grid;
  grid-template-columns: minmax(240px, 1fr) minmax(160px, 190px) auto auto;
  align-items: end;
  gap: 12px;
  padding: 15px;
  background: #f8fafc;
  border: 1px solid #edf1f5;
  border-radius: 13px;
}
#wip-dashboard-view .product-search-field {
  min-height: 58px;
  gap: 13px;
  padding: 8px 14px;
  background: #fff;
  border: 1px solid #dce5ee;
  border-radius: 10px;
  transition: border-color .18s ease, box-shadow .18s ease;
}
#wip-dashboard-view .product-search-field:focus-within,
#wip-dashboard-view .product-search-date input:focus-visible {
  border-color: #8db9df;
  box-shadow: 0 0 0 3px rgba(35, 119, 185, .09);
  outline: 0;
}
#wip-dashboard-view .product-search-icon {
  position: relative;
  display: inline-block;
  flex: 0 0 17px;
  width: 17px;
  height: 17px;
  overflow: hidden;
  color: transparent;
  font-size: 0;
}
#wip-dashboard-view .product-search-icon::before {
  content: "";
  position: absolute;
  top: 1px;
  left: 1px;
  width: 9px;
  height: 9px;
  border: 1.7px solid #66829b;
  border-radius: 50%;
}
#wip-dashboard-view .product-search-icon::after {
  content: "";
  position: absolute;
  top: 11px;
  left: 11px;
  width: 6px;
  height: 1.7px;
  border-radius: 2px;
  background: #66829b;
  transform: rotate(45deg);
  transform-origin: left center;
}
#wip-dashboard-view .product-search-input-wrap {
  gap: 4px;
}
#wip-dashboard-view .product-search-label,
#wip-dashboard-view .product-search-date > span {
  color: #657b90;
  font-size: 11px;
  font-weight: 650;
  letter-spacing: .01em;
}
#wip-dashboard-view .product-search-input-wrap select {
  width: 100%;
  min-width: 0;
  min-height: 25px;
  padding: 1px 24px 1px 0;
  color: #1b3d5d;
  background-color: transparent;
  border: 0;
  border-radius: 0;
  outline: 0;
  box-shadow: none;
  font: 500 13px/1.4 'Segoe UI', Arial, sans-serif;
}
#wip-dashboard-view .product-search-date {
  gap: 5px;
}
#wip-dashboard-view .product-search-date input {
  min-height: 58px;
  padding: 9px 12px;
  color: #1b3d5d;
  background: #fff;
  border: 1px solid #dce5ee;
  border-radius: 10px;
  font: 500 13px/1.4 'Segoe UI', Arial, sans-serif;
  transition: border-color .18s ease, box-shadow .18s ease;
}
#wip-dashboard-view .product-search-submit,
#wip-dashboard-view .product-search-reset {
  min-height: 44px;
  align-self: end;
  padding: 10px 20px;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 650;
  box-shadow: none;
}
#wip-dashboard-view .product-search-submit {
  background: #1768ad;
  border-color: #1768ad;
}
#wip-dashboard-view .product-search-submit:hover {
  background: #125b99;
  border-color: #125b99;
  box-shadow: 0 4px 10px rgba(23, 104, 173, .15);
}
#wip-dashboard-view .product-search-reset {
  color: #526b82;
  background: #fff;
  border-color: #dce5ee;
}
@media (max-width: 760px) {
  #wip-dashboard-view .product-search-form {
    grid-template-columns: minmax(0, 1fr) minmax(145px, .55fr);
  }
  #wip-dashboard-view .product-search-field {
    grid-column: 1 / -1;
  }
  #wip-dashboard-view .product-search-submit,
  #wip-dashboard-view .product-search-reset {
    width: 100%;
  }
}
@media (max-width: 520px) {
  #wip-dashboard-view .stats.stats-two {
    grid-template-columns: 1fr;
    gap: 10px;
  }
  #wip-dashboard-view .stat {
    min-height: 88px;
    padding: 15px 18px;
  }
  #wip-dashboard-view .search-product-panel .panel-head {
    padding: 17px 16px 10px;
  }
  #wip-dashboard-view .search-product-panel .panel-body {
    padding: 0 13px 14px;
  }
  #wip-dashboard-view .product-search-form {
    grid-template-columns: 1fr;
    gap: 10px;
    padding: 11px;
  }
  #wip-dashboard-view .product-search-field {
    grid-column: auto;
  }
  #wip-dashboard-view .product-search-date input {
    min-height: 48px;
  }
  #wip-dashboard-view .product-search-submit,
  #wip-dashboard-view .product-search-reset {
    width: 100%;
  }
  .wip-db-warning {
    align-items: flex-start;
    padding: 11px 13px;
    font-size: 11px;
  }
}


/* WIP dashboard visual correction — compact, balanced and restrained */
#wip-dashboard-view {
  --wip-ink: #203b56;
  --wip-muted: #718196;
  --wip-line: #e4eaf0;
  --wip-blue: #236da8;
}
#wip-dashboard-view .stats.stats-two {
  gap: 14px;
  margin: 0 0 16px;
}
#wip-dashboard-view .stat {
  display: flex;
  flex-direction: column;
  justify-content: center;
  min-height: 94px;
  padding: 15px 22px 14px 24px;
  border: 1px solid var(--wip-line);
  border-radius: 13px;
  background: #fff;
  box-shadow: 0 2px 8px rgba(25, 48, 72, .025);
}
#wip-dashboard-view .stat::before {
  top: 17px;
  bottom: 17px;
  left: 0;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: #4b91c5;
}
#wip-dashboard-view .stats-two .stat:first-child::before {
  background: #29936e;
}
#wip-dashboard-view .stat-label {
  color: var(--wip-muted);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: .015em;
}
#wip-dashboard-view .stat-value {
  margin: 5px 0 0;
  color: var(--wip-ink);
  font-size: 29px;
  font-weight: 650;
  line-height: 1.12;
  letter-spacing: -.035em;
}
#wip-dashboard-view .search-product-panel {
  margin: 0 0 16px;
  border: 1px solid var(--wip-line);
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 2px 9px rgba(25, 48, 72, .025);
}
#wip-dashboard-view .search-product-panel .panel-head {
  padding: 17px 22px 10px;
}
#wip-dashboard-view .search-product-panel .panel-head h2 {
  color: #203b56;
  font-size: 17px;
  font-weight: 650;
  line-height: 1.35;
  letter-spacing: -.02em;
}
#wip-dashboard-view .search-product-panel .panel-body {
  padding: 0 20px 17px;
}
#wip-dashboard-view .product-search-form {
  display: grid;
  grid-template-columns: minmax(260px, 1fr) 178px 104px auto;
  align-items: end;
  gap: 10px;
  padding: 11px;
  background: #f8fafc;
  border: 1px solid #edf1f5;
  border-radius: 11px;
}
#wip-dashboard-view .product-search-field {
  min-height: 52px;
  gap: 11px;
  padding: 7px 12px;
  border: 1px solid #dfe6ed;
  border-radius: 9px;
  background: #fff;
}
#wip-dashboard-view .product-search-field:focus-within {
  border-color: #9bbbd5;
  box-shadow: 0 0 0 2px rgba(35, 109, 168, .07);
}
#wip-dashboard-view .product-search-icon {
  flex: 0 0 16px;
  width: 16px;
  height: 16px;
  color: #71869a;
}
#wip-dashboard-view .product-search-input-wrap {
  gap: 2px;
}
#wip-dashboard-view .product-search-label,
#wip-dashboard-view .product-search-date > span {
  color: #77879a;
  font-size: 10px;
  font-weight: 650;
  line-height: 1.3;
}
#wip-dashboard-view .product-search-input-wrap select {
  min-height: 23px;
  padding: 0 24px 0 0;
  color: #29445e;
  font-size: 12px;
  font-weight: 550;
}
#wip-dashboard-view .product-search-date {
  gap: 4px;
  color: #77879a;
  font-size: 10px;
  font-weight: 650;
}
#wip-dashboard-view .product-search-date input {
  min-height: 52px;
  padding: 7px 10px;
  border: 1px solid #dfe6ed;
  border-radius: 9px;
  background: #fff;
  color: #29445e;
  font-size: 12px;
}
#wip-dashboard-view .product-search-date input:focus-visible {
  border-color: #9bbbd5;
  box-shadow: 0 0 0 2px rgba(35, 109, 168, .07);
  outline: 0;
}
#wip-dashboard-view .product-search-submit,
#wip-dashboard-view .product-search-reset {
  min-height: 42px;
  padding: 9px 16px;
  border-radius: 9px;
  font-size: 12px;
  font-weight: 600;
  box-shadow: none;
}
#wip-dashboard-view .product-search-submit {
  background: #236da8;
  border-color: #236da8;
}
#wip-dashboard-view .product-search-submit:hover {
  background: #1d5f94;
  border-color: #1d5f94;
}
#wip-dashboard-view .product-search-reset {
  color: #526b82;
  background: #fff;
  border-color: #dfe6ed;
}
@media (max-width: 760px) {
  #wip-dashboard-view .product-search-form {
    grid-template-columns: minmax(0, 1fr) 155px;
  }
  #wip-dashboard-view .product-search-field {
    grid-column: 1 / -1;
  }
  #wip-dashboard-view .product-search-submit,
  #wip-dashboard-view .product-search-reset {
    width: 100%;
  }
}
@media (max-width: 520px) {
  #wip-dashboard-view .stats.stats-two {
    grid-template-columns: 1fr;
    gap: 9px;
  }
  #wip-dashboard-view .stat {
    min-height: 78px;
    padding: 13px 17px 12px 19px;
  }
  #wip-dashboard-view .stat-value {
    font-size: 26px;
  }
  #wip-dashboard-view .search-product-panel .panel-head {
    padding: 15px 15px 9px;
  }
  #wip-dashboard-view .search-product-panel .panel-body {
    padding: 0 12px 13px;
  }
  #wip-dashboard-view .product-search-form {
    grid-template-columns: 1fr;
    gap: 9px;
    padding: 9px;
  }
  #wip-dashboard-view .product-search-field {
    grid-column: auto;
  }
  #wip-dashboard-view .product-search-date input {
    min-height: 45px;
  }
  #wip-dashboard-view .product-search-submit,
  #wip-dashboard-view .product-search-reset {
    width: 100%;
  }
}


/* Material Search — tighter vertical footprint */
#wip-dashboard-view .search-product-panel {
  border-radius: 12px;
}
#wip-dashboard-view .search-product-panel .panel-head {
  padding: 11px 18px 6px;
}
#wip-dashboard-view .search-product-panel .panel-head h2 {
  font-size: 15px;
  line-height: 1.3;
}
#wip-dashboard-view .search-product-panel .panel-body {
  padding: 0 17px 11px;
}
#wip-dashboard-view .product-search-form {
  grid-template-columns: minmax(220px, 1fr) 165px 94px auto;
  gap: 8px;
  padding: 8px;
  border-radius: 9px;
}
#wip-dashboard-view .product-search-field {
  min-height: 43px;
  gap: 9px;
  padding: 5px 10px;
  border-radius: 8px;
}
#wip-dashboard-view .product-search-icon {
  flex-basis: 14px;
  width: 14px;
  height: 14px;
  font-size: 19px;
}
#wip-dashboard-view .product-search-input-wrap {
  gap: 1px;
}
#wip-dashboard-view .product-search-label,
#wip-dashboard-view .product-search-date > span {
  font-size: 9px;
  line-height: 1.2;
}
#wip-dashboard-view .product-search-input-wrap select {
  min-height: 19px;
  font-size: 11px;
}
#wip-dashboard-view .product-search-date {
  gap: 2px;
  font-size: 9px;
}
#wip-dashboard-view .product-search-date input {
  min-height: 43px;
  padding: 5px 8px;
  border-radius: 8px;
  font-size: 11px;
}
#wip-dashboard-view .product-search-submit,
#wip-dashboard-dashboard-view .product-search-reset,
#wip-dashboard-view .product-search-reset {
  min-height: 36px;
  padding: 7px 13px;
  border-radius: 8px;
  font-size: 11px;
}
@media (max-width: 760px) {
  #wip-dashboard-view .product-search-form {
    grid-template-columns: minmax(0, 1fr) 145px;
  }
}
@media (max-width: 520px) {
  #wip-dashboard-view .search-product-panel .panel-head {
    padding: 10px 13px 6px;
  }
  #wip-dashboard-view .search-product-panel .panel-body {
    padding: 0 10px 9px;
  }
  #wip-dashboard-view .product-search-form {
    gap: 7px;
    padding: 7px;
  }
  #wip-dashboard-view .product-search-date input {
    min-height: 40px;
  }
  #wip-dashboard-view .product-search-submit,
  #wip-dashboard-view .product-search-reset {
    width: 100%;
    min-height: 36px;
  }
}

/*Copyright 2020 The Inter Project Authors (https://github.com/rsms/inter)

This Font Software is licensed under the SIL Open Font License, Version 1.1.
This license is copied below, and is also available with a FAQ at:
https://scripts.sil.org/OFL


-----------------------------------------------------------
SIL OPEN FONT LICENSE Version 1.1 - 26 February 2007
-----------------------------------------------------------

PREAMBLE
The goals of the Open Font License (OFL) are to stimulate worldwide
development of collaborative font projects, to support the font creation
efforts of academic and linguistic communities, and to provide a free and
open framework in which fonts may be shared and improved in partnership
with others.

The OFL allows the licensed fonts to be used, studied, modified and
redistributed freely as long as they are not sold by themselves. The
fonts, including any derivative works, can be bundled, embedded, 
redistributed and/or sold with any software provided that any reserved
names are not used by derivative works. The fonts and derivatives,
however, cannot be released under any other type of license. The
requirement for fonts to remain under this license does not apply
to any document created using the fonts or their derivatives.

DEFINITIONS
"Font Software" refers to the set of files released by the Copyright
Holder(s) under this license and clearly marked as such. This may
include source files, build scripts and documentation.

"Reserved Font Name" refers to any names specified as such after the
copyright statement(s).

"Original Version" refers to the collection of Font Software components as
distributed by the Copyright Holder(s).

"Modified Version" refers to any derivative made by adding to, deleting,
or substituting -- in part or in whole -- any of the components of the
Original Version, by changing formats or by porting the Font Software to a
new environment.

"Author" refers to any designer, engineer, programmer, technical
writer or other person who contributed to the Font Software.

PERMISSION & CONDITIONS
Permission is hereby granted, free of charge, to any person obtaining
a copy of the Font Software, to use, study, copy, merge, embed, modify,
redistribute, and sell modified and unmodified copies of the Font
Software, subject to the following conditions:

1) Neither the Font Software nor any of its individual components,
in Original or Modified Versions, may be sold by itself.

2) Original or Modified Versions of the Font Software may be bundled,
redistributed and/or sold with any software, provided that each copy
contains the above copyright notice and this license. These can be
included either as stand-alone text files, human-readable headers or
in the appropriate machine-readable metadata fields within text or
binary files as long as those fields can be easily viewed by the user.

3) No Modified Version of the Font Software may use the Reserved Font
Name(s) unless explicit written permission is granted by the corresponding
Copyright Holder. This restriction only applies to the primary font name as
presented to the users.

4) The name(s) of the Copyright Holder(s) or the Author(s) of the Font
Software shall not be used to promote, endorse or advertise any
Modified Version, except to acknowledge the contribution(s) of the
Copyright Holder(s) and the Author(s) or with their explicit written
permission.

5) The Font Software, modified or unmodified, in part or in whole,
must be distributed entirely under this license, and must not be
distributed under any other license. The requirement for fonts to
remain under this license does not apply to any document created
using the Font Software.

TERMINATION
This license becomes null and void if any of the above conditions are
not met.

DISCLAIMER
THE FONT SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND,
EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO ANY WARRANTIES OF
MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT
OF COPYRIGHT, PATENT, TRADEMARK, OR OTHER RIGHT. IN NO EVENT SHALL THE
COPYRIGHT HOLDER BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY,
INCLUDING ANY GENERAL, SPECIAL, INDIRECT, INCIDENTAL, OR CONSEQUENTIAL
DAMAGES, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING
FROM, OUT OF THE USE OR INABILITY TO USE THE FONT SOFTWARE OR FROM
OTHER DEALINGS IN THE FONT SOFTWARE.
*/
@font-face{font-family:WipInter;font-weight:700;font-style:normal;font-display:swap;src:url(data:font/woff;base64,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) format('woff')}
#wip-dashboard-view :is(.stats,.search-product-panel) *{font-family:WipInter,Inter,"Segoe UI",Arial,sans-serif!important;font-variant-numeric:tabular-nums}
#wip-dashboard-view .stats.stats-two{gap:16px;margin:0 0 16px}
#wip-dashboard-view .stat,#wip-dashboard-view .search-product-panel{border:1px solid #dce4ee;border-radius:16px;background:white;box-shadow:0 2px 4px #17365905}
#wip-dashboard-view .stat{position:relative;min-height:116px;padding:20px 24px;overflow:hidden}
#wip-dashboard-view .stat::before,#wip-dashboard-view .stat::after{display:none}
#wip-dashboard-view .stat-label{color:#415879;font-weight:700;font-size:13px;letter-spacing:0}
#wip-dashboard-view .stat-value{font-weight:700;font-size:clamp(30px,2.8vw,42px);letter-spacing:-.045em;line-height:1.1;color:#0b2448;margin:8px 0 0}
#wip-dashboard-view .stat:first-child{background:linear-gradient(110deg,#0544b3,#0964e4);border-color:transparent}
#wip-dashboard-view .stat:first-child .stat-value{color:white}
#wip-dashboard-view .stat:first-child .stat-label{color:#e4eeff}
.stat .metric-icon{position:absolute;right:24px;top:50%;transform:translateY(-50%);height:50px;width:50px;border-radius:14px;padding:12px;background:#edf4ff;color:#0755ce}
.stat:first-child .metric-icon{background:#ffffff24;color:#fff}
#wip-dashboard-view .search-product-panel .panel-body{padding:15px 18px}
#wip-dashboard-view .product-search-form{padding:0;background:transparent;border:0;gap:12px;align-items:end;grid-template-columns:minmax(0,1fr) 200px auto auto}
#wip-dashboard-view .product-search-field,#wip-dashboard-view .product-search-date{display:flex;flex-direction:column;align-items:stretch;background:none;border:0;box-shadow:none;gap:6px;padding:0;min-width:0}
#wip-dashboard-view .product-search-input-wrap{display:flex;flex-direction:column;gap:6px;width:100%;min-width:0}
#wip-dashboard-view .product-search-label,#wip-dashboard-view .product-search-date>span{font-weight:700;font-size:12px;line-height:16px;color:#425574}
#wip-dashboard-view .product-search-input-wrap select,#wip-dashboard-view .product-search-date input{border:1px solid #d3deec;border-radius:9px;background:#fafcff;color:#132a4b;padding:0 12px;width:100%;min-width:0;min-height:42px;height:42px;font-size:14px;font-weight:700;appearance:auto}
#wip-dashboard-view .product-search-form :is(input,select):focus{outline:2px solid #116be0;outline-offset:1px}
#wip-dashboard-view .product-search-submit,#wip-dashboard-view .product-search-reset{font-size:13px;min-height:42px;padding:0 21px;font-weight:700;border-radius:9px;box-shadow:none}
#wip-dashboard-view .product-search-submit{background:#0755ce;color:white;border:none}
#wip-dashboard-view .product-search-submit:hover{background:#003b9c}
@media(max-width:760px){
#wip-dashboard-view .stats.stats-two{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin-bottom:12px}
#wip-dashboard-view .stat{min-height:94px;padding:15px}
#wip-dashboard-view .stat-label{font-size:12px}
#wip-dashboard-view .metric-icon{display:none}
#wip-dashboard-view .stat-value{font-size:clamp(21px,5vw,30px);overflow-wrap:anywhere}
#wip-dashboard-view .product-search-form{grid-template-columns:minmax(0,1fr) auto;gap:10px}
#wip-dashboard-view .product-search-field,#wip-dashboard-view .product-search-reset{grid-column:1/-1}
#wip-dashboard-view .search-product-panel .panel-body{padding:14px}
}
@media(min-width:761px){#wip-dashboard-view .product-search-field{grid-column:auto}#wip-dashboard-view .stat{padding-right:92px}}
@media(max-width:480px){#wip-dashboard-view .stat{padding:12px}#wip-dashboard-view .stat-label{font-size:11px}}
</style></head>
<body>
<header class="topbar panasonic-nav">
<a class="panasonic-block" href="index.php" aria-label="Back to Panasonic dashboard">
<span>
<img src="images.png" alt="Panasonic" class="panasonic-logo">
<span class="panasonic-caption">Panasonic Gobel Life Solutions Manufacturing Indonesia</span>
</span>
</a>
<div class="topbar-heading">
<strong>Smart Production Node</strong>
</div>
<div class="topbar-space">
</div>
<div class="online-state">
<span class="online-dot" aria-hidden="true">
</span>LOCAL MODE</div>
<div class="clock-block">
<strong class="clock-time" id="clock">
<?=date('H:i:s')?>
</strong>
<span class="clock-date" id="clockDate">
<?=date('d M Y')?> · WIB</span>
</div>
</header>
<main class="container">
<section class="hero" id="wip-hero">
<div class="hero-copy-kompresi">
    <div class="eyebrow" id="wip-hero-eyebrow">MANUFACTURING / PRODUCTION</div>
    <h1 id="wip-hero-title">WIP</h1>
    <p id="wip-hero-description">Work-in-progress inventory at a glance.</p>
</div>
</section>
<div class="wip-back-row">
  <a href="index.php" class="wip-back-button">← KEMBALI KE DASHBOARD UTAMA</a>
</div>
<nav class="wip-section-nav" aria-label="WIP navigation">
  <button class="wip-section-link" type="button" data-wip-view="dashboard" aria-pressed="false"><span aria-hidden="true">⌂</span> Dashboard</button>
  <button class="wip-section-link is-active" type="button" data-wip-view="bar-stok" aria-pressed="true"><span aria-hidden="true">▥</span> Stock Bars</button>
  <button class="wip-section-link" type="button" data-wip-view="history" aria-pressed="false"><span aria-hidden="true">◷</span> History</button>
  <button class="wip-section-link" type="button" data-wip-view="planning" aria-pressed="false"><span aria-hidden="true">⚙</span> Safety Stock</button>
</nav>
<?php if($notice):?>
<div class="notice">
<?=wh($notice)?>
</div>
<?php endif;?>
<?php if ($error !== ''): ?>
<div class="wip-db-warning" role="status">
  <strong>Database connection unavailable.</strong> Check the WIP database configuration and PHP error log.
</div>
<?php endif; ?>
<div class="wip-view" id="wip-dashboard-view" hidden>
<section class="stats stats-two">
<div class="stat">
<svg class="metric-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2 3 7v10l9 5 9-5V7zM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5"/></svg>
<div class="stat-label">Current WIP (PCS)</div>
<div class="stat-value">
<?=wn($sum['ready_qty']??0)?>
</div>

</div>
<div class="stat">
<svg class="metric-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>
<div class="stat-label">Incoming transactions</div>
<div class="stat-value">
<?=wn($sum['transactions']??0)?>
</div>

</div>
</section>
<section class="panel search-product-panel" aria-label="Material search">
  <div class="panel-body">
    <form class="product-search-form" method="get" action="wip.php">
      <label class="product-search-field" for="wip-product-search">
        
        <span class="product-search-input-wrap">
          <span class="product-search-label">Product</span>
          <select id="wip-product-search" name="product" aria-label="Select product">
            <option value="">All Products</option>
            <?php foreach($historyProducts as $productOption): ?>
              <option value="<?=wh($productOption)?>" <?=$product===$productOption?'selected':''?>><?=wh($productOption)?></option>
            <?php endforeach; ?>
          </select>
        </span>
      </label>
      <label class="product-search-date" for="wip-search-date">
        <span>Date</span>
        <input id="wip-search-date" type="date" name="date" value="<?=wh($date)?>">
      </label>
      <button class="btn product-search-submit" type="submit">Search</button>
      <?php if($product!=='' || $q!==''): ?>
        <a class="btn secondary product-search-reset" href="wip.php?date=<?=rawurlencode($date)?>">Reset</a>
      <?php endif; ?>
    </form>
  </div>
</section>
<section class="panel wip-live-chart" id="wip-chart-panel">
  <header class="wip-chart-header">
    <div class="wip-chart-heading">
      <span class="wip-chart-kicker">WIP / PRODUCT QUANTITY</span>
      <h2>Product Quantity Trend</h2>
      
    </div>
    <div class="wip-chart-actions">
      <span class="wip-auto-badge"><i></i> FILTERED</span>
      <button class="wip-chart-icon-btn" id="wip-chart-refresh" type="button" title="Refresh data" aria-label="Refresh data">↻</button>
      <button class="wip-chart-full-btn" id="wip-chart-fullscreen" type="button">⛶ Full screen</button>
    </div>
  </header>
  <div class="wip-chart-stage">
    <?= wipTrendChartHtml($hours, 'jam', 'qty', 'Incoming material quantity by product', true) ?>
  </div>
  <div class="wipc-summary" id="wip-summary" hidden>
    <div class="wipc-cell">
      <div class="wipc-k">Total quantity</div>
      <div class="wipc-hero" id="wips-total">0</div>
      <div class="wipc-sub" id="wips-total-sub">&nbsp;</div>
    </div>
    <div class="wipc-cell">
      <div class="wipc-k">Busiest hour</div>
      <div class="wipc-big" id="wips-peak">–</div>
      <div class="wipc-sub" id="wips-peak-sub">&nbsp;</div>
    </div>
    <div class="wipc-cell" id="wips-shift-cell">
      <div class="wipc-k">By shift</div>
      <div id="wips-shifts"></div>
    </div>
  </div>
  
</section>
</div><!-- /wip-dashboard-view -->

<section class="panel wip-section-panel wip-view" id="bar-stok">
<div class="panel-body">
<div class="stock-search-wrap stock-search-enhanced">
  <span class="stock-search-icon" aria-hidden="true">⌕</span>
  <div class="stock-search-field"><label for="stock-product-search">Search Products</label><input type="search" id="stock-product-search" placeholder="Product name or code..." autocomplete="off" aria-label="Search products in stock bars"></div>
  <span class="stock-search-count" id="stock-search-count"><?=count($tops)?> products</span>
</div>
<div id="wip-master-empty" class="hint" <?=$products ? 'hidden' : ''?>>Waiting for WIP master data. Enable dashboard sync in the WIP application.</div>
<div class="stock-key" aria-hidden="true"><span><i class="min"></i> Minimum</span><span><i class="max"></i> Maximum</span><span>Current stock across all dates · PCS</span></div>
<template id="wip-stock-template">
  <div class="stock-item">
    <span class="stock-product-label">
      <span class="wip-status-dot"></span>
      <strong class="stock-name"></strong>
    </span>
    <span class="stock-track"><span class="stock-fill"></span></span>
    <span class="stock-quantity">0 <small>PCS</small></span>
  </div>
</template>
<div class="stock-bars" aria-label="Current WIP stock">
<?php
$stockMax = 6000;
foreach ($tops as $item) {
    $stockMax = max($stockMax, (int) $item['qty']);
}
foreach ($tops as $item):
    $stockQty = (int) $item['qty'];
    $stockWidth = min(100, ($stockQty / $stockMax) * 100);
    $stockProduk = $item['produk'];
    $stockPlan = $planningConfig[$stockProduk] ?? ['minimum' => 3000, 'high' => 6000];
    $stockColor = wipPlanningColor($stockQty, $stockPlan['minimum'], $stockPlan['high']);
    $stockLabel = wipPlanningLabel($stockQty, $stockPlan['minimum'], $stockPlan['high']);
?>
<div class="stock-item" title="<?= wh($stockProduk) ?> · <?= wn($stockQty) ?> units · <?= wh($stockLabel) ?> · min <?= wn($stockPlan['minimum']) ?> · max <?= wn($stockPlan['high']) ?>">
  <span class="stock-product-label">
    <span class="wip-status-dot <?=wh($stockColor)?>" aria-label="<?=wh($stockLabel)?>"></span>
    <strong class="stock-name"><?=wh($stockProduk)?></strong>
  </span>
  <span class="stock-track"><span class="stock-fill <?=wh($stockColor)?>" style="width:<?=$stockWidth?>%;min-width:<?=$stockQty > 0 ? 2 : 0?>px"></span><?= wipStockMarksHtml($stockPlan, $stockMax) ?></span>
  <span class="stock-quantity"><?=wn($stockQty)?> <small>PCS</small></span>
</div>
<?php endforeach;?>

</div>
</div>
</section>

<section class="panel wip-section-panel wip-view" id="planning" hidden>
  <div class="wip-planning-head">
    <div>
      <h2>Production Planning WIP</h2>
      
    </div>
  </div>
  <?php if ($planningMessage !== ''): ?>
    <div class="notice" style="margin:0 23px 14px;"><?=wh($planningMessage)?></div>
  <?php endif; ?>
  <?php if ($planningError !== ''): ?>
    <div class="notice error" style="margin:0 23px 14px;"><?=wh($planningError)?></div>
  <?php endif; ?>
  <?php if (!$planningTableReady): ?>
    <div class="wip-db-warning" style="margin:0 23px 14px;">Table <strong>wip_production_planning</strong> is unavailable or the database is not connected. Settings cannot be saved.</div>
  <?php endif; ?>

  <form method="get" action="wip.php" class="wip-planning-controls">
    <input type="hidden" name="room" value="planning">
    <label>Target date
      <input type="date" name="date" value="<?=wh($date)?>" required>
    </label>
    <button type="submit" class="btn secondary">Show date</button>
  </form>

    <div class="wip-planning-legend">
    <span><i class="wip-status-dot red"></i> Low</span>
    <span><i class="wip-status-dot yellow"></i> Medium</span>
    <span><i class="wip-status-dot green"></i> Target reached</span>
  </div>

  <?php foreach ($products as $planningIndex => $planningProduk): ?>
    <form method="post" id="wip-planning-form-<?= (int)$planningIndex ?>">
      <input type="hidden" name="csrf_token" value="<?=wh($csrf)?>">
      <input type="hidden" name="action" value="save_planning">
      <input type="hidden" name="produk" value="<?=wh($planningProduk)?>">
    </form>
  <?php endforeach; ?>

  <template id="wip-planning-form-template">
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?=wh($csrf)?>">
      <input type="hidden" name="action" value="save_planning">
      <input type="hidden" name="produk">
      <input type="hidden" name="date" value="<?=wh($date)?>">
    </form>
  </template>
  <div class="wip-planning-table-wrap">
    <table class="wip-planning-table">
      <thead>
        <tr><th>Product</th><th>WIP Quantity</th><th>Minimum</th><th>Maximum</th><th>Status</th><th>Action</th></tr>
      </thead>
      <tbody>
      <?php foreach ($products as $planningIndex => $planningProduk):
          $planningQty = (int)($productTotals[$planningProduk] ?? 0);
          $planningLimits = $planningConfig[$planningProduk] ?? ['minimum' => 3000, 'high' => 6000];
          $planningColor = wipPlanningColor($planningQty, $planningLimits['minimum'], $planningLimits['high']);
          $planningLabel = wipPlanningLabel($planningQty, $planningLimits['minimum'], $planningLimits['high']);
      ?>
        <tr>
          <td>
            <strong><?=wh($planningProduk)?></strong>
            <input form="wip-planning-form-<?= (int)$planningIndex ?>" type="hidden" name="date" value="<?=wh($date)?>">
          </td>
          <td class="wip-planning-qty"><?=wn($planningQty)?></td>
          <td><input form="wip-planning-form-<?= (int)$planningIndex ?>" type="number" name="minimum" min="0" max="100000000" step="1" required value="<?= (int)$planningLimits['minimum'] ?>" aria-label="Minimum <?=wh($planningProduk)?>"></td>
          <td><input form="wip-planning-form-<?= (int)$planningIndex ?>" type="number" name="high" min="1" max="100000000" step="1" required value="<?= (int)$planningLimits['high'] ?>" aria-label="Maximum <?=wh($planningProduk)?>"></td>
          <td><span class="wip-planning-status <?=wh($planningColor)?>"><i class="wip-status-dot <?=wh($planningColor)?>"></i><?=wh($planningLabel)?></span></td>
          <td><button form="wip-planning-form-<?= (int)$planningIndex ?>" type="submit" class="btn" <?=!$planningTableReady?'disabled':''?>>Save</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="panel wip-section-panel wip-view" id="history" hidden>
<div class="wip-room-heading">
  <div><h2>WIP History</h2></div>
  <form method="get" action="wip.php" class="wip-export-range">
    <input type="hidden" name="room" value="history">
    <input type="hidden" name="product" value="<?=wh($product)?>">
    <input type="hidden" name="q" value="<?=wh($q)?>">
    <label class="wip-export-date">Start Date
      <input type="date" name="from" value="<?=wh($historyFrom)?>" required>
    </label>
    <label class="wip-export-date">End Date
      <input type="date" name="to" value="<?=wh($historyTo)?>" required>
    </label>
    <button type="submit" class="room-export">Show</button>
    <button type="submit" class="room-export" name="export" value="csv">Export CSV</button>
  </form>
</div>

<div class="history-summary-grid">
  <div class="history-summary-card"><span class="summary-icon">▤</span><span class="summary-label">Incoming transactions</span><strong><?=wn($historySum['transactions']??0)?></strong><small>Transactions</small></div>
  <div class="history-summary-card"><span class="summary-icon">▦</span><span class="summary-label">Incoming PCS</span><strong><?=wn($historySum['qty']??0)?></strong><small>Units</small></div>
  <div class="history-summary-card"><span class="summary-icon">▧</span><span class="summary-label">Incoming products</span><strong><?=wn($historySum['products']??0)?></strong><small>Product types</small></div>
</div>

<section class="panel history-chart-panel">
  <div class="panel-head">
    <div><h2>Incoming Trend</h2><p><?=wh($historyFrom)?> — <?=wh($historyTo)?></p></div>
  </div>
  <div class="panel-body">
    <?= wipTrendChartHtml($historyChart, 'day', 'qty', 'Daily WIP quantity history', false, true) ?>
  </div>
</section>

<div class="panel-body history-filter-body">
  <h3>Stock movements</h3>
  <form method="get" action="wip.php" class="toolbar">
    <input type="hidden" name="room" value="history">
    <input type="hidden" name="from" value="<?=wh($historyFrom)?>">
    <input type="hidden" name="to" value="<?=wh($historyTo)?>">
    <label class="field">Product
      <select name="product">
        <option value="">All Products</option>
        <?php foreach($historyProducts as $p):?>
          <option value="<?=wh($p)?>" <?=$product===$p?'selected':''?>><?=wh($p)?></option>
        <?php endforeach;?>
      </select>
    </label>
    <label class="field">Search
      <input type="search" name="q" value="<?=wh($q)?>" placeholder="Product or ID">
    </label>
    <button class="btn" type="submit">Search</button>
    <a class="btn secondary" href="wip.php?room=history&amp;from=<?=rawurlencode($historyFrom)?>&amp;to=<?=rawurlencode($historyTo)?>">Reset</a>
  </form>
</div>

<template id="wip-delete-manual"><form method="post" class="deleteForm">
  <input type="hidden" name="csrf_token" value="<?=wh($csrf)?>">
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="id"><input type="hidden" name="date" value="<?=wh($date)?>">
  <button class="btn danger" type="submit">Delete</button>
</form></template>
<div class="table-scroll">
<table>
<thead>
<tr><th>ID</th><th>Time</th><th>Product</th><th>Quantity</th><th>Source</th><th>Status</th><th>Action</th></tr>
</thead>
<tbody>
<?php foreach($rows as $r):?>
<tr>
  <td>#<?=wh($r['id'])?></td>
  <td><?=wh($r['detected_at'])?></td>
  <td><a class="product-link" href="<?=wh('wip.php?'.http_build_query(['room'=>'history','from'=>$historyFrom,'to'=>$historyTo,'product'=>$r['produk'],'q'=>$q]))?>"><?=wh($r['produk'])?></a></td>
  <td><strong><?=wn($r['qty'])?> PCS</strong></td>
  <td><?=wh($r['sumber'])?></td>
  <td><span class="badge"><?=wh($r['status'])?></span></td>
  <td>
    <?php if ((int)$r['movement'] === 0 && $r['pic'] !== 'RFID WIP'): ?>
    <form method="post" class="deleteForm">
      <input type="hidden" name="csrf_token" value="<?=wh($csrf)?>">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="<?=wh($r['id'])?>">
      <input type="hidden" name="date" value="<?=wh($date)?>">
      <button class="btn danger" type="submit">Delete</button>
    </form>
    <?php else: ?>—<?php endif; ?>
  </td>
</tr>
<?php endforeach;?>
</tbody>
</table>
<div id="wip-history-empty" class="empty" <?=$rows?'hidden':''?>>No data matches the selected filters.</div>
</div>
</section>
<script>
(function(){
  window.handleWipHeroClick = function(){
    const dashboardButton = document.querySelector('[data-wip-view="dashboard"]');
    const isDashboard = dashboardButton && dashboardButton.classList.contains('is-active');
    if (dashboardButton && !isDashboard) {
      dashboardButton.click();
    }
  };
  const buttons = Array.from(document.querySelectorAll('[data-wip-view]'));
  const dashboard = document.getElementById('wip-dashboard-view');
  const views = {
    'bar-stok': document.getElementById('bar-stok'),
    history: document.getElementById('history'),
    planning: document.getElementById('planning')
  };
  function showView(name){
    const isDashboard = name === 'dashboard';
    const heroEyebrow = document.getElementById('wip-hero-eyebrow');
    const heroTitle = document.getElementById('wip-hero-title');
    const heroDescription = document.getElementById('wip-hero-description');
    const heroCopy = {
      dashboard: ['MANUFACTURING / PRODUCTION', 'WIP ', 'Work-in-progress inventory at a glance.'],
      'bar-stok': ['MANUFACTURING / PRODUCTION', 'WIP ', 'Work-in-progress inventory at a glance.'],
      history: ['MANUFACTURING / PRODUCTION', 'WIP ', 'Production movement records.'],
      planning: ['MANUFACTURING / PRODUCTION', 'WIP PLANNING', '']
    }[name] || ['MANUFACTURING / PRODUCTION', 'WIP Dashboard', 'Work-in-progress inventory at a glance.'];
    if (heroEyebrow) heroEyebrow.textContent = heroCopy[0];
    if (heroTitle) heroTitle.textContent = heroCopy[1];
    if (heroDescription) heroDescription.textContent = heroCopy[2];
    if (dashboard) dashboard.hidden = !isDashboard;
    Object.keys(views).forEach(function(key){ if(views[key]) views[key].hidden = key !== name; });
    buttons.forEach(function(button){
      const active = button.dataset.wipView === name;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  }
  buttons.forEach(function(button){
    button.addEventListener('click',function(){
      const viewName = button.dataset.wipView;
      showView(viewName);
      const nextUrl = new URL(window.location.href);
      if (viewName === 'planning' || viewName === 'history' || viewName === 'bar-stok') {
        nextUrl.searchParams.set('room', viewName);
      } else {
        nextUrl.searchParams.delete('room');
      }
      window.history.replaceState({}, '', nextUrl.toString());
    });
  });
  const requestedRoom = new URLSearchParams(window.location.search).get('room');
  showView(['planning','history','bar-stok'].indexOf(requestedRoom) !== -1 ? requestedRoom : 'dashboard');

  const search = document.getElementById('stock-product-search');
  const count = document.getElementById('stock-search-count');
  function filterStock(){
    const items = document.querySelectorAll('#bar-stok .stock-item');
    const q = (search && search.value || '').trim().toLocaleLowerCase('id-ID');
    let visible = 0;
    items.forEach(function(item){
      const match = item.textContent.toLocaleLowerCase('id-ID').includes(q);
      item.hidden = !match;
      if(match) visible++;
    });
    if(count) count.textContent = q ? visible + ' found' : items.length + ' products';
    const empty = document.querySelector('#bar-stok .stock-search-empty');
    if(empty) empty.remove();
    if(q && visible === 0){
      const message = document.createElement('div');
      message.className = 'empty stock-search-empty';
      message.textContent = 'No matching products.';
      document.querySelector('#bar-stok .stock-bars').appendChild(message);
    }
  }
  document.addEventListener('wip:stock-updated', filterStock);
  if(search) search.addEventListener('input',filterStock);
  filterStock();

  const refreshButton = document.getElementById('wip-chart-refresh');
  const fullscreenButton = document.getElementById('wip-chart-fullscreen');
  const chartPanel = document.getElementById('wip-chart-panel');
  if(refreshButton) refreshButton.addEventListener('click', function(){ window.location.reload(); });
  if(fullscreenButton) fullscreenButton.addEventListener('click', async function(){
    try {
      if (!document.fullscreenElement) {
        if (chartPanel && chartPanel.requestFullscreen) await chartPanel.requestFullscreen();
      } else {
        await document.exitFullscreen();
      }
      fullscreenButton.textContent = document.fullscreenElement ? '⛶ Exit full screen' : '⛶ Full screen';
    } catch (e) { console.warn('Mode fullscreen tidak tersedia di browser ini.', e); }
  });
})();
</script>









<footer class="footer">
<span>PANASONIC · PRODUCTION INTELLIGENCE</span>
<span>ROOM WIP · Asia/Jakarta (WIB)</span>
</footer>
</main>
<script>
(function(){
  const clock = document.getElementById('clock');
  const date = document.getElementById('clockDate');
  const timeFmt = new Intl.DateTimeFormat('en-GB', {timeZone:'Asia/Jakarta', hour:'2-digit', minute:'2-digit', second:'2-digit', hourCycle:'h23'});
  const dateFmt = new Intl.DateTimeFormat('id-ID', {timeZone:'Asia/Jakarta', day:'2-digit', month:'short', year:'numeric'});
  function tick(){
    const now = new Date();
    const time = timeFmt.format(now);
    if(clock) clock.textContent = time.replace(/:/g,'.');
    if(date) date.textContent = dateFmt.format(now) + ' · WIB';
    const label = document.querySelector('#wip-chart-panel .wip-auto-badge[data-state="ok"] .live-time');
    if(label) label.textContent = time;
  }
  tick();
  setInterval(tick,1000);
  document.addEventListener('visibilitychange',tick);
  document.addEventListener('wip:clock',tick);
})();
</script>
<script>
/*
 * PANASONIC · PRODUCTION INTELLIGENCE
 * WIP live updater — polling wip.php?api=live, render ulang grafik SVG & angka.
 * Tidak mengubah form, input Safety Stock, atau tampilan lain di wip.php.
 */
(function () {
  'use strict';

  var POLL_MS = 5000;          // interval update (ms)
  var ENDPOINT = 'wip.php';
  var SVG_NS = 'http://www.w3.org/2000/svg';

  var params = new URLSearchParams(window.location.search);
  var dateInput = document.getElementById('wip-search-date');
  var today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Jakarta' });

  function qs() {
    var u = new URLSearchParams();
    var date = (dateInput && dateInput.value) || params.get('date') || today;
    if (!params.get('date') && dateInput && dateInput.value === dateInput.defaultValue) {
      var parts = new Intl.DateTimeFormat('en-GB', { timeZone:'Asia/Jakarta', year:'numeric', month:'2-digit', day:'2-digit' }).formatToParts(new Date());
      var d = {};
      parts.forEach(function(p){ d[p.type]=p.value; });
      date = d.year + '-' + d.month + '-' + d.day;
      dateInput.defaultValue = date;
      dateInput.value = date;
    }
    var from = params.get('from') || date;
    var to = params.get('to') || date;
    u.set('api', 'live');
    var historyView = document.getElementById('history');
    if (historyView && !historyView.hidden) u.set('movements','1');
    u.set('date', date);
    u.set('from', from);
    u.set('to', to);
    if (params.get('product')) u.set('product', params.get('product'));
    if (params.get('q')) u.set('q', params.get('q'));
    return u.toString();
  }

  function fmt(n) {
    return new Intl.NumberFormat('id-ID').format(Math.round(n || 0));
  }

  /* ---------- SVG trend chart: monotone curve, shift bands, hover readout ---------- */
  function el(name, attrs, text) {
    var node = document.createElementNS(SVG_NS, name);
    Object.keys(attrs || {}).forEach(function (k) { node.setAttribute(k, attrs[k]); });
    if (text != null) node.textContent = text;
    return node;
  }

  function emptyBox(msg) {
    var box = document.createElement('div');
    box.className = 'wip-chart-empty';
    var s = document.createElement('strong');
    s.textContent = 'No data available';
    var p = document.createElement('span');
    p.textContent = msg || 'There is no data for the selected filters.';
    box.appendChild(s);
    box.appendChild(p);
    return box;
  }

  var uid = 0;
  var lastData = null;

  function pad2(n) { return (n < 10 ? '0' : '') + n; }
  function toMin(t) { var p = String(t).split(':'); return (+p[0] || 0) * 60 + (+p[1] || 0); }
  function pctText(v) { return (Math.round(v * 10) / 10).toFixed(1).replace('.', ',') + '%'; }
  function dayText(iso) {
    var d = new Date(String(iso) + 'T12:00:00');
    if (isNaN(d.getTime())) return String(iso);
    return new Intl.DateTimeFormat('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }).format(d);
  }

  // Axis in 1 / 2 / 5 steps, with headroom so the peak label never sits on the top edge.
  function niceScale(max) {
    if (!(max > 0)) return { step: 1, top: 4 };
    var rough = max / 4, pow = Math.pow(10, Math.floor(Math.log10(rough))), n = rough / pow;
    var step = (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * pow;
    var top = Math.ceil(max / step) * step;
    if (max > top * 0.92) top += step;
    return { step: step, top: top };
  }

  // Monotone cubic curve: smooth, never overshoots below zero or above a neighbouring value.
  function monotonePath(p) {
    var n = p.length, i;
    if (n === 1) return 'M ' + p[0].x.toFixed(2) + ' ' + p[0].y.toFixed(2);
    var dx = [], m = [], t = new Array(n);
    for (i = 0; i < n - 1; i++) {
      dx[i] = p[i + 1].x - p[i].x;
      m[i] = dx[i] === 0 ? 0 : (p[i + 1].y - p[i].y) / dx[i];
    }
    t[0] = m[0];
    t[n - 1] = m[n - 2];
    for (i = 1; i < n - 1; i++) t[i] = (m[i - 1] * m[i] <= 0) ? 0 : (m[i - 1] + m[i]) / 2;
    for (i = 0; i < n - 1; i++) {
      if (m[i] === 0) { t[i] = 0; t[i + 1] = 0; continue; }
      var a = t[i] / m[i], b = t[i + 1] / m[i], s = a * a + b * b;
      if (s > 9) { var k = 3 / Math.sqrt(s); t[i] = k * a * m[i]; t[i + 1] = k * b * m[i]; }
    }
    var d = 'M ' + p[0].x.toFixed(2) + ' ' + p[0].y.toFixed(2);
    for (i = 0; i < n - 1; i++) {
      var h = dx[i] / 3;
      d += ' C ' + (p[i].x + h).toFixed(2) + ' ' + (p[i].y + t[i] * h).toFixed(2) +
           ', ' + (p[i + 1].x - h).toFixed(2) + ' ' + (p[i + 1].y - t[i + 1] * h).toFixed(2) +
           ', ' + p[i + 1].x.toFixed(2) + ' ' + p[i + 1].y.toFixed(2);
    }
    return d;
  }

  function chartHeight() {
    if (document.fullscreenElement) return Math.max(340, Math.min(760, window.innerHeight - 330));
    return window.innerWidth <= 760 ? 280 : 340;
  }

  function buildChart(points, ariaLabel, opts, avail, H) {
    var st = opts.st, mode = opts.mode, count = points.length;
    if (opts.stacked) {
      var materialNames = [];
      points.forEach(function (p) {
        Object.keys(p.materials || {}).forEach(function (name) {
          if (materialNames.indexOf(name) === -1) materialNames.push(name);
        });
      });
      materialNames.sort(function (a, b) { return a.localeCompare(b); });
      var palette = ['#2a78d6','#eb6834','#1baf7a','#eda100','#e87ba4','#008300','#6250d6','#e34948',
        '#0891b2','#64748b','#65a30d','#c2410c','#4f46e5','#be185d','#0f766e','#9333ea'];
      var colors = Object.create(null);
      materialNames.forEach(function (name, i) { colors[name] = palette[i % palette.length]; });
      var maxV = 0, total = 0, peakI = 0;
      points.forEach(function (p, i) { total += Number(p.qty || 0); if (Number(p.qty || 0) > maxV) { maxV = Number(p.qty || 0); peakI = i; } });
      var sc = niceScale(maxV);
      var left = Math.max(46, fmt(sc.top).length * 7 + 24), right = 22, top = 34, bottom = 38;
      var width = Math.max(avail, left + right + count * Math.max(36, fmt(maxV).length * 6 + 12));
      var plotW = width - left - right, plotH = H - top - bottom, baseline = top + plotH;
      var stepX = plotW / Math.max(1, count), barW = Math.max(4, Math.min(30, stepX * .68));
      var X = function (i) { return left + stepX * (i + .5); };
      var Y = function (v) { return baseline - Math.max(0, v) / sc.top * plotH; };
      var svg = el('svg', { 'class':'wipc-svg', role:'img', 'aria-label':ariaLabel, width:width, height:H, viewBox:'0 0 '+width+' '+H });
      for (var t = 0; t * sc.step <= sc.top + 1e-9; t++) {
        var gv = t * sc.step, gy = Y(gv);
        svg.appendChild(el('line', {x1:left,y1:gy,x2:width-right,y2:gy,'class':t===0?'wipc-axis':'wipc-grid'}));
        svg.appendChild(el('text', {x:left-10,y:gy+4,'text-anchor':'end','class':'wipc-ylab'},fmt(gv)));
      }
      svg.appendChild(el('text', {x:left,y:15,fill:'#687985','font-size':'11','font-weight':'600'},'WIP quantity per hour · units'));
      var cumulative = [], run = 0;
      points.forEach(function (p, i) {
        var x = X(i), stack = 0;
        materialNames.forEach(function (name) {
          var v = Object.prototype.hasOwnProperty.call(p.materials || {}, name) ? Number(p.materials[name]) : 0;
          if (v <= 0) return;
          var yTop = Y(stack + v), yBottom = Y(stack);
          var rect = el('rect', {x:x-barW/2,y:Math.min(yTop,yBottom-2),width:barW,height:Math.max(2,yBottom-yTop),rx:1.5,fill:colors[name],opacity:'.92'});
          rect.appendChild(el('title', {}, name + '\n' + p.label + '\n' + fmt(v) + ' units'));
          svg.appendChild(rect);
          stack += v;
        });
        run += Number(p.qty || 0);
        cumulative.push(run);
        if (i % Math.max(1, Math.ceil(34 / stepX)) === 0 || i === count - 1) {
          svg.appendChild(el('text', {x:x,y:baseline+24,'text-anchor':'middle','class':'wipc-xlab'},p.label));
        }
      });
      // Total output: UREA-style stepped line, horizontal then vertical.
      var d = '';
      for (var i = 0; i < count; i++) {
        var px = X(i), py = Y(points[i].qty || 0);
        d += (i === 0 ? 'M ' + px + ' ' + py : ' H ' + px + ' V ' + py);
      }
      svg.appendChild(el('path', {d:d,fill:'none',stroke:'#174f9b','stroke-width':'2.8','stroke-linejoin':'miter','stroke-linecap':'square'}));
      points.forEach(function (p, i) {
        var px = X(i), py = Y(p.qty || 0);
        if (p.qty > 0) {
          svg.appendChild(el('text', {x:px,y:py-9,'text-anchor':'middle',fill:'#123967','font-size':'11','font-weight':'700',stroke:'#fff','stroke-width':'3','paint-order':'stroke'},fmt(p.qty)));
        }
        svg.appendChild(el('circle',{cx:px,cy:py,r:'3.4',fill:p.qty > 0 ? '#ffbd38' : '#fff',stroke:'#174f9b','stroke-width':'2'}));
      });

      var wrap = document.createElement('div');
      wrap.className = 'wip-trend-scroll wipc-wrap';
      wrap.tabIndex = 0;
      wrap.setAttribute('aria-label', ariaLabel);
      var tip = document.createElement('div');
      tip.className = 'wipc-tip'; tip.hidden = true;
      wrap.appendChild(svg); wrap.appendChild(tip);

      var guide = el('line',{x1:0,x2:0,y1:top,y2:baseline,'class':'wipc-guide',visibility:'hidden'});
      var hoverDot = el('circle',{cx:0,cy:0,r:5.5,'class':'wipc-hover',visibility:'hidden'});
      svg.appendChild(guide); svg.appendChild(hoverDot);

      function addTipRow(label, value, strong) {
        var row = document.createElement('div'); row.className = 'wipc-row' + (strong ? ' strong' : '');
        var a = document.createElement('span'); a.className = 'n'; a.textContent = label;
        var b = document.createElement('span'); b.className = 'v'; b.textContent = value;
        row.appendChild(a); row.appendChild(b); tip.appendChild(row);
      }
      function show(i, pointerX, pointerY) {
        var p = points[i], running = cumulative[i], hourTotal = Number(p.qty || 0);
        tip.replaceChildren();
        var head = document.createElement('div'); head.className = 'wipc-th';
        head.textContent = mode === 'hour' ? (p.label + ' – ' + p.label.slice(0,2) + ':59') : (p.date || p.label); tip.appendChild(head);
        addTipRow('Quantity', fmt(hourTotal) + ' units', true);
        addTipRow('Transactions', fmt(p.tx || 0));
        if (total > 0) addTipRow(mode === 'hour' ? 'Share of day' : 'Share of period', pctText(hourTotal / total * 100));
        addTipRow('Running total', fmt(running) + ' units');
        materialNames.forEach(function (name) {
          var v = Object.prototype.hasOwnProperty.call(p.materials || {}, name) ? Number(p.materials[name]) : 0;
          if (v > 0) addTipRow(name, fmt(v) + ' units');
        });
        guide.setAttribute('x1',X(i)); guide.setAttribute('x2',X(i)); guide.setAttribute('visibility','visible');
        hoverDot.setAttribute('cx',X(i)); hoverDot.setAttribute('cy',Y(hourTotal)); hoverDot.setAttribute('visibility','visible');
        tip.hidden = false;
        var rect = wrap.getBoundingClientRect(), tw = tip.offsetWidth, th = tip.offsetHeight;
        var x = pointerX + 14;
        if (x + tw > wrap.scrollLeft + wrap.clientWidth - 6) x = pointerX - tw - 14;
        tip.style.left = Math.max(wrap.scrollLeft + 6, x) + 'px';
        tip.style.top = Math.max(6, Math.min(pointerY + 14, H - th - 6)) + 'px';
      }
      function hide() { guide.setAttribute('visibility','hidden'); hoverDot.setAttribute('visibility','hidden'); tip.hidden = true; }
      function indexAt(x) { return Math.max(0, Math.min(count - 1, Math.round((x - left - stepX/2) / stepX))); }
      svg.addEventListener('pointermove',function(e){
        var r=svg.getBoundingClientRect(), scaleX=width/r.width, scaleY=H/r.height;
        var x=(e.clientX-r.left)*scaleX, y=(e.clientY-r.top)*scaleY;
        if(x<left || x>width-right){hide();return;}
        show(indexAt(x),x,y);
      });
      svg.addEventListener('pointerleave',hide);
      var legend = document.createElement('div'); legend.className = 'wipc-material-legend';
      materialNames.forEach(function(name){
        var item=document.createElement('span');
        var swatch=document.createElement('i'); swatch.style.background=colors[name];
        var label=document.createElement('b'); label.textContent=name;
        item.appendChild(swatch); item.appendChild(label); legend.appendChild(item);
      });
      wrap.appendChild(legend);
      return wrap;
    }

    // History charts retain the existing line treatment and tooltip.
    var maxV = 0, total = 0, peakI = 0;
    points.forEach(function (p, i) { total += p.qty; if (p.qty > maxV) { maxV = p.qty; peakI = i; } });
    var sc = niceScale(maxV);
    var left = Math.max(46, fmt(sc.top).length * 7 + 24), right = 22, top = 34, bottom = 38;
    var minStep = mode === 'hour' ? 26 : 32;
    var width = Math.max(avail, left + right + (count - 1) * minStep + 20);
    var plotW = width - left - right, plotH = H - top - bottom, baseline = top + plotH;
    var stepX = count > 1 ? plotW / (count - 1) : 0;
    var X = function (i) { return count === 1 ? left + plotW / 2 : left + i * stepX; };
    var Y = function (v) { return baseline - v / sc.top * plotH; };
    var pts = points.map(function (p, i) { return { x: X(i), y: Y(p.qty) }; });
    var gid = 'wipg' + (++uid);
    var svg = el('svg', { 'class': 'wipc-svg', role: 'img', 'aria-label': ariaLabel, width: width, height: H, viewBox: '0 0 ' + width + ' ' + H });
    var defs = el('defs');
    var grad = el('linearGradient', { id: gid, x1: 0, y1: 0, x2: 0, y2: 1 });
    grad.appendChild(el('stop', { offset: '0%', 'stop-color': '#1688e8', 'stop-opacity': '0.28' }));
    grad.appendChild(el('stop', { offset: '100%', 'stop-color': '#1688e8', 'stop-opacity': '0.02' }));
    defs.appendChild(grad); svg.appendChild(defs);
    for (var t = 0; t * sc.step <= sc.top + 1e-9; t++) {
      var gv = t * sc.step, gy = Y(gv);
      svg.appendChild(el('line', {x1:left,y1:gy,x2:width-right,y2:gy,'class':t===0?'wipc-axis':'wipc-grid'}));
      svg.appendChild(el('text', {x:left-10,y:gy+4,'text-anchor':'end','class':'wipc-ylab'},fmt(gv)));
    }
    if (count > 1) {
      var d = pts.map(function(p,i){return (i?'L ':'M ')+p.x.toFixed(2)+' '+p.y.toFixed(2);}).join(' ');
      svg.appendChild(el('path',{d:d+' L '+pts[count-1].x+' '+baseline+' L '+pts[0].x+' '+baseline+' Z',fill:'url(#'+gid+')'}));
      svg.appendChild(el('path',{d:d,'class':'wipc-line'}));
    }
    points.forEach(function(p,i){
      svg.appendChild(el('text',{x:pts[i].x,y:baseline+24,'text-anchor':'middle','class':'wipc-xlab'},p.label));
    });
    var wrap=document.createElement('div'); wrap.className='wip-trend-scroll wipc-wrap'; wrap.tabIndex=0;
    var tip=document.createElement('div'); tip.className='wipc-tip'; tip.hidden=true;
    wrap.appendChild(svg); wrap.appendChild(tip);
    var cum=0, cumulative=[]; points.forEach(function(p){cum+=p.qty;cumulative.push(cum);});
    var guide=el('line',{x1:0,x2:0,y1:top,y2:baseline,'class':'wipc-guide',visibility:'hidden'});
    var hoverDot=el('circle',{cx:0,cy:0,r:5.5,'class':'wipc-hover',visibility:'hidden'});
    svg.appendChild(guide); svg.appendChild(hoverDot);
    function show(i,x,y){
      var p=points[i]; tip.replaceChildren();
      var h=document.createElement('div'); h.className='wipc-th'; h.textContent=p.date||p.label; tip.appendChild(h);
      var r=document.createElement('div'); r.className='wipc-row strong';
      var a=document.createElement('span'); a.className='n'; a.textContent='Quantity';
      var b=document.createElement('span'); b.className='v'; b.textContent=fmt(p.qty)+' units';
      r.appendChild(a);r.appendChild(b);tip.appendChild(r);
      if(p.tx!=null){var tx=document.createElement('div');tx.className='wipc-row';tx.textContent='Transactions: '+fmt(p.tx);tip.appendChild(tx);}
      guide.setAttribute('x1',pts[i].x);guide.setAttribute('x2',pts[i].x);guide.setAttribute('visibility','visible');
      hoverDot.setAttribute('cx',pts[i].x);hoverDot.setAttribute('cy',pts[i].y);hoverDot.setAttribute('visibility','visible');
      tip.hidden=false;tip.style.left=Math.max(6,Math.min(x+14,wrap.scrollLeft+wrap.clientWidth-tip.offsetWidth-6))+'px';
      tip.style.top=Math.max(6,Math.min(y+14,H-tip.offsetHeight-6))+'px';
    }
    function hide(){guide.setAttribute('visibility','hidden');hoverDot.setAttribute('visibility','hidden');tip.hidden=true;}
    svg.addEventListener('pointermove',function(e){var r=svg.getBoundingClientRect(),sx=width/r.width,sy=H/r.height,x=(e.clientX-r.left)*sx,y=(e.clientY-r.top)*sy;var i=Math.max(0,Math.min(count-1,Math.round((x-left)/(stepX||1))));show(i,x,y);});
    svg.addEventListener('pointerleave',hide);
    return wrap;
  }

  function mount(container, node) {
    var oldScroll = container.querySelector('.wip-trend-scroll');
    var keep = oldScroll ? oldScroll.scrollLeft : 0;
    container.replaceChildren(node);
    var newScroll = container.querySelector('.wip-trend-scroll');
    if (newScroll) newScroll.scrollLeft = keep;
  }

  // Draws only when data or size changed, so the hover readout survives the 5-second refresh.
  function drawInto(container, points, ariaLabel, opts) {
    if (!container) return;
    var cs = window.getComputedStyle(container);
    var avail = Math.floor(container.clientWidth - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0));
    if (!(avail > 200)) return;            // tab is hidden: draw again once it opens
    var H = chartHeight();
    var sig = JSON.stringify([points, avail, H, opts.mode, opts.shiftDefs || null]);
    if (container._wipSig === sig && container.firstChild) return;
    container._wipSig = sig;
    container._wipSt = container._wipSt || { ptr: null };
    opts.st = container._wipSt;
    var total = points.reduce(function (a, p) { return a + p.qty; }, 0);
    var node = (!points.length || total === 0)
      ? emptyBox('No transactions in this period yet. This chart updates automatically.')
      : buildChart(points, ariaLabel, opts, avail, H);
    var previous = container.querySelector('.wip-trend-scroll');
    mount(container, node);
    if (!previous && node.classList.contains('wip-trend-scroll') && opts.mode === 'hour') {
        var last = points.reduce(function(m, p, i) { return p.qty > 0 ? i : m; }, 0);
        node.scrollLeft = Math.max(0, node.scrollWidth * (last + .5) / points.length - node.clientWidth * .65);
    }
    if (node._rehover && container.matches(':hover')) node._rehover();
  }

  function renderCharts() {
    if (!lastData) return;
    var d = lastData;
    drawInto(document.querySelector('#wip-chart-panel .wip-chart-stage'), d.dashboard.points,
      'Hourly WIP quantity for ' + d.date, { mode: 'hour', shiftDefs: d.shift_defs, stacked: true });
    drawInto(document.querySelector('.history-chart-panel .panel-body'), d.history.points,
      d.history.mode === 'hour' ? 'Hourly WIP quantity history' : 'Daily WIP quantity history',
      { mode: d.history.mode, shiftDefs: d.shift_defs, stacked: true });
  }

  /* ---------- summary under the dashboard chart ---------- */
  function renderSummary(data) {
    var root = document.getElementById('wip-summary');
    if (!root) return;
    var pts = data.dashboard.points || [];
    var peak = 0, peakI = -1;
    pts.forEach(function (p, i) { if (p.qty > peak) { peak = p.qty; peakI = i; } });
    var total = data.kpi.qty;
    setText(document.getElementById('wips-total'), fmt(total));
    setText(document.getElementById('wips-total-sub'), fmt(data.kpi.transactions) + ' transactions · ' + data.date);
    setText(document.getElementById('wips-peak'), peakI >= 0 ? pts[peakI].label : '–');
    setText(document.getElementById('wips-peak-sub'), peakI >= 0 ? fmt(peak) + ' units' : 'no transactions yet');

    var cell = document.getElementById('wips-shift-cell');
    var list = document.getElementById('wips-shifts');
    var defs = data.shift_defs || [], sh = data.dashboard.shifts || [];
    if (!cell || !list) { root.hidden = false; return; }
    if (!defs.length || sh.length !== defs.length) { cell.hidden = true; root.hidden = false; return; }
    cell.hidden = false;
    list.replaceChildren();
    defs.forEach(function (s, i) {
      var row = document.createElement('div');
      row.className = 'wipc-shift';
      var top = document.createElement('div');
      top.className = 'wipc-shift-top';
      var name = document.createElement('span');
      name.textContent = s.name;
      var hrs = document.createElement('small');
      hrs.textContent = s.from + '–' + s.to;
      name.appendChild(hrs);
      var qty = document.createElement('b');
      qty.textContent = fmt(sh[i].qty) + ' units';
      top.appendChild(name);
      top.appendChild(qty);
      var bar = document.createElement('div');
      bar.className = 'wipc-bar';
      var fill = document.createElement('span');
      fill.style.width = (total > 0 ? Math.min(100, sh[i].qty / total * 100) : 0).toFixed(1) + '%';
      bar.appendChild(fill);
      row.appendChild(top);
      row.appendChild(bar);
      list.appendChild(row);
    });
    root.hidden = false;
  }

  /* ---------- safety-stock ticks on the stock bars ---------- */
  function setStockMarks(track, plan, maxQty) {
    if (!track) return;
    ['min', 'max'].forEach(function (kind) {
      var val = kind === 'min' ? plan.minimum : plan.high;
      var mark = track.querySelector('.stock-mark.' + kind);
      var pct = maxQty > 0 ? val / maxQty * 100 : 101;
      if (!(pct > 0 && pct <= 100)) { if (mark) mark.remove(); return; }
      if (!mark) {
        mark = document.createElement('i');
        mark.className = 'stock-mark ' + kind;
        track.appendChild(mark);
      }
      mark.style.left = pct + '%';
    });
  }

  /* ---------- planning color helpers ---------- */
  function planColor(q, min, max) {
    if (q <= 0 || q <= min) return 'red';
    if (q <= max) return 'yellow';
    return 'green';
  }
  function planLabel(q, min, max) {
    if (q <= 0) return 'EMPTY';
    if (q <= min) return 'LOW';
    if (q <= max) return 'MEDIUM';
    return 'TARGET REACHED';
  }

  // Tambah tipe baru tanpa reload dan tanpa mengubah input planning yang sedang diedit.
  var nextPlanId = 0;
  function syncCatalog(names, planning) {
    if (!Array.isArray(names)) return;
    var waiting = document.getElementById('wip-master-empty');
    if (waiting) waiting.hidden = names.length > 0;
    document.querySelectorAll('select[name="product"]').forEach(function (select) {
      var existing = new Set(Array.from(select.options, function (o) { return o.value; }));
      names.forEach(function (name) {
        if (!existing.has(name)) select.add(new Option(name, name));
      });
    });
    var body = document.querySelector('.wip-planning-table tbody');
    var template = document.getElementById('wip-planning-form-template');
    if (!body || !template) return;
    var active = new Set(names), present = new Set();
    body.querySelectorAll('tr').forEach(function (row) {
      var name = row.querySelector('td strong').textContent;
      if (active.has(name)) { present.add(name); return; }
      var form = row.querySelector('button').form;
      if (form) form.remove();
      row.remove();
    });
    names.forEach(function (name) {
      if (present.has(name)) return;
      var limits = Object.prototype.hasOwnProperty.call(planning, name)
        ? planning[name] : { minimum: 3000, high: 6000 };
      var form = template.content.firstElementChild.cloneNode(true);
      form.id = 'wip-live-plan-' + (++nextPlanId);
      form.elements.namedItem('produk').value = name;
      template.parentNode.insertBefore(form, template);
      var row = body.insertRow();
      var label = document.createElement('strong');
      label.textContent = name;
      row.insertCell().appendChild(label);
      row.insertCell().className = 'wip-planning-qty';
      ['minimum','high'].forEach(function (key) {
        var input = document.createElement('input');
        input.type = 'number'; input.name = key; input.required = true;
        input.min = key === 'minimum' ? 0 : 1;
        input.max = 100000000; input.step = 1; input.value = limits[key];
        input.setAttribute('form', form.id);
        input.setAttribute('aria-label', (key === 'minimum' ? 'Minimum ' : 'Maximum ') + name);
        row.insertCell().appendChild(input);
      });
      var badge = document.createElement('span');
      badge.className = 'wip-planning-status';
      row.insertCell().appendChild(badge);
      var button = document.createElement('button');
      button.type = 'submit'; button.className = 'btn'; button.textContent = 'Save';
      button.setAttribute('form', form.id);
      row.insertCell().appendChild(button);
    });
  }

  function displayMovements(entries) {
    if (!Array.isArray(entries)) return;
    var body = document.querySelector('#history .table-scroll tbody');
    var empty = document.getElementById('wip-history-empty');
    var template = document.getElementById('wip-delete-manual');
    if (!body || !template) return;
    var signature = JSON.stringify(entries);
    if (body._movementSig === signature) return;
    var fragment = document.createDocumentFragment();
    entries.forEach(function (e) {
      var row = document.createElement('tr');
      row.insertCell().textContent = '#' + e.id;
      row.insertCell().textContent = e.detected_at;
      var link = document.createElement('a');
      link.className = 'product-link';
      link.textContent = e.produk;
      var url = new URL(window.location.href);
      url.searchParams.set('room','history');
      url.searchParams.set('product',e.produk);
      link.href = url.href;
      row.insertCell().appendChild(link);
      var qty = document.createElement('strong');
      qty.textContent = fmt(Number(e.qty)) + ' PCS';
      row.insertCell().appendChild(qty);
      row.insertCell().textContent = e.sumber;
      var tag = document.createElement('span');
      tag.className = 'badge'; tag.textContent = e.status;
      row.insertCell().appendChild(tag);
      var action = row.insertCell();
      if (Number(e.movement) === 0 && e.pic !== 'RFID WIP') {
        var form = template.content.firstElementChild.cloneNode(true);
        form.elements.namedItem('id').value = e.id;
        action.appendChild(form);
      } else action.textContent = '—';
      fragment.appendChild(row);
    });
    body.replaceChildren(fragment);
    if (empty) empty.hidden = entries.length !== 0;
    body._movementSig = signature;
  }

  /* ---------- update DOM ---------- */
  function setText(node, text) { if (node && node.textContent !== text) node.textContent = text; }

  function updateScans(data) {
    var head = document.getElementById('rfid-head'), list = document.getElementById('rfid-list');
    if (!head || !list) return;
    if (!Array.isArray(data.latest_rfid)) {
      setText(head,'RFID WIP · Riwayat scan belum terbaca');
      list.replaceChildren();
      list.dataset.sig = '';
      return;
    }
    var scans = data.latest_rfid;
    var count = (data.active_products || []).length;
    function line(r) {
      return '#' + r.id + ' · ' + r.detected_at + ' · ' + r.produk + ' · ' + fmt(r.qty) + ' pcs · ' + r.status;
    }
    setText(head, 'RFID WIP · ' + count + ' tipe aktif · ' + (scans.length ? line(scans[0]) : 'Belum ada transaksi RFID'));
    var sig = JSON.stringify(scans);
    if (list.dataset.sig === sig) return;
    list.dataset.sig = sig;
    list.textContent = 'Transaksi RFID terakhir · semua tanggal dan produk';
    scans.forEach(function (r) {
      var div = document.createElement('div'), a = document.createElement('a');
      a.href = 'wip.php?date=' + encodeURIComponent(r.detected_at.slice(0,10)) + '&product=' + encodeURIComponent(r.produk);
      a.textContent = line(r);
      div.appendChild(a);
      list.appendChild(div);
    });
  }

  function update(data) {
    updateScans(data);
    // KPI dashboard
    var kpis = document.querySelectorAll('#wip-dashboard-view .stats .stat-value');
    if (kpis[0]) setText(kpis[0], fmt(data.kpi.ready_qty));
    if (kpis[1]) setText(kpis[1], fmt(data.kpi.transactions));

    // Dashboard chart + summary (the history chart is drawn by renderCharts as well)
    lastData = data;
    renderCharts();
    renderSummary(data);

    // Heading dashboard chart
    var h2 = document.querySelector('#wip-chart-panel .wip-chart-heading h2');
    setText(h2, 'Hourly Quantity Trend · ' + data.date);

    displayMovements(data.movements);
    // History summary + chart
    var cards = document.querySelectorAll('.history-summary-card strong');
    if (cards[0]) setText(cards[0], fmt(data.history.summary.transactions));
    if (cards[1]) setText(cards[1], fmt(data.history.summary.qty));
    if (cards[2]) setText(cards[2], fmt(data.history.summary.products));

    var histSub = document.querySelector('.history-chart-panel .panel-head p');
    setText(histSub, data.from + ' — ' + data.to + (data.history.mode === 'hour' ? ' · per hour' : ' · per day'));

    // Gunakan baris hasil penggabungan yang sama dengan render PHP awal.
    var root = document.querySelector('#bar-stok .stock-bars');
    var template = document.getElementById('wip-stock-template');
    var rows = data.stock_rows;
    if (!root || !template || !Array.isArray(rows)) return;
    var current = new Map();
    root.querySelectorAll('.stock-item').forEach(function (item) {
      current.set(item.querySelector('.stock-name').textContent, item);
    });
    var maxQty = 6000;
    var quantities = new Map();
    rows.forEach(function (row) {
      quantities.set(row.produk, row.qty);
      maxQty = Math.max(maxQty, row.qty);
    });
    rows.forEach(function (row, index) {
      var name = row.produk;
      var item = current.get(name);
      if (!item) {
        item = template.content.firstElementChild.cloneNode(true);
        item.querySelector('.stock-name').textContent = name;
      }
      current.delete(name);
      if (root.children[index] !== item) root.insertBefore(item, root.children[index] || null);
      var q = row.qty;
      var plan = Object.prototype.hasOwnProperty.call(data.planning, name)
        ? data.planning[name] : { minimum: 3000, high: 6000 };
      var color = planColor(q, plan.minimum, plan.high);
      var label = planLabel(q, plan.minimum, plan.high);

      var fill = item.querySelector('.stock-fill');
      if (fill) {
        fill.className = 'stock-fill ' + color;
        fill.style.width = Math.min(100, q / maxQty * 100) + '%';
        fill.style.minWidth = q > 0 ? '2px' : '0px';
      }
      setStockMarks(item.querySelector('.stock-track'), plan, maxQty);
      var dot = item.querySelector('.wip-status-dot');
      if (dot) { dot.className = 'wip-status-dot ' + color; dot.setAttribute('aria-label', label); }
      var qty = item.querySelector('.stock-quantity');
      if (qty) qty.firstChild.nodeValue = fmt(q) + ' ';
      item.title = name + ' · ' + fmt(q) + ' units · ' + label + ' · min ' + fmt(plan.minimum) + ' · max ' + fmt(plan.high);
    });

    current.forEach(function (item) { item.remove(); });
    document.dispatchEvent(new Event('wip:stock-updated'));

    syncCatalog(data.active_products, data.planning);
    if (data.selected_product && params.get('product') && data.selected_product !== params.get('product')) {
      document.querySelectorAll('select[name="product"], input[type="hidden"][name="product"]').forEach(function (input) {
        if (input.value === params.get('product')) input.value = data.selected_product;
      });
      params.set('product', data.selected_product);
    }
    // Planning table (hanya kolom quantity + status; input tidak disentuh)
    document.querySelectorAll('.wip-planning-table tbody tr').forEach(function (row) {
      var strong = row.querySelector('td strong');
      if (!strong) return;
      var name = strong.textContent;
      var q = quantities.get(name) || 0;
      var inputs = row.querySelectorAll('input[type=number]');
      var min = inputs[0] ? parseInt(inputs[0].value, 10) : 3000;
      var max = inputs[1] ? parseInt(inputs[1].value, 10) : 6000;
      if (isNaN(min)) min = 3000;
      if (isNaN(max)) max = 6000;
      setText(row.querySelector('.wip-planning-qty'), fmt(q));
      var st = row.querySelector('.wip-planning-status');
      if (st) {
        var color = planColor(q, min, max);
        st.className = 'wip-planning-status ' + color;
        st.replaceChildren();
        var dot = document.createElement('i');
        dot.className = 'wip-status-dot ' + color;
        st.appendChild(dot);
        st.appendChild(document.createTextNode(planLabel(q, min, max)));
      }
    });
  }

  /* ---------- live badge ---------- */
  var badge = document.querySelector('#wip-chart-panel .wip-auto-badge');
  function setBadge(state, text) {
    if (!badge) return;
    var dot = badge.querySelector('i');
    badge.replaceChildren();
    if (!dot) dot = document.createElement('i');
    dot.style.background = state === 'ok' ? '#25a66a' : (state === 'error' ? '#c8434c' : '#e9b545');
    badge.appendChild(dot);
    badge.dataset.state = state;
    badge.appendChild(document.createTextNode(' ' + text));
    if (state === 'ok') {
      var label = document.createElement('span');
      label.className = 'live-time';
      label.style.fontVariantNumeric = 'tabular-nums';
      badge.appendChild(label);
      document.dispatchEvent(new Event('wip:clock'));
    }
    badge.style.background = state === 'error' ? '#fff0f1' : '#e8f8f0';
    badge.style.color = state === 'error' ? '#ad3039' : '#18784e';
  }

  /* ---------- polling ---------- */
  var timer = null, busy = false, failures = 0;

  function tick() {
    if (busy || document.hidden) return;
    busy = true;
    fetch(ENDPOINT + '?' + qs(), { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (data) {
        if (!data.ok) throw new Error(data.error || 'error');
        failures = 0;
        update(data);
        setBadge('ok', 'LIVE · ');
      })
      .catch(function () {
        failures++;
        setText(document.getElementById('rfid-head'), 'RFID WIP · Data belum diperbarui, mencoba lagi…');
        var scanList = document.getElementById('rfid-list');
        if (scanList) scanList.dataset.sig = '';
        setBadge('error', 'OFFLINE · retrying');
      })
      .then(function () { busy = false; });
  }

  function start() {
    if (timer) clearInterval(timer);
    timer = setInterval(tick, POLL_MS);
    tick();
  }

  document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });
  window.addEventListener('resize', (function () {
    var t; return function () { clearTimeout(t); t = setTimeout(tick, 250); };
  })());
  var refreshBtn = document.getElementById('wip-chart-refresh');
  if (refreshBtn) {
    var clone = refreshBtn.cloneNode(true);
    refreshBtn.parentNode.replaceChild(clone, refreshBtn);
    clone.addEventListener('click', tick);
  }
  document.querySelectorAll('[data-wip-view]').forEach(function (b) {
    b.addEventListener('click', function () { setTimeout(tick, 50); });
  });
  if (window.ResizeObserver) {
    var ro = new ResizeObserver(function () { if (lastData) renderCharts(); });
    ['#wip-chart-panel .wip-chart-stage', '.history-chart-panel .panel-body'].forEach(function (sel) {
      var node = document.querySelector(sel);
      if (node) ro.observe(node);
    });
  }
  document.addEventListener('fullscreenchange', function () { setTimeout(function () { if (lastData) renderCharts(); }, 60); });

  setBadge('wait', 'CONNECTING');
  start();
})();

</script>
</body>
</html>
