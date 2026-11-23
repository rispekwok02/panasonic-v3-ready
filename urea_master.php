<?php
declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Jakarta');
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
if (empty($_SESSION['urea_master_csrf'])) $_SESSION['urea_master_csrf'] = bin2hex(random_bytes(24));
$path = __DIR__ . '/urea_master_products.json';
$error = ''; $success = '';
function loadProducts(string $path): array {
    if (!is_file($path)) return [];
    $data = json_decode((string)file_get_contents($path), true);
    return is_array($data) ? $data : [];
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $deleteCode = trim((string)($_POST['delete_code'] ?? ''));
    if (!hash_equals($_SESSION['urea_master_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi tidak valid. Muat ulang halaman.';
    } elseif ($deleteCode === '') {
        $error = 'Kode produk tidak valid.';
    } else {
        $fp = @fopen($path, 'c+');
        if (!$fp || !flock($fp, LOCK_EX)) {
            $error = 'Gagal mengakses data master produk.';
        } else {
            rewind($fp);
            $raw = stream_get_contents($fp);
            $productsToEdit = json_decode($raw ?: '[]', true);
            if (!is_array($productsToEdit) || (count($productsToEdit) !== 0 && array_keys($productsToEdit) !== range(0, count($productsToEdit) - 1))) {
                $error = 'Data master produk tidak valid. Tidak ada yang dihapus.';
            } else {
                $filtered = [];
                $found = false;
                foreach ($productsToEdit as $product) {
                    if (is_array($product) && strcasecmp((string)($product['code'] ?? ''), $deleteCode) === 0) {
                        $found = true;
                        continue;
                    }
                    $filtered[] = $product;
                }
                if (!$found) {
                    $error = 'Produk tidak ditemukan.';
                } else {
                    $json = json_encode($filtered, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                    if ($json === false) {
                        $error = 'Gagal membuat data produk.';
                    } else {
                        rewind($fp);
                        if (fwrite($fp, $json) !== strlen($json) || !ftruncate($fp, strlen($json)) || !fflush($fp)) {
                            $error = 'Gagal menyimpan perubahan produk.';
                        } else {
                            $_SESSION['urea_master_success'] = 'Produk berhasil dihapus dari Master UREA.';
                        }
                    }
                }
            }
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
    if ($error === '' && isset($_SESSION['urea_master_success'])) {
        header('Location: urea_master.php'); exit;
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim((string)($_POST['code'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));
    $standardRaw = trim((string)($_POST['standard'] ?? ''));
    $unit = trim((string)($_POST['unit'] ?? 'PCS'));
    if (!hash_equals($_SESSION['urea_master_csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman.';
    } elseif ($code === '' || $name === '' || $standardRaw === '' || $unit === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (strlen($code) > 60 || strlen($name) > 200 || strlen($unit) > 30) {
        $error = 'Panjang teks melebihi batas.';
    } elseif (!is_numeric($standardRaw) || !is_finite((float)$standardRaw) || (float)$standardRaw < 0) {
        $error = 'Standard harus berupa angka nol atau lebih.';
    } else {
        $fp = @fopen($path, 'c+');
        if (!$fp || !flock($fp, LOCK_EX)) {
            $error = 'Penyimpanan tidak bisa diakses. Periksa izin tulis folder.';
        } else {
            rewind($fp);
            $existing = stream_get_contents($fp);
            $products = json_decode($existing ?: '[]', true);
            if (!is_array($products)) {
                $error = 'File data tidak valid; penyimpanan dibatalkan.';
            } else {
                foreach ($products as $product) {
                    if (strcasecmp((string)($product['code'] ?? ''), $code) === 0) {
                        $error = 'Kode produk sudah terdaftar.';
                        break;
                    }
                }
                if ($error === '') {
                    $products[] = ['code'=>$code, 'name'=>$name, 'standard'=>(float)$standardRaw, 'unit'=>$unit, 'created_at'=>date('Y-m-d H:i:s')];
                    $json = json_encode($products, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                    rewind($fp);
                    if ($json === false || !ftruncate($fp, 0) || fwrite($fp, $json) !== strlen($json) || !fflush($fp)) {
                        $error = 'Gagal menyimpan produk.';
                    } else {
                        $_SESSION['urea_master_success'] = 'Produk baru berhasil ditambahkan.';
                    }
                }
            }
            flock($fp, LOCK_UN); fclose($fp);
        }
        if ($error === '' && isset($_SESSION['urea_master_success'])) {
            header('Location: urea_master.php'); exit;
        }
    }
}
$success = (string)($_SESSION['urea_master_success'] ?? '');
unset($_SESSION['urea_master_success']);
$products = loadProducts($path);
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Master Urea Standard — Panasonic</title>
<style>
:root{font-family:Inter,'Segoe UI',Arial,sans-serif;color:#172b40;background:#f1f3f5}*{box-sizing:border-box}body{margin:0;font-size:14px}header{background:white;border-bottom:1px solid #d9e2eb;padding:24px max(22px,4%);display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}.brand{font-size:23px;font-weight:800;color:#0041c0}.sub{font-size:11px;color:#718096;margin-top:3px}a{color:#0041c0;text-decoration:none;font-weight:700}main{max-width:1180px;margin:30px auto;padding:0 20px}.hero{background:linear-gradient(112deg,#07569b,#103f6b 58%,#172b40);color:white;padding:28px;border-radius:12px;margin-bottom:20px}.hero h1{margin:0 0 8px;font-size:26px}.hero p{margin:0;color:#d4e9ff}.card{background:white;border:1px solid #dce4ec;border-radius:12px;padding:24px;margin-bottom:20px;box-shadow:0 5px 15px #1b4e7c0b}h2{font-size:18px;margin:0 0 18px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}label{display:block;font-size:12px;font-weight:700;color:#50657a;margin-bottom:7px}input,select{width:100%;border:1px solid #cbd8e5;border-radius:8px;padding:12px;font:inherit;background:#fff}input:focus,select:focus{outline:2px solid #91c4f1}.delete-button{background:#c62828;padding:8px 12px;font-size:12px}.delete-form{margin:0}button,.back{display:inline-block;background:#0041c0;color:white;border:0;border-radius:8px;padding:12px 19px;font:inherit;font-weight:700;cursor:pointer}.back{background:#eef5ff;color:#0041c0;border:1px solid #d5e6f7}.actions{display:flex;gap:10px;margin-top:20px}.notice{padding:12px 14px;border-radius:8px;margin-bottom:16px;background:#e8f8ef;color:#176a43}.notice.error{background:#fff0f0;color:#aa3434}.table-wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;min-width:680px}th,td{text-align:left;padding:13px;border-bottom:1px solid #e6edf4}th{background:#eaf4ff;color:#476581;font-size:11px;text-transform:uppercase}td{font-size:13px}.empty{color:#718096;text-align:center;padding:26px}@media(max-width:650px){.grid{grid-template-columns:1fr}header{padding:16px 20px}.card{padding:18px}}
</style></head><body>
<header><div><div class="brand">Panasonic</div><div class="sub">UREA MATERIAL CONTROL</div></div><a class="back" href="urea.php" onclick="if(history.length>1){history.back();return false}">← Kembali ke UREA</a></header>
<main><section class="hero"><h1>Master Urea Standard</h1><p>Tambah produk baru dan lihat daftar standar produk UREA.</p></section>
<section class="card"><h2>+ Add Produk Baru</h2>
<?php if($error !== ''): ?><div class="notice error"><?=e($error)?></div><?php endif; ?>
<?php if($success !== ''): ?><div class="notice"><?=e($success)?></div><?php endif; ?>
<form method="post" action="urea_master.php" autocomplete="off"><input type="hidden" name="csrf" value="<?=e($_SESSION['urea_master_csrf'])?>">
<div class="grid"><div><label for="code">Kode Produk / Material</label><input id="code" name="code" maxlength="60" required placeholder="Masukkan kode produk" value="<?=e($_POST['code'] ?? '')?>"></div>
<div><label for="name">Nama Produk</label><input id="name" name="name" maxlength="200" required placeholder="Masukkan nama produk" value="<?=e($_POST['name'] ?? '')?>"></div>
<div><label for="standard">Urea Standard</label><input id="standard" name="standard" type="number" min="0" step="any" required placeholder="Contoh: 100" value="<?=e($_POST['standard'] ?? '')?>"></div>
<div><label for="unit">Satuan</label><input id="unit" name="unit" maxlength="30" required value="<?=e($_POST['unit'] ?? 'PCS')?>" placeholder="PCS / KG / UNIT"></div></div>
<div class="actions"><button type="submit">+ Simpan Produk Baru</button><button type="reset" class="back">Reset</button></div></form></section>
<section class="card"><h2>Daftar Master Urea Standard (<?=count($products)?> Produk)</h2><div class="table-wrap"><table><thead><tr><th>No.</th><th>Kode Produk</th><th>Nama Produk</th><th>Urea Standard</th><th>Satuan</th><th>Ditambahkan</th><th>Aksi</th></tr></thead><tbody>
<?php if (!$products): ?><tr><td colspan="7" class="empty">Belum ada produk. Tambahkan produk menggunakan formulir di atas.</td></tr><?php else: foreach ($products as $i=>$p): ?><tr><td><?= $i+1 ?></td><td><?=e($p['code']??'')?></td><td><?=e($p['name']??'')?></td><td><?=e($p['standard']??'')?></td><td><?=e($p['unit']??'')?></td><td><?=e($p['created_at']??'')?></td><td><form class="delete-form" method="post" action="urea_master.php" onsubmit="return confirm('Yakin ingin menghapus produk ' + <?=json_encode((string)($p['name']??''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)?> + ' dari Master UREA?');"><input type="hidden" name="action" value="delete"><input type="hidden" name="csrf" value="<?=e($_SESSION['urea_master_csrf'])?>"><input type="hidden" name="delete_code" value="<?=e($p['code']??'')?>"><button type="submit" class="delete-button">Hapus</button></form></td></tr><?php endforeach; endif; ?>
</tbody></table></div></section></main></body></html>
