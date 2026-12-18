<?php
// Dimuat oleh transfer.php (action=active). Jangan deklarasikan reply() di sini,
// fungsi itu sudah ada di transfer.php. Variabel $db, $config, $tz juga berasal dari sana.

$expectedKey = (string)($config['api_key'] ?? '');
$providedKey = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    reply(401, ['success' => false, 'message' => 'API key is invalid.']);
}

try {
    $rows = $db->query("SELECT r.event_uid AS register_id, r.epc,
            COALESCE(m.produk, t.produk) AS item_type, t.qty, t.detected_at
        FROM wip_transaksi t
        JOIN wip_rfid_events r ON r.transaksi_id = t.id AND r.kind = 'REGISTER'
        LEFT JOIN wip_transfer_log x ON x.active_id = t.id
        LEFT JOIN wip_product_names n ON n.produk = CONVERT(t.produk USING utf8mb4) COLLATE utf8mb4_unicode_ci
        LEFT JOIN wip_master_products m ON m.code = n.code
        WHERE t.pic = 'RFID WIP' AND t.status = 'SIAP TRANSFER' AND x.transfer_uid IS NULL
        ORDER BY t.id LIMIT 20000")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    if ((string)$e->getCode() === '42S02') {
        reply(503, ['success' => false, 'message' => 'Tabel WIP belum ada. Jalankan sinkronisasi aplikasi WIP dulu.']);
    }
    throw $e;
}

$items = [];
foreach ($rows as $r) {
    $items[] = [
        'register_id'   => strtolower((string)$r['register_id']),
        'epc'           => strtoupper((string)$r['epc']),
        'item_type'     => (string)$r['item_type'],
        'qty'           => (int)$r['qty'],
        'entry_date'    => substr((string)$r['detected_at'], 0, 10),
        'registered_at' => (string)$r['detected_at'],
    ];
}

reply(200, [
    'success'     => true,
    'count'       => count($items),
    'items'       => $items,
    'server_time' => (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s'),
]);
