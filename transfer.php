<?php
declare(strict_types=1);
if (isset($_GET['transfer_api']) && $_GET['transfer_api'] === '1') {



header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

function reply(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function requireDate(string $raw, string $name): DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
    if (!$date || $date->format('Y-m-d') !== $raw) {
        reply(422, ['success'=>false, 'message'=>'Date '.$name.' is invalid.']);
    }
    return $date;
}

function inputText(string $key, int $max): string
{
    $text = trim((string)($_GET[$key] ?? ''));
    if (strlen($text) > $max) {
        reply(422, ['success'=>false,'message'=>'Parameter '.$key.' is too long.']);
    }
    return $text;
}

function limitInt(string $key, int $default, int $max): int
{
    $raw = $_GET[$key] ?? $default;
    if (!filter_var((string)$raw, FILTER_VALIDATE_INT)) {
        reply(422, ['success'=>false,'message'=>'Parameter '.$key.' must be a number.']);
    }
    $value = (int)$raw;
    if ($value < 0 || $value > $max) {
        reply(422, ['success'=>false,'message'=>'Parameter '.$key.' is out of range.']);
    }
    return $value;
}

function rows(PDO $db, string $sql, array $params): array
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function addFilter(string &$where, array &$params, string $item, string $q): void
{
    if ($item !== '') {
        $where .= ' AND item_type = :item';
        $params[':item'] = $item;
    }
    if ($q !== '') {
        $where .= ' AND (item_type LIKE :q1 OR pic LIKE :q2 OR status LIKE :q3 OR source_name LIKE :q4)';
        $term = '%'.$q.'%';
        $params[':q1'] = $term;
        $params[':q2'] = $term;
        $params[':q3'] = $term;
        $params[':q4'] = $term;
    }
}

$configCandidates = [
    __DIR__ . '/api/config.php',
    __DIR__ . '/config.php',
];

$configFile = null;
foreach ($configCandidates as $candidate) {
    if (is_file($candidate) && is_readable($candidate)) {
        $configFile = $candidate;
        break;
    }
}

if ($configFile === null) {
    reply(503, [
        'success' => false,
        'message' => 'API configuration is unavailable. File config.php tidak ditemukan atau tidak dapat dibaca.'
    ]);
}

try {
    $config = require $configFile;
} catch (Throwable $e) {
    error_log('TRANSFER API config error: ' . $e->getMessage());
    reply(503, [
        'success' => false,
        'message' => 'API configuration could not be loaded. Periksa isi config.php.'
    ]);
}

if (!is_array($config)) {
    reply(503, [
        'success' => false,
        'message' => 'API configuration is invalid. config.php harus mengembalikan array.'
    ]);
}
$timezone = (string)($config['timezone'] ?? 'Asia/Jakarta');
try {
    $tz = new DateTimeZone($timezone);
} catch (Throwable $e) {
    $tz = new DateTimeZone('Asia/Jakarta');
}
date_default_timezone_set($tz->getName());

$action = inputText('action', 30);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$ingestRecords = null;

if ($action === 'ingest' || $action === 'stock') {
    if ($method !== 'POST') {
        header('Allow: POST');
        reply(405, ['success'=>false,'message'=>'The ingest endpoint only accepts POST.']);
    }
    $expectedKey = (string)($config['api_key'] ?? '');
    $providedKey = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
    if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
        reply(401, ['success'=>false,'message'=>'API key is invalid.']);
    }
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        reply(400, ['success'=>false,'message'=>'The JSON body is empty.']);
    }
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        reply(400, ['success'=>false,'message'=>'JSON is invalid.']);
    }
    $records = (isset($body['records']) && is_array($body['records'])) ? $body['records'] : [$body];
    $maxBatch = max(1, min(500, (int)($config['max_batch_size'] ?? 500)));
    if (count($records) < 1 || count($records) > $maxBatch) {
        reply(422, ['success'=>false,'message'=>'The number of records in the batch is invalid.','max_batch_size'=>$maxBatch]);
    }

    $records = array_values($records);
    $ingestRecords = [];
    $batchSourceIds = [];
    foreach ($records as $index => $record) {
        if (!is_array($record)) {
            reply(422, ['success'=>false,'message'=>'Record at index '.$index.' must be a JSON object.']);
        }
        $area = strtoupper(trim((string)($record['area_code'] ?? 'TRANSFER')));
        if ($area !== 'TRANSFER') {
            reply(422, ['success'=>false,'message'=>'This endpoint only accepts area_code TRANSFER.']);
        }
        $sourceId = trim((string)($record['source_id'] ?? ''));
        if ($sourceId === '' || strlen($sourceId) > 128) {
            reply(422, ['success'=>false,'message'=>'source_id is required (maximum 128 characters). Use a stable ID from the Excel file, sheet, and row.']);
        }
        if (isset($batchSourceIds[$sourceId])) {
            reply(422, ['success'=>false,'message'=>'Duplicate source_id in batch: '.$sourceId]);
        }
        $batchSourceIds[$sourceId] = true;

        $recordedAt = trim((string)($record['recorded_at'] ?? ''));
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $recordedAt);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (!$parsedDate || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) || $parsedDate->format('Y-m-d H:i:s') !== $recordedAt) {
            reply(422, ['success'=>false,'message'=>'recorded_at must use YYYY-MM-DD HH:MM:SS at record index '.$index.'.']);
        }

        $itemType = trim((string)($record['item_type'] ?? ''));
        if ($itemType === '' || !preg_match('/^.{1,160}$/usD',$itemType)) {
            reply(422, ['success'=>false,'message'=>'item_type is required and must be at most 160 characters at record index '.$index.'.']);
        }
        if (!array_key_exists('quantity', $record) || !is_numeric($record['quantity'])) {
            reply(422, ['success'=>false,'message'=>'quantity must be numeric at record index '.$index.'.']);
        }
        $quantity = (float)$record['quantity'];
        if (!is_finite($quantity) || $quantity < 0 || $quantity > 99999999999.999) {
            reply(422, ['success'=>false,'message'=>'quantity is outside the allowed range at record index '.$index.'.']);
        }

        $unit = trim((string)($record['unit'] ?? 'PCS'));
        $pic = trim((string)($record['pic'] ?? ''));
        $status = trim((string)($record['status'] ?? 'Completed'));
        $sourceName = trim((string)($record['source_name'] ?? 'CSHARP_EXCEL'));
        if (strlen($unit) > 20 || strlen($pic) > 120 || strlen($status) > 40 || strlen($sourceName) > 40) {
            reply(422, ['success'=>false,'message'=>'The unit, pic, status, or source_name length exceeds the limit at record index '.$index.'.']);
        }

        $ingestRecords[] = [
            ':source_id' => $sourceId,
            ':area_code' => 'TRANSFER',
            ':recorded_at' => $recordedAt,
            ':item_type' => $itemType,
            ':quantity' => number_format($quantity, 3, '.', ''),
            ':unit' => ($unit !== '' ? $unit : 'PCS'),
            ':pic' => $pic,
            ':status' => ($status !== '' ? $status : 'Completed'),
            ':source_name' => ($sourceName !== '' ? $sourceName : 'CSHARP_EXCEL'),
        ];
    }
} elseif ($method !== 'GET') {
    header('Allow: GET');
    reply(405, ['success'=>false,'message'=>'Only GET is supported for dashboard reads.']);
}

if (!in_array($action, ['summary','live','materials','range','history','ingest','stock'], true)) {
    reply(404, ['success'=>false,'message'=>'Action not available.']);
}

try {
    $host = (string)($config['db_host'] ?? '127.0.0.1');
    $port = (string)($config['db_port'] ?? '3306');
    $database = (string)($config['db_name'] ?? 'panasonic_dashboard');
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',$host,$port,$database);
    $db = new PDO(
        $dsn,
        (string)($config['db_user'] ?? ''),
        (string)($config['db_pass'] ?? ''),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $db->exec("SET time_zone = '+07:00'");

    $db->exec("CREATE TABLE IF NOT EXISTS transfer_transactions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        source_id VARCHAR(128) NOT NULL,
        area_code VARCHAR(20) NOT NULL DEFAULT 'TRANSFER',
        recorded_at DATETIME NOT NULL,
        item_type VARCHAR(160) NOT NULL,
        quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
        unit VARCHAR(20) NOT NULL DEFAULT 'PCS',
        pic VARCHAR(120) NOT NULL DEFAULT '',
        status VARCHAR(40) NOT NULL DEFAULT 'Completed',
        source_name VARCHAR(40) NOT NULL DEFAULT 'CSHARP_EXCEL',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_transfer_source_id (source_id),
        KEY idx_transfer_area_date (area_code, recorded_at),
        KEY idx_transfer_item_type (item_type),
        KEY idx_transfer_pic (pic),
        KEY idx_transfer_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    if ($action === 'summary') {
        if ($method !== 'GET') {
            header('Allow: GET');
            reply(405, ['success'=>false,'message'=>'The summary endpoint only accepts GET.']);
        }
        $expectedKey = (string)($config['api_key'] ?? '');
        $providedKey = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
        if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
            reply(401, ['success'=>false,'message'=>'API key is invalid.']);
        }

        $today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $startToday = $today . ' 00:00:00';
        $startTomorrow = (new DateTimeImmutable($today, $tz))->modify('+1 day')->format('Y-m-d H:i:s');

        $total = (int)$db->query("SELECT COUNT(*) FROM transfer_transactions WHERE status <> 'WIP_UNDONE' AND area_code='TRANSFER'")->fetchColumn();
        $todayStmt = $db->prepare("SELECT COUNT(*) AS transactions_today,
                                          COALESCE(SUM(quantity),0) AS quantity_today
                                   FROM transfer_transactions
                                   WHERE status <> 'WIP_UNDONE' AND area_code='TRANSFER' AND recorded_at >= ? AND recorded_at < ?");
        $todayStmt->execute([$startToday, $startTomorrow]);
        $todayStats = $todayStmt->fetch(PDO::FETCH_ASSOC) ?: ['transactions_today'=>0,'quantity_today'=>0];

        $latest = $db->query("SELECT id, recorded_at, item_type, quantity, unit, pic, status
                              FROM transfer_transactions
                              WHERE status <> 'WIP_UNDONE' AND area_code='TRANSFER'
                              ORDER BY recorded_at DESC, id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $products = (int)$db->query("SELECT COUNT(DISTINCT item_type) FROM transfer_transactions WHERE status <> 'WIP_UNDONE' AND area_code='TRANSFER'")->fetchColumn();

        reply(200, [
            'success'=>true,
            'area'=>'TRANSFER',
            'database'=>'connected',
            'total_transactions'=>$total,
            'transactions_today'=>(int)$todayStats['transactions_today'],
            'quantity_today'=>(float)$todayStats['quantity_today'],
            'distinct_products'=>$products,
            'latest'=>$latest ?: null,
            'server_time'=>(new DateTimeImmutable('now',$tz))->format('Y-m-d H:i:s'),
            'message'=>'TRANSFER API connected successfully.'
        ]);
    }

    if ($action === 'stock') {
        define('WIP_CATALOG_ONLY', true);
        require_once __DIR__ . '/api/ingest_wip.php';
        $wipHost = (string)cfg('db_host','127.0.0.1');
        if ($database !== (string)cfg('db_name') || $port !== (string)cfg('db_port',3306) ||
            ($host !== $wipHost && array_diff([$host,$wipHost],['localhost','127.0.0.1']))) {
            reply(503, ['success'=>false,'message'=>'Samakan host, port dan database Transfer dengan WIP.']);
        }
        WipCatalog::schema($db);
        $lock = $db->prepare("SELECT t.id, t.produk, t.qty, t.status FROM wip_rfid_events r
             JOIN wip_transaksi t ON t.id=r.transaksi_id
             WHERE r.event_uid=? AND r.kind='REGISTER' AND r.epc=? AND t.pic='RFID WIP' FOR UPDATE");
        $seen = $db->prepare('SELECT transfer_uid, undo_uid, register_uid, epc, qty FROM wip_transfer_log
             WHERE transfer_uid=? OR undo_uid=? FOR UPDATE');
        $active = $db->prepare('SELECT transfer_uid FROM wip_transfer_log WHERE active_id=? FOR UPDATE');
        $move = $db->prepare('INSERT INTO wip_transfer_log
            (transfer_uid, register_uid, transaksi_id, active_id, epc, produk, qty, moved_at) VALUES (?,?,?,?,?,?,?,?)');
        $undo = $db->prepare('UPDATE wip_transfer_log SET undo_uid=?, undone_at=?, active_id=NULL
            WHERE transfer_uid=? AND active_id=? AND register_uid=? AND undo_uid IS NULL');
        $save = $db->prepare("INSERT INTO transfer_transactions
            (source_id,area_code,recorded_at,item_type,quantity,unit,pic,status,source_name)
            VALUES (?,'TRANSFER',?,?,?,'PCS','RFID GATE','Completed','PANASONIC_TRANSFER_RFID')
            ON DUPLICATE KEY UPDATE id=id");
        $verify = $db->prepare('SELECT quantity, source_name FROM transfer_transactions WHERE source_id=? FOR UPDATE');
        $cancel = $db->prepare("UPDATE transfer_transactions SET status='WIP_UNDONE'
            WHERE source_id IN (?,?) AND source_name='PANASONIC_TRANSFER_RFID'");
        $handled = [];
        $rejected = [];
        foreach ($ingestRecords as $index=>$record) {
            $rawRow = $records[$index];
            $uid = strtolower($record[':source_id']);
            $rid = strtolower(trim((string)($rawRow['register_id'] ?? '')));
            $kind = (string)($rawRow['kind'] ?? '');
            $target = strtolower(trim((string)($rawRow['target_id'] ?? '')));
            $epc = strtoupper(trim((string)($rawRow['epc'] ?? '')));
            $when = $record[':recorded_at'];
            $pcs = (int)$record[':quantity'];
            try {
                if (!preg_match('/^[a-f0-9]{32}$/D',$uid) || !preg_match('/^[a-f0-9]{32}$/D',$rid)
                    || $epc === '' || strlen($epc)>64 || $uid===$rid ||
                    !in_array($kind,['TRANSFER','UNDO_TRANSFER'],true) ||
                    ($kind==='UNDO_TRANSFER' && (!preg_match('/^[a-f0-9]{32}$/D',$target) || $target===$uid)) ||
                    $record[':unit']!=='PCS' || $pcs<1 || (float)$rawRow['quantity']!== (float)$pcs) {
                    throw new DomainException('Periksa EPC, ID masuk, jenis transaksi dan PCS di events.csv.');
                }
                $db->beginTransaction();
                $lock->execute([$rid,$epc]);
                $entry = $lock->fetch();
                $lock->closeCursor();
                $seen->execute([$uid,$uid]);
                $prior = $seen->fetch();
                $seen->closeCursor();
                if ($prior) {
                    if ($prior['register_uid']!==$rid || $prior['epc']!==$epc || (int)$prior['qty']!==$pcs ||
                        ($kind==='TRANSFER' ? $prior['transfer_uid']!==$uid :
                            ($prior['undo_uid']!==$uid || $prior['transfer_uid']!==$target))) {
                        throw new DomainException('ID sudah digunakan oleh transaksi lain.');
                    }
                    $db->commit();
                    $handled[]=$uid;
                    continue;
                }
                if (!$entry) throw new DomainException('REGISTER belum ada atau dibatalkan. Periksa sinkronisasi WIP.');
                if ($pcs!==(int)$entry['qty']) throw new DomainException('PCS berbeda dari transaksi masuk WIP.');
                $id = (int)$entry['id'];
                if ($kind==='TRANSFER') {
                    if ($entry['status']!=='SIAP TRANSFER') throw new DomainException('Status WIP tidak siap transfer.');
                    $active->execute([$id]);
                    $inUse = $active->fetchColumn();
                    $active->closeCursor();
                    if ($inUse!==false) throw new DomainException('Box sudah keluar. Stok tidak dikurangi lagi.');
                    $move->execute([$uid,$rid,$id,$id,$epc,$entry['produk'],$pcs,$when]);
                    $save->execute([$uid,$when,$entry['produk'],$pcs]);
                    $verify->execute([$uid]);
                    $matched = $verify->fetch();
                    $verify->closeCursor();
                    if (!$matched || (float)$matched['quantity']!==(float)$pcs ||
                        $matched['source_name']!=='PANASONIC_TRANSFER_RFID') {
                        throw new DomainException('ID bertabrakan dengan data Transfer yang berbeda.');
                    }
                } else {
                    $undo->execute([$uid,$when,$target,$id,$rid]);
                    if ($undo->rowCount()!==1) throw new DomainException('Transfer tujuan belum ada atau sudah dibatalkan.');
                    $cancel->execute([$target,$uid]);
                }
                $db->commit();
                $handled[]=$uid;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                if (!($e instanceof DomainException)) error_log('TRANSFER stock: '.$e->getMessage());
                $rejected[]=['id'=>$uid,'reason'=>$e instanceof DomainException ? $e->getMessage() : 'Gagal menyimpan stok. Cek log PHP.'];
            }
        }
        reply(200,['success'=>true,'handled'=>$handled,'rejected_details'=>$rejected]);
    }

    if ($action === 'ingest') {
        $db->beginTransaction();
        $stmt = $db->prepare("INSERT INTO transfer_transactions
            (source_id, area_code, recorded_at, item_type, quantity, unit, pic, status, source_name)
            VALUES (:source_id, :area_code, :recorded_at, :item_type, :quantity, :unit, :pic, :status, :source_name)
            ON DUPLICATE KEY UPDATE id = id");
        $inserted = 0;
        $duplicates = 0;
        foreach ($ingestRecords as $record) {
            $stmt->execute($record);
            if ($stmt->rowCount() === 1) {
                $inserted++;
            } else {
                $duplicates++;
            }
        }
        $db->commit();
        reply(200, [
            'success'=>true,
            'area'=>'TRANSFER',
            'received'=>count($ingestRecords),
            'inserted'=>$inserted,
            'duplicates_skipped'=>$duplicates,
            'message'=>'TRANSFER batch processed successfully.',
        ]);
    }

    if ($action === 'materials') {
        $items = $db->query(
            "SELECT DISTINCT item_type FROM transfer_transactions
             WHERE status <> 'WIP_UNDONE' AND area_code = 'TRANSFER' AND item_type <> ''
             ORDER BY item_type ASC LIMIT 5000"
        )->fetchAll(PDO::FETCH_COLUMN);
        reply(200, ['success'=>true,'items'=>$items]);
    }

    if ($action === 'live') {
        $date = inputText('date',10);
        if ($date === '') $date = (new DateTimeImmutable('now',$tz))->format('Y-m-d');
        $start = requireDate($date,'live');
        $end = $start->modify('+1 day');
        $params = [
            ':area'=>'TRANSFER',
            ':start'=>$start->format('Y-m-d H:i:s'),
            ':end'=>$end->format('Y-m-d H:i:s'),
        ];
        $records = rows($db,
            'SELECT id, source_id, recorded_at, item_type, quantity, unit, pic, status, source_name
             FROM transfer_transactions
             WHERE status<>\'WIP_UNDONE\' AND area_code=:area AND recorded_at>=:start AND recorded_at<:end
             ORDER BY recorded_at DESC, id DESC LIMIT 5000',
            $params
        );
        $records = array_reverse($records);
        reply(200, [
            'success'=>true,
            'area'=>'TRANSFER',
            'date'=>$date,
            'records'=>$records,
            'truncated'=>count($records)===5000,
            'server_time'=>(new DateTimeImmutable('now',$tz))->format('Y-m-d H:i:s'),
        ]);
    }

    $startText = inputText('start',10);
    $endText = inputText('end',10);
    $start = requireDate($startText,'mulai');
    $end = requireDate($endText,'akhir');
    if ($start > $end) {
        reply(422, ['success'=>false,'message'=>'Date awal lebih besar dari akhir.']);
    }
    if ($start->diff($end)->days > 366) {
        reply(422, ['success'=>false,'message'=>'The maximum date range is 366 days.']);
    }
    $params = [
        ':area'=>'TRANSFER',
        ':start'=>$start->format('Y-m-d H:i:s'),
        ':end'=>$end->modify('+1 day')->format('Y-m-d H:i:s'),
    ];
    $where = 'status<>\'WIP_UNDONE\' AND area_code=:area AND recorded_at>=:start AND recorded_at<:end';
    $item = inputText('item',160);
    $q = $action === 'history' ? inputText('q',160) : '';
    addFilter($where,$params,$item,$q);

    if ($action === 'range') {
        $limit = limitInt('limit',10000,10000);
        $limit = max(1,$limit);
        $sql = 'SELECT id, source_id, recorded_at, item_type, quantity, unit, pic, status, source_name
                FROM transfer_transactions WHERE '.$where.' ORDER BY recorded_at DESC, id DESC LIMIT '.$limit;
        $records = array_reverse(rows($db,$sql,$params));
        reply(200, [
            'success'=>true,
            'area'=>'TRANSFER',
            'start'=>$startText,
            'end'=>$endText,
            'records'=>$records,
            'truncated'=>count($records)===$limit,
        ]);
    }

    if ($action === 'history') {
        $limit = max(1,limitInt('limit',100,500));
        $offset = limitInt('offset',0,1000000);
        $stmt = $db->prepare('SELECT COUNT(*) FROM transfer_transactions WHERE '.$where);
        $stmt->execute($params);
        $count = (int)$stmt->fetchColumn();
        $sql = 'SELECT id, source_id, recorded_at, item_type, quantity, unit, pic, status, source_name
                FROM transfer_transactions WHERE '.$where.' ORDER BY recorded_at DESC, id DESC
                LIMIT '.$limit.' OFFSET '.$offset;
        reply(200, [
            'success'=>true,
            'count'=>$count,
            'records'=>rows($db,$sql,$params),
            'offset'=>$offset,
            'limit'=>$limit,
        ]);
    }
} catch (PDOException $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    error_log('TRANSFER API database error: '.$e->getMessage());
    reply(503, ['success'=>false,'message'=>'The TRANSFER database is currently unavailable.']);
} catch (Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
    error_log('TRANSFER read API error: '.$e->getMessage());
    reply(500, ['success'=>false,'message'=>'An internal error occurred while reading TRANSFER data.']);
}

    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
date_default_timezone_set('Asia/Jakarta');
function transferEsc($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$historyStart = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('-29 days')->format('Y-m-d');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0056a6">

<meta name="description" content="Panasonic TRANSFER — live outgoing material analytics">
<title>TRANSFER Analytics — Panasonic</title>
<style>

:root {
    color-scheme: light;
    --blue: #0056a6;
    --blue-dark: #073b75;
    --blue-ink: #112d4b;
    --blue-light: #eaf4ff;
    --blue-bright: #1688e8;
    --muted: #71869e;
    --line: #dbe7f3;
    --surface: #ffffff;
    --bg: #f5faff;
    --green: #18855c;
    --amber: #f1b847;
    --danger: #c8434c;
    --shadow: 0 16px 50px rgba(8,58,105,.075);
    --radius: 20px;
}
* {
    box-sizing: border-box;
}
body {
    margin: 0;
    min-height: 100vh;
    background: radial-gradient(ellipse at 92% 0%,#e8f4ff,transparent 36%),var(--bg);
    color: var(--blue-ink);
    font: 14px/1.5 'Segoe UI', Arial, sans-serif;
}
body:before {
    content: '';
    position: fixed;
    inset: 0;
    z-index: -1;
    background-image: linear-gradient(#075da50a 1px,transparent 1px),linear-gradient(90deg,#075da50a 1px,transparent 1px);
    background-size: 35px 35px;
    pointer-events: none;
}
button,input,select {
    font: inherit;
}
button {
    cursor: pointer;
}
a {
    color: inherit;
    text-decoration: none;
}
button:focus-visible,input:focus-visible,select:focus-visible,a:focus-visible {
    outline: 3px solid #4ba4f6;
    outline-offset: 3px;
}
[hidden] {
    display: none !important;
}
.shell {
    max-width: 1680px;
    margin: auto;
    padding: 0 30px 50px;
}
.connection {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 11px;
    font-weight: 800;
    color: #8b671c;
}
.connection-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #f1b847;
    box-shadow: 0 0 0 5px #f1b84723;
}
.connection.online {
    color: #18855c;
}
.connection.online .connection-dot {
    background: #18855c;
    box-shadow: 0 0 0 5px #18855c22;
}
.connection.offline {
    color: #b83f4b;
}
.connection.offline .connection-dot {
    background: #d34a56;
    box-shadow: 0 0 0 5px #d34a5622;
}
.btn {
    border: 1px solid #c9dced;
    background: #fff;
    color: var(--blue-dark);
    padding: 10px 14px;
    border-radius: 11px;
    font-weight: 750;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    white-space: nowrap;
}
.btn:hover {
    border-color: #8ec4f1;
    box-shadow: 0 8px 24px #0056a620;
}
.btn.primary {
    background: var(--blue);
    border-color: var(--blue);
    color: white;
}
.btn.primary:hover {
    background: #004887;
}
.btn.ghost {
    border-color: #dce8f2;
    background: #f7fbff;
}
.btn.icon {
    min-width: 42px;
    padding: 10px;
}
.btn svg {
    width: 17px;
    height: 17px;
    flex: none;
}
.hero {
    position: relative;
    isolation: isolate;
    min-height: 195px;
    margin: 25px 0 20px;
    border-radius: 23px;
    overflow: hidden;
    color: #fff;
    background: radial-gradient(ellipse at 80% 35%,#1675bd 0%,transparent 35%),linear-gradient(110deg,#093e78,#062d5b 62%,#061e3c);
    box-shadow: 0 20px 55px #063c732b;
    display: flex;
    align-items: center;
}
.hero:before {
    content: '';
    position: absolute;
    inset: 0;
    background: repeating-linear-gradient(120deg,transparent 0 25px,#ffffff07 25px 26px);
    pointer-events: none;
}
.hero:after {
    content: '';
    position: absolute;
    width: 460px;
    height: 460px;
    border: 1px solid #ffffff1b;
    border-radius: 50%;
    top: -325px;
    right: -50px;
}
.hero-copy {
    position: relative;
    z-index: 4;
    padding: 29px 36px;
    max-width: 65%;
}
.hero-kicker {
    color: #c4e3ff;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .17em;
}
.hero h1 {
    margin: 8px 0;
    font-size: clamp(30px,3vw,46px);
    letter-spacing: -.05em;
    line-height: 1.1;
}
.hero p {
    color: #c6e0f5;
    font-size: 13px;
    margin: 0;
    max-width: 510px;
}

.section {
    border: 1px solid var(--line);
    background: var(--surface);
    box-shadow: var(--shadow);
    border-radius: var(--radius);
    margin-bottom: 18px;
    overflow: hidden;
}
.chart-section {
    min-height: 550px;
}
.section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 23px 26px 12px;
}
.section-kicker {
    font-size: 10px;
    color: var(--blue);
    letter-spacing: .17em;
    font-weight: 900;
}
.section-title {
    margin: 5px 0 0;
    font-size: clamp(18px,2vw,23px);
    letter-spacing: -.03em;
}
.section-subtitle {
    color: var(--muted);
    font-size: 12px;
    margin: 5px 0 0;
}
.chart-actions {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: wrap;
}
.live-pill {
    background: #e8f8f0;
    color: #18784e;
    font-weight: 850;
    font-size: 10px;
    padding: 9px 12px;
    border-radius: 99px;
    display: inline-flex;
    gap: 7px;
    align-items: center;
}
.live-pill:before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #20a467;
    box-shadow: 0 0 0 4px #20a46720;
}

.chart-stage {
    min-height: 390px;
    position: relative;
    margin: 10px 22px 0;
    border-radius: 14px;
    background: linear-gradient(180deg,#fbfdff,#ffffff);
    border: 1px solid #e8eff7;
    overflow: hidden;
}
.chart-stage svg {
    width: 100%;
    height: 390px;
    display: block;
}
.chart-tooltip {
    position: absolute;
    z-index: 4;
    pointer-events: none;
    background: #082b4ef0;
    color: white;
    padding: 10px 13px;
    border-radius: 10px;
    font-size: 12px;
    max-width: 240px;
    box-shadow: 0 12px 30px #0002;
    white-space: pre-line;
}
.chart-foot {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
    padding: 17px 26px 23px;
    color: var(--muted);
    font-size: 11px;
}
.chart-legend {
    display: flex;
    align-items: center;
    gap: 8px;
}
.chart-legend i {
    width: 12px;
    height: 4px;
    border-radius: 99px;
    background: #1688e8;
}
.section:fullscreen {
    border: none;
    border-radius: 0;
    display: flex;
    flex-direction: column;
    background: #fff;
}
.section:fullscreen .chart-stage {
    flex: 1;
    min-height: 0;
}
.section:fullscreen .chart-stage svg {
    height: 100%;
}
.section:fullscreen .section-head {
    padding: 25px 35px;
}
.section:fullscreen .chart-foot {
    padding: 16px 35px;
}
.action-strip {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 18px 21px;
}
.action-caption {
    flex: 1;
    min-width: 220px;
}
.action-caption strong {
    font-size: 14px;
    display: block;
}
.action-caption small {
    color: var(--muted);
}
.drawer {
    display: none;
    padding: 0 24px 24px;
}
.drawer.open {
    display: block;
}

.drawer-title {
    font-size: 15px;
    font-weight: 850;
    margin: 3px 0 17px;
}
.filter-grid {
    display: grid;
    grid-template-columns: 1.5fr 1fr 1fr 1fr;
    gap: 15px;
    align-items: end;
}
.field {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 0;
}
.field label {
    font-size: 11px;
    font-weight: 850;
    color: #58718b;
}
.field input,.field select {
    background: #fbfdff;
    border: 1px solid #cfdfea;
    border-radius: 11px;
    min-height: 44px;
    padding: 11px 12px;
    color: #153956;
    width: 100%;
}
.field small {
    color: var(--muted);
    font-size: 10px;
}
.combo {
    position: relative;
}
.combo-control {
    display: flex;
    gap: 6px;
    align-items: center;
}
.combo-control input {
    flex: 1;
}
.combo-toggle {
    min-width: 42px;
    min-height: 44px;
    background: #eef7ff;
    color: var(--blue);
    border: 1px solid #cfdfea;
    border-radius: 11px;
}
.combo-options {
    position: absolute;
    left: 0;
    right: 0;
    top: calc(100% + 4px);
    z-index: 25;
    border: 1px solid #d2e2ef;
    background: #fff;
    border-radius: 12px;
    max-height: 205px;
    overflow-y: auto;
    box-shadow: 0 15px 32px #073b7526;
    padding: 5px;
}
.combo-options button {
    display: block;
    border: 0;
    background: #fff;
    width: 100%;
    text-align: left;
    padding: 10px 11px;
    border-radius: 7px;
    color: #2b4a67;
}
.combo-options button:hover,.combo-options button.active {
    background: #eaf4ff;
    color: #0056a6;
}
.filter-actions {
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    margin-top: 19px;
}
.detail-stage {
    margin-top: 18px;
    border: 1px solid #e5eef6;
    border-radius: 14px;
    overflow: hidden;
    background: #fbfdff;
}
.detail-stage svg {
    width: 100%;
    height: 300px;
    display: block;
}
.detail-caption {
    padding: 10px 14px;
    color: var(--muted);
    font-size: 11px;
    border-top: 1px solid #e5eef6;
}
.history-date-toolbar {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 10px;
    margin: 0 0 12px;
}
.history-date-toolbar label {
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 12px;
    font-weight: 700;
    color: #375878;
}
.history-date-toolbar input[type="date"] {
    min-width: 170px;
    padding: 10px 12px;
    border: 1px solid #cbddec;
    border-radius: 10px;
    background: #fff;
    color: #173b60;
}
.history-date-toolbar .btn {
    min-height: 42px;
}
.history-tools {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 14px;
}
.history-tools input {
    flex: 1;
    min-width: 210px;
    max-width: 430px;
}
.history-scroll {
    max-height: 540px;
    overflow: auto;
    border: 1px solid #e2edf6;
    border-radius: 12px;
}

.history-trend-panel {
    margin: 0 0 16px;
    padding: 16px;
    border: 1px solid #dce8f4;
    border-radius: 14px;
    background: linear-gradient(180deg,#fff,#fbfdff);
    box-shadow: 0 8px 24px rgba(8,58,105,.045);
}
.history-trend-head {
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:10px;
}
.history-trend-head h4 {
    margin:0;
    color:#173b60;
    font-size:16px;
    font-weight:800;
    letter-spacing:-.025em;
}
.history-trend-meta {
    margin-top:4px;
    color:#7890a8;
    font-size:11px;
}
.history-trend-stage {
    width:100%;
    overflow-x:auto;
    border:1px solid #e5edf6;
    border-radius:11px;
    background:
      linear-gradient(#f5f9fe 1px,transparent 1px),
      linear-gradient(90deg,#f5f9fe 1px,transparent 1px),
      #fff;
    background-size:34px 34px;
}
.history-trend-stage svg {
    display:block;
    width:100%;
    min-width:760px;
    height:330px;
}
.history-trend-legend {
    display:flex;
    flex-wrap:wrap;
    gap:7px;
    padding:11px 0 2px;
}
.history-trend-legend button {
    display:inline-flex;
    align-items:center;
    gap:7px;
    max-width:240px;
    padding:6px 9px;
    border:1px solid #dbe7f3;
    border-radius:8px;
    background:#fff;
    color:#486681;
    font-size:11px;
    font-weight:650;
    cursor:pointer;
}
.history-trend-legend button[aria-pressed="false"] {
    opacity:.42;
    background:#f3f6fa;
}
.history-trend-legend i {
    width:17px;
    height:3px;
    border-radius:99px;
    flex:0 0 auto;
}
.history-trend-legend span {
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
}
.history-trend-foot {
    display:flex;
    align-items:center;
    justify-content:space-between;
    flex-wrap:wrap;
    gap:8px;
    padding-top:9px;
    color:#8095aa;
    font-size:10px;
}
@media(max-width:700px) {
    .history-trend-panel { padding:12px; }
    .history-trend-stage svg { height:295px; }
}
.history-table {
    width: 100%;
    min-width: 800px;
    border-collapse: collapse;
    font-size: 12px;
}
.history-table th {
    position: sticky;
    top: 0;
    z-index: 2;
    background: #eaf4ff;
    color: #4b6c8b;
    text-align: left;
    padding: 12px;
    white-space: nowrap;
    font-size: 10px;
    letter-spacing: .08em;
    text-transform: uppercase;
}
.history-table td {
    padding: 12px;
    border-bottom: 1px solid #edf3f8;
    color: #355571;
}
.history-table tbody tr:hover {
    background: #f4faff;
}
.history-table td.material {
    color: #174a78;
    font-weight: 850;
}
.history-table td.qty {
    font-weight: 900;
}
.history-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 12px;
    color: var(--muted);
    font-size: 11px;
}
.history-pagination {
    display: flex;
    gap: 8px;
}
.notice {
    padding: 13px 16px;
    margin: 0 22px 12px;
    background: #f0f7ff;
    border: 1px solid #d9eafa;
    border-radius: 11px;
    color: #54718d;
    font-size: 12px;
}
.notice.error {
    background: #fff2f2;
    color: #a5424b;
    border-color: #f0ced1;
}
.empty {
    color: #8296a9;
    text-align: center;
    padding: 32px 12px;
}
.footer {
    color: #8599ac;
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    font-size: 11px;
    padding: 16px 0;
}
@media (max-width: 1000px) {
    .filter-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
}
@media (max-width: 700px) {
    .shell { padding: 0 12px 28px; }
    .hero { margin: 13px 0; min-height: 172px; }
    .hero-copy { padding: 24px 20px; max-width: 85%; }
    .section-head { padding: 17px 15px 12px; flex-wrap: wrap; }
    .chart-stage { margin: 9px 10px; }
    .chart-stage svg { height: 315px; }
    .chart-section { min-height: 450px; }
    .chart-foot { padding: 10px 15px 16px; }
    .filter-grid { grid-template-columns: 1fr; }
    .drawer { padding: 0 13px 16px; }
    .action-strip { padding: 15px; }
    .notice { margin: 0 10px 10px; }
}


::selection {
    background: #c7e8ff;
    color: #073b75;
}
button:disabled {
    cursor: not-allowed;
    opacity: .52;
    transform: none !important;
    box-shadow: none !important;
}
input::placeholder {
    color: #96aabd;
    opacity: 1;
}
input[type="search"]::-webkit-search-cancel-button {
    cursor: pointer;
}
input[type="date"] {
    min-width: 0;
    color-scheme: light;
}
input[type="date"]::-webkit-calendar-picker-indicator {
    cursor: pointer;
    opacity: .7;
}
input[type="date"]:hover::-webkit-calendar-picker-indicator {
    opacity: 1;
}
input[type="search"]:focus,
input[type="date"]:focus,
select:focus {
    background: #ffffff;
    border-color: #429ae3;
    box-shadow: 0 0 0 4px #429ae315;
}
select {
    cursor: pointer;
}
.hero-kicker {
    display: inline-flex;
    align-items: center;
    gap: 10px;
}
.hero-kicker:before {
    content: '';
    display: inline-block;
    width: 20px;
    height: 3px;
    border-radius: 4px;
    background: #88c8f9;
}
.hero-copy {
    text-shadow: 0 2px 15px #031d3c20;
}
.chart-section:hover {
    box-shadow: 0 20px 56px #064b8c15;
}
.chart-actions .btn {
    min-height: 40px;
}
.chart-stage:before {
    content: '';
    position: absolute;
    inset: 0;
    pointer-events: none;
    background-image: radial-gradient(#a6c9e629 .65px,transparent .65px);
    background-size: 18px 18px;
    opacity: .35;
}
.chart-stage svg {
    position: relative;
    z-index: 1;
}
.chart-stage svg circle:hover {
    stroke-width: 4;
}
.chart-stage svg circle:focus {
    outline: none;
    stroke: #efb83e;
    stroke-width: 4;
}
.chart-legend {
    font-variant-numeric: tabular-nums;
}
.chart-foot {
    border-top: 1px solid #edf3f9;
    margin-top: 16px;
}
.chart-section:fullscreen {
    height: 100vh;
    width: 100vw;
}
.chart-section:fullscreen .chart-stage {
    margin: 0 30px;
}
.chart-section:fullscreen .chart-stage svg {
    min-height: 0;
}
.action-strip .btn {
    min-height: 44px;
}
.action-caption small {
    display: block;
    margin-top: 3px;
}
.drawer {
    border-top: 1px solid #e7eff7;
    padding-top: 20px;
}
.drawer-title {
    display: flex;
    align-items: center;
    gap: 9px;
}
.drawer-title:before {
    content: '';
    width: 4px;
    height: 18px;
    border-radius: 4px;
    background: var(--blue-bright);
}
.combo-options {
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: #a3c5e2 transparent;
}
.combo-options::-webkit-scrollbar {
    width: 7px;
}
.combo-options::-webkit-scrollbar-thumb {
    background: #a3c5e2;
    border-radius: 8px;
}
.combo-options button {
    overflow-wrap: anywhere;
}
.combo-options button:focus-visible {
    outline-offset: -2px;
}
.history-scroll {
    scrollbar-width: thin;
    scrollbar-color: #b2cee6 transparent;
    overscroll-behavior: contain;
}
.history-table tbody tr:last-child td {
    border-bottom: none;
}
.history-table td {
    font-variant-numeric: tabular-nums;
}
.history-table td:nth-child(1) {
    white-space: nowrap;
}
.history-table td:nth-child(3) {
    white-space: nowrap;
}
.history-table td:nth-child(5) {
    white-space: nowrap;
}
.history-table td:nth-child(6) {
    color: #71869e;
}
.history-pagination .btn {
    padding: 8px 11px;
    font-size: 11px;
}
.history-footer {
    flex-wrap: wrap;
}
.notice {
    line-height: 1.65;
}
.connection {
    white-space: nowrap;
}
@media (min-width: 1500px) {
    .chart-stage svg {
        height: 450px;
    }
    .chart-section {
        min-height: 615px;
    }
    .hero {
        min-height: 215px;
    }
}
@media (max-width: 1150px) {
    .section-head {
        align-items: flex-start;
    }
    .chart-actions {
        justify-content: flex-end;
    }
    .hero-copy {
        max-width: 70%;
    }
}
@media (max-width: 850px) {
    .hero-copy {
        max-width: 78%;
    }
    .action-caption {
        flex-basis: 100%;
    }
    .history-tools input {
        max-width: none;
    }
}
@media (max-width: 520px) {
    .hero h1 {
        font-size: 29px;
    }
    .hero-kicker {
        font-size: 9px;
        letter-spacing: .1em;
    }
    .hero p {
        font-size: 11px;
    }
    .section-title {
        font-size: 19px;
    }
    .section-subtitle {
        font-size: 11px;
    }
    .chart-actions {
        width: 100%;
        justify-content: space-between;
    }
    .chart-actions .btn {
        font-size: 11px;
    }
    .chart-stage svg {
        height: 280px;
    }
    .chart-foot {
        font-size: 10px;
    }
    .history-pagination {
        width: 100%;
    }
    .history-pagination .btn {
        flex: 1;
    }
}
@media print {
    .topbar,.action-strip,.chart-actions,.footer {
        display: none !important;
    }
    .shell {
        max-width: none;
        padding: 0;
    }
    .section {
        box-shadow: none;
        break-inside: avoid;
    }
    .drawer.open {
        display: block;
    }
}

html { overflow-x: hidden; }
.topbar {
    display: flex;
    align-items: center;
    gap: 24px;
    width: 100%;
    min-height: 86px;
    padding: 14px clamp(18px, 3vw, 48px);
    position: sticky;
    top: 0;
    z-index: 50;
    background: rgba(255,255,255,.97);
    border-bottom: 1px solid #d9e7f4;
    box-shadow: 0 5px 20px rgba(15,66,112,.045);
    backdrop-filter: blur(14px);
}
.panasonic-block {
    display: flex;
    align-items: center;
    min-width: 270px;
    flex-shrink: 0;
}
.panasonic-block > span { display: block; }
.panasonic-logo {
    display: block;
    width: 225px;
    max-width: 100%;
    height: auto;
    object-fit: contain;
    object-position: left center;
}
.panasonic-caption {
    display: block;
    margin-top: 2px;
    color: #7890a8;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .13px;
    line-height: 1.3;
    white-space: nowrap;
}
.topbar-heading {
    display: grid;
    padding-left: 24px;
    border-left: 1px solid #d9e5f0;
}
.topbar-heading strong {
    color: #193956;
    font-size: 14px;
    font-weight: 700;
    white-space: nowrap;
}
.topbar-space { flex: 1; }
.online-state {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    color: #56748f;
    background: #f8fbff;
    border: 1px solid #d9e7f4;
    border-radius: 9px;
    font-size: 9px;
    font-weight: 900;
    letter-spacing: .7px;
    white-space: nowrap;
}
.online-dot {
    width: 6px;
    height: 6px;
    flex-shrink: 0;
    border-radius: 50%;
    background: #2694df;
    box-shadow: 0 0 0 4px rgba(38,148,223,.1);
}
.clock-block {
    min-width: 110px;
    padding-left: 20px;
    border-left: 1px solid #d9e5f0;
    text-align: right;
}
.clock-time {
    display: block;
    color: #173a5b;
    font-size: 20px;
    font-weight: 700;
    letter-spacing: .7px;
    font-variant-numeric: tabular-nums;
    line-height: 1.25;
}
.clock-date {
    display: block;
    margin-top: 4px;
    color: #8194a8;
    font-size: 10px;
    white-space: nowrap;
}
.api-connection-sr {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
    white-space: nowrap;
}
@media (max-width: 950px) {
    .topbar { gap: 15px; }
    .panasonic-block { min-width: 235px; }
    .panasonic-logo { width: 205px; }
    .topbar-heading { padding-left: 15px; }
    .online-state { display: none; }
}
@media (max-width: 700px) {
    .topbar { min-height: 74px; padding: 11px 14px; gap: 10px; }
    .panasonic-block { min-width: 0; flex: 1 1 175px; }
    .panasonic-logo { width: 175px; }
    .panasonic-caption { font-size: 7px; white-space: normal; }
    .topbar-heading { display: none; }
    .clock-block { min-width: 75px; padding-left: 10px; }
    .clock-time { font-size: 14px; }
    .clock-date { font-size: 8px; }
}
@media (max-width: 390px) {
    .panasonic-logo { width: 145px; }
    .panasonic-caption { font-size: 6.5px; }
    .clock-time { font-size: 13px; }
}

.topbar.panasonic-nav {
  position:relative !important; top:auto !important; isolation:isolate !important;
  width:100% !important; min-height:58px !important; height:auto !important;
  display:flex !important; align-items:center !important; flex-wrap:nowrap !important;
  gap:18px !important; padding:8px clamp(16px,2.2vw,30px) !important;
  background:linear-gradient(90deg,rgba(255,255,255,.99),rgba(248,252,255,.96)) !important;
  border:0 !important; border-bottom:1px solid rgba(0,86,166,.13) !important;
  border-radius:0 !important; box-shadow:0 5px 24px rgba(12,65,115,.045) !important;
  backdrop-filter:none !important;
}
.topbar.panasonic-nav::after { content:"" !important; position:absolute !important; z-index:-1 !important; left:0 !important; right:0 !important; bottom:-1px !important; height:1px !important; background:linear-gradient(90deg,transparent,rgba(22,136,232,.32) 18%,rgba(22,136,232,.08) 50%,rgba(22,136,232,.32) 82%,transparent) !important; }
.topbar .panasonic-block { display:flex !important; align-items:center !important; flex:0 0 210px !important; min-width:210px !important; gap:9px !important; margin:0 !important; padding:0 !important; border:0 !important; background:transparent !important; box-shadow:none !important; text-decoration:none !important; }
.topbar .panasonic-block > span { display:block !important; width:auto !important; }
.topbar .panasonic-logo { display:block !important; width:168px !important; max-width:100% !important; height:auto !important; max-height:none !important; object-fit:contain !important; }
.topbar .panasonic-caption { display:block !important; margin:3px 0 0 !important; color:#7890a8 !important; font:700 7px/1.3 Inter,"Segoe UI",Arial,sans-serif !important; letter-spacing:.13px !important; white-space:nowrap !important; }
.topbar .topbar-heading { display:flex !important; align-items:center !important; flex:0 1 auto !important; margin:0 !important; padding:0 0 0 20px !important; border:0 !important; border-left:1px solid #d9e5f0 !important; background:transparent !important; }
.topbar .topbar-heading strong { color:#193956 !important; font:700 12px/1.3 Inter,"Segoe UI",Arial,sans-serif !important; letter-spacing:.15px !important; white-space:nowrap !important; }
.topbar .topbar-space { flex:1 1 auto !important; min-width:12px !important; }
.topbar .online-state { display:inline-flex !important; flex:0 0 auto !important; align-items:center !important; gap:8px !important; margin:0 0 0 4px !important; padding:8px 11px !important; color:#56748f !important; background:#f8fbff !important; border:1px solid #d9e7f4 !important; border-radius:8px !important; font:800 8px/1.2 Inter,"Segoe UI",Arial,sans-serif !important; letter-spacing:.6px !important; white-space:nowrap !important; }
.topbar .online-dot { flex:0 0 6px !important; width:6px !important; height:6px !important; }
.topbar .clock-block { display:flex !important; flex:0 0 auto !important; flex-direction:column !important; justify-content:center !important; min-width:100px !important; margin:0 !important; padding:0 0 0 16px !important; border:0 !important; border-left:1px solid #d9e5f0 !important; text-align:right !important; }
.topbar .clock-time { display:block !important; margin:0 !important; color:#173a5b !important; font:700 17px/1.2 Inter,"Segoe UI",Arial,sans-serif !important; letter-spacing:.5px !important; }
.topbar .clock-date { display:block !important; margin:3px 0 0 !important; color:#8194a8 !important; font:400 9px/1.25 Inter,"Segoe UI",Arial,sans-serif !important; white-space:nowrap !important; }
.api-connection-sr { position:absolute !important; width:1px !important; height:1px !important; overflow:hidden !important; clip-path:inset(50%) !important; white-space:nowrap !important; }
.shell { max-width:1900px !important; padding:18px 30px 42px !important; }
.hero { display:flex !important; align-items:center !important; justify-content:flex-start !important; min-height:110px !important; height:110px !important; margin:0 0 12px !important; padding:14px 26px !important; border-radius:10px !important; background:linear-gradient(112deg,#07569b 0%,#103f6b 58%,#172b40 100%) !important; box-shadow:0 7px 18px rgba(10,45,78,.10) !important; cursor:default !important; }
.hero::before { background:repeating-linear-gradient(120deg,transparent 0 25px,#ffffff07 25px 26px) !important; }
.hero-copy { position:relative !important; z-index:4 !important; max-width:100% !important; padding:0 !important; }
.hero-kicker { margin:0 0 7px !important; color:#b9dcff !important; font:800 8px/1.2 Inter,"Segoe UI",Arial,sans-serif !important; letter-spacing:1.4px !important; }
.hero h1 { margin:0 !important; color:#fff !important; font:750 clamp(24px,2.4vw,34px)/1.05 Inter,"Segoe UI",Arial,sans-serif !important; letter-spacing:-.9px !important; }
.hero p { display:none !important; }
.transfer-back-row { display:flex !important; visibility:visible !important; position:relative !important; z-index:20 !important; justify-content:flex-start !important; align-items:center !important; margin:0 0 14px !important; min-height:36px !important; }
.transfer-back-button { display:inline-flex !important; visibility:visible !important; align-items:center !important; gap:8px !important; padding:9px 13px !important; border:1px solid #d7e0e6 !important; border-radius:4px !important; background:#fff !important; color:#425d72 !important; font:800 9px/normal Inter,"Segoe UI",Arial,sans-serif !important; letter-spacing:.55px !important; text-decoration:none !important; box-shadow:none !important; transition:.18s ease !important; }
.transfer-back-button:hover { border-color:#9bb6cc !important; color:#0041c0 !important; background:#fafdff !important; }
@media(max-width:950px) { .topbar.panasonic-nav { gap:12px !important; } .topbar .panasonic-block { flex-basis:190px !important; min-width:190px !important; } .topbar .panasonic-logo { width:155px !important; } }
@media(max-width:700px) {
 .topbar.panasonic-nav { min-height:54px !important; height:auto !important; flex-wrap:nowrap !important; gap:10px !important; padding:8px 13px !important; }
 .topbar .panasonic-block { min-width:0 !important; flex:1 1 180px !important; }
 .topbar .panasonic-logo { width:145px !important; }
 .topbar .panasonic-caption { font-size:6px !important; white-space:nowrap !important; }
 .topbar .topbar-heading,.topbar .online-state { display:none !important; }
 .topbar .clock-block { flex:0 0 82px !important; min-width:82px !important; margin-left:auto !important; padding-left:10px !important; }
 .topbar .clock-time { font-size:13px !important; } .topbar .clock-date { font-size:7px !important; }
 .shell { padding:14px 12px 24px !important; }
 .hero { min-height:95px !important; height:95px !important; padding:12px 18px !important; border-radius:8px !important; }
 .hero h1 { font-size:clamp(22px,5vw,30px) !important; }
 .transfer-back-row { margin-bottom:12px !important; }
}

:root { --radius: 16px; --shadow: 0 6px 22px rgba(13,58,102,.055); }

html, body, button, input, select, textarea, table {
  font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
body {
  color: #122b46 !important;
  background: linear-gradient(135deg, #fff 0%, #f5faff 54%, #eaf4ff 100%) !important;
}

.hero { overflow: hidden !important; }
.hero::after {
  content: '' !important;
  display: block !important;
  position: absolute !important;
  z-index: 1 !important;
  top: 0 !important; right: 0 !important; left: auto !important; bottom: auto !important;
  width: 43% !important; height: 100% !important;
  border: 0 !important; border-radius: 0 !important;
  pointer-events: none;
  background-image:
    linear-gradient(90deg, #103f6b 0%, rgba(16,63,107,.78) 10%, rgba(16,63,107,.18) 38%, rgba(16,63,107,0) 65%),
    url("Transfer.jpeg") !important;
  background-size: cover !important;
  background-position: center 62% !important;
  background-repeat: no-repeat !important;
}

.section, .stat { border-radius: 16px; border-color: #dce8f4; box-shadow: var(--shadow); }
.section-head { padding: 16px 22px 12px; border-bottom: 1px solid #edf3f9; }
.section-kicker { letter-spacing: .12em; }
.section-title { color: #173957; font-weight: 700; }

.btn {
  min-height: 42px; border-radius: 10px; border-color: #d5e5f4;
  color: #15528b; font-size: 13px; font-weight: 700; box-shadow: none;
}
.btn.primary {
  color: #fff; border-color: transparent;
  background: linear-gradient(135deg, #0866b8, #073b75);
  box-shadow: 0 5px 14px rgba(0,86,166,.12);
}
.btn.primary:hover { background: linear-gradient(135deg, #0866b8, #073b75); filter: brightness(1.04); }
#fullscreen.btn.primary { background: #0056a6; border-color: #0056a6; box-shadow: none; }
.live-pill { background: #eef5fb; color: #315b7e; }
.live-pill:before { background: #1684d0; box-shadow: 0 0 0 4px #1684d020; }

.action-strip { gap: 6px; padding: 6px; }
.action-strip .btn {
  min-height: 40px; padding: 9px 14px; border-radius: 9px;
  color: #45617f; background: transparent; border-color: transparent;
  font-size: 12px; font-weight: 800; box-shadow: none;
}
.action-strip .btn:hover { color: #0056a6; background: #edf6ff; border-color: #d5e8f8; }
.action-strip .btn[aria-expanded="true"],
.action-strip .btn[aria-expanded="true"]:hover {
  color: #fff; border-color: transparent;
  background: linear-gradient(135deg, #0866b8, #073b75);
  box-shadow: 0 6px 16px rgba(0,86,166,.18);
}

.field input, .field select, .history-date-toolbar input[type="date"] {
  min-height: 42px; background: #fff; border: 1px solid #d7e3ef; border-radius: 10px; font-size: 12px;
}
.field input:focus, .field select:focus, .history-date-toolbar input[type="date"]:focus {
  outline: 0; border-color: #1688e8; box-shadow: 0 0 0 3px rgba(22,136,232,.1);
}
.history-table th { background: #f2f8fe; color: #56718c; border-bottom: 1px solid #e1ebf5; }
.history-table td { color: #3e5b77; }

@media (max-width: 760px) {
  .hero::after { width: 48% !important; background-position: center 40% !important; }
}


:root {
    --blue: #0041c0;
    --blue-dark: #073b75;
    --blue-ink: #172b40;
    --muted: #718096;
    --line: #dce4ec;
    --bg: #f1f3f5;
    --surface: #ffffff;
    --shadow: 0 8px 22px rgba(19, 43, 66, .055);
    --radius: 11px;
}
html, body {
    background: #f1f3f5 !important;
    color: #172b40 !important;
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
body {
    font-size: 14px !important;
    line-height: 1.5 !important;
}
body:before { display: none !important; }

.topbar {
    display: flex !important;
    align-items: center !important;
    min-height: 58px !important;
    height: auto !important;
    padding: 8px clamp(16px, 2.2vw, 30px) !important;
    gap: 18px !important;
    background: linear-gradient(90deg, rgba(255,255,255,.99), rgba(248,252,255,.96)) !important;
    border-bottom: 1px solid rgba(0,86,166,.13) !important;
    box-shadow: 0 5px 24px rgba(12,65,115,.045) !important;
    backdrop-filter: none !important;
}
.topbar .panasonic-block {
    display: flex !important;
    align-items: center !important;
    min-width: 210px !important;
    flex: 0 0 auto !important;
    gap: 9px !important;
    margin: 0 !important;
    padding: 0 !important;
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    text-decoration: none !important;
}
.topbar .panasonic-block > span { display: block !important; }
.topbar .panasonic-logo {
    display: block !important;
    width: 168px !important;
    max-width: 100% !important;
    max-height: none !important;
    height: auto !important;
    object-fit: contain !important;
}
.topbar .panasonic-caption {
    display: block !important;
    margin-top: 3px !important;
    color: #718096 !important;
    font: 700 7px/1.3 Inter, "Segoe UI", Arial, sans-serif !important;
    letter-spacing: .13px !important;
    white-space: nowrap !important;
}
.topbar .topbar-heading {
    display: grid !important;
    gap: 5px !important;
    margin: 0 !important;
    padding: 0 0 0 16px !important;
    border: 0 !important;
    border-left: 1px solid #d9e5f0 !important;
    background: transparent !important;
}
.topbar .topbar-heading strong {
    color: #193956 !important;
    font: 700 11px/1.3 Inter, "Segoe UI", Arial, sans-serif !important;
    letter-spacing: .2px !important;
    white-space: nowrap !important;
}
.topbar .topbar-space { flex: 1 1 auto !important; }
.topbar .online-state {
    display: inline-flex !important;
    align-items: center !important;
    gap: 8px !important;
    margin: 0 !important;
    padding: 7px 10px !important;
    color: #718096 !important;
    background: transparent !important;
    border: 0 !important;
    border-radius: 0 !important;
    font: 800 8px/1.2 Inter, "Segoe UI", Arial, sans-serif !important;
    letter-spacing: .12em !important;
    text-transform: uppercase !important;
    white-space: nowrap !important;
}
.topbar .online-dot {
    flex: 0 0 6px !important;
    width: 6px !important;
    height: 6px !important;
}
.topbar .clock-block {
    display: block !important;
    flex: 0 0 auto !important;
    min-width: 82px !important;
    margin: 0 !important;
    padding: 0 0 0 12px !important;
    border: 0 !important;
    border-left: 1px solid #d9e5f0 !important;
    text-align: right !important;
}
.topbar .clock-time {
    display: block !important;
    margin: 0 !important;
    color: #173a5b !important;
    font: 700 14px/1.25 Inter, "Segoe UI", Arial, sans-serif !important;
    letter-spacing: .7px !important;
    font-variant-numeric: tabular-nums !important;
}
.topbar .clock-date {
    display: block !important;
    margin: 4px 0 0 !important;
    color: #8194a8 !important;
    font: 400 8px/1.25 Inter, "Segoe UI", Arial, sans-serif !important;
    white-space: nowrap !important;
}
.api-connection-sr {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    overflow: hidden !important;
    clip-path: inset(50%) !important;
    white-space: nowrap !important;
}

.shell {
    width: 100% !important;
    max-width: none !important;
    padding: 0 2.08% 36px !important;
}
.hero {
    position: relative !important;
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    min-height: 137px !important;
    height: 137px !important;
    margin: 33px 0 18px !important;
    padding: 0 !important;
    border-radius: 11px !important;
    overflow: hidden !important;
    background: linear-gradient(112deg, #07569b 0%, #103f6b 58%, #172b40 100%) !important;
    box-shadow: 0 8px 20px rgba(10,45,78,.09) !important;
}
.hero:before {
    opacity: .25 !important;
    background: radial-gradient(circle at 85% -20%, transparent 0 135px, rgba(255,255,255,.08) 136px 155px, transparent 156px) !important;
}
.hero:after {
    content: "" !important;
    display: block !important;
    position: absolute !important;
    z-index: 2 !important;
    width: 290px !important;
    height: 290px !important;
    top: -185px !important;
    right: 7% !important;
    left: auto !important;
    bottom: auto !important;
    border: 1px solid rgba(255,255,255,.08) !important;
    border-radius: 50% !important;
    background: none !important;
    box-shadow: 0 0 0 18px rgba(255,255,255,.025), 0 0 0 36px rgba(255,255,255,.018) !important;
    pointer-events: none !important;
}
.hero-copy {
    position: relative !important;
    z-index: 4 !important;
    padding: 22px 34px !important;
    max-width: 100% !important;
}
.hero-kicker {
    display: block !important;
    color: #d4e8fa !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    letter-spacing: .14em !important;
    margin: 0 0 5px !important;
}
.hero-kicker:before {
    content: "" !important;
    display: inline-block !important;
    width: 20px !important;
    height: 2px !important;
    margin: 0 12px 3px 0 !important;
    background: #b5e36b !important;
}
.hero h1 {
    margin: 0 !important;
    color: #fff !important;
    font: 650 40px/1.05 Inter, "Segoe UI", Arial, sans-serif !important;
    letter-spacing: -.045em !important;
}
.hero p { display: none !important; }
.hero-photo {
    position: absolute !important;
    top: 0 !important;
    right: 0 !important;
    z-index: 1 !important;
    display: block !important;
    width: 42% !important;
    height: 100% !important;
    object-fit: cover !important;
    object-position: center !important;
    pointer-events: none !important;
    -webkit-mask-image: linear-gradient(90deg, transparent 0%, rgba(0,0,0,.55) 12%, #000 35%) !important;
    mask-image: linear-gradient(90deg, transparent 0%, rgba(0,0,0,.55) 12%, #000 35%) !important;
}

.section, .chart-section, .panel, .card {
    border: 1px solid #dce4ec !important;
    border-radius: 11px !important;
    box-shadow: 0 5px 16px rgba(27,78,124,.045) !important;
    background: #fff !important;
}
.section-head { padding: 20px 25px 12px !important; }
.section-title {
    color: #172b40 !important;
    font-size: 21px !important;
    font-weight: 650 !important;
    letter-spacing: -.45px !important;
}
.section-kicker {
    color: #0041c0 !important;
    font-size: 9px !important;
    letter-spacing: .12em !important;
}
.chart-stage {
    margin: 10px 20px 0 !important;
    border: 1px solid #e5ebf1 !important;
    border-radius: 10px !important;
    background: #fff !important;
}
.notice {
    margin-left: 25px !important;
    margin-right: 25px !important;
    border-radius: 8px !important;
}
.btn { border-radius: 7px !important; }
.transfer-back-button:hover {
    border-color: #9bb6cc !important;
    color: #0041c0 !important;
    background: #fafdff !important;
}

@media (max-width: 700px) {
    .topbar {
        min-height: 54px !important;
        height: auto !important;
        padding: 8px 13px !important;
        gap: 10px !important;
    }
    .topbar .panasonic-block {
        min-width: 0 !important;
        flex: 1 1 180px !important;
    }
    .topbar .panasonic-logo { width: 145px !important; }
    .topbar .panasonic-caption {
        font-size: 6px !important;
        margin-top: 3px !important;
    }
    .topbar .topbar-heading,
    .topbar .online-state { display: none !important; }
    .topbar .clock-block {
        min-width: 82px !important;
        padding-left: 12px !important;
    }
    .topbar .clock-time { font-size: 13px !important; }
    .topbar .clock-date { font-size: 7px !important; }
    .shell { padding: 0 14px 24px !important; }
    .hero {
        min-height: 112px !important;
        height: 112px !important;
        margin: 18px 0 14px !important;
    }
    .hero-copy { padding: 18px 20px !important; }
    .hero h1 { font-size: 32px !important; }
    .section-head { padding: 16px 16px 10px !important; }
    .chart-stage { margin: 8px 12px 0 !important; }
    .notice { margin-left: 12px !important; margin-right: 12px !important; }
    .hero-photo {
        width: 48% !important;
        opacity: .72 !important;
        -webkit-mask-image: linear-gradient(90deg, transparent 0%, #000 45%) !important;
        mask-image: linear-gradient(90deg, transparent 0%, #000 45%) !important;
    }
}



#live-tooltip {
    pointer-events:none;
    white-space:normal;
    min-width:190px;
    max-width:280px;
    font-variant-numeric:tabular-nums;
}
.tt-h { font-weight:700; margin-bottom:6px; }
.tt-r { display:flex; align-items:center; gap:8px; padding:1px 0; }
.tt-r i { width:10px; height:3px; border-radius:2px; flex:none; }
.tt-r .n { flex:1; min-width:0; opacity:.82; overflow-wrap:anywhere; }
.tt-r .v { font-weight:700; white-space:nowrap; }
.tt-sep { border-top:1px solid rgba(255,255,255,.2); margin:6px 0; }
.tt-more { opacity:.7; padding:2px 0; }
.chart-legend > span.lg-bar > i { width:12px !important; height:12px !important; border-radius:3px !important; }
.chart-legend > span.lg-line > i { width:22px !important; height:2px !important; }
.live-summary {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr)) minmax(280px,1.4fr);
    gap:1px;
    flex:none;
    margin:14px 20px 0;
    border:1px solid #e5ebf1;
    border-radius:10px;
    background:#e5ebf1;
    overflow:hidden;
}
.ls-cell { background:#fff; padding:14px 16px; min-width:0; }
.ls-k { margin-bottom:6px; color:#718096; font-size:10px; font-weight:800; letter-spacing:.12em; text-transform:uppercase; }
.ls-hero,.ls-big { color:#172b40; font-weight:650; line-height:1.1; letter-spacing:-.03em; overflow-wrap:anywhere; }
.ls-hero { font-size:30px; }
.ls-big { font-size:26px; }
.ls-sub { margin-top:4px; color:#718096; font-size:12px; }
.ls-shift + .ls-shift { margin-top:10px; }
.ls-shift-top { display:flex; justify-content:space-between; gap:10px; color:#355571; font-size:12px; }
.ls-shift-top small { margin-left:6px; color:#8095aa; font-size:11px; }
.ls-shift-top b { color:#172b40; font-variant-numeric:tabular-nums; text-align:right; }
.ls-bar { height:6px; margin-top:5px; border-radius:4px; background:#e6edf4; overflow:hidden; }
.ls-bar span { display:block; height:100%; border-radius:4px; background:#0041c0; }
.section:fullscreen .live-summary { margin:12px 30px 0; }
.chart-legend > span {
    display:inline-flex !important; align-items:center; gap:7px;
    padding:6px 9px; border:1px solid #dce8f3; border-radius:8px;
    background:#f8fbff; color:#355571 !important; font-size:11px !important;
    line-height:1.3; white-space:normal !important; overflow-wrap:anywhere;
    cursor:pointer; user-select:none; transition:opacity .15s ease,background .15s ease;
}
.chart-legend > span > i { width:22px !important; height:4px !important; border-radius:5px; flex:none; }
.chart-legend > span[aria-pressed="false"] { opacity:.42; background:#f1f4f8; }
.chart-foot { align-items:flex-start; flex-direction:column; gap:10px; }
.chart-legend { display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-start; gap:8px 10px; width:100%; min-width:0; }
#live-meta { align-self:flex-end; }
@media(max-width:1100px) {
    .live-summary { grid-template-columns:repeat(3,minmax(0,1fr)); }
    .ls-shifts { grid-column:1 / -1; }
}
@media(max-width:700px) {
    .live-summary { grid-template-columns:minmax(0,1fr) minmax(0,1fr); margin:9px 10px 0; }
    .ls-cell:nth-child(3) { grid-column:1 / -1; }
    .ls-hero { font-size:24px; }
    .ls-big { font-size:22px; }
    .chart-stage { min-height:0; }
    .chart-foot { padding:12px 15px 16px; }
    #live-meta { align-self:flex-start; }
}

</style>
</head>
<body>
<header class="topbar">
    <a class="panasonic-block" href="index.php" aria-label="Return to Panasonic dashboard">
        <span>
            <img src="images.png" alt="Panasonic" class="panasonic-logo">
            <span class="panasonic-caption">Panasonic Gobel Life Solutions Manufacturing Indonesia</span>
        </span>
    </a>
    <div class="topbar-heading"><strong>Smart Production Node</strong></div>
    <div class="topbar-space"></div>
    <div class="online-state" aria-label="Local interface mode"><span class="online-dot" aria-hidden="true"></span>LOCAL MODE</div>
    <div class="clock-block" aria-label="Waktu Indonesia Barat">
        <strong class="clock-time" id="dashboard-clock">--:--:--</strong>
        <span class="clock-date" id="dashboard-date">WIB</span>
    </div>
    <span id="connection" class="api-connection-sr" aria-live="polite"><span id="connection-label">CONNECTING</span></span>
</header>
<main class="shell">
    <section class="hero" aria-label="TRANSFER internal logistics">
        <div class="hero-copy">
            <div class="hero-kicker">INTERNAL LOGISTICS</div>
            <h1>TRANSFER</h1>
        </div>
        <img class="hero-photo" src="Transfer.jpeg" alt="TRANSFER logistics">
    </section>
    <div class="transfer-back-row" style="display:flex!important;visibility:visible!important;position:relative!important;z-index:20!important;justify-content:flex-start!important;align-items:center!important;margin:14px 0 16px!important;min-height:36px!important;">
        <a href="index.php" class="transfer-back-button" style="display:inline-flex!important;visibility:visible!important;align-items:center!important;gap:8px!important;padding:9px 13px!important;border:1px solid #d7e0e6!important;border-radius:4px!important;background:#fff!important;color:#425d72!important;font-size:9px!important;font-weight:800!important;letter-spacing:.55px!important;line-height:normal!important;text-decoration:none!important;box-shadow:none!important;">
            ← KEMBALI KE DASHBOARD UTAMA
        </a>
    </div>
    <section class="section chart-section" id="live-panel" aria-labelledby="live-title">
        <div class="section-head">
            <div>
                <div class="section-kicker">LIVE / TRANSFER ACTIVITY</div>
                <h2 class="section-title" id="live-title">Today’s TRANSFER Activity</h2>
                
            </div>
            <div class="chart-actions">
                <span class="live-pill" id="live-pill">AUTO UPDATE</span>
                <button class="btn icon" id="refresh-live" title="Refresh data" aria-label="Refresh chart">↻</button>
                <button class="btn primary" id="fullscreen" type="button" aria-label="Show chart in full screen">⛶ Full screen</button>
            </div>
        </div>
        <div class="notice" id="live-notice">Loading today’s TRANSFER activity…</div>
        <div class="chart-stage" id="live-stage">
            <svg id="live-chart" viewBox="0 0 1180 390" role="img" aria-label="Hourly stacked TRANSFER quantity by material today"></svg>
            <div class="chart-tooltip" id="live-tooltip" hidden></div>
        </div>
        <div class="live-summary" id="live-summary">
            <div class="ls-cell">
                <div class="ls-k">Total transfer today</div>
                <div class="ls-hero" id="ls-total">0</div>
                <div class="ls-sub" id="ls-total-sub">&nbsp;</div>
            </div>
            <div class="ls-cell">
                <div class="ls-k">Transactions</div>
                <div class="ls-big" id="ls-trx">0</div>
                <div class="ls-sub" id="ls-trx-sub">completed</div>
            </div>
            <div class="ls-cell">
                <div class="ls-k">Busiest hour</div>
                <div class="ls-big" id="ls-peak">–</div>
                <div class="ls-sub" id="ls-peak-sub">&nbsp;</div>
            </div>
            <div class="ls-cell ls-shifts">
                <div class="ls-k">By shift</div>
                <div id="ls-shifts"></div>
            </div>
        </div>
        <div class="chart-foot">
            <div class="chart-legend"><i></i><span id="live-legend">Completed transfers per hour</span></div>
            <span id="live-meta">Waiting for data…</span>
        </div>
    </section>
    <section class="section" aria-label="Transfer tools">
        <div class="action-strip">
            <button class="btn primary" id="toggle-filter" aria-expanded="false" aria-controls="filter-drawer">⌕ Filters</button>
            <button class="btn" id="toggle-history" aria-expanded="false" aria-controls="history-drawer">▤ History</button>
        </div>
        <div class="drawer" id="filter-drawer">
            <h3 class="drawer-title">Transfer Filters</h3>
            <div class="filter-grid">
                <div class="field combo" id="material-combo">
                    <label for="material-search">Material name or code</label>
                    <div class="combo-control">
                        <input id="material-search" autocomplete="off" placeholder="All materials · type to search">
                        <button class="combo-toggle" id="material-toggle" aria-label="Show material list" type="button">⌄</button>
                    </div>
                    <div class="combo-options" id="material-options" role="listbox" hidden></div>
                    
                </div>
                <div class="field">
                    <label for="date-start">Start date</label>
                    <input id="date-start" type="date" value="<?= transferEsc($today) ?>">
                </div>
                <div class="field">
                    <label for="date-end">End date</label>
                    <input id="date-end" type="date" value="<?= transferEsc($today) ?>">
                </div>
                <div class="field">
                    <label for="detail-group">Chart interval</label>
                    <select id="detail-group">
                        <option value="auto">Automatic</option>
                        <option value="transaction">Per transaction</option>
                        <option value="day">Daily</option>
                        <option value="month">Monthly</option>
                    </select>
                </div>
            </div>
            <div class="filter-actions">
                <button class="btn" id="reset-detail" type="button">Reset</button>
                <button class="btn primary" id="apply-detail" type="button">Show chart</button>
            </div>
            <div class="detail-stage" id="detail-stage" hidden>
                <svg id="detail-chart" viewBox="0 0 1180 300" role="img" aria-label="Filtered TRANSFER trend chart"></svg>
                <div class="detail-caption" id="detail-caption">Select a material and date range.</div>
            </div>
        </div>
        <div class="drawer" id="history-drawer">
            <h3 class="drawer-title">Transfer History</h3>
            <div class="history-date-toolbar" aria-label="Transfer history date filter">
                <label for="history-date-start">Start date
                    <input id="history-date-start" type="date" value="<?= transferEsc($historyStart) ?>">
                </label>
                <label for="history-date-end">End date
                    <input id="history-date-end" type="date" value="<?= transferEsc($today) ?>">
                </label>
                <button class="btn primary" id="history-apply" type="button">⌕ Apply dates</button>
                <button class="btn" id="history-reset" type="button">Reset dates</button>
            </div>
            <div class="history-tools">
                <input id="history-search" type="search" placeholder="Search material, owner, status, or source..." aria-label="Search History">
                <button class="btn" id="history-refresh">↻ Refresh</button>
                <button class="btn" id="history-csv">↓ Export CSV</button>
            </div>
            <section class="history-trend-panel" aria-labelledby="transfer-history-trend-title">
                <div class="history-trend-head">
                    <div>
                        <h4 id="transfer-history-trend-title">Transfer Trend</h4>
                        <div class="history-trend-meta" id="transfer-history-trend-meta">Select a History date range</div>
                    </div>
                </div>
                <div class="history-trend-stage">
                    <svg id="transfer-history-trend-chart" viewBox="0 0 1180 330" role="img" aria-label="Transfer trend by material"></svg>
                </div>
                <div class="history-trend-legend" id="transfer-history-trend-legend" aria-label="Toggle materials on the chart"></div>
                <div class="history-trend-foot">
                    <span id="transfer-history-trend-info">Select a point to view its value.</span>
                </div>
            </section>
            <div class="history-scroll">
                <table class="history-table">
                    <thead><tr><th>Date & time</th><th>Material</th><th>Quantity</th><th>Owner</th><th>Status</th><th>Source</th></tr></thead>
                    <tbody id="history-body"><tr><td colspan="6" class="empty">Open History to load records.</td></tr></tbody>
                </table>
            </div>
            <div class="history-footer">
                <span id="history-info">Waiting for data</span>
                <div class="history-pagination">
                    <button class="btn" id="history-prev">← Previous</button>
                    <button class="btn" id="history-next">Next →</button>
                </div>
            </div>
        </div>
    </section>
    <footer class="footer">
        <span>PANASONIC · TRANSFER INTERNAL LOGISTICS</span>
        <span>Synced transaction data · Jakarta time</span>
    </footer>
</main>
<script>
(() => {
    const timeEl = document.getElementById('dashboard-clock');
    const dateEl = document.getElementById('dashboard-date');
    const zone = 'Asia/Jakarta';
    function updateDashboardClock() {
        const now = new Date();
        const time = new Intl.DateTimeFormat('en-US', {
            timeZone: zone, hour: '2-digit', minute: '2-digit', second: '2-digit',
            hourCycle: 'h23'
        }).format(now).replace(/:/g, '.');
        const date = new Intl.DateTimeFormat('en-US', {
            timeZone: zone, day: '2-digit', month: 'short', year: 'numeric'
        }).format(now);
        timeEl.textContent = time;
        dateEl.textContent = date + ' · WIB';
    }
    updateDashboardClock();
    setInterval(updateDashboardClock, 1000);
})();
</script>
<script>
(() => {
    'use strict';
    const API = window.location.pathname + '?transfer_api=1';
    const REFRESH_MS = 5000;
    const HISTORY_PAGE_SIZE = 100;
    const $ = id => document.getElementById(id);
    const number = n => new Intl.NumberFormat('en-US', {maximumFractionDigits:3}).format(Number(n) || 0);
    const clean = value => String(value == null ? '' : value);
    const esc = value => clean(value).replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    const state = {
        today: <?= json_encode($today) ?>,
        material: '',
        materials: [],
        start: $('date-start').value,
        end: $('date-end').value,
        grouping: 'auto',
        historyPage: 0,
        historyRows: [],
        historyCount: 0,
        historyQuery: '',
        historyStart: $('history-date-start').value,
        historyEnd: $('history-date-end').value,
        lastLiveHash: '',
        lastLiveRows: [],
        isLoadingLive: false,
        isLoadingDetail: false,
        isLoadingHistory: false,
        isLoadingHistoryTrend: false,
        historyTrendRequestNumber: 0,
        historyTrendRows: [],
        detailOpened: false,
        historyOpened: false,
        liveError: false,
        lastSuccessAt: null,
        liveRequestNumber: 0,
        currentTooltip: null
    };
    function query(action, params = {}) {
        const url = new URL(API, location.href);
        url.searchParams.set('action', action);
        Object.entries(params).forEach(([key,value]) => {
            if (value !== null && value !== undefined && value !== '') {
                url.searchParams.set(key, String(value));
            }
        });
        return url;
    }
    async function fetchData(action, params = {}) {
        const response = await fetch(query(action,params), {
            method: 'GET',
            headers: {'Accept':'application/json'},
            cache: 'no-store',
            credentials: 'same-origin'
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok || payload.success !== true) {
            throw new Error(payload.message || payload.error || `HTTP ${response.status}`);
        }
        return payload;
    }
    function setConnection(ok, message) {
        $('connection').classList.toggle('online', ok);
        $('connection').classList.toggle('offline', !ok);
        $('connection-label').textContent = message;
    }
    function setNotice(message, error = false) {
        $('live-notice').textContent = message;
        $('live-notice').classList.toggle('error',error);
    }
    function dayString(date = new Date()) {
        const y = date.getFullYear();
        const m = String(date.getMonth()+1).padStart(2,'0');
        const d = String(date.getDate()).padStart(2,'0');
        return `${y}-${m}-${d}`;
    }
    function formatTime(value) {
        const v = clean(value);
        return v.length >= 19 ? v.slice(11,19) : v;
    }
    function formatDate(value) {
        const v = clean(value);
        if (v.length < 10) return v;
        return `${v.slice(5,7)}/${v.slice(8,10)}/${v.slice(0,4)}`;
    }
    function formatTimestamp(value) {
        return `${formatDate(value)} ${formatTime(value)}`;
    }
    function done(row) {
        return ['completed','complete','success','selesai'].includes(clean(row.status).toLowerCase());
    }
    function toQty(row) {
        return Number(row.quantity) || 0;
    }
    function displayUnit(value) {
        const unit = clean(value || 'unit').trim();
        return unit.toLowerCase() === 'karung' ? 'bag' : (unit || 'unit');
    }
    function displayStatus(value) {
        const status = clean(value || '—').trim();
        const normalized = status.toLowerCase();
        if (['selesai','completed','complete','success'].includes(normalized)) return 'Completed';
        if (['waiting','pending'].includes(normalized)) return 'Pending';
        if (['dibatalkan','cancelled','canceled'].includes(normalized)) return 'Cancelled';
        return status;
    }
    function validDate(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(value) && !Number.isNaN(Date.parse(value+'T00:00:00'));
    }
    function validateRange() {
        if (!validDate(state.start) || !validDate(state.end)) {
            throw new Error('Start and end dates must be valid.');
        }
        if (state.start > state.end) {
            throw new Error('The start date cannot be after the end date.');
        }
        const a = new Date(state.start+'T00:00:00');
        const b = new Date(state.end+'T00:00:00');
        if ((b-a) / 86400000 > 366) {
            throw new Error('The maximum date range is 366 days.');
        }
    }
    function chooseGroup(rows, start, end, requested) {
        if (requested !== 'auto') return requested;
        if (start === end) return 'transaction';
        const diff = (new Date(end+'T00:00:00') - new Date(start+'T00:00:00'))/86400000;
        return diff > 90 ? 'month' : 'day';
    }
    function groupRows(rows, grouping) {
        if (grouping === 'transaction') {
            return rows.map((r,i) => ({
                label: formatTime(r.recorded_at),
                key: clean(r.recorded_at)+' #'+(i+1),
                quantity: toQty(r),
                transactions: 1,
                unit: clean(r.unit || 'unit'),
                item: clean(r.item_type),
                row: r
            }));
        }
        const byKey = new Map();
        rows.forEach(row => {
            const raw = clean(row.recorded_at);
            const period = grouping === 'month' ? raw.slice(0,7) : raw.slice(0,10);
            const unit = clean(row.unit || 'unit');
            const key = period + ' | ' + unit;
            if (!byKey.has(key)) {
                byKey.set(key,{key,label:key,quantity:0,transactions:0,unit:clean(row.unit||'unit')});
            }
            const point = byKey.get(key);
            point.quantity += toQty(row);
            point.transactions++;
        });
        return Array.from(byKey.values()).sort((a,b) => a.key.localeCompare(b.key));
    }
    function calculateScale(values) {
        const maximum = Math.max(0,...values);
        if (!maximum) return {maximum:1,step:.25};
        const rough = maximum / 4;
        const power = Math.pow(10,Math.floor(Math.log10(rough)));
        const normalized = rough / power;
        const step = (normalized<=1?1:normalized<=2?2:normalized<=5?5:10)*power;
        const top = Math.ceil(maximum/step)*step;
        return {maximum:top,step};
    }
    function svgNode(name, attrs = {}, text = '') {
        const node = document.createElementNS('http://www.w3.org/2000/svg',name);
        Object.entries(attrs).forEach(([key,value]) => node.setAttribute(key,String(value)));
        if (text !== '') node.textContent = text;
        return node;
    }
    const materialCurveColors = [
        '#2a78d6','#eb6834','#1baf7a','#eda100','#e87ba4','#008300','#6250d6','#e34948',
        '#0891b2','#64748b','#65a30d','#c2410c','#4f46e5','#be185d','#0f766e','#9333ea',
        '#b45309','#0369a1','#a21caf','#4d7c0f','#be123c','#4338ca','#047857','#a16207'
    ];
    const colorAssigned = new Map();
    function materialColor(name) {
        const key = String(name).toLocaleLowerCase('en-US');
        if (!colorAssigned.has(key)) {
            colorAssigned.set(key, materialCurveColors[colorAssigned.size % materialCurveColors.length]);
        }
        return colorAssigned.get(key);
    }
    function smoothPath(points) {
        if (!points.length) return '';
        const fmt = point => `${point.x.toFixed(2)} ${point.y.toFixed(2)}`;
        let path = `M ${fmt(points[0])}`;
        for (let i = 0; i < points.length - 1; i++) {
            const p0 = points[i - 1] || points[i];
            const p1 = points[i];
            const p2 = points[i + 1];
            const p3 = points[i + 2] || p2;
            const c1 = {x:p1.x + (p2.x - p0.x) / 6, y:p1.y + (p2.y - p0.y) / 6};
            const c2 = {x:p2.x - (p3.x - p1.x) / 6, y:p2.y - (p3.y - p1.y) / 6};
            path += ` C ${fmt(c1)} ${fmt(c2)} ${fmt(p2)}`;
        }
        return path;
    }
    function drawChart(target, rows, config = {}) {
        const svg = $(target);
        svg.replaceChildren();
        const W = 1180;
        const H = config.height || 390;
        const L = 75;
        const R = 35;
        const T = 28;
        const B = 65;
        const PW = W-L-R;
        const PH = H-T-B;
        svg.setAttribute('viewBox',`0 0 ${W} ${H}`);
        svg.setAttribute('preserveAspectRatio','none');
        if (!rows.length) {
            svg.append(svgNode('text',{
                x:W/2,
                y:H/2-8,
                'text-anchor':'middle',
                fill:'#365979',
                'font-size':'18',
                'font-weight':'800'
            },'No transfers to display'));
            svg.append(svgNode('text',{
                x:W/2,
                y:H/2+19,
                'text-anchor':'middle',
                fill:'#8197ad',
                'font-size':'12'
            },'The chart will appear when data is available.'));
            return;
        }
        const visible = rows.slice(-Math.max(1,config.maxPoints||200));
        const values = visible.map(row => Math.max(0,Number(row.quantity)||0));
        const scale = calculateScale(values);
        const y = value => T+PH-(Math.max(0,value)/scale.maximum)*PH;
        const x = index => L+(visible.length===1?PW/2:index*PW/(visible.length-1));
        const root = svgNode('g');
        svg.append(root);
        for (let i=0; i<=4; i++) {
            const amount = scale.maximum*i/4;
            const py = y(amount);
            root.append(svgNode('line',{
                x1:L,
                y1:py,
                x2:W-R,
                y2:py,
                stroke:'#e4eef8',
                'stroke-width':'1'
            }));
            root.append(svgNode('text',{
                x:L-12,
                y:py+4,
                'text-anchor':'end',
                fill:'#7891a9',
                'font-size':'12'
            },number(amount)));
        }
        const line = smoothPath(visible.map((point,index) => ({x:x(index),y:y(point.quantity)})));
        const area = line+` L ${x(visible.length-1).toFixed(2)} ${T+PH} L ${x(0).toFixed(2)} ${T+PH} Z`;
        const defs = svgNode('defs');
        const grad = svgNode('linearGradient',{id:target+'-gradient',x1:'0',x2:'0',y1:'0',y2:'1'});
        grad.append(svgNode('stop',{offset:'0%','stop-color':'#1688e8','stop-opacity':'.23'}));
        grad.append(svgNode('stop',{offset:'100%','stop-color':'#1688e8','stop-opacity':'.01'}));
        defs.append(grad);
        root.append(defs);
        root.append(svgNode('path',{d:area,fill:`url(#${target}-gradient)`}));
        root.append(svgNode('path',{
            d:line,
            fill:'none',
            stroke:'#0879d6',
            'stroke-width':'3.4',
            'stroke-linejoin':'round',
            'stroke-linecap':'round'
        }));
        const labelEvery = Math.max(1,Math.ceil(visible.length/9));
        visible.forEach((point,index) => {
            if (index%labelEvery === 0 || index === visible.length-1) {
                root.append(svgNode('text',{
                    x:x(index),
                    y:H-31,
                    'text-anchor':'middle',
                    fill:'#7891a9',
                    'font-size':'11'
                },clean(point.label).slice(0,16)));
            }
            if (visible.length <= 100 || index === visible.length-1) {
                const circle = svgNode('circle',{
                    cx:x(index),
                    cy:y(point.quantity),
                    r:index===visible.length-1?5:3.5,
                    fill:'#ffffff',
                    stroke:'#0879d6',
                    'stroke-width':'2.5',
                    tabindex:'0',
                    role:'img',
                    'aria-label':`${point.label}: ${number(point.quantity)} ${point.unit||'KG'}`
                });
                const title = svgNode('title',{},`${point.key} | ${point.item||'All materials'} | ${number(point.quantity)} ${point.unit||'unit'}`);
                circle.append(title);
                root.append(circle);
            }
        });
        root.append(svgNode('text',{
            x:L,
            y:15,
            fill:'#7891a9',
            'font-size':'12'
        },config.unitLabel||'Quantity keluar (KG)'));
        const last = visible[visible.length-1];
        if (last) {
            root.append(svgNode('circle',{
                cx:x(visible.length-1),
                cy:y(last.quantity),
                r:10,
                fill:'#1688e8',
                opacity:'.12'
            }));
        }
    }
    const SHIFTS = [
        {name:'Shift 1', from:'06:55', to:'16:00'},
        {name:'Shift 2', from:'16:00', to:'23:30'},
        {name:'Shift 3', from:'23:30', to:'06:55'}
    ];
    const HOURLY_CAPACITY = 0;
    const live = {materials:[], entries:[], hours:1, hidden:new Set(), hover:null, band:null, geo:null, legendSig:'', cancelled:0, pending:0};
    const LC = {ink:'#122b46', muted:'#687985', grid:'#e3e9ee', axis:'#b9c4cf', band:'rgba(0,65,192,.07)'};
    const pad2 = n => String(n).padStart(2,'0');
    const toMinutes = t => { const [h,m] = t.split(':').map(Number); return h * 60 + m; };
    const inShift = (minute, shift) => {
        const a = toMinutes(shift.from), b = toMinutes(shift.to);
        return a < b ? (minute >= a && minute < b) : (minute >= a || minute < b);
    };
    function fmtUnits(map) {
        const parts = Array.from(map.entries()).filter(([,v]) => v > 0).map(([unit,value]) => `${number(value)} ${unit}`);
        return parts.length ? parts.join(' + ') : '0';
    }
    function roundedColumn(x, y, w, h, r) {
        r = Math.max(0, Math.min(r, h / 2, w / 2));
        return `M${x},${y+h}V${y+r}a${r},${r} 0 0 1 ${r},${-r}H${x+w-r}a${r},${r} 0 0 1 ${r},${r}V${y+h}Z`;
    }
    function drawAllMaterialCurves(records, all = []) {
        buildLiveModel(records.filter(done), all);
        renderLiveLegend();
        renderLiveChart();
        renderLiveSummary();
    }
    function buildLiveModel(rows, all) {
        const jakartaHour = Number(new Intl.DateTimeFormat('en-GB', {
            timeZone:'Asia/Jakarta', hour:'2-digit', hourCycle:'h23'
        }).format(new Date()));
        const parsed = [];
        rows.forEach(row => {
            const raw = clean(row.recorded_at).replace('T',' ');
            const hour = Number(raw.slice(11,13));
            if (raw.slice(0,10) !== state.today || !Number.isInteger(hour) || hour < 0 || hour > 23) return;
            const name = clean(row.item_type || 'Unnamed material').trim() || 'Unnamed material';
            parsed.push({
                name,
                key:name.toLocaleLowerCase('en-US'),
                unit:displayUnit(row.unit || 'unit'),
                hour,
                minute:hour * 60 + (Number(raw.slice(14,16)) || 0),
                qty:toQty(row)
            });
        });
        const hours = Math.max(1, jakartaHour + 1, ...parsed.map(item => item.hour + 1));
        const map = new Map();
        parsed.forEach(item => {
            if (!map.has(item.key)) {
                map.set(item.key, {
                    key:item.key, name:item.name, unit:item.unit,
                    values:Array(hours).fill(0), counts:Array(hours).fill(0), total:0, count:0
                });
            }
            const material = map.get(item.key);
            material.values[item.hour] += item.qty;
            material.counts[item.hour] += 1;
            material.total += item.qty;
            material.count += 1;
        });
        live.hours = hours;
        live.entries = parsed;
        live.materials = Array.from(map.values()).sort((a,b) => a.name.localeCompare(b.name,'en-US'));
        live.cancelled = all.filter(row => displayStatus(row.status) === 'Cancelled').length;
        live.pending = all.filter(row => displayStatus(row.status) === 'Pending').length;
        if (live.hover != null && live.hover >= hours) live.hover = null;
    }
    function visibleLive() {
        let visible = live.materials.filter(material => !live.hidden.has(material.key));
        if (!visible.length && live.materials.length) {
            live.hidden.clear();
            visible = live.materials.slice();
        }
        return visible;
    }
    function renderLiveChart() {
        const svg = $('live-chart'), stage = $('live-stage');
        const W = Math.floor(stage.clientWidth);
        const H = Math.floor(svg.getBoundingClientRect().height) || 390;
        if (W < 240) return;
        svg.replaceChildren();
        svg.setAttribute('viewBox',`0 0 ${W} ${H}`);
        svg.setAttribute('preserveAspectRatio','xMinYMin meet');
        live.band = null;
        live.geo = null;
        if (!live.materials.length) {
            svg.append(svgNode('text',{x:W/2,y:H/2-8,'text-anchor':'middle',fill:'#365979','font-size':'18','font-weight':'700'},'No completed transfers today'));
            svg.append(svgNode('text',{x:W/2,y:H/2+19,'text-anchor':'middle',fill:'#8197ad','font-size':'12'},'The chart will update when TRANSFER transactions are synced.'));
            return;
        }
        const visible = visibleLive();
        const hours = live.hours;
        const totals = Array.from({length:hours},(_,hour) => visible.reduce((sum,material) => sum + material.values[hour],0));
        const scale = calculateScale([Math.max(0,...totals,HOURLY_CAPACITY)]);
        const L = Math.max(40,number(scale.maximum).length*7+20), R = 14, T = 28, B = 30;
        const PW = W-L-R, PH = H-T-B;
        const stepX = PW/hours;
        const barWidth = Math.max(4,Math.min(30,stepX*.7));
        const y = value => T+PH-Math.max(0,value)/scale.maximum*PH;
        const cx = hour => L+stepX*(hour+.5);
        live.geo = {L,R,T,PH,W,H,stepX,hours,cx};
        const units = Array.from(new Set(visible.map(material => material.unit)));
        svg.append(svgNode('text',{x:L,y:14,fill:LC.muted,'font-size':'11','font-weight':'600'},
            `Transfers per hour · ${units.length===1?units[0]:'mixed units'}`));
        const ticks = Math.max(1,Math.round(scale.maximum/scale.step));
        for (let i=0;i<=ticks;i++) {
            const value=i*scale.step, py=y(value);
            svg.append(svgNode('line',{x1:L,x2:W-R,y1:py,y2:py,stroke:i===0?LC.axis:LC.grid,'stroke-width':'1'}));
            svg.append(svgNode('text',{x:L-9,y:py+4,'text-anchor':'end',fill:LC.muted,'font-size':'11'},number(value)));
        }
        const every = Math.max(1,Math.ceil(34/stepX));
        for (let hour=0;hour<hours;hour+=every) {
            svg.append(svgNode('text',{x:cx(hour),y:H-9,'text-anchor':'middle',fill:LC.muted,'font-size':'11'},`${pad2(hour)}:00`));
        }
        live.band = svgNode('rect',{x:L,y:T,width:stepX,height:PH,fill:LC.band,visibility:'hidden','pointer-events':'none'});
        svg.append(live.band);
        for (let hour=0;hour<hours;hour++) {
            let cumulative=0;
            const parts=visible.map(material=>({material,value:material.values[hour]})).filter(part=>part.value>0);
            parts.forEach((part,index)=>{
                const yTop=y(cumulative+part.value);
                const yBottom=y(cumulative)-(index>0?2:0);
                const height=yBottom-yTop;
                cumulative+=part.value;
                if (height<=.5) return;
                const x=cx(hour)-barWidth/2;
                const isTop=index===parts.length-1;
                svg.append(svgNode('path',{
                    d:isTop?roundedColumn(x,yTop,barWidth,height,4):`M${x},${yTop}h${barWidth}v${height}h${-barWidth}Z`,
                    fill:materialColor(part.material.name)
                }));
            });
        }
        if (HOURLY_CAPACITY>0) {
            svg.append(svgNode('line',{x1:L,x2:W-R,y1:y(HOURLY_CAPACITY),y2:y(HOURLY_CAPACITY),stroke:LC.muted,'stroke-width':'1.5'}));
            svg.append(svgNode('text',{x:W-R-2,y:y(HOURLY_CAPACITY)-6,'text-anchor':'end',fill:LC.ink,'font-size':'11','font-weight':'600'},`Max capacity ${number(HOURLY_CAPACITY)}`));
        }
        const peakValue=Math.max(0,...totals);
        if (peakValue>0) {
            const peak=totals.indexOf(peakValue);
            const putLabel=hour=>svg.append(svgNode('text',{
                x:cx(hour),y:Math.max(T-4,y(totals[hour])-6),'text-anchor':'middle',
                fill:LC.ink,'font-size':'11','font-weight':'700'
            },number(totals[hour])));
            putLabel(peak);
            const last=hours-1;
            if (last!==peak && totals[last]>0 && Math.abs(last-peak)*stepX>46) putLabel(last);
        }
        if (live.hover!=null) {
            live.band.setAttribute('x',L+stepX*live.hover);
            live.band.setAttribute('width',stepX);
            live.band.setAttribute('visibility','visible');
            if (!$('live-tooltip').hidden) buildLiveTip(live.hover);
        }
    }
    function buildLiveTip(hour) {
        const tip=$('live-tooltip');
        tip.replaceChildren();
        const add=(cls,text,parent)=>{
            const element=document.createElement('div');
            element.className=cls;
            if (text!=null) element.textContent=text;
            (parent||tip).append(element);
            return element;
        };
        add('tt-h',`${pad2(hour)}:00 – ${pad2(hour)}:59`);
        const rows=visibleLive().map(material=>({material,value:material.values[hour]}))
            .filter(row=>row.value>0).sort((a,b)=>b.value-a.value);
        if (!rows.length) { add('tt-r','No completed transfers'); return; }
        rows.slice(0,10).forEach(row=>{
            const line=add('tt-r');
            const swatch=document.createElement('i');
            swatch.style.background=materialColor(row.material.name);
            const name=document.createElement('span'); name.className='n'; name.textContent=row.material.name;
            const value=document.createElement('span'); value.className='v'; value.textContent=`${number(row.value)} ${row.material.unit}`;
            line.append(swatch,name,value);
        });
        if (rows.length>10) add('tt-more',`+${rows.length-10} more`);
        add('tt-sep');
        const byUnit=new Map();
        let transactions=0;
        rows.forEach(row=>{
            byUnit.set(row.material.unit,(byUnit.get(row.material.unit)||0)+row.value);
            transactions+=row.material.counts[hour];
        });
        const total=add('tt-r');
        const totalName=document.createElement('span'); totalName.className='n'; totalName.textContent='Total';
        const totalValue=document.createElement('span'); totalValue.className='v'; totalValue.textContent=fmtUnits(byUnit);
        total.append(totalName,totalValue);
        const trx=add('tt-r');
        const trxName=document.createElement('span'); trxName.className='n'; trxName.textContent='Transactions';
        const trxValue=document.createElement('span'); trxValue.className='v'; trxValue.textContent=String(transactions);
        trx.append(trxName,trxValue);
    }
    function setLiveHover(hour,event) {
        live.hover=hour;
        const tip=$('live-tooltip'), geometry=live.geo;
        if (live.band) {
            if (hour==null || !geometry) live.band.setAttribute('visibility','hidden');
            else {
                live.band.setAttribute('x',geometry.L+geometry.stepX*hour);
                live.band.setAttribute('visibility','visible');
            }
        }
        if (hour==null || !geometry) { tip.hidden=true; return; }
        buildLiveTip(hour);
        tip.hidden=false;
        const rect=$('live-stage').getBoundingClientRect();
        let x=(event?event.clientX-rect.left:geometry.cx(hour))+14;
        const y=event?event.clientY-rect.top+14:geometry.T+8;
        const tipWidth=tip.offsetWidth, tipHeight=tip.offsetHeight;
        if (x+tipWidth>rect.width-6) x-=tipWidth+28;
        tip.style.left=`${Math.max(6,x)}px`;
        tip.style.top=`${Math.max(6,Math.min(y,rect.height-tipHeight-6))}px`;
    }
    function renderLiveLegend() {
        const root=document.querySelector('.chart-foot .chart-legend');
        if (!root) return;
        const signature=live.materials.map(material=>material.key).join('|')+'#'+Array.from(live.hidden).sort().join('|')+'#'+HOURLY_CAPACITY;
        if (signature===live.legendSig) return;
        live.legendSig=signature;
        root.replaceChildren();
        if (!live.materials.length) {
            const empty=document.createElement('span'); empty.textContent='No data to display.'; root.append(empty); return;
        }
        live.materials.forEach(material=>{
            const item=document.createElement('span');
            item.className='lg-bar'; item.dataset.key=material.key;
            item.setAttribute('role','button'); item.tabIndex=0;
            item.setAttribute('aria-pressed',live.hidden.has(material.key)?'false':'true');
            item.title='Show or hide this material';
            const swatch=document.createElement('i'); swatch.style.background=materialColor(material.name);
            const label=document.createElement('span'); label.textContent=material.name;
            item.append(swatch,label);
            const toggle=()=>{
                if (live.hidden.has(material.key)) live.hidden.delete(material.key);
                else if (live.materials.length-live.hidden.size>1) live.hidden.add(material.key);
                else return;
                renderLiveLegend(); renderLiveChart(); renderLiveSummary();
                const again=Array.from(root.children).find(element=>element.dataset&&element.dataset.key===material.key);
                if (again) again.focus();
            };
            item.addEventListener('click',toggle);
            item.addEventListener('keydown',event=>{
                if (event.key==='Enter'||event.key===' ') { event.preventDefault(); toggle(); }
            });
            root.append(item);
        });
        if (HOURLY_CAPACITY>0) {
            const capacity=document.createElement('span'); capacity.className='lg-line'; capacity.style.cursor='default';
            const swatch=document.createElement('i'); swatch.style.background=LC.muted;
            const label=document.createElement('span'); label.textContent='Max capacity per hour';
            capacity.append(swatch,label); root.append(capacity);
        }
    }
    function renderLiveSummary() {
        const visible=visibleLive();
        const hours=live.hours;
        const byUnit=new Map();
        const hourTotals=Array(hours).fill(0);
        let transactions=0, grand=0;
        visible.forEach(material=>{
            byUnit.set(material.unit,(byUnit.get(material.unit)||0)+material.total);
            transactions+=material.count;
            grand+=material.total;
            material.values.forEach((value,hour)=>{hourTotals[hour]+=value;});
        });
        const unitLabel=byUnit.size===1?Array.from(byUnit.keys())[0]:'';
        $('ls-total').textContent=fmtUnits(byUnit);
        $('ls-total-sub').textContent=`${visible.length} material${visible.length===1?'':'s'}`;
        $('ls-trx').textContent=number(transactions);
        const extra=[];
        if (live.cancelled>0) extra.push(`${number(live.cancelled)} cancelled`);
        if (live.pending>0) extra.push(`${number(live.pending)} pending`);
        $('ls-trx-sub').textContent=['completed',...extra].join(' · ');
        const peakValue=Math.max(0,...hourTotals);
        if (peakValue>0) {
            $('ls-peak').textContent=`${pad2(hourTotals.indexOf(peakValue))}:00`;
            $('ls-peak-sub').textContent=`${number(peakValue)} ${unitLabel}`.trim();
        } else {
            $('ls-peak').textContent='–';
            $('ls-peak-sub').textContent='no transfer yet';
        }
        const root=$('ls-shifts'); root.replaceChildren();
        SHIFTS.forEach(shift=>{
            const shiftUnits=new Map();
            let shiftTotal=0;
            const visibleKeys=new Set(visible.map(material=>material.key));
            const unitOf=new Map(visible.map(material=>[material.key,material.unit]));
            live.entries.forEach(entry=>{
                if (entry.qty>0 && visibleKeys.has(entry.key) && inShift(entry.minute,shift)) {
                    const unit=unitOf.get(entry.key);
                    shiftUnits.set(unit,(shiftUnits.get(unit)||0)+entry.qty);
                    shiftTotal+=entry.qty;
                }
            });
            const row=document.createElement('div'); row.className='ls-shift';
            const top=document.createElement('div'); top.className='ls-shift-top';
            const name=document.createElement('span'); name.textContent=shift.name;
            const time=document.createElement('small'); time.textContent=`${shift.from}–${shift.to}`; name.append(time);
            const quantity=document.createElement('b'); quantity.textContent=fmtUnits(shiftUnits);
            top.append(name,quantity);
            const bar=document.createElement('div'); bar.className='ls-bar';
            const fill=document.createElement('span'); fill.style.width=`${grand>0?(shiftTotal/grand*100).toFixed(1):0}%`;
            bar.append(fill); row.append(top,bar); root.append(row);
        });
    }
    function bindLiveChart() {
        const svg=$('live-chart'), stage=$('live-stage');
        svg.setAttribute('tabindex','0');
        const indexAt=event=>{
            const geometry=live.geo;
            if (!geometry) return null;
            const rect=svg.getBoundingClientRect();
            const hour=Math.floor((event.clientX-rect.left-geometry.L)/geometry.stepX);
            return hour>=0&&hour<geometry.hours?hour:null;
        };
        svg.addEventListener('pointermove',event=>setLiveHover(indexAt(event),event));
        svg.addEventListener('pointerleave',()=>setLiveHover(null));
        svg.addEventListener('blur',()=>setLiveHover(null));
        svg.addEventListener('keydown',event=>{
            if (event.key!=='ArrowLeft'&&event.key!=='ArrowRight') return;
            event.preventDefault();
            const base=live.hover==null?live.hours-1:live.hover;
            setLiveHover(Math.max(0,Math.min(live.hours-1,base+(event.key==='ArrowRight'?1:-1))),null);
        });
        if (window.ResizeObserver) {
            let width=0,height=0;
            new ResizeObserver(()=>{
                const nextWidth=Math.floor(stage.clientWidth), nextHeight=Math.floor(svg.getBoundingClientRect().height);
                if (nextWidth!==width||nextHeight!==height) { width=nextWidth; height=nextHeight; renderLiveChart(); }
            }).observe(stage);
        } else {
            window.addEventListener('resize',renderLiveChart);
        }
    }

    async function loadLive() {
        if (state.isLoadingLive || document.hidden) return;
        state.isLoadingLive = true;
        const seq = ++state.liveRequestNumber;
        try {
            const today = dayString();
            if (today !== state.today) {
                state.today = today;
                $('date-start').value = today;
                $('date-end').value = today;
            }
            const data = await fetchData('live',{date:state.today});
            if (seq !== state.liveRequestNumber) return;
            const rows = data.records || [];
            const hash = JSON.stringify(rows.map(r => [r.id,r.recorded_at,r.item_type,r.quantity,r.unit,r.status]));
            if (hash !== state.lastLiveHash) {
                state.lastLiveHash = hash;
                state.lastLiveRows = rows;
                drawAllMaterialCurves(rows, rows);
            }
            state.lastSuccessAt = new Date();
            state.liveError = false;
            setConnection(true,'API CONNECTED');
            const count = rows.filter(done).length;
            const totalsByUnit = new Map();
            rows.filter(done).forEach(row => {
                const unit = clean(row.unit || 'unit').trim() || 'unit';
                totalsByUnit.set(unit, (totalsByUnit.get(unit) || 0) + toQty(row));
            });
            const quantitySummary = Array.from(totalsByUnit.entries()).map(([unit,total]) => `${number(total)} ${unit}`).join(' · ');
            $('live-meta').textContent = `${count} completed transfers${quantitySummary ? ' · ' + quantitySummary : ''} · Updated ${formatTime(data.server_time||'')} WIB`;
            setNotice(count ? `Monitoring ${count} completed transfers today. Data refreshes every 5 seconds.` : 'No completed transfers today. Waiting for synced data.');
        } catch (error) {
            state.liveError = true;
            setConnection(false,'API DISCONNECTED');
            setNotice(`Unable to load data: ${error.message}. Check the server connection and API configuration.`,true);
        } finally {
            state.isLoadingLive = false;
        }
    }
    function toggleDrawer(id,buttonId) {
        const drawer = $(id);
        const button = $(buttonId);
        const opened = drawer.classList.toggle('open');
        button.setAttribute('aria-expanded',opened?'true':'false');
        return opened;
    }
    function renderMaterialOptions() {
        const root = $('material-options');
        const query = $('material-search').value.toLowerCase().trim();
        const options = ['All materials',...state.materials];
        const matched = options.filter(item => item.toLowerCase().includes(query));
        root.replaceChildren();
        matched.slice(0,300).forEach(item => {
            const button = document.createElement('button');
            button.type = 'button';
            button.role = 'option';
            button.textContent = item;
            button.classList.toggle('active',item === state.material);
            button.addEventListener('click',() => {
                state.material = item === 'All materials' ? '' : item;
                $('material-search').value = state.material;
                root.hidden = true;
            });
            root.append(button);
        });
        if (!matched.length) {
            const empty = document.createElement('div');
            empty.className = 'empty';
            empty.textContent = 'No materials found.';
            root.append(empty);
        }
        root.hidden = false;
    }
    async function loadMaterials() {
        try {
            const result = await fetchData('materials');
            state.materials = result.items || [];
        } catch (error) {
            state.materials = [];
        }
    }
    function applyFilterValues() {
        state.start = $('date-start').value;
        state.end = $('date-end').value;
        state.grouping = $('detail-group').value;
        const input = $('material-search').value.trim();
        state.material = input.toLowerCase() === 'all materials' ? '' : input;
        validateRange();
    }
    async function loadDetail() {
        if (state.isLoadingDetail) return;
        state.isLoadingDetail = true;
        $('apply-detail').disabled = true;
        try {
            applyFilterValues();
            const data = await fetchData('range',{
                start:state.start,
                end:state.end,
                item:state.material,
                limit:10000
            });
            const rows = (data.records || []).filter(done).sort((a,b) => clean(a.recorded_at).localeCompare(clean(b.recorded_at)));
            const grouping = chooseGroup(rows,state.start,state.end,state.grouping);
            const points = groupRows(rows,grouping);
            drawChart('detail-chart',points,{
                height:300,
                maxPoints:200,
                unitLabel:'Quantity transferred (unit may vary)'
            });
            $('detail-stage').hidden = false;
            $('detail-caption').textContent = `${state.material || 'All materials'} · ${formatDate(state.start)} – ${formatDate(state.end)} · ${rows.length} completed transfers · ${grouping} interval${data.truncated?' · limited to 10,000 records':''}.`;
            state.detailOpened = true;
        } catch (error) {
            $('detail-stage').hidden = false;
            drawChart('detail-chart',[]);
            $('detail-caption').textContent = `Unable to display data: ${error.message}`;
        } finally {
            state.isLoadingDetail = false;
            $('apply-detail').disabled = false;
        }
    }
    function buildHistoryRow(row) {
        const tr = document.createElement('tr');
        const values = [
            formatTimestamp(row.recorded_at),
            clean(row.item_type||'—'),
            `${number(row.quantity)} ${clean(row.unit||'unit')}`,
            clean(row.pic||'—'),
            clean(row.status||'—'),
            clean(row.source_name||'—')
        ];
        values.forEach((value,index) => {
            const td = document.createElement('td');
            td.textContent = value;
            if (index===1) td.className='material';
            if (index===2) td.className='qty';
            tr.append(td);
        });
        return tr;
    }
    function renderHistory(rows) {
        const body = $('history-body');
        body.replaceChildren();
        if (!rows.length) {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = 6;
            td.className = 'empty';
            td.textContent = 'No transfers match your search.';
            tr.append(td);
            body.append(tr);
        } else {
            rows.forEach(row => body.append(buildHistoryRow(row)));
        }
        $('history-info').textContent = `${number(state.historyCount)} records · page ${state.historyPage+1} · showing ${rows.length} transfers`;
        $('history-prev').disabled = state.historyPage===0;
        $('history-next').disabled = (state.historyPage+1)*HISTORY_PAGE_SIZE >= state.historyCount;
    }
    function materialTrendColor(index) {
        const palette = [
            '#2166d1','#e05252','#15966a','#9b59b6','#e59a25','#148caa',
            '#d64d91','#6677d8','#7a8b32','#dc6c35','#268d6c','#7854a8',
            '#ba5d27','#3679a8','#c34f66','#4b8a43','#8a69bd','#a17b27',
            '#2586a0','#9e526d','#5e7b36','#6b7c93','#d08024'
        ];
        return palette[index % palette.length];
    }
    function renderHistoryTrend(rows, truncated = false) {
        const svg = $('transfer-history-trend-chart');
        const legend = $('transfer-history-trend-legend');
        const meta = $('transfer-history-trend-meta');
        const info = $('transfer-history-trend-info');
        svg.replaceChildren();
        legend.replaceChildren();

        const W = 1180, H = 330, L = 76, R = 28, T = 24, B = 52;
        const PW = W-L-R, PH = H-T-B;
        svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
        svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');

        if (!rows.length) {
            svg.append(svgNode('text', {
                x:W/2,y:H/2,'text-anchor':'middle',
                fill:'#8197ad','font-size':14,'font-weight':600
            }, 'No transfers in this date range.'));
            meta.textContent = 'No data matches these filters.';
            info.textContent = 'The chart will appear when matching transfers are available.';
            return;
        }

        const validRows = rows.filter(done);
        const allDays = validRows.map(row => clean(row.recorded_at).slice(0,10)).filter(validDate).sort();
        let start = state.historyStart || allDays[0] || '';
        let end = state.historyEnd || allDays[allDays.length-1] || '';
        if (!start || !end || start > end) {
            svg.append(svgNode('text', {
                x:W/2,y:H/2,'text-anchor':'middle',
                fill:'#8197ad','font-size':14
            }, 'Select a valid date range.'));
            meta.textContent = 'The date range is invalid.';
            return;
        }

        const dates = [];
        const daily = new Map();
        const startDate = new Date(start+'T12:00:00');
        const endDate = new Date(end+'T12:00:00');
        const daysRequested = Math.floor((endDate-startDate)/86400000)+1;
        if (daysRequested > 366) {
            startDate.setTime(endDate.getTime()-365*86400000);
            start = `${startDate.getFullYear()}-${String(startDate.getMonth()+1).padStart(2,'0')}-${String(startDate.getDate()).padStart(2,'0')}`;
        }
        const cursor = new Date(start+'T12:00:00');
        const finalDate = new Date(end+'T12:00:00');
        while (cursor <= finalDate && dates.length < 366) {
            const day = `${cursor.getFullYear()}-${String(cursor.getMonth()+1).padStart(2,'0')}-${String(cursor.getDate()).padStart(2,'0')}`;
            dates.push(day);
            daily.set(day, new Map());
            cursor.setDate(cursor.getDate()+1);
        }

        const materialTotals = new Map();
        validRows.forEach(row => {
            const day = clean(row.recorded_at).slice(0,10);
            if (!daily.has(day)) return;
            const item = clean(row.item_type || 'Tanpa nama').trim() || 'Tanpa nama';
            const unit = clean(row.unit || 'unit').trim() || 'unit';
            const key = `${item}||${unit}`;
            if (!materialTotals.has(key)) materialTotals.set(key,{key,name:item,unit,total:0});
            const material = materialTotals.get(key);
            const quantity = toQty(row);
            material.total += quantity;
            const dayMap = daily.get(day);
            dayMap.set(key,(dayMap.get(key)||0)+quantity);
        });

        const materials = Array.from(materialTotals.values())
            .sort((a,b)=>b.total-a.total || a.name.localeCompare(b.name,'id'));
        if (!materials.length) {
            svg.append(svgNode('text', {
                x:W/2,y:H/2,'text-anchor':'middle',
                fill:'#8197ad','font-size':14
            }, 'No completed transfers to chart.'));
            meta.textContent = `${formatDate(start)} – ${formatDate(end)} · 0 material`;
            info.textContent = 'No completed transfers match these filters.';
            return;
        }

        const values = materials.flatMap(material=>dates.map(day=>daily.get(day).get(material.key)||0));
        const scale = calculateScale(values);
        const maxValue = Math.max(1,scale.maximum);
        const x = index => L+(dates.length<=1?PW/2:index*PW/(dates.length-1));
        const y = value => T+PH-(Math.max(0,Number(value)||0)/maxValue)*PH;

        for (let i=0;i<=4;i++) {
            const value=maxValue*i/4, py=y(value);
            svg.append(svgNode('line',{x1:L,y1:py,x2:W-R,y2:py,stroke:'#e3edf7','stroke-width':1}));
            svg.append(svgNode('text',{x:L-11,y:py+4,'text-anchor':'end',fill:'#7891a9','font-size':11},number(value)));
        }
        const every=Math.max(1,Math.ceil(dates.length/10));
        dates.forEach((day,index)=>{
            if(index%every!==0&&index!==dates.length-1)return;
            svg.append(svgNode('text',{x:x(index),y:H-22,'text-anchor':'middle',fill:'#7891a9','font-size':10},`${day.slice(8,10)}/${day.slice(5,7)}`));
        });
        svg.append(svgNode('text',{x:L,y:13,fill:'#7891a9','font-size':11,'font-weight':700},'Transferred quantity'));

        let selectedAnnotation=null;
        const groups=new Map();
        materials.forEach((material,seriesIndex)=>{
            const color=materialTrendColor(seriesIndex);
            const group=svgNode('g',{'data-history-series':material.key});
            const points=dates.map((day,index)=>({day,index,x:x(index),value:daily.get(day).get(material.key)||0}));
            const path=smoothPath(points.map(point=>({x:point.x,y:y(point.value)})));
            group.append(svgNode('path',{d:path,fill:'none',stroke:color,'stroke-width':materials.length>12?1.8:2.6,'stroke-linejoin':'round','stroke-linecap':'round'}));

            points.forEach(point=>{
                const circle=svgNode('circle',{
                    cx:point.x,cy:y(point.value),r:dates.length<=45?3.5:2.5,
                    fill:'#fff',stroke:color,'stroke-width':2,
                    tabindex:0,role:'button',
                    'aria-label':`${material.name}, ${point.day}, ${number(point.value)} ${material.unit}`,
                    style:'cursor:pointer'
                });
                circle.append(svgNode('title',{},`${material.name}\n${formatDate(point.day)}\n${number(point.value)} ${material.unit}`));
                const selectPoint=()=>{
                    if(selectedAnnotation)selectedAnnotation.remove();
                    const boxW=Math.max(88,Math.min(180,material.name.length*6+55)),boxH=44;
                    let bx=point.x+10;if(bx+boxW>W-4)bx=point.x-boxW-10;
                    let by=y(point.value)-boxH-8;if(by<5)by=y(point.value)+10;
                    by=Math.max(5,Math.min(H-B-boxH,by));
                    const annotation=svgNode('g',{'aria-label':'Selected data point'});
                    annotation.append(svgNode('rect',{x:bx,y:by,width:boxW,height:boxH,rx:7,fill:'#fff',stroke:color,'stroke-width':1.6}));
                    annotation.append(svgNode('text',{x:bx+8,y:by+15,fill:'#617b94','font-size':9,'font-weight':700},point.day));
                    annotation.append(svgNode('text',{x:bx+8,y:by+32,fill:color,'font-size':12,'font-weight':800},`${number(point.value)} ${material.unit}`));
                    annotation.append(svgNode('rect',{x:point.x-7,y:y(point.value)-7,width:14,height:14,rx:3,fill:'none',stroke:color,'stroke-width':2.2}));
                    svg.append(annotation);selectedAnnotation=annotation;
                    info.textContent=`${material.name} · ${formatDate(point.day)} · ${number(point.value)} ${material.unit}`;
                };
                circle.addEventListener('click',selectPoint);
                circle.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();selectPoint();}});
                group.append(circle);
            });
            svg.append(group);groups.set(material.key,group);

            const button=document.createElement('button');
            button.type='button';button.setAttribute('aria-pressed','true');
            button.title=`Show/hide ${material.name}`;
            const swatch=document.createElement('i');swatch.style.background=color;
            const label=document.createElement('span');label.textContent=`${material.name} (${material.unit})`;
            button.append(swatch,label);
            button.addEventListener('click',()=>{
                const show=button.getAttribute('aria-pressed')!=='true';
                button.setAttribute('aria-pressed',show?'true':'false');
                const series=groups.get(material.key);if(series)series.style.display=show?'':'none';
                if(!show&&selectedAnnotation){selectedAnnotation.remove();selectedAnnotation=null;}
            });
            legend.append(button);
        });
        meta.textContent=`${formatDate(start)} – ${formatDate(end)} · ${materials.length} materials${truncated?' · chart limited to 10,000 records':''}`;
        info.textContent=`${number(validRows.length)} completed transfers. Select a point to view its value.`;
    }

    async function loadHistoryTrend() {
        const requestNumber=++state.historyTrendRequestNumber;
        const svg=$('transfer-history-trend-chart');
        const info=$('transfer-history-trend-info');
        svg.replaceChildren();
        svg.append(svgNode('text',{x:590,y:165,'text-anchor':'middle',fill:'#8197ad','font-size':13},'Loading trend…'));
        info.textContent='Loading data for the selected History filters.';
        try {
            const allRows=[];
            let offset=0,total=0;
            const maxRows=10000;
            do {
                const data=await fetchData('history',{
                    start:state.historyStart,
                    end:state.historyEnd,
                    item:state.material,
                    q:state.historyQuery,
                    limit:500,
                    offset
                });
                if(requestNumber!==state.historyTrendRequestNumber)return;
                const batch=data.records||[];
                total=Number(data.count||0);
                allRows.push(...batch);
                offset+=batch.length;
                if(!batch.length||offset>=total||offset>=maxRows)break;
            } while(offset<total&&offset<maxRows);
            if(requestNumber!==state.historyTrendRequestNumber)return;
            state.historyTrendRows=allRows;
            renderHistoryTrend(allRows,total>allRows.length);
        } catch(error) {
            if(requestNumber!==state.historyTrendRequestNumber)return;
            svg.replaceChildren();
            svg.append(svgNode('text',{x:590,y:165,'text-anchor':'middle',fill:'#b54747','font-size':13},'Unable to load chart.'));
            info.textContent=error.message;
        }
    }

    async function loadHistory() {
        if (state.isLoadingHistory) return;
        state.isLoadingHistory = true;
        try {
            if ((state.historyStart && !validDate(state.historyStart)) ||
                (state.historyEnd && !validDate(state.historyEnd)) ||
                (state.historyStart && state.historyEnd && state.historyStart > state.historyEnd)) {
                throw new Error('Invalid History date range. Check the start and end dates.');
            }
            const data = await fetchData('history',{
                start:state.historyStart,
                end:state.historyEnd,
                item:state.material,
                q:state.historyQuery,
                limit:HISTORY_PAGE_SIZE,
                offset:state.historyPage*HISTORY_PAGE_SIZE
            });
            state.historyRows = data.records || [];
            state.historyCount = Number(data.count || 0);
            renderHistory(state.historyRows);
            loadHistoryTrend();
        } catch (error) {
            $('history-info').textContent = `Unable to load History: ${error.message}`;
        } finally {
            state.isLoadingHistory = false;
        }
    }
    function csvCell(value) {
        const raw = clean(value);
        const safe = /^[=+@\-]/.test(raw) ? "'"+raw : raw;
        return '"'+safe.replace(/"/g,'""')+'"';
    }
    async function exportHistoryCsv() {
        const button = $('history-csv');
        const oldText = button.textContent;
        button.disabled = true;
        button.textContent = 'Preparing CSV…';
        try {
            const allRows = [];
            let offset = 0, total = 0;
            const maxRows = 10000;
            do {
                const data = await fetchData('history',{
                    start:state.historyStart,
                    end:state.historyEnd,
                    item:state.material,
                    q:state.historyQuery,
                    limit:500,
                    offset
                });
                const batch = data.records || [];
                total = Number(data.count || 0);
                allRows.push(...batch);
                offset += batch.length;
                if (!batch.length || offset >= total || offset >= maxRows) break;
            } while (offset < total && offset < maxRows);

            if (!allRows.length) {
                $('history-info').textContent = 'No matching transfers to export.';
                return;
            }
            const header = ['Date & Time','Material','Quantity','Unit','Owner','Status','Source'];
            const rows = allRows.map(r => [r.recorded_at,r.item_type,r.quantity,r.unit,r.pic,r.status,r.source_name]);
            const text = '\uFEFF'+[header,...rows].map(row => row.map(csvCell).join(',')).join('\r\n');
            const blob = new Blob([text],{type:'text/csv;charset=utf-8'});
            const url = URL.createObjectURL(blob);
            const anchor = document.createElement('a');
            anchor.href = url;
            anchor.download = `TRANSFER_History_${state.historyStart}_${state.historyEnd}.csv`;
            document.body.append(anchor);
            anchor.click();
            anchor.remove();
            setTimeout(() => URL.revokeObjectURL(url),5000);
            $('history-info').textContent = `${number(allRows.length)} transfers exported${total>allRows.length?' · limited to 10,000 rows':''}.`;
        } catch (error) {
            $('history-info').textContent = `Unable to create CSV: ${error.message}`;
        } finally {
            button.disabled = false;
            button.textContent = oldText;
        }
    }
    async function toggleFullscreen() {
        const panel = $('live-panel');
        if (document.fullscreenElement) {
            await document.exitFullscreen();
        } else if (panel.requestFullscreen) {
            await panel.requestFullscreen();
        } else {
            setNotice('This browser does not support the Full Screen API.',true);
        }
    }
    function bindEvents() {
        $('fullscreen').addEventListener('click',toggleFullscreen);
        document.addEventListener('fullscreenchange',() => {
            $('fullscreen').textContent = document.fullscreenElement ? '✕ Exit full screen' : '⛶ Full screen';
        });
        $('refresh-live').addEventListener('click',loadLive);
        $('toggle-filter').addEventListener('click',async () => {
            if (toggleDrawer('filter-drawer','toggle-filter')) {
                await loadMaterials();
            }
        });
        $('toggle-history').addEventListener('click',() => {
            if (toggleDrawer('history-drawer','toggle-history')) {
                state.historyOpened = true;
                loadHistory();
            }
        });
        $('material-search').addEventListener('focus',renderMaterialOptions);
        $('material-search').addEventListener('input',renderMaterialOptions);
        $('material-toggle').addEventListener('click',() => {
            if (!$('material-options').hidden) $('material-options').hidden = true;
            else renderMaterialOptions();
        });
        document.addEventListener('click',event => {
            if (!$('material-combo').contains(event.target)) {
                $('material-options').hidden = true;
            }
        });
        $('apply-detail').addEventListener('click',() => {
            loadDetail();
            if (state.historyOpened) {
                state.historyPage=0;
                loadHistory();
            }
        });
        $('reset-detail').addEventListener('click',() => {
            state.material = '';
            $('material-search').value = '';
            $('date-start').value = state.today;
            $('date-end').value = state.today;
            $('detail-group').value = 'auto';
            $('detail-stage').hidden = true;
            $('material-options').hidden = true;
            state.historyPage = 0;
            if (state.historyOpened) loadHistory();
        });
        $('history-refresh').addEventListener('click',loadHistory);
        $('history-apply').addEventListener('click', () => {
            const start = $('history-date-start').value;
            const end = $('history-date-end').value;
            if (!validDate(start) || !validDate(end) || start > end) {
                $('history-info').textContent = 'Select a valid start and end date.';
                return;
            }
            state.historyStart = start;
            state.historyEnd = end;
            state.historyPage = 0;
            loadHistory();
        });
        $('history-reset').addEventListener('click', () => {
            const today = dayString();
            const start = new Date(today + 'T12:00:00');
            start.setDate(start.getDate() - 29);
            const from = dayString(start);
            $('history-date-start').value = from;
            $('history-date-end').value = today;
            state.historyStart = from;
            state.historyEnd = today;
            state.historyPage = 0;
            loadHistory();
        });
        ['history-date-start', 'history-date-end'].forEach(id => {
            $(id).addEventListener('keydown', event => {
                if (event.key === 'Enter') $('history-apply').click();
            });
        });
        $('history-search').addEventListener('input',() => {
            state.historyQuery = $('history-search').value.trim();
            state.historyPage = 0;
            clearTimeout(bindEvents.historyDebounce);
            bindEvents.historyDebounce = setTimeout(loadHistory,350);
        });
        $('history-prev').addEventListener('click',() => {
            if (state.historyPage > 0) {
                state.historyPage--;
                loadHistory();
            }
        });
        $('history-next').addEventListener('click',() => {
            if ((state.historyPage+1)*HISTORY_PAGE_SIZE < state.historyCount) {
                state.historyPage++;
                loadHistory();
            }
        });
        $('history-csv').addEventListener('click',exportHistoryCsv);
        document.addEventListener('visibilitychange',() => {
            if (!document.hidden) loadLive();
        });
    }
    function boot() {
        bindEvents();
        bindLiveChart();
        drawAllMaterialCurves([],[]);
        loadLive();
        setInterval(loadLive,REFRESH_MS);
    }
    boot();
})();
</script>

</body>
</html>
