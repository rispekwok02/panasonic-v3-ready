<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if (($_GET['action'] ?? '') !== 'summary') fail('Aksi tidak dikenal.', 400);

$pdo = db();
$today = date('Y-m-d');
$st = $pdo->prepare('SELECT COUNT(*) FROM (' . record_select() . ' AND recorded_at >= ? AND recorded_at <= ?) x');
$st->execute([$today . ' 00:00:00', $today . ' 23:59:59']);
$count = (int)$st->fetchColumn();
$l = $pdo->query(record_select() . ' ORDER BY recorded_at DESC, id DESC LIMIT 1')->fetch();
$latest = $l ? ['quantity' => 1, 'unit' => 'KARUNG', 'item_type' => $l['item_type'], 'recorded_at' => $l['recorded_at']] : null;

// Area lain belum punya data dari C# ini.
$empty = ['transactions_today' => 0, 'latest' => null];

json_out(['success' => true, 'areas' => [
    'UREA' => ['transactions_today' => $count, 'latest' => $latest],
    'KOMPRESI' => $empty,
    'WIP' => $empty,
    'TRANSFER' => $empty,
], 'server_time' => date('Y-m-d H:i:s')]);server_time' => date('Y-m-d H:i:s')]);