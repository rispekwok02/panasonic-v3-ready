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
        $lastHour = ($ymd === $today) ? (int) date('G') : 23;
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
<div class="stat-label">Current WIP (PCS)</div>
<div class="stat-value">
<?=wn($sum['ready_qty']??0)?>
</div>

</div>
<div class="stat">
<div class="stat-label">Incoming transactions</div>
<div class="stat-value">
<?=wn($sum['transactions']??0)?>
</div>

</div>
</section>
<section class="panel search-product-panel">
  <div class="panel-head">
    <div>
      <h2>Material Search</h2>
      
    </div>
  </div>
  <div class="panel-body">
    <form class="product-search-form" method="get" action="wip.php">
      <label class="product-search-field" for="wip-product-search">
        <span class="product-search-icon" aria-hidden="true">⌕</span>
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
(function(){const c=document.getElementById('clock'),d=document.getElementById('clockDate');function tick(){const n=new Date();if(c)c.textContent=new Intl.DateTimeFormat('id-ID',{timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false}).format(n);if(d)d.textContent=new Intl.DateTimeFormat('id-ID',{timeZone:'Asia/Jakarta',day:'2-digit',month:'short',year:'numeric'}).format(n)+' · WIB';}tick();setInterval(tick,1000);})();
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
      var width = Math.max(avail, left + right + (count - 1) * 30 + 20);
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
          var v = Number((p.materials || {})[name] || 0);
          if (v <= 0) return;
          var yTop = Y(stack + v), yBottom = Y(stack);
          var rect = el('rect', {x:x-barW/2,y:yTop,width:barW,height:Math.max(0,yBottom-yTop-1),rx:1.5,fill:colors[name],opacity:'.92'});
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
        svg.appendChild(el('circle',{cx:px,cy:py,r:'3.4',fill:'#fff',stroke:'#174f9b','stroke-width':'2'}));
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
          var v = Number((p.materials || {})[name] || 0);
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
    mount(container, node);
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

  function update(data) {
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
    badge.appendChild(document.createTextNode(' ' + text));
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
        setBadge('ok', 'LIVE · ' + data.server_time);
      })
      .catch(function () {
        failures++;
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
