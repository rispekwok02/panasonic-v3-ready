<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$key = $_SERVER['HTTP_X_API_KEY'] ?? '';
$real = (string)cfg('api_key', '');
if ($real === '' || !hash_equals($real, (string)$key)) {
    fail('API key salah.', 401);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    db()->query('SELECT 1 FROM urea_events LIMIT 1');   // pastikan tabel ada
    json_out(['success' => true, 'message' => 'pong', 'server_time' => date('Y-m-d H:i:s')]);
}

$body = file_get_contents('php://input');
$data = json_decode($body ?: '', true);
if (!is_array($data) || !isset($data['events']) || !is_array($data['events'])) {
    fail('Format data tidak valid.', 400);
}
$events = $data['events'];
if (count($events) > (int)cfg('max_batch_size', 500)) {
    fail('Batch terlalu besar.', 413);
}

$pdo = db();
$source = substr((string)($data['source'] ?? 'RFID Gate'), 0, 60);
$accepted = 0; $dup = 0; $rejected = 0; $handled = [];

$exists = $pdo->prepare('SELECT 1 FROM urea_events WHERE event_uid = ?');
$ins = $pdo->prepare('INSERT INTO urea_events (event_uid, recorded_at, kind, epc, item_type, entry_date, cancelled, source_name, received_at)
                      VALUES (?,?,?,?,?,?,0,?,?)');
$cancel = $pdo->prepare("UPDATE urea_events SET cancelled = 1 WHERE id = (
        SELECT id FROM (SELECT id FROM urea_events WHERE epc = ? AND kind <> 'UNDO' AND cancelled = 0 AND recorded_at <= ?
                        ORDER BY recorded_at DESC, id DESC LIMIT 1) t)");
$kinds = ['REGISTER', 'OUT', 'RETURN', 'UNDO'];

foreach ($events as $e) {
    $uid = is_array($e) ? (string)($e['id'] ?? '') : '';
    $time = (string)($e['time'] ?? '');
    $kind = strtoupper((string)($e['kind'] ?? ''));
    $epc = strtoupper(substr((string)($e['epc'] ?? ''), 0, 64));
    $item = substr((string)($e['item_type'] ?? ''), 0, 80);
    $entry = (string)($e['entry_date'] ?? '');
    if (!preg_match('/^[0-9a-f]{32}$/i', $uid) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $time)
        || !in_array($kind, $kinds, true) || $epc === '') {
        $rejected++; continue;
    }
    if (!valid_date($entry)) $entry = null;
    $uid = strtolower($uid);
    try {
        $exists->execute([$uid]);
        if ($exists->fetchColumn()) { $dup++; $handled[] = $uid; continue; }
        $pdo->beginTransaction();
        $ins->execute([$uid, $time, $kind, $epc, $item, $entry, $source, date('Y-m-d H:i:s')]);
        if ($kind === 'UNDO') $cancel->execute([$epc, $time]);
        $pdo->commit();
        $accepted++; $handled[] = $uid;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $rejected++;
    }
}
json_out(['success' => true, 'accepted' => $accepted, 'duplicates' => $dup, 'rejected' => $rejected, 'handled' => $handled]);
