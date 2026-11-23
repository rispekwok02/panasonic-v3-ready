<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    fail('Metode tidak didukung.', 405);
}

$key = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
$expected = (string)cfg('api_key', '');
if ($expected === '' || !hash_equals($expected, $key)) {
    fail('API key salah.', 401);
}

$file = __DIR__ . '/../urea_master_products.json';
$products = [];
if (is_file($file)) {
    $raw = @file_get_contents($file);
    if ($raw === false) fail('Gagal membaca master produk.', 500);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || array_keys($decoded) !== range(0, count($decoded) - 1) && count($decoded) !== 0) fail('Format master produk tidak valid.', 500);
    foreach ($decoded as $p) {
        if (!is_array($p)) continue;
        $name = trim((string)($p['name'] ?? ''));
        if ($name === '') continue;
        $products[] = ['code' => (string)($p['code'] ?? ''), 'name' => $name];
    }
}
json_out(['success' => true, 'products' => $products, 'server_time' => date('Y-m-d H:i:s')]);
