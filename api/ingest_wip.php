<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$key = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
$real = (string)cfg('api_key', '');
if ($real === '' || !hash_equals($real, $key)) fail('API key salah.', 401);

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    fail('Metode tidak didukung.', 405);
}

$pdo = db();
if ($method === 'GET') {
    try {
        // Validasi tabel dan kolom yang benar-benar dipakai endpoint, bukan hanya SELECT 1.
        $pdo->query('SELECT produk, qty, pic, shift, status, sumber, detected_at FROM wip_transaksi LIMIT 0');
        $pdo->query('SELECT event_uid, recorded_at, kind, epc, transaksi_id FROM wip_rfid_events LIMIT 0');
    } catch (Throwable $e) {
        error_log('WIP ping/schema: ' . $e->getMessage());
        fail('Struktur tabel WIP tidak sesuai. Periksa kolom wip_transaksi dan wip_rfid_events.', 503);
    }
    json_out([
        'success' => true,
        'message' => 'pong',
        'database' => (string)cfg('db_name', ''),
        'server_time' => date('Y-m-d H:i:s')
    ]);
}

if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2097152) fail('Data terlalu besar.', 413);
$raw = file_get_contents('php://input');
$input = json_decode($raw === false ? '' : $raw, true);
if (!is_array($input) || !isset($input['events']) || !is_array($input['events'])) {
    fail('Format events tidak valid. Properti events harus berupa array.', 400);
}
$events = $input['events'];
$maxBatch = max(1, min(500, (int)cfg('max_batch_size', 500)));
if (count($events) > $maxBatch) fail('Batch terlalu besar.', 413);

$source = substr(trim((string)($input['source'] ?? 'RFID WIP')), 0, 60);
if ($source === '') $source = 'RFID WIP';
$products = [
    'COVER W55', 'BODY P27', 'COVER S64', 'BODY 208', 'BODY 207', '6911C-BOX',
    'BODY Q88', 'INNER HANDLE 924', 'COVER N61', 'BODY T27', 'BODY 032',
    'COVER Y12', 'Release BUTTON 965', 'BODY 256', 'COVER 306', '221 BODY',
    'BODY G06', '177 COVER', 'COVER S63', 'Handle E26', 'TOBIRA 088',
    'TOBIRA 089', 'COVER 150'
];

$accepted = 0;
$duplicates = 0;
$rejected = 0;
$handled = [];
$rejectedDetails = [];
try {
    $check = $pdo->prepare('SELECT event_uid FROM wip_rfid_events WHERE event_uid = ?');
    $add = $pdo->prepare("INSERT INTO wip_transaksi
        (produk, qty, pic, shift, status, sumber, detected_at)
        VALUES (?, ?, 'RFID WIP', 1, 'SIAP TRANSFER', ?, ?)");
    $audit = $pdo->prepare('INSERT INTO wip_rfid_events (event_uid, recorded_at, kind, epc, transaksi_id) VALUES (?, ?, ?, ?, ?)');
    $find = $pdo->prepare("SELECT e.transaksi_id
        FROM wip_rfid_events e
        JOIN wip_transaksi t ON t.id = e.transaksi_id
        WHERE e.epc = ? AND e.kind = 'REGISTER' AND e.recorded_at <= ?
          AND t.pic = 'RFID WIP' AND t.sumber = ?
        ORDER BY e.recorded_at DESC, e.transaksi_id DESC LIMIT 1 FOR UPDATE");
    $remove = $pdo->prepare("DELETE FROM wip_transaksi WHERE id = ? AND pic = 'RFID WIP' AND sumber = ?");
} catch (Throwable $e) {
    error_log('WIP statement setup: ' . $e->getMessage());
    fail('Tabel WIP belum siap atau struktur SQL tidak cocok.', 503);
}

foreach ($events as $index => $event) {
    if (!is_array($event)) {
        $rejected++;
        $rejectedDetails[] = ['index' => $index, 'id' => '', 'reason' => 'Event bukan objek JSON.'];
        continue;
    }
    $uid = strtolower(trim((string)($event['id'] ?? '')));
    $time = trim((string)($event['time'] ?? ''));
    $kind = strtoupper(trim((string)($event['kind'] ?? '')));
    $epc = strtoupper(trim((string)($event['epc'] ?? '')));
    $type = trim((string)($event['item_type'] ?? ''));
    $qty = filter_var($event['qty'] ?? null, FILTER_VALIDATE_INT);
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $time);
    $dtErrors = DateTimeImmutable::getLastErrors();
    $timeValid = $dt && $dt->format('Y-m-d H:i:s') === $time
        && ($dtErrors === false || ($dtErrors['warning_count'] === 0 && $dtErrors['error_count'] === 0));

    $invalidReason = '';
    if (!preg_match('/^[0-9a-f]{32}$/', $uid)) {
        $invalidReason = 'ID event harus 32 karakter hexadecimal.';
    } elseif (!$timeValid) {
        $invalidReason = 'Format waktu tidak valid. Gunakan YYYY-MM-DD HH:MM:SS.';
    } elseif (!in_array($kind, ['REGISTER', 'UNDO'], true)) {
        $invalidReason = 'Jenis event tidak dikenal. Hanya REGISTER atau UNDO.';
    } elseif ($epc === '' || strlen($epc) > 64) {
        $invalidReason = 'EPC kosong atau lebih dari 64 karakter.';
    } elseif ($kind === 'REGISTER' && !in_array($type, $products, true)) {
        $invalidReason = 'Nama produk tidak cocok dengan katalog WIP.';
    } elseif ($kind === 'REGISTER' && ($qty === false || $qty < 1 || $qty > 1000000)) {
        $invalidReason = 'Jumlah REGISTER harus antara 1 sampai 1.000.000.';
    }
    if ($invalidReason !== '') {
        $rejected++;
        $rejectedDetails[] = ['index' => $index, 'id' => $uid, 'reason' => $invalidReason];
        continue;
    }

    try {
        $pdo->beginTransaction();
        $check->execute([$uid]);
        if ($check->fetchColumn()) {
            $pdo->commit();
            $duplicates++;
            $handled[] = $uid;
            continue;
        }

        $transactionId = null;
        if ($kind === 'REGISTER') {
            $add->execute([$type, (int)$qty, $source, $time]);
            $transactionId = (int)$pdo->lastInsertId();
        } else {
            $find->execute([$epc, $time, $source]);
            $id = $find->fetchColumn();
            $find->closeCursor();
            if ($id === false) {
                $pdo->rollBack();
                $rejected++;
                $rejectedDetails[] = ['index' => $index, 'id' => $uid, 'reason' => 'UNDO tidak menemukan transaksi REGISTER aktif untuk EPC ini.'];
                continue;
            }
            $remove->execute([(int)$id, $source]);
            if ($remove->rowCount() !== 1) {
                $pdo->rollBack();
                $rejected++;
                $rejectedDetails[] = ['index' => $index, 'id' => $uid, 'reason' => 'Transaksi REGISTER tidak dapat dibatalkan atau sudah tidak aktif.'];
                continue;
            }
            $transactionId = (int)$id;
        }

        $audit->execute([$uid, $time, $kind, $epc, $transactionId]);
        $pdo->commit();
        $accepted++;
        $handled[] = $uid;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
            $duplicates++;
            $handled[] = $uid;
        } else {
            error_log('WIP event failed: ' . $e->getMessage());
            $rejected++;
            $rejectedDetails[] = ['index' => $index, 'id' => $uid, 'reason' => 'Kesalahan database saat menyimpan event. Periksa error log server.'];
        }
    }
}

json_out([
    'success' => true,
    'accepted' => $accepted,
    'duplicates' => $duplicates,
    'rejected' => $rejected,
    'handled' => $handled,
    'rejected_details' => $rejectedDetails,
]);
