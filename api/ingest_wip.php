<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

// wip.php juga memakai kelas ini. Kedua jalur selalu memakai config.php yang sama.
final class WipCatalog
{
    public static function schema(PDO $pdo): void
    {
        try {
            $pdo->query('SELECT transfer_uid,register_uid,transaksi_id,active_id,epc,produk,qty,moved_at,undo_uid,undone_at FROM wip_transfer_log LIMIT 0');
            $pdo->query('SELECT code, produk, active, pcs_per_kg FROM wip_master_products LIMIT 0');
            $pdo->query('SELECT produk, code FROM wip_product_names LIMIT 0');
            $pdo->query('SELECT produk, minimum_qty, high_qty FROM wip_production_planning LIMIT 0');
            $pdo->query('SELECT id, produk, qty, pic, shift, status, sumber, detected_at FROM wip_transaksi LIMIT 0');
            $pdo->query('SELECT event_uid, recorded_at, kind, epc, transaksi_id FROM wip_rfid_events LIMIT 0');
            return;
        } catch (PDOException $e) {
            if ((string)$e->getCode() !== '42S02') throw $e;
        }
        // Hanya membuat tabel yang belum ada. Tidak menghapus atau menimpa riwayat.
        // active_id unik saat keluar. UNDO mengosongkannya tanpa membuang histori.
        $pdo->exec("CREATE TABLE IF NOT EXISTS wip_transfer_log (
            transfer_uid CHAR(32) PRIMARY KEY, register_uid CHAR(32) NOT NULL,
            transaksi_id BIGINT UNSIGNED NOT NULL, active_id BIGINT UNSIGNED NULL UNIQUE,
            epc VARCHAR(64) NOT NULL, produk VARCHAR(120) NOT NULL, qty INT UNSIGNED NOT NULL,
            moved_at DATETIME NOT NULL, undo_uid CHAR(32) NULL UNIQUE, undone_at DATETIME NULL,
            KEY idx_register (register_uid), KEY idx_time (moved_at), KEY idx_undo_time (undone_at),
            KEY idx_transaksi (transaksi_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS wip_master_products (
            code SMALLINT UNSIGNED PRIMARY KEY, produk VARCHAR(120) NOT NULL UNIQUE,
            active TINYINT UNSIGNED NOT NULL DEFAULT 1,
            pcs_per_kg DECIMAL(20,8) UNSIGNED NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS wip_product_names (
            produk VARCHAR(120) PRIMARY KEY, code SMALLINT UNSIGNED NOT NULL, KEY idx_code(code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS wip_rfid_events (
            event_uid CHAR(32) PRIMARY KEY, recorded_at DATETIME NOT NULL, kind VARCHAR(16) NOT NULL,
            epc VARCHAR(64) NOT NULL, transaksi_id BIGINT UNSIGNED NULL,
            KEY idx_epc (epc, kind, recorded_at), KEY idx_transaksi (transaksi_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS wip_transaksi (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                produk VARCHAR(120) NOT NULL,
                qty INT UNSIGNED NOT NULL,
                pic VARCHAR(120) NOT NULL,
                shift TINYINT UNSIGNED NOT NULL DEFAULT 1,
                status VARCHAR(30) NOT NULL DEFAULT 'SIAP TRANSFER',
                sumber VARCHAR(80) NOT NULL DEFAULT 'INPUT MANUAL',
                detected_at DATETIME NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_time (detected_at),
                KEY idx_product (produk),
                KEY idx_pic (pic)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS wip_production_planning (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                produk VARCHAR(120) NOT NULL,
                minimum_qty INT UNSIGNED NOT NULL DEFAULT 3000,
                high_qty INT UNSIGNED NOT NULL DEFAULT 6000,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_wip_planning_produk (produk)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    
    }

    // Nama pada transaksi lama tetap utuh. Tampilan mengikuti kode permanen lewat alias.
    public const SOURCE = '(SELECT t.id, t.detected_at, t.pic, t.shift, t.status, t.sumber, t.qty, x.active_id,
        COALESCE(m.produk,t.produk) AS produk
        FROM wip_transaksi t
        LEFT JOIN wip_transfer_log x ON x.active_id=t.id
        LEFT JOIN wip_product_names n ON n.produk = CONVERT(t.produk USING utf8mb4) COLLATE utf8mb4_unicode_ci
        LEFT JOIN wip_master_products m ON m.code = n.code) AS wip_data';

    public static function stock(PDO $pdo): array
    {
        // Stok saat ini meliputi sisa dari semua hari, lepas dari filter grafik.
        return $pdo->query("SELECT produk, SUM(qty) AS qty FROM ".self::SOURCE."
          WHERE status='SIAP TRANSFER' AND active_id IS NULL GROUP BY produk ORDER BY produk")->fetchAll();
    }

    public static function movements(): string
    {
        return "(SELECT id, produk, qty, pic, 'MASUK' AS status, sumber, detected_at, 0 AS movement
                    FROM ".self::SOURCE."
                UNION ALL
                SELECT l.transaksi_id, COALESCE(m.produk,l.produk), -CAST(l.qty AS SIGNED), 'RFID GATE',
                       'KELUAR', 'RFID TRANSFER', l.moved_at, 1
                    FROM wip_transfer_log l LEFT JOIN wip_master_products m ON m.code=
                     (SELECT n.code FROM wip_product_names n WHERE n.produk=l.produk)
                UNION ALL
                SELECT l.transaksi_id, COALESCE(m.produk,l.produk), l.qty, 'RFID GATE',
                       'UNDO TRANSFER', 'RFID TRANSFER', l.undone_at, 2
                    FROM wip_transfer_log l LEFT JOIN wip_master_products m ON m.code=
                     (SELECT n.code FROM wip_product_names n WHERE n.produk=l.produk)
                    WHERE l.undo_uid IS NOT NULL) AS movements";
    }

    public static function active(PDO $pdo): array
    {
        return $pdo->query('SELECT produk FROM wip_master_products WHERE active=1 ORDER BY code')->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function resolve(PDO $pdo, string $name): string
    {
        $st = $pdo->prepare('SELECT m.produk FROM wip_product_names n JOIN wip_master_products m ON m.code=n.code WHERE n.produk=?');
        $st->execute([$name]);
        $current = $st->fetchColumn();
        return $current === false ? $name : (string)$current;
    }

    private static function name($s): string
    {
        if (!is_string($s) || !preg_match('/^[^;|\x00-\x1f\x7f]{1,120}$/uD',trim($s))) {
            throw new InvalidArgumentException('Nama produk WIP harus 1-120 karakter tanpa pemisah CSV.');
        }
        return trim($s);
    }

    public static function sync(PDO $pdo, array $rows): void
    {
        if (!$rows || count($rows) > 255) throw new InvalidArgumentException('Jumlah master WIP harus 1-255 tipe.');
        $pdo->beginTransaction();
        try {
            $old = $pdo->query('SELECT code,produk FROM wip_master_products ORDER BY code FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);
            $seen = [];
            $owner = $pdo->prepare('SELECT code FROM wip_product_names WHERE produk=? FOR UPDATE');
            $alias = $pdo->prepare('INSERT INTO wip_product_names(produk,code) VALUES(?,?)');
            $add = $pdo->prepare('INSERT INTO wip_master_products (produk,active,pcs_per_kg,code) VALUES(?,?,?,?)');
            $edit = $pdo->prepare('UPDATE wip_master_products SET produk=?,active=?,pcs_per_kg=? WHERE code=?');
            $plan = $pdo->prepare('SELECT minimum_qty, high_qty FROM wip_production_planning WHERE produk=?');
            $copyPlan = $pdo->prepare('INSERT INTO wip_production_planning (produk,minimum_qty,high_qty) VALUES(?,?,?)');
            foreach ($rows as $row) {
                if (!is_array($row)) throw new InvalidArgumentException('Baris master tidak valid.');
                $code = $row['code'] ?? null;
                $active = $row['active'] ?? null;
                $rate = $row['pcs_per_kg'] ?? 0;
                $aliases = $row['aliases'] ?? [];
                if (!is_int($code) || $code < 1 || $code > 255 || isset($seen[$code]) ||
                    !is_bool($active) || !is_array($aliases) || !is_numeric($rate) ||
                    !is_finite((float)$rate) || $rate < 0 || $rate >= 1000000000000) {
                    throw new InvalidArgumentException('Kode, status, atau rasio master WIP tidak valid.');
                }
                $seen[$code] = true;
                $name = self::name($row['name'] ?? null);
                $names = [$name];
                foreach ($aliases as $a) $names[] = self::name($a);
                $previous = $old[$code] ?? null;
                // Tolak katalog PC lain yang memakai kode sama untuk produk berbeda.
                if ($previous !== null && !in_array($previous,$names,true)) {
                    $norm = static function ($v) { return strtoupper(trim(preg_replace('/[\s\p{Z}]+/u',' ',$v))); };
                    if (!in_array($norm($previous),array_map($norm,$names),true)) {
                        throw new InvalidArgumentException("Kode WIP $code sudah digunakan. Periksa master lokal dan alias.");
                    }
                }
                if ($previous !== null) $names[] = $previous;
                foreach (array_unique($names) as $n) {
                    $owner->execute([$n]);
                    $id = $owner->fetchColumn();
                    $owner->closeCursor();
                    if ($id === false) $alias->execute([$n,$code]);
                    elseif ((int)$id !== $code) throw new InvalidArgumentException("Nama atau alias kode $code dipakai oleh kode $id.");
                }
                $stmt = $previous === null ? $add : $edit;
                $stmt->execute([$name,(int)$active,$rate,$code]);
                if ($previous !== null && $previous !== $name) {
                    $plan->execute([$name]);
                    $exists = $plan->fetch();
                    $plan->closeCursor();
                    if (!$exists) {
                        $plan->execute([$previous]);
                        $limits = $plan->fetch();
                        $plan->closeCursor();
                        if ($limits) $copyPlan->execute([$name,$limits['minimum_qty'],$limits['high_qty']]);
                    }
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

if (defined('WIP_CATALOG_ONLY') && WIP_CATALOG_ONLY === true) return;

$key = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
$real = (string)cfg('api_key', '');
if ($real === '' || !hash_equals($real, $key)) fail('API key salah.', 401);

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    fail('Metode tidak didukung.', 405);
}

$pdo = db();
try {
    WipCatalog::schema($pdo);
} catch (Throwable $e) {
    error_log('WIP schema: '.$e->getMessage());
    fail('Tabel WIP belum siap. Periksa konfigurasi database, izin CREATE dan log PHP.',503);
}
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
if (array_key_exists('master', $input)) {
    if (!is_array($input['master']) || $events !== []) fail('Kirim master WIP terpisah dari transaksi.',400);
    try {
        WipCatalog::sync($pdo, $input['master']);
    } catch (InvalidArgumentException $e) {
        fail($e->getMessage(),422);
    } catch (Throwable $e) {
        error_log('WIP master sync: '.$e->getMessage());
        fail('Master WIP belum tersimpan. Periksa log PHP.',503);
    }
    json_out(['success'=>true,'master_synced'=>count($input['master']),'handled'=>[]]);
}
$maxBatch = max(1, min(500, (int)cfg('max_batch_size', 500)));
if (count($events) > $maxBatch) fail('Batch terlalu besar.', 413);

$source = substr(trim((string)($input['source'] ?? 'RFID WIP')), 0, 60);
if ($source === '') $source = 'RFID WIP';
$accepted = 0;
$duplicates = 0;
$rejected = 0;
$handled = [];
$rejectedDetails = [];
try {
    $byName = $pdo->prepare("SELECT m.code,m.produk,m.active FROM wip_product_names n
        JOIN wip_master_products m ON m.code=n.code WHERE n.produk=?");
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
    $remove = $pdo->prepare("DELETE FROM wip_transaksi WHERE id = ? AND pic = 'RFID WIP' AND sumber = ?
        AND NOT EXISTS (SELECT 1 FROM wip_transfer_log x WHERE x.active_id=wip_transaksi.id)");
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
    $dt = strpos($time, chr(0)) === false ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $time) : false;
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
        $known = $check->fetchColumn();
        $check->closeCursor();
        if ($known) {
            $pdo->commit();
            $duplicates++;
            $handled[] = $uid;
            continue;
        }

        $transactionId = null;
        if ($kind === 'REGISTER') {
            $byName->execute([$type]);
            $product = $byName->fetch();
            $byName->closeCursor();
            if (!$product || (isset($event['item_code']) && $event['item_code'] !== (int)$product['code']) ||
                (int)$product['active'] !== 1) {
                $pdo->rollBack();
                $rejected++;
                $reason = !$product ? 'Produk belum ada di master WIP. Sinkronkan master.' :
                    ((int)$product['active'] !== 1 ? 'Produk WIP nonaktif. Periksa master.' : 'Kode dan nama produk WIP tidak sesuai.');
                $rejectedDetails[] = ['index'=>$index,'id'=>$uid,'reason'=>$reason];
                continue;
            }
            $type = $product['produk'];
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
        $alreadySaved = false;
        if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
            $check->execute([$uid]);
            $alreadySaved = (bool)$check->fetchColumn();
            $check->closeCursor();
        }
        if ($alreadySaved) {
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
