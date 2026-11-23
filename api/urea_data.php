<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$action = $_GET['action'] ?? '';
$pdo = db();
$now = date('Y-m-d H:i:s');

function day_bounds(string $d): array { return [$d . ' 00:00:00', $d . ' 23:59:59']; }

if ($action === 'live') {
    $d = $_GET['date'] ?? date('Y-m-d');
    if (!valid_date($d)) fail('Tanggal tidak valid.');
    [$a, $b] = day_bounds($d);
    $st = $pdo->prepare(record_select() . ' AND recorded_at >= ? AND recorded_at <= ? ORDER BY recorded_at ASC, id ASC LIMIT 2000');
    $st->execute([$a, $b]);
    json_out(['success' => true, 'records' => normalize_rows($st->fetchAll()), 'server_time' => $now]);
}

if ($action === 'materials') {
    $rows = $pdo->query("SELECT DISTINCT item_type FROM urea_events WHERE item_type <> '' ORDER BY item_type")->fetchAll(PDO::FETCH_COLUMN);
    json_out(['success' => true, 'items' => array_values($rows)]);
}

if ($action === 'range' || $action === 'history') {
    $s = $_GET['start'] ?? ''; $e = $_GET['end'] ?? '';
    if ($action === 'range' && (!valid_date($s) || !valid_date($e))) fail('Tanggal awal dan akhir harus valid.');
    if ($s !== '' && !valid_date($s)) fail('Tanggal awal tidak valid.');
    if ($e !== '' && !valid_date($e)) fail('Tanggal akhir tidak valid.');
    if ($s !== '' && $e !== '' && $s > $e) fail('Tanggal mulai tidak boleh melewati tanggal akhir.');
    if ($s !== '' && $e !== '' && (strtotime($e) - strtotime($s)) / 86400 > 366) fail('Maksimal rentang 366 hari.');

    $where = ' AND 1=1'; $p = [];
    if ($s !== '') { $where .= ' AND recorded_at >= ?'; $p[] = $s . ' 00:00:00'; }
    if ($e !== '') { $where .= ' AND recorded_at <= ?'; $p[] = $e . ' 23:59:59'; }
    $item = trim((string)($_GET['item'] ?? ''));
    if ($item !== '') { $where .= ' AND item_type = ?'; $p[] = $item; }
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . str_replace(['|', '%', '_'], ['||', '|%', '|_'], $q) . '%';
        $where .= " AND (item_type LIKE ? ESCAPE '|' OR epc LIKE ? ESCAPE '|')";
        $p[] = $like; $p[] = $like;
    }

    if ($action === 'range') {
        $cap = 10000;
        $st = $pdo->prepare(record_select() . $where . ' ORDER BY recorded_at ASC, id ASC LIMIT ' . ($cap + 1));
        $st->execute($p);
        $rows = $st->fetchAll();
        $trunc = count($rows) > $cap;
        if ($trunc) array_pop($rows);
        json_out(['success' => true, 'records' => normalize_rows($rows), 'truncated' => $trunc, 'server_time' => $now]);
    }

    $limit = max(1, min((int)($_GET['limit'] ?? 100), (int)cfg('max_read_limit', 100)));
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $c = $pdo->prepare('SELECT COUNT(*) FROM (' . record_select() . $where . ') x');
    $c->execute($p);
    $count = (int)$c->fetchColumn();
    $st = $pdo->prepare(record_select() . $where . " ORDER BY recorded_at DESC, id DESC LIMIT $limit OFFSET $offset");
    $st->execute($p);
    json_out(['success' => true, 'records' => normalize_rows($st->fetchAll()), 'count' => $count, 'server_time' => $now]);
}

fail('Aksi tidak dikenal.', 400);
