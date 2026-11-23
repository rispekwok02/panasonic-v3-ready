<?php
header('Content-Type: text/plain; charset=utf-8');
$c = require __DIR__ . '/config.php';
echo "Host: {$c['db_host']}  Port: {$c['db_port']}  DB: {$c['db_name']}  User: {$c['db_user']}\n";
echo "Driver pdo_mysql: " . (extension_loaded('pdo_mysql') ? 'ada' : 'TIDAK ADA') . "\n\n";
try {
    $pdo = new PDO("mysql:host={$c['db_host']};port={$c['db_port']};charset=utf8mb4", $c['db_user'], $c['db_pass']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "1. Login MySQL: BERHASIL (versi " . $pdo->query('SELECT VERSION()')->fetchColumn() . ")\n";
    $dbs = $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
    echo "2. Database di MySQL ini: " . implode(', ', $dbs) . "\n";
    echo "3. panasonic_dashboard: " . (in_array($c['db_name'], $dbs) ? 'ADA' : 'TIDAK ADA -> import SQL di MySQL yang ini') . "\n";
    if (in_array($c['db_name'], $dbs)) {
        $pdo->exec('USE `' . $c['db_name'] . '`');
        $t = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        echo "4. Tabel: " . ($t ? implode(', ', $t) : '(kosong)') . "\n";
        echo "5. urea_events: " . (in_array('urea_events', $t) ? 'ADA' : 'TIDAK ADA -> import SQL') . "\n";
    }
} catch (Throwable $e) {
    echo "GAGAL: " . $e->getMessage() . "\n";
}