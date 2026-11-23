<?php
/**
 * Panasonic Compression Database
 * One-file application: Dashboard, Master Standard, Actual Product Standard, History.
 * Navigation and shared header styles are defined once below.
 */
declare(strict_types=1);

/** Ordered master product list, shared by dashboard and editor. */
function compressionDeletedBaseFile(): string
{
    return __DIR__ . DIRECTORY_SEPARATOR . 'compression_deleted_base_products.json';
}

function compressionDeletedBaseKeys(): array
{
    $file = compressionDeletedBaseFile();
    if (!is_file($file)) return [];
    $saved = json_decode((string)@file_get_contents($file), true);
    return is_array($saved) ? array_values(array_filter($saved, 'is_string')) : [];
}

function compressionBaseProducts(): array
{
    $all = [
        ['name' => '021 COVER Black', 'code' => '61102191807'],
        ['name' => '021 COVER White', 'code' => '61102110109'],
        ['name' => '022 COVER Black', 'code' => '61102291806'],
        ['name' => '022 COVER White', 'code' => '61102210108'],
        ['name' => '026 BODY Black', 'code' => '61002691802'],
        ['name' => '026 BODY White', 'code' => '61002610504'],
        ['name' => '177 COVER Black', 'code' => '62117790705'],
        ['name' => '177 COVER White', 'code' => '62117715806'],
        ['name' => '221 BODY Black', 'code' => '62022190705'],
        ['name' => '221 BODY White', 'code' => '62022115805'],
        ['name' => '6911C-BOX', 'code' => '60A00612301'],
        ['name' => '6911C-BOX- 2', 'code' => '60A00612301'],
        ['name' => '994 BUTTON', 'code' => '61399412401'],
        ['name' => 'BODY 032', 'code' => '60A032123021'],
        ['name' => 'BODY 035', 'code' => '60A03512301'],
        ['name' => 'Body 175 Gray', 'code' => '62017592206'],
        ['name' => 'Body 175 White', 'code' => '62017515406'],
        ['name' => 'BODY 184 Black', 'code' => '62018491806'],
        ['name' => 'BODY 184 Gray', 'code' => '62018492206'],
        ['name' => 'BODY 184 White', 'code' => '62018415406'],
        ['name' => 'BODY 185 Black', 'code' => '62018591806'],
        ['name' => 'BODY 185 Gray', 'code' => '62018592206'],
        ['name' => 'BODY 185 White', 'code' => '62018515406'],
        ['name' => 'BODY 207 - 1', 'code' => '60A20711302'],
        ['name' => 'BODY 207 - 2', 'code' => '60A20711302'],
        ['name' => 'BODY 207 - 3', 'code' => '60A20711302'],
        ['name' => 'BODY 207 - 4', 'code' => '60A20711302'],
        ['name' => 'BODY 208', 'code' => '60A20811202'],
        ['name' => 'BODY 256 Black', 'code' => '61025691708'],
        ['name' => 'BODY 256 Ivory', 'code' => '61025612402'],
        ['name' => 'BODY 290', 'code' => '60A29010802'],
        ['name' => 'BODY 290 Gray', 'code' => '60A29091502'],
        ['name' => 'BODY 296BL', 'code' => '60A29690701'],
        ['name' => 'BODY 296W', 'code' => '60A29611201'],
        ['name' => 'BODY 298', 'code' => '60A29812401'],
        ['name' => 'BODY 306 ABOX', 'code' => '60A30612401'],
        ['name' => 'BODY 306 ABOX White', 'code' => '60A30611201'],
        ['name' => 'BODY G06-2', 'code' => '600G0612402'],
        ['name' => 'BODY G07', 'code' => '600G0711304'],
        ['name' => 'Body P08 Black', 'code' => '600P0891803'],
        ['name' => 'Body P08 White', 'code' => '600P0815403'],
        ['name' => 'BODY P10 -  3', 'code' => '600P1012401'],
        ['name' => 'BODY P27 - 3', 'code' => '600P2712402'],
        ['name' => 'BODY P27 - 4', 'code' => '600P2712402'],
        ['name' => 'BODY P27 - 5', 'code' => '600P2712402'],
        ['name' => 'BODY P27 - 6', 'code' => '600P2712402'],
        ['name' => 'BODY P27 - 7', 'code' => '600P2712402'],
        ['name' => 'BODY Q88 - 1', 'code' => '600Q8812402'],
        ['name' => 'BODY Q88 - 3', 'code' => '600Q8812402'],
        ['name' => 'BODY R74', 'code' => '600R7412401'],
        ['name' => 'BODY T27', 'code' => '600T2712401'],
        ['name' => 'CENTER MOVE 026 Black - 3', 'code' => '62902691801'],
        ['name' => 'CENTER MOVE 026 Black - 4', 'code' => '62902691801'],
        ['name' => 'CENTER MOVE 026 White - 3', 'code' => '62902610501'],
        ['name' => 'CENTER MOVE 026 White - 4', 'code' => '62902610501'],
        ['name' => 'COVER 140 gray', 'code' => '62114092205'],
        ['name' => 'COVER 140 White', 'code' => '62114015404'],
        ['name' => 'COVER 150 Black', 'code' => '62115091807'],
        ['name' => 'COVER 150 Gray', 'code' => '62115092207'],
        ['name' => 'COVER 150 White', 'code' => '62115015407'],
        ['name' => 'COVER 151 Black', 'code' => '62115191808'],
        ['name' => 'COVER 151 Gray', 'code' => '62115192208'],
        ['name' => 'COVER 151 White', 'code' => '62115115408'],
        ['name' => 'COVER 267', 'code' => '60C26712401'],
        ['name' => 'COVER 284', 'code' => '60128411304'],
        ['name' => 'COVER 306 Black', 'code' => '61130691708'],
        ['name' => 'COVER 306 Gray', 'code' => '61130692004N'],
        ['name' => 'COVER 306 Ivory', 'code' => '61130612401'],
        ['name' => 'COVER 306 White', 'code' => '61130612301N'],
        ['name' => 'COVER 657 - 2', 'code' => '60165712401'],
        ['name' => 'COVER 657 Gray', 'code' => '60165792006N'],
        ['name' => 'COVER 657 W White', 'code' => '60165712506N'],
        ['name' => 'COVER 973BL', 'code' => '60B97390702'],
        ['name' => 'COVER 973W', 'code' => '60B97311202'],
        ['name' => 'COVER N05 Gray', 'code' => '601N0591504'],
        ['name' => 'COVER N61 - 2  White', 'code' => '601N6112301'],
        ['name' => 'COVER N61 - 3 White', 'code' => '601N6112301'],
        ['name' => 'COVER N61 - 5 White', 'code' => '601N6112301'],
        ['name' => 'COVER N61 Gray', 'code' => '601N6191502'],
        ['name' => 'COVER PLATE 097', 'code' => '60B09710501'],
        ['name' => 'COVER PLATE 938', 'code' => '60B93812401'],
        ['name' => 'COVER Q84 Black', 'code' => '601Q8491804'],
        ['name' => 'COVER Q84 White', 'code' => '601Q8415404'],
        ['name' => 'COVER S63 - 1', 'code' => '601S6312401'],
        ['name' => 'COVER S63 - 3', 'code' => '601S6312401'],
        ['name' => 'COVER S64', 'code' => '601S6412401'],
        ['name' => 'COVER W55 - 2', 'code' => '601W5512301'],
        ['name' => 'COVER W55 - 3', 'code' => '601W5512301'],
        ['name' => 'COVER W55 - 4', 'code' => '601W5512301'],
        ['name' => 'COVER W55 - 6', 'code' => '601W5512301'],
        ['name' => 'COVER Y03', 'code' => '601Y0312401'],
        ['name' => 'COVER Y07 Gray', 'code' => '603Y0791503'],
        ['name' => 'COVER Y07 White', 'code' => '603Y0791501'],
        ['name' => 'COVER Y12 White', 'code' => '601Y1212301'],
        ['name' => 'COVER Y12 New White', 'code' => '601Y1212301'],
        ['name' => 'HANDLE 187', 'code' => '60B18712401'],
        ['name' => 'HANDLE 342', 'code' => '60334211304'],
        ['name' => 'HANDLE 838', 'code' => '60483810603'],
        ['name' => 'HANDLE 926', 'code' => '60492612301'],
        ['name' => 'Handle E26', 'code' => '604E2612401'],
        ['name' => 'INNER HANDLE 924 - 2', 'code' => '60492412401'],
        ['name' => 'INNER HANDLE 924 - 7', 'code' => '60492412401'],
        ['name' => 'INNER HANDLE 924 - 5', 'code' => '60492412401'],
        ['name' => 'INNER HANDLE 924 - 6', 'code' => '60492412401'],
        ['name' => 'INNER HANDLE F09', 'code' => '604F0911301'],
        ['name' => 'Release BUTTON 965- 3', 'code' => '61396512401'],
        ['name' => 'Release BUTTON 965- 4', 'code' => '61396512401'],
        ['name' => 'TOBIRA 088 Ivory', 'code' => '61908810502'],
        ['name' => 'TOBIRA 088 White', 'code' => '61908812302'],
        ['name' => 'TOBIRA 089 Ivory', 'code' => '61908910502'],
        ['name' => 'TOBIRA 089 White', 'code' => '61908912302'],
        ['name' => '331 BODY', 'code' => '60A33112401'],
        ['name' => '293 COVER', 'code' => '60C29312401'],
        ['name' => 'F41 Inner Handle', 'code' => '604F4111301'],
        ['name' => '362 Switch Body', 'code' => '60A36211301'],
        ['name' => '363 Switch Body', 'code' => '60A36311301'],
        ['name' => '621 Body', 'code' => '60962112301'],
    ];

    $deleted = array_fill_keys(compressionDeletedBaseKeys(), true);
    return array_values(array_filter($all, static function(array $product) use ($deleted): bool {
        $key = hash('sha256', mb_strtolower(trim($product['name'])) . '|' . trim($product['code']));
        return !isset($deleted[$key]);
    }));
}

/** Produk tambahan yang diinput manual. Disimpan di file JSON dan selalu ditambahkan di urutan paling bawah. */
function compressionExtraFile(): string
{
    return __DIR__ . DIRECTORY_SEPARATOR . 'compression_extra_products.json';
}

function compressionBaseCount(): int
{
    return count(compressionBaseProducts());
}

function compressionExtraProducts(): array
{
    $file = compressionExtraFile();
    if (!is_file($file)) return [];
    $saved = json_decode((string)@file_get_contents($file), true);
    if (!is_array($saved)) return [];
    $extras = [];
    foreach ($saved as $item) {
        if (is_array($item) && isset($item['name'], $item['code']) && is_string($item['name']) && is_string($item['code']) && trim($item['name']) !== '') {
            $extras[] = ['name' => trim($item['name']), 'code' => trim($item['code'])];
        }
    }
    return $extras;
}

/** Daftar products lengkap: products bawaan + products yang ditambahkan manual. Dipakai Dashboard, Master Standard, dan Actual Product Standard. */
function compressionProducts(): array
{
    static $products = null;
    if ($products === null) {
        $products = array_merge(compressionBaseProducts(), compressionExtraProducts());
    }
    return $products;
}

/** Tambah products baru. Mengembalikan nomor urut products baru, atau 0 jika gagal (pesan ada di $errors). */
function compressionAddProduct(string $name, string $code, array &$errors): int
{
    $name = trim((string)preg_replace('/\s+/u', ' ', $name));
    $code = trim($code);
    if ($name === '' || mb_strlen($name) > 80 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
        $errors[] = 'Product name is required (maximum 80 characters).';
    }
    if ($code === '' || mb_strlen($code) > 30 || !preg_match('/^[A-Za-z0-9._\/\- ]+$/', $code)) {
        $errors[] = 'Product code is required (maximum 30 characters).';
    }
    if ($errors) return 0;
    foreach (compressionProducts() as $existing) {
        if (mb_strtolower(trim($existing['name'])) === mb_strtolower($name)) {
            $errors[] = 'Product "' . $name . '" already exists.';
            return 0;
        }
    }
    $extras = compressionExtraProducts();
    $extras[] = ['name' => $name, 'code' => $code];
    $json = json_encode($extras, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || @file_put_contents(compressionExtraFile(), $json, LOCK_EX) === false) {
        $errors[] = 'Unable to save the new product. Check folder write permissions.';
        return 0;
    }
    return compressionBaseCount() + count($extras);
}

/**
 * Hapus produk berdasarkan index aktif. Bisa untuk produk bawaan maupun tambahan.
 * Data standard dihapus pada index yang sama agar baris produk lain tetap cocok.
 */
function compressionDeleteProduct(int $activeIndex, array &$errors): bool
{
    $base = compressionBaseProducts();
    $extras = compressionExtraProducts();
    $products = array_merge($base, $extras);
    if (!isset($products[$activeIndex])) {
        $errors[] = 'Produk tidak ditemukan atau sudah dihapus.';
        return false;
    }

    $product = $products[$activeIndex];
    $isBase = $activeIndex < count($base);
    $newExtras = $extras;
    $newDeleted = compressionDeletedBaseKeys();

    if ($isBase) {
        $key = hash('sha256', mb_strtolower(trim($product['name'])) . '|' . trim($product['code']));
        if (!in_array($key, $newDeleted, true)) $newDeleted[] = $key;
    } else {
        unset($newExtras[$activeIndex - count($base)]);
        $newExtras = array_values($newExtras);
    }

    $filePayloads = [
        compressionDeletedBaseFile() => $newDeleted,
        compressionExtraFile() => $newExtras,
    ];

    // Remove matching active row from both standard files.
    foreach ([
        __DIR__ . DIRECTORY_SEPARATOR . 'compression_product_database.json',
        __DIR__ . DIRECTORY_SEPARATOR . 'compression_actual_standard.json'
    ] as $dataFile) {
        if (!is_file($dataFile)) continue;
        $raw = @file_get_contents($dataFile);
        $saved = $raw === false ? null : json_decode($raw, true);
        if (!is_array($saved)) {
            $errors[] = 'File standard tidak valid; penghapusan dibatalkan agar data lain aman.';
            return false;
        }
        unset($saved[$activeIndex]);
        $filePayloads[$dataFile] = array_values($saved);
    }

    $originals = [];
    $temps = [];
    foreach ($filePayloads as $file => $payload) {
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            foreach ($temps as $tmp) @unlink($tmp);
            $errors[] = 'Gagal menyiapkan file penghapusan.';
            return false;
        }
        $tmp = $file . '.tmp.' . bin2hex(random_bytes(5));
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
            foreach ($temps as $staged) @unlink($staged);
            @unlink($tmp);
            $errors[] = 'Tidak bisa menulis file. Periksa izin folder aplikasi.';
            return false;
        }
        $temps[$file] = $tmp;
        $originals[$file] = is_file($file) ? (string)@file_get_contents($file) : null;
    }

    $replaced = [];
    foreach ($temps as $file => $tmp) {
        if (!@rename($tmp, $file)) {
            foreach ($temps as $staged) @unlink($staged);
            foreach ($replaced as $done) {
                if ($originals[$done] === null) @unlink($done);
                else @file_put_contents($done, $originals[$done], LOCK_EX);
            }
            $errors[] = 'Gagal menyimpan penghapusan; data sebelumnya dipulihkan.';
            return false;
        }
        $replaced[] = $file;
    }
    return true;
}

function compressionHandleDeleteProduct(string $csrf, array &$errors): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || ($_POST['action'] ?? '') !== 'delete_product') return;
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Sesi tidak valid. Muat ulang halaman.';
        return;
    }
    $index = filter_var($_POST['product_index'] ?? null, FILTER_VALIDATE_INT);
    if ($index === false || $index === null || $index < 0) {
        $errors[] = 'Index produk tidak valid.';
        return;
    }
    if (compressionDeleteProduct((int)$index, $errors)) {
        header('Location: compression_database.php?page=master&deleted=1');
        exit;
    }
}

/** Tangani POST "add_product" of halaman Master Standard / Actual Product Standard. */
function compressionHandleAddProduct(string $csrf, string $page, array &$errors): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || ($_POST['action'] ?? '') !== 'add_product') return;
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Invalid session. Reload the page.';
        return;
    }
    $local = [];
    $no = compressionAddProduct((string)($_POST['new_name'] ?? ''), (string)($_POST['new_code'] ?? ''), $local);
    if ($no > 0) {
        header('Location: compression_database.php?page=' . rawurlencode($page) . '&added=' . $no);
        exit;
    }
    foreach ($local as $message) $errors[] = $message;
}

/** Form "Tambah Produk Baru" (dipakai di Master Standard dan Actual Product Standard). */
function compressionAddProductForm(string $page, string $csrf): void
{
    $failed = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'add_product';
    $oldName = $failed ? (string)($_POST['new_name'] ?? '') : '';
    $oldCode = $failed ? (string)($_POST['new_code'] ?? '') : '';
    $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<form method="post" action="compression_database.php?page=' . $e($page) . '" class="add-card" id="addProductForm" autocomplete="off">';
    echo '<input type="hidden" name="csrf" value="' . $e($csrf) . '"><input type="hidden" name="action" value="add_product">';
    echo '<div class="add-head"><strong>+ ADD NEW PRODUCT</strong><span>New products appear in Master Standard and Actual Product Standard.</span></div>';
    echo '<div class="add-fields">';
    echo '<label>PRODUCT NAME<input type="text" name="new_name" maxlength="80" required placeholder="Example: COVER Z99 White" value="' . $e($oldName) . '"></label>';
    echo '<label>PRODUCT CODE<input type="text" name="new_code" maxlength="30" required placeholder="Example: 601Z991230" value="' . $e($oldCode) . '"></label>';
    echo '<button class="add-btn" type="submit">+ ADD PRODUCT</button>';
    echo '</div>';
    echo '';
    echo '</form>';
    echo '<script>(function(){var d=false;document.addEventListener("input",function(e){if(e.target&&e.target.classList&&e.target.classList.contains("data-input"))d=true;});var f=document.getElementById("addProductForm");if(f)f.addEventListener("submit",function(e){if(d&&!confirm("Unsaved changes will be lost when adding a product. Continue?"))e.preventDefault();});})();</script>';
}

function compressionHomeUrl(): string
{
    $directory = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/panasonic-v3-ready/compression_database.php')));
    $directory = $directory === '/' ? '' : rtrim($directory, '/');
    return $directory . '/index.php';
}

function compressionHeaderCss(): string
{
    return <<<'CSS'
/* ============================================================
   SHARED PANASONIC VISUAL SYSTEM
   Disamakan dengan halaman UREA.
   ============================================================ */
:root {
    --blue: #0041c0;
    --blue-dark: #073b75;
    --blue-ink: #172b40;
    --muted: #718096;
    --line: #dce4ec;
    --bg: #f1f3f5;
    --surface: #ffffff;
    --shadow: 0 8px 22px rgba(19,43,66,.055);
    --radius: 11px;
}
* { box-sizing: border-box; }
html, body {
    background: #f1f3f5 !important;
    color: #172b40 !important;
}
body {
    margin: 0 !important;
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
    font-size: 13px !important;
    line-height: 1.48 !important;
}
body:before { display: none !important; }
button, input, select, textarea {
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}

/* HEADER: exact proportions and hierarchy from UREA. */
.topbar.panasonic-header {
    position: sticky !important;
    top: 0 !important;
    z-index: 50 !important;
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
.panasonic-block {
    display: flex !important;
    align-items: center !important;
    min-width: 210px !important;
    flex: 0 0 auto !important;
    gap: 9px !important;
    text-decoration: none !important;
    cursor: pointer !important;
}
.panasonic-block > span { display: block !important; }
.panasonic-logo {
    display: block !important;
    width: 168px !important;
    max-width: 100% !important;
    max-height: none !important;
    height: auto !important;
    object-fit: contain !important;
    object-position: left center !important;
}
.panasonic-caption {
    display: block !important;
    margin-top: 3px !important;
    color: #718096 !important;
    font-size: 7px !important;
    line-height: 1.3 !important;
    font-weight: 700 !important;
    letter-spacing: .13px !important;
    white-space: nowrap !important;
}
.topbar-heading {
    display: grid !important;
    gap: 5px !important;
    padding-left: 16px !important;
    border-left: 1px solid #d9e5f0 !important;
}
.topbar-heading strong {
    color: #193956 !important;
    font-size: 11px !important;
    font-weight: 700 !important;
    letter-spacing: .2px !important;
    white-space: nowrap !important;
}
.topbar-space { flex: 1 1 auto !important; }
.online-state {
    display: inline-flex !important;
    align-items: center !important;
    gap: 8px !important;
    padding: 7px 10px !important;
    border: 0 !important;
    border-radius: 0 !important;
    background: transparent !important;
    color: #718096 !important;
    font-size: 8px !important;
    font-weight: 800 !important;
    letter-spacing: .12em !important;
    text-transform: uppercase !important;
    white-space: nowrap !important;
}
.online-dot {
    width: 8px !important;
    height: 8px !important;
    flex: 0 0 auto !important;
    border-radius: 50% !important;
    background: #269fe1 !important;
    box-shadow: 0 0 0 3px #e1f2ff !important;
}
.clock-block {
    display: grid !important;
    flex: 0 0 auto !important;
    gap: 3px !important;
    min-width: 82px !important;
    padding-left: 12px !important;
    border-left: 1px solid #d9e5f0 !important;
    text-align: right !important;
}
.clock-time {
    display: block !important;
    color: #172b40 !important;
    font-size: 14px !important;
    font-weight: 650 !important;
    line-height: 1.25 !important;
    letter-spacing: .7px !important;
    font-variant-numeric: tabular-nums !important;
}
.clock-date {
    display: block !important;
    margin-top: 2px !important;
    color: #8795a5 !important;
    font-size: 8px !important;
    white-space: nowrap !important;
}

/* Page width and hero follow the UREA page. */
.wrap {
    width: 100% !important;
    max-width: none !important;
    margin: 0 auto !important;
    padding-top: 0 !important;
    padding-left: 2.08% !important;
    padding-right: 2.08% !important;
}
main {
    width: 100% !important;
    max-width: none !important;
    margin: 0 auto !important;
    padding-top: 0 !important;
    padding-left: 2.08% !important;
    padding-right: 2.08% !important;
}
.hero {
    position: relative !important;
    isolation: isolate !important;
    overflow: hidden !important;
    min-height: 137px !important;
    height: auto !important;
    margin: 33px 0 18px !important;
    padding: 22px 34px !important;
    border: 0 !important;
    border-radius: 11px !important;
    color: #fff !important;
    background: linear-gradient(112deg, #07569b 0%, #103f6b 58%, #172b40 100%) !important;
    box-shadow: 0 8px 20px rgba(10,45,78,.09) !important;
}
.hero:before {
    content: "" !important;
    position: absolute !important;
    inset: 0 !important;
    z-index: 2 !important;
    opacity: .25 !important;
    pointer-events: none !important;
    background: radial-gradient(circle at 85% -20%, transparent 0 135px, rgba(255,255,255,.08) 136px 155px, transparent 156px) !important;
}
.hero:after {
    content: "" !important;
    position: absolute !important;
    z-index: 2 !important;
    width: 290px !important;
    height: 290px !important;
    top: -185px !important;
    right: 7% !important;
    border: 1px solid rgba(255,255,255,.08) !important;
    border-radius: 50% !important;
    pointer-events: none !important;
    box-shadow: 0 0 0 18px rgba(255,255,255,.025), 0 0 0 36px rgba(255,255,255,.018) !important;
}
.hero-content {
    position: relative !important;
    z-index: 4 !important;
    max-width: 100% !important;
}
.eyebrow {
    display: flex !important;
    align-items: center !important;
    gap: 10px !important;
    color: #d4e8fa !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    letter-spacing: .14em !important;
}
.eyebrow:before {
    content: "" !important;
    display: inline-block !important;
    width: 20px !important;
    height: 2px !important;
    flex: 0 0 auto !important;
    background: #b5e36b !important;
}
.hero h1 {
    margin: 5px 0 0 !important;
    color: #fff !important;
    font-size: 40px !important;
    line-height: 1.05 !important;
    font-weight: 650 !important;
    letter-spacing: -.045em !important;
}
.hero p {
    max-width: 790px !important;
    margin: 7px 0 0 !important;
    color: #d9eafa !important;
    font-size: 12px !important;
    line-height: 1.65 !important;
}
.hero-hint {
    margin-top: 12px !important;
    color: #b9d9f6 !important;
    font-size: 9px !important;
    font-weight: 850 !important;
    letter-spacing: .7px !important;
}

/* UREA-style return button. */
.urea-back-row {
    display: flex !important;
    visibility: visible !important;
    position: relative !important;
    z-index: 20 !important;
    justify-content: flex-start !important;
    align-items: center !important;
    margin: 14px 0 16px !important;
    min-height: 36px !important;
}
.urea-back-button {
    display: inline-flex !important;
    visibility: visible !important;
    align-items: center !important;
    gap: 8px !important;
    padding: 9px 13px !important;
    border: 1px solid #d7e0e6 !important;
    border-radius: 4px !important;
    background: #fff !important;
    color: #425d72 !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    letter-spacing: .55px !important;
    line-height: normal !important;
    text-decoration: none !important;
    box-shadow: none !important;
    transition: .18s ease !important;
}
.urea-back-button:hover {
    border-color: #9bb6cc !important;
    color: #0041c0 !important;
    background: #fafdff !important;
}

/* Panels, controls, and tables use the same neutral UREA surface. */
.stat, .table-card, .shift-toolbar, .controls, .sheet {
    border: 1px solid #dce4ec !important;
    border-radius: 11px !important;
    background: #fff !important;
    box-shadow: 0 5px 16px rgba(27,78,124,.045) !important;
}
.stat { color: #172b40 !important; }
.stat-label, .stat-note, .title p, .note, .footer {
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
.table-card { overflow: hidden !important; }
thead th {
    background: #0041c0 !important;
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
.history-btn {
    border-radius: 4px !important;
    border-color: #d7e0e6 !important;
    background: #fff !important;
    color: #425d72 !important;
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
.history-btn:hover {
    border-color: #9bb6cc !important;
    color: #0041c0 !important;
    background: #fafdff !important;
}
.history-btn.excel {
    background: #eaf7f0 !important;
    border-color: #ccebdc !important;
    color: #16704e !important;
}
.save-btn, .btn {
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
    border-radius: 7px !important;
}
.save-btn {
    background: #0041c0 !important;
}
.save-btn:hover { background: #073b75 !important; }
input, select, textarea {
    font-family: Inter, "Segoe UI", Arial, sans-serif !important;
}
input:focus, select:focus, textarea:focus {
    border-color: #8aaed0;
}
.footer {
    color: #8795a5 !important;
}

/* Responsive header and page spacing, matching UREA breakpoints. */
@media (max-width: 950px) {
    .topbar.panasonic-header {
        min-height: 58px !important;
        height: auto !important;
        padding: 8px 2.5% !important;
        gap: 15px !important;
    }
    .panasonic-block { min-width: 190px !important; }
    .panasonic-logo { width: 158px !important; }
    .topbar-heading { padding-left: 12px !important; }
}
@media (max-width: 760px) {
    .wrap, main {
        padding-left: 14px !important;
        padding-right: 14px !important;
    }
    .hero {
        min-height: 112px !important;
        margin: 18px 0 14px !important;
        padding: 18px 20px !important;
    }
    .hero h1 { font-size: 32px !important; }
    .urea-back-row { margin: 12px 0 14px !important; }
    .topbar.panasonic-header {
        min-height: 54px !important;
        height: auto !important;
        padding: 8px 13px !important;
        gap: 10px !important;
    }
    .panasonic-block {
        min-width: 0 !important;
        flex: 1 1 180px !important;
    }
    .panasonic-logo { width: 145px !important; }
    .panasonic-caption { font-size: 6px !important; }
    .topbar-heading, .online-state { display: none !important; }
    .clock-block {
        min-width: 82px !important;
        padding-left: 12px !important;
    }
    .clock-time { font-size: 13px !important; }
    .clock-date { font-size: 7px !important; }
}

/* Tambah products baru + badge products baru. */
.add-card { margin: 0 0 14px; padding: 15px 16px; background: #fff; border: 1px solid #dce4ec; border-radius: 11px; box-shadow: 0 5px 16px rgba(27,78,124,.045); }
.add-head strong { display: block; color: #0041c0; font-size: 11px; letter-spacing: .5px; }
.add-head span { display: block; margin-top: 4px; color: #36536e; font-size: 10px; font-weight: 700; }
.add-fields { display: grid; grid-template-columns: minmax(220px, 2fr) minmax(160px, 1fr) auto; gap: 10px; align-items: end; margin-top: 12px; }
.add-fields label { display: grid; gap: 5px; color: #8799aa; font-size: 8px; font-weight: 900; letter-spacing: .8px; }
.add-fields input { height: 38px; border: 1px solid #dce7f1; border-radius: 7px; padding: 0 11px; font-size: 11px; font-weight: 700; color: #1b4264; outline: none; background: #fff; }
.add-fields input:focus { border-color: #70aee3; box-shadow: 0 0 0 2px #0754ad12; }
.add-btn { height: 38px; padding: 0 18px; border: 0; border-radius: 7px; background: #16835b; color: #fff; font-size: 10px; font-weight: 900; letter-spacing: .5px; cursor: pointer; white-space: nowrap; }
.add-btn:hover { background: #106947; }
.add-hint { display: block; margin-top: 8px; color: #8a9bab; font-size: 9px; }
.new-badge { display: inline-block; margin-top: 4px; padding: 2px 6px; border-radius: 4px; background: #eaf7f0; color: #16704e; font-size: 7px; font-weight: 900; letter-spacing: .6px; }
@media (max-width: 760px) { .add-fields { grid-template-columns: 1fr; } .add-btn { width: 100%; } }
CSS;
}

function compressionHeader(): void
{
    $home = htmlspecialchars(compressionHomeUrl(), ENT_QUOTES, 'UTF-8');
    echo '<header class="topbar panasonic-header">';
    echo '<a class="panasonic-block" href="' . $home . '" aria-label="Return to Panasonic dashboard" title="Dashboard utama"><span>';
    echo '<img src="images.png" alt="Panasonic" class="panasonic-logo">';
    echo '<span class="panasonic-caption">Panasonic Gobel Life Solutions Manufacturing Indonesia</span></span></a>';
    echo '<div class="topbar-heading"><strong>Smart Production Node</strong></div>';
    echo '<div class="topbar-space"></div>';
    echo '<div class="online-state" aria-label="Local system status"><span class="online-dot" aria-hidden="true"></span><span>LOCAL SYSTEM</span></div>';
    echo '<div class="clock-block" aria-label="Western Indonesia Time"><strong class="clock-time" id="clock">--:--:--</strong><span class="clock-date" id="tanggal">WIB</span></div>';
    echo '</header>';
}

function compressionBackButton(): void
{
    $home = htmlspecialchars(compressionHomeUrl(), ENT_QUOTES, 'UTF-8');
    echo '<div class="urea-back-row">';
    echo '<a href="' . $home . '" class="urea-back-button">← BACK TO MAIN DASHBOARD</a>';
    echo '</div>';
}

function compressionClockScript(): string
{
    return <<<'JS'
<script>
(function(){
  const clock=document.getElementById('clock');
  const date=document.getElementById('tanggal');
  function tick(){
    const now=new Date();
    if(clock)clock.textContent=now.toLocaleTimeString('id-ID',{timeZone:'Asia/Jakarta',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false});
    if(date)date.textContent=now.toLocaleDateString('id-ID',{timeZone:'Asia/Jakarta',day:'2-digit',month:'short',year:'numeric'})+' · WIB';
  }
  tick();setInterval(tick,1000);
})();
</script>
JS;
}

// Mode library: WIP memuat fungsi master dari file ini tanpa menampilkan halaman Compression.
if (defined('COMPRESSION_MASTER_LIBRARY_ONLY') && COMPRESSION_MASTER_LIBRARY_ONLY === true) {
    return;
}

$page = (string)($_GET['page'] ?? 'dashboard');
if ($page === 'master') {
?>
<?php

date_default_timezone_set('Asia/Jakarta');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

define('DATA_FILE', __DIR__ . DIRECTORY_SEPARATOR . 'compression_product_database.json');
$products = compressionProducts();

$fields = [
    'cavity' => ['label' => 'CAVITY', 'hint' => 'Number of cavities', 'unit' => ''],
    'bom' => ['label' => 'BOM', 'hint' => 'Standard weight / BOM', 'unit' => 'g'],
    'cycle_time' => ['label' => 'CYCLE TIME', 'hint' => 'Process time', 'unit' => 'sec'],
    'efficiency' => ['label' => 'EFFICIENCY', 'hint' => 'Production efficiency', 'unit' => '%'],
];
$blank = array_fill_keys(array_keys($fields), '');
$data = array_fill(0, count($products), $blank);
$notice = '';
$errors = [];

if (is_file(DATA_FILE)) {
    $saved = json_decode((string)@file_get_contents(DATA_FILE), true);
    if (is_array($saved)) {
        foreach ($products as $i => $product) {
            if (!isset($saved[$i]) || !is_array($saved[$i])) continue;
            foreach ($fields as $key => $meta) {
                if (isset($saved[$i][$key]) && is_scalar($saved[$i][$key])) {
                    $data[$i][$key] = (string)$saved[$i][$key];
                }
            }
        }
    }
}


/* Actual Shift dibaca langsung of transaksi KOMPRESI, bukan input manual. */
$shiftActual = array_fill(0, count($products), [1 => 0, 2 => 0, 3 => 0]);
$shiftProductMapped = array_fill(0, count($products), false);
$kompresiDbReady = false;
$kompresiDbError = '';
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$today = $now->format('Y-m-d');
$yesterday = $now->modify('-1 day')->format('Y-m-d');
$tomorrow = $now->modify('+1 day')->format('Y-m-d');

$shiftWindows = [
    1 => [$today . ' 06:55:00', $today . ' 16:00:00'],
    2 => [$today . ' 16:00:00', $today . ' 23:30:00'],
    // Shift 3 dihitung sebagai penutup hari production: 23:30 kemarin s.d. 06:55 hari ini.
    3 => [$yesterday . ' 23:30:00', $today . ' 06:55:00'],
];

$clockNow = $now->format('H:i:s');
if ($clockNow >= '06:55:00' && $clockNow < '16:00:00') {
    $activeShift = 1;
} elseif ($clockNow >= '16:00:00' && $clockNow < '23:30:00') {
    $activeShift = 2;
} else {
    $activeShift = 3;
}

try {
    $pdoKompresi = new PDO(
        'mysql:host=127.0.0.1;dbname=panasonic;charset=utf8mb4',
        'root',
        '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    $minStart = $shiftWindows[3][0];
    $maxEnd = $shiftWindows[2][1];
    $knownProducts = $pdoKompresi->query("SELECT DISTINCT produk FROM kompresi_transaksi")->fetchAll(PDO::FETCH_COLUMN);
    $knownProductNames = [];
    foreach ($knownProducts as $knownName) {
        $knownProductNames[mb_strtolower(trim((string)$knownName))] = true;
    }
    foreach ($products as $i => $item) {
        $shiftProductMapped[$i] = isset($knownProductNames[mb_strtolower(trim($item['name']))]);
    }

    $actualStmt = $pdoKompresi->prepare("
        SELECT produk, qty, selesai_at
        FROM kompresi_transaksi
        WHERE status = 'SELESAI'
          AND selesai_at >= :start_at
          AND selesai_at < :end_at
        ORDER BY selesai_at ASC
    ");
    $actualStmt->execute([
        'start_at' => $minStart,
        'end_at' => $maxEnd
    ]);

    // Hanya nama products yang sama persis yang dijumlahkan. Tidak menebak varian products.
    $productIndex = [];
    foreach ($products as $i => $item) {
        $productIndex[mb_strtolower(trim($item['name']))] = $i;
    }

    foreach ($actualStmt->fetchAll() as $transaction) {
        $key = mb_strtolower(trim((string)$transaction['produk']));
        if (!isset($productIndex[$key])) {
            continue;
        }

        $completedAt = new DateTimeImmutable((string)$transaction['selesai_at'], new DateTimeZone('Asia/Jakarta'));
        $completedString = $completedAt->format('Y-m-d H:i:s');
        $idx = $productIndex[$key];
        $qty = (int)$transaction['qty'];

        foreach ($shiftWindows as $shiftNo => [$startAt, $endAt]) {
            if ($completedString >= $startAt && $completedString < $endAt) {
                $shiftActual[$idx][$shiftNo] += $qty;
                break;
            }
        }
    }

    $kompresiDbReady = true;
} catch (Throwable $dbError) {
    $kompresiDbError = 'Production data unavailable. Check the MySQL connection and kompresi_transaksi table.';
    error_log('Compression Database actual shift: ' . $dbError->getMessage());
}

if (empty($_SESSION['compression_bulk_csrf'])) {
    $_SESSION['compression_bulk_csrf'] = bin2hex(random_bytes(24));
}
$csrf = $_SESSION['compression_bulk_csrf'];
compressionHandleDeleteProduct($csrf, $errors);
compressionHandleAddProduct($csrf, 'master', $errors);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'save_all') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Invalid session. Reload the page.';
    } else {
        $posted = $_POST['standards'] ?? [];
        if (!is_array($posted)) $posted = [];
        $newData = [];
        foreach ($products as $i => $product) {
            $newData[$i] = $blank;
            $row = isset($posted[$i]) && is_array($posted[$i]) ? $posted[$i] : [];
            foreach ($fields as $key => $meta) {
                $value = trim((string)($row[$key] ?? ''));
                if ($value !== '') {
                    $normalized = str_replace(',', '.', $value);
                    if (!is_numeric($normalized) || (float)$normalized < 0) {
                        $errors[] = $product['name'] . ' / ' . $meta['label'] . ': enter a non-negative number.';
                        continue;
                    }
                    if ($key === 'efficiency' && (float)$normalized > 100) {
                        $errors[] = $product['name'] . ': efficiency must not exceed 100%.';
                        continue;
                    }
                }
                $newData[$i][$key] = $value;
            }
        }
        if (!$errors) {
            $json = json_encode($newData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false && @file_put_contents(DATA_FILE, $json, LOCK_EX) !== false) {
                header('Location: compression_database.php?page=master&saved=1');
                exit;
            }
            $errors[] = 'Unable to save data. Check folder write permissions.';
        } else {
            $data = $newData;
        }
    }
}
if (isset($_GET['saved'])) $notice = 'Standards saved successfully.';
if (isset($_GET['added'])) $notice = 'New product added at row ' . str_pad((string)(int)$_GET['added'], 3, '0', STR_PAD_LEFT) . ' (baris paling bawah). Isi datanya, lalu klik SAVE ALL.';
if (isset($_GET['deleted'])) $notice = 'Produk berhasil dihapus dari Master Standard dan WIP.';

$total = count($products);
$complete = 0;
$filled = 0;
foreach ($data as $row) {
    $required = ['cavity','bom','cycle_time','efficiency'];
    $count = 0;
    foreach ($required as $key) if (trim($row[$key]) !== '') $count++;
    if ($count === 4) $complete++;
    $filled += $count;
}
$pending = $total - $complete;

function esc(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0b4f9f">
<title>Compression Database | Panasonic</title>
<style>
:root{
 --blue:#0754ad;--blue2:#0b66c2;--navy:#102e4d;--ink:#1b3b59;
 --muted:#7c91a7;--line:#dfe9f2;--pale:#f3f8fd;--green:#16835b;
 --amber:#b47a25;--shadow:0 12px 34px rgba(23,62,99,.07)
}
*{box-sizing:border-box}
body{margin:0;background:#f2f7fc;color:var(--ink);font-family:"Segoe UI",Arial,sans-serif;font-size:13px}
.topbar{height:72px;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;padding:0 clamp(16px,3vw,44px);gap:22px}
.brand{font-size:25px;line-height:1;font-weight:900;letter-spacing:-1.3px;color:#0750b3}
.brand small{display:block;margin-top:6px;font-size:8px;letter-spacing:.6px;color:#8195aa;font-weight:700}
.top-sep{height:32px;width:1px;background:var(--line)}
.top-title{font-size:13px;font-weight:800;color:#2a4967}
.top-right{margin-left:auto;display:flex;align-items:center;gap:15px}
.live{display:flex;align-items:center;gap:8px;padding:8px 12px;border:1px solid var(--line);border-radius:20px;font-size:9px;font-weight:800;letter-spacing:1px;color:#6f8499}
.live i{width:7px;height:7px;border-radius:50%;background:#22a4dc;box-shadow:0 0 0 4px #e7f4fc}
.clock{font-size:12px;font-weight:800;color:#284965;font-variant-numeric:tabular-nums}
.wrap{max-width:1750px;margin:auto;padding:25px clamp(13px,2.5vw,36px) 100px}
.hero{position:relative;overflow:hidden;padding:29px 34px;border-radius:19px;color:white;background:linear-gradient(112deg,#0759aa,#123e69 65%,#0c2b4c);box-shadow:0 17px 35px rgba(7,70,130,.15)}
.hero:before{content:"";position:absolute;inset:0;background-image:linear-gradient(120deg,transparent 0 48%,rgba(255,255,255,.04) 48.2%,transparent 48.5%),linear-gradient(rgba(255,255,255,.055) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.055) 1px,transparent 1px);background-size:100% 100%,38px 38px,38px 38px;pointer-events:none}
.hero:after{content:"";position:absolute;width:290px;height:290px;border:1px solid #ffffff25;border-radius:50%;right:7%;top:-190px;box-shadow:0 0 0 22px #ffffff08,0 0 0 44px #ffffff06}
.hero-content{position:relative;z-index:1}
.eyebrow{display:flex;align-items:center;gap:10px;color:#c4e2ff;font-size:9px;font-weight:900;letter-spacing:2px}
.eyebrow:before{content:"";width:23px;height:3px;background:#8bd64a;border-radius:4px}
.hero h1{margin:14px 0 9px;font-size:clamp(27px,3vw,39px);line-height:1.08;letter-spacing:-1.3px}
.hero p{max-width:790px;margin:0;color:#dcecff;font-size:12px;line-height:1.7}
.hero-hint{margin-top:17px;color:#b9d9f6;font-size:9px;font-weight:850;letter-spacing:1.1px}
.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;margin:17px 0 23px}
.stat{display:flex;align-items:center;gap:13px;background:white;border:1px solid var(--line);border-radius:12px;padding:13px 16px;min-height:76px;box-shadow:0 4px 16px #153e6507}
.stat-icon{width:37px;height:37px;display:grid;place-items:center;border-radius:10px;background:#edf5ff;color:var(--blue);font-size:17px;font-weight:900}
.stat-icon.green{background:#eaf7f0;color:var(--green)}.stat-icon.amber{background:#fff6e8;color:var(--amber)}
.stat-label{font-size:8px;color:#8799aa;font-weight:900;letter-spacing:1px}
.stat-value{margin-top:4px;font-size:22px;line-height:1;font-weight:850;color:#183d60;font-variant-numeric:tabular-nums}
.stat-note{margin-top:4px;color:#98a8b7;font-size:9px}
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:22px 0 12px}
.title h2{margin:0;font-size:19px;letter-spacing:-.4px}
.title p{margin:5px 0 0;color:#8295a8;font-size:10px}
.tools{display:flex;align-items:center;gap:9px}
.search{position:relative;width:min(380px,36vw)}
.search:before{content:"⌕";position:absolute;left:13px;top:6px;color:#7d94aa;font-size:21px}
.search input{width:100%;height:39px;border:1px solid #dbe6f0;border-radius:9px;background:white;padding:0 12px 0 38px;outline:none;color:var(--ink);font-size:11px}
.search input:focus{border-color:#7db2e4;box-shadow:0 0 0 3px #0754ad12}
.filter{height:39px;border:1px solid #dbe6f0;border-radius:9px;background:white;padding:0 10px;color:#58718a;font-size:10px;outline:none}

.shift-toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:14px 0;padding:13px 16px;background:#fff;border:1px solid var(--line);border-radius:12px}
.shift-live strong{display:block;color:#0754ad;font-size:11px;letter-spacing:.5px}
.shift-live span{display:block;margin-top:4px;color:#36536e;font-size:10px;font-weight:750}
.shift-live small{display:block;margin-top:4px;color:#8a9bab;font-size:9px}
.history-actions{display:flex;gap:8px;flex-wrap:wrap}
.history-btn{display:inline-flex;align-items:center;justify-content:center;min-height:36px;padding:0 13px;border:1px solid #d7e5f2;border-radius:8px;background:#f3f8fd;color:#0754ad;font-size:9px;font-weight:900;letter-spacing:.4px}
.history-btn:hover{background:#e8f2fc}
.history-btn.excel{background:#eaf7f0;border-color:#ccebdc;color:#16704e}
@media(max-width:760px){.shift-toolbar{align-items:stretch;flex-direction:column}.history-actions{width:100%}.history-btn{flex:1}}
.table-card{overflow:hidden;border:1px solid #dce7f1;border-radius:14px;background:#fff;box-shadow:var(--shadow)}
.table-scroll{overflow:auto;max-height:calc(100vh - 360px);min-height:400px}
table{width:100%;min-width:960px;border-collapse:separate;border-spacing:0}
thead th{position:sticky;top:0;z-index:3;padding:13px 10px;background:#0754ad;color:#fff;text-align:left;font-size:8px;letter-spacing:.65px;font-weight:900;white-space:nowrap}
thead th:first-child{padding-left:17px}
tbody td{padding:8px 9px;border-bottom:1px solid #edf1f5;vertical-align:middle;background:#fff}
tbody tr:nth-child(even) td{background:#f9fbfe}
tbody tr:hover td{background:#eff6fd}
tbody tr:last-child td{border-bottom:0}
.no{width:45px;padding-left:17px!important;color:#9babb9;font-size:9px;font-weight:700}
.prod{min-width:190px}
.prod-name{display:block;color:#193d5e;font-size:10px;font-weight:800;white-space:nowrap}
.prod-code{display:block;margin-top:4px;color:#8094a7;font-family:Consolas,monospace;font-size:9px;white-space:nowrap}
.data-input{width:100%;min-width:88px;height:34px;border:1px solid #dce7f1;border-radius:7px;background:#fff;padding:0 9px;color:#1b4264;font-size:11px;font-weight:700;outline:none;font-variant-numeric:tabular-nums}
.data-input:focus{border-color:#70aee3;box-shadow:0 0 0 2px #0754ad12;background:#fbfdff}
.actual-value{min-width:90px;padding:9px 8px;border:1px solid #e0eaf3;border-radius:7px;background:#f5f9fd;color:#17466f;font-size:10px;font-weight:850;font-variant-numeric:tabular-nums;white-space:nowrap}
.data-input::placeholder{color:#b0bdc9;font-size:9px;font-weight:500}
.status{display:inline-flex;align-items:center;gap:6px;font-size:8px;font-weight:900;white-space:nowrap}
.status:before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
.status.done{color:#16835b}.status.wait{color:#b17a2b}
.unit{margin-top:3px;color:#9aabba;font-size:8px}
.notice{margin:0 0 12px;padding:10px 13px;border-radius:8px;font-size:11px;font-weight:700}
.notice.ok{background:#eaf7f0;border:1px solid #cdebdc;color:#176c4d}
.notice.bad{background:#fff0f0;border:1px solid #f1d0d0;color:#a13e3e}
.errors{margin:0;padding-left:17px}
.empty{display:none;padding:30px;text-align:center;color:#8295a8;font-size:11px}
.table-foot{display:flex;justify-content:space-between;align-items:center;padding:10px 15px;border-top:1px solid #eaf0f5;background:#fbfdff;color:#8a9bab;font-size:9px}
.savebar{position:fixed;z-index:10;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:space-between;gap:15px;padding:12px clamp(15px,3vw,44px);background:rgba(255,255,255,.96);border-top:1px solid #dce7f1;box-shadow:0 -8px 25px rgba(24,61,96,.07);backdrop-filter:blur(12px)}
.save-info strong{display:block;color:#244765;font-size:11px}.save-info span{display:block;margin-top:3px;color:#8b9eaf;font-size:9px}
.save-btn{height:41px;padding:0 22px;border:0;border-radius:8px;background:#0754ad;color:white;font-size:10px;font-weight:900;letter-spacing:.6px;cursor:pointer;box-shadow:0 5px 13px #0754ad2a}
.save-btn:hover{background:#06458f;transform:translateY(-1px)}
.save-btn:disabled{opacity:.55;cursor:wait;transform:none}
.footer{margin:15px 0 0;text-align:center;color:#9aabba;font-size:8px;letter-spacing:.6px}
@media(max-width:760px){
 .topbar{height:63px;padding:8px 13px;gap:12px}.brand{font-size:21px}.top-sep,.top-title{display:none}.live{font-size:8px;padding:7px 9px}
 .wrap{padding:14px 10px 92px}.hero{padding:23px 19px;border-radius:14px}.hero h1{font-size:28px}
 .stats{gap:7px}.stat{padding:9px;gap:7px;min-height:68px}.stat-icon{width:29px;height:29px;flex-basis:29px;font-size:13px}.stat-value{font-size:18px}.stat-label{font-size:7px;letter-spacing:.3px}.stat-note{font-size:8px}
 .toolbar{align-items:stretch;flex-direction:column}.tools{width:100%}.search{width:100%;flex:1}.filter{max-width:125px}
 .table-scroll{max-height:calc(100vh - 340px)}.savebar{padding:10px 12px}.save-btn{padding:0 15px}
}
@media(max-width:420px){.stats{grid-template-columns:1fr}.stat{min-height:58px}.live{display:none}}

<?= compressionHeaderCss() ?>

/* ===== VISUAL REFRESH: CONTENT ONLY (shared header intentionally untouched) ===== */
:root{
 --ui-bg:#eef3f8;--ui-surface:#ffffff;--ui-ink:#17324d;--ui-muted:#637b91;
 --ui-line:#d5e0ea;--ui-blue:#0754ad;--ui-blue-dark:#10385f;
 --ui-shadow:0 10px 28px rgba(25,55,85,.08);
}
body{background:var(--ui-bg)!important;color:var(--ui-ink)!important;font-size:15px!important}
main,.wrap{max-width:1840px!important;padding-left:clamp(16px,3vw,48px)!important;padding-right:clamp(16px,3vw,48px)!important}
.hero{border-radius:20px!important;padding:clamp(25px,3.2vw,42px)!important;box-shadow:var(--ui-shadow)!important;margin-bottom:22px!important}
.hero h1{font-size:clamp(29px,3vw,42px)!important;line-height:1.15!important;letter-spacing:-.5px!important}
.hero p{font-size:15px!important;line-height:1.65!important;max-width:900px}
.stats{gap:16px!important;margin:20px 0!important}
.stat,.card,.panel,.sheet,.controls,.toolbar,.shift-toolbar,.table-card,.section-card{
 background:var(--ui-surface)!important;border:1px solid var(--ui-line)!important;
 border-radius:16px!important;box-shadow:var(--ui-shadow)!important
}
.stat{padding:18px!important;min-height:100px!important}
.stat-label{font-size:11px!important;letter-spacing:.8px!important}
.stat-value{font-size:27px!important;font-weight:850!important}
.stat-note{font-size:12px!important}
.toolbar,.controls,.shift-toolbar{padding:16px 18px!important;gap:14px!important;margin:18px 0!important}
input,select,textarea{font:inherit!important;min-height:44px!important;border:1px solid #cbd9e6!important;border-radius:9px!important;padding:10px 12px!important;background:#fff!important;color:var(--ui-ink)!important}
input:focus,select:focus,textarea:focus{outline:3px solid rgba(7,84,173,.13)!important;border-color:var(--ui-blue)!important}
button,.btn,.history-btn,.period-btn,.save-btn{min-height:42px!important;border-radius:9px!important;font-size:13px!important;font-weight:800!important;transition:filter .15s,transform .15s}
button:hover,.btn:hover,.history-btn:hover,.period-btn:hover{filter:brightness(1.05);transform:translateY(-1px)}
.table-scroll,.table-wrap,.sheet{width:100%!important;overflow:auto!important;border-radius:14px!important;border:1px solid var(--ui-line)!important;background:#fff!important;box-shadow:var(--ui-shadow)!important}
table{border-collapse:separate!important;border-spacing:0!important;width:100%;min-width:1200px;white-space:nowrap}
thead th,th{font-size:12px!important;font-weight:850!important;letter-spacing:.35px!important;padding:15px 14px!important;line-height:1.35!important;background:#e8f0f8!important;color:#193d60!important;border-bottom:2px solid #cbd9e7!important}
td{font-size:14px!important;padding:13px 14px!important;line-height:1.45!important;color:#243e56!important;border-bottom:1px solid #e5edf4!important}
tbody tr:nth-child(even){background:#f7fafd!important}
tbody tr:hover{background:#edf5fd!important}
.data-input,td input{width:100%!important;min-width:126px!important;min-height:46px!important;font-size:15px!important;font-weight:650!important;text-align:center!important}
.prod-name,.product-name{font-size:15px!important;font-weight:800!important}
.prod-code{font-size:12px!important;letter-spacing:.35px!important}
.status,.badge,.new-badge{font-size:11px!important;padding:6px 9px!important;border-radius:7px!important}
.notice{border-radius:12px!important;padding:14px 17px!important;font-size:14px!important}
.table-foot,.note,.period-note,.footer{font-size:12px!important}
.savebar{padding:14px clamp(16px,3vw,48px)!important;box-shadow:0 -8px 25px rgba(25,55,85,.08)!important}
.save-info strong{font-size:14px!important}.save-info span{font-size:12px!important}
@media(max-width:760px){
 main,.wrap{padding-left:12px!important;padding-right:12px!important}
 .hero{padding:23px 19px!important}
 .stats{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:9px!important}
 .stat{padding:12px!important;min-height:84px!important}
 .stat-value{font-size:23px!important}
 .toolbar,.controls,.shift-toolbar{align-items:stretch!important}
 .table-scroll,.table-wrap,.sheet{max-height:65vh!important}
 table{min-width:1150px!important}
 th{font-size:12px!important;padding:13px 12px!important}
 td{font-size:14px!important;padding:12px!important}
 .data-input,td input{min-width:130px!important}
}
@media(max-width:420px){.stats{grid-template-columns:1fr!important}}
/* MASTER STANDARD: compact upper page (scoped to master branch only). */
main.wrap{padding-top:0!important}
main.wrap > .hero{min-height:0!important;margin:16px 0 9px!important;padding:15px 23px!important;border-radius:12px!important;box-shadow:0 5px 13px rgba(20,55,90,.065)!important}
main.wrap > .hero .eyebrow{font-size:8px!important;gap:7px!important;letter-spacing:.09em!important}
main.wrap > .hero h1{margin:5px 0 3px!important;font-size:27px!important;line-height:1.08!important}
main.wrap > .hero p{margin:3px 0 0!important;font-size:11px!important;line-height:1.45!important;max-width:850px!important}
main.wrap > .hero .hero-hint{margin-top:8px!important;font-size:8px!important}
main.wrap > .urea-back-row{margin:7px 0 10px!important;min-height:0!important}
main.wrap > .urea-back-row .urea-back-button{padding:6px 10px!important;font-size:8px!important}
main.wrap > .stats{gap:9px!important;margin:9px 0 10px!important}
main.wrap > .stats .stat{gap:9px!important;padding:10px 12px!important;min-height:63px!important;border-radius:10px!important;box-shadow:0 3px 10px rgba(20,55,90,.035)!important}
main.wrap > .stats .stat-icon{width:29px!important;height:29px!important;font-size:13px!important;border-radius:7px!important;flex-shrink:0!important}
main.wrap > .stats .stat-label{font-size:9px!important;letter-spacing:.25px!important}
main.wrap > .stats .stat-value{margin-top:2px!important;font-size:21px!important}
main.wrap > .stats .stat-note{margin-top:2px!important;font-size:9px!important}
main.wrap > .notice{margin:8px 0!important;padding:9px 12px!important;font-size:11px!important;border-radius:8px!important}
main.wrap > .shift-toolbar{padding:9px 12px!important;margin:10px 0!important;gap:9px!important;border-radius:10px!important}
main.wrap > .shift-toolbar .shift-live strong{font-size:10px!important}
main.wrap > .shift-toolbar .shift-live span{font-size:9px!important}
main.wrap > .shift-toolbar .history-actions{gap:6px!important}
main.wrap > .shift-toolbar .history-btn{min-height:30px!important;padding:5px 9px!important;font-size:9px!important;border-radius:6px!important}
main.wrap > .add-card{padding:10px 12px!important;margin:9px 0!important;border-radius:10px!important}
main.wrap > .add-card .add-head strong{font-size:10px!important}
main.wrap > .add-card .add-head span{font-size:9px!important;margin-top:2px!important}
main.wrap > .add-card .add-fields{margin-top:8px!important;gap:8px!important;grid-template-columns:minmax(160px,2fr) minmax(150px,1fr) auto!important}
main.wrap > .add-card .add-fields label{font-size:8px!important;gap:3px!important}
main.wrap > .add-card .add-fields input{height:32px!important;min-height:32px!important;padding:5px 8px!important;font-size:10px!important;border-radius:6px!important}
main.wrap > .add-card .add-btn{height:32px!important;min-height:32px!important;padding:0 12px!important;font-size:10px!important;border-radius:6px!important}
main.wrap > .add-card .add-hint{font-size:8px!important;margin-top:5px!important}
main.wrap #bulkForm > .toolbar{padding:10px 12px!important;margin:10px 0!important}
@media(max-width:760px){
 main.wrap > .hero{padding:14px 16px!important}
 main.wrap > .hero h1{font-size:24px!important}
 main.wrap > .stats{grid-template-columns:repeat(3,minmax(0,1fr))!important;gap:6px!important}
 main.wrap > .stats .stat{padding:8px!important;gap:5px!important;min-width:0!important}
 main.wrap > .stats .stat-icon{display:none!important}
 main.wrap > .stats .stat-label{font-size:8px!important}
 main.wrap > .stats .stat-value{font-size:19px!important}
 main.wrap > .stats .stat-note{font-size:8px!important}
 main.wrap > .add-card .add-fields{grid-template-columns:1fr!important}
 main.wrap > .shift-toolbar{flex-direction:column!important;align-items:stretch!important}
}

/* MASTER STANDARD compact: preserve all four editable parameters */
#masterTable{width:100%!important;min-width:670px!important;table-layout:fixed!important}
#masterTable thead th{font-size:10px!important;padding:9px 5px!important;white-space:normal!important;line-height:1.25!important}
#masterTable thead th:nth-child(1){width:5%!important;min-width:0!important}
#masterTable thead th:nth-child(2){width:29%!important;min-width:0!important}
#masterTable thead th:nth-child(3),
#masterTable thead th:nth-child(4),
#masterTable thead th:nth-child(5),
#masterTable thead th:nth-child(6){width:13%!important;min-width:0!important}
#masterTable thead th:nth-child(7){width:14%!important;min-width:0!important}
#masterTable tbody td{padding:6px 5px!important;font-size:11px!important;overflow:hidden!important}
#masterTable .prod{min-width:0!important}
#masterTable .prod-name{font-size:11px!important;white-space:normal!important;line-height:1.25!important;overflow-wrap:anywhere!important}
#masterTable .prod-code{font-size:9px!important;letter-spacing:0!important}
#masterTable .no{padding-left:7px!important;font-size:10px!important}
#masterTable input.data-input{box-sizing:border-box!important;display:block!important;width:100%!important;min-width:0!important;height:32px!important;min-height:32px!important;padding:4px 5px!important;border-radius:6px!important;font-size:11px!important;text-align:center!important}
#masterTable input.data-input::placeholder{font-size:9px!important}
#masterTable .unit{margin-top:2px!important;font-size:8px!important;text-align:center!important}
#masterTable .status{font-size:9px!important;padding:3px 2px!important;white-space:normal!important;gap:4px!important}
#masterTable .status:before{flex-shrink:0}
@media(max-width:760px){#masterTable{min-width:670px!important}#masterTable input.data-input{min-width:0!important}}

/* COMPACT ENGLISH TOOLBAR: title, search and filter on one line */
#bulkForm > .toolbar, #actualForm > .toolbar {
  display:flex!important;align-items:center!important;justify-content:space-between!important;
  gap:10px!important;padding:8px 12px!important;margin:8px 0!important;
  min-height:56px!important;border-radius:11px!important;
}
#bulkForm > .toolbar .title h2, #actualForm > .toolbar .title h2 {font-size:17px!important;margin:0!important;line-height:1.15!important}
#bulkForm > .toolbar .title p, #actualForm > .toolbar .title p{display:none!important}
#bulkForm > .toolbar .tools, #actualForm > .toolbar .tools{display:flex!important;gap:8px!important;align-items:center!important;margin:0!important}
#bulkForm > .toolbar .search, #actualForm > .toolbar .search{width:clamp(220px,25vw,360px)!important}
#bulkForm > .toolbar .search input, #actualForm > .toolbar .search input{height:33px!important;font-size:11px!important;border-radius:7px!important}
#bulkForm > .toolbar .search:before, #actualForm > .toolbar .search:before{top:4px!important;font-size:18px!important}
#bulkForm > .toolbar .filter, #actualForm > .toolbar .filter{height:33px!important;padding:0 9px!important;font-size:11px!important;border-radius:7px!important}
@media(max-width:680px){#bulkForm > .toolbar,#actualForm > .toolbar{flex-wrap:wrap!important}#bulkForm > .toolbar .tools,#actualForm > .toolbar .tools{width:100%!important}#bulkForm > .toolbar .search,#actualForm > .toolbar .search{width:auto!important;flex:1!important}}

.delete-cell{text-align:center!important;white-space:nowrap!important}
.delete-product-btn{display:inline-flex;align-items:center;justify-content:center;min-width:62px;height:28px;padding:0 10px;border:1px solid #e7c4c4;border-radius:6px;background:#fff6f6;color:#a33c3c;font-size:9px;font-weight:850;letter-spacing:.4px;cursor:pointer}
.delete-product-btn:hover{background:#fce9e9;border-color:#d99c9c;color:#842d2d}
</style>
</head>
<body>
<?php compressionHeader(); ?>

<main class="wrap">
 <section class="hero">
  <div class="hero-content">
   <div class="eyebrow">COMPRESSION DATABASE </div>
   <h1>MASTER STANDARD</h1>
 </section>
 <?php compressionBackButton(); ?>

 <section class="stats">
  <div class="stat"><div class="stat-icon">▦</div><div><div class="stat-label">TOTAL PRODUCT</div><div class="stat-value"><?php echo number_format($total); ?></div></div></div>
  <div class="stat"><div class="stat-icon green">✓</div><div><div class="stat-label">STANDARD COMPLETE</div><div class="stat-value"><?php echo number_format($complete); ?></div></div></div>
  <div class="stat"><div class="stat-icon amber">◷</div><div><div class="stat-label">NEED SETUP</div><div class="stat-value"><?php echo number_format($pending); ?></div></div></div>
 </section>

 <?php if ($notice !== ''): ?><div class="notice ok"><?= esc($notice) ?></div><?php endif; ?>
 <?php if ($errors): ?><div class="notice bad"><ul class="errors"><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
 <?php if (!$kompresiDbReady): ?><div class="notice bad"><?= esc($kompresiDbError) ?></div><?php endif; ?>
 <div class="shift-toolbar"><div class="shift-live"><strong>STANDARD SETTINGS</strong></div><div class="history-actions"><a class="history-btn" href="compression_database.php?page=actual">▣ ACTUAL PRODUCT STANDARD</a><a class="history-btn" href="compression_database.php?page=dashboard">← BACK TO DASHBOARD</a></div></div>

 <?php compressionAddProductForm('master', $csrf); ?>
 <form method="post" action="compression_database.php?page=master" id="bulkForm" autocomplete="off">
  <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
  <input type="hidden" name="action" value="save_all">

  <div class="toolbar">
   <div class="title"><h2>Master Product Standard</h2></div>
   <div class="tools">
    <div class="search"><input type="search" id="searchBox" placeholder="Search product name or code..." aria-label="Search products"></div>
    <select class="filter" id="statusFilter" aria-label="Filter status">
     <option value="all">All statuses</option><option value="complete">Complete</option><option value="pending">Incomplete</option>
    </select>
   </div>
  </div>

  <section class="table-card">
   <div class="table-scroll">
    <table id="masterTable">
     <thead><tr>
      <th style="width:48px">NO.</th><th style="min-width:195px">PRODUCT / CODE</th>
      <th style="min-width:115px">CAVITY STANDARD</th>
      <th style="min-width:115px">BOM STANDARD</th>
      <th style="min-width:125px">CYCLE TIME</th>
      <th style="min-width:120px">EFFICIENCY</th>
      <th style="min-width:105px">STATUS</th>
      <th style="width:105px;min-width:105px">ACTION</th>
     </tr></thead>
     <tbody id="masterBody">
     <?php foreach ($products as $i => $product):
       $row = $data[$i];
       $isComplete = trim($row['cavity']) !== '' && trim($row['bom']) !== '' && trim($row['cycle_time']) !== '' && trim($row['efficiency']) !== '';
       $searchText = strtolower($product['name'] . ' ' . $product['code']);
     ?>
      <tr class="product-row" data-search="<?= esc($searchText) ?>" data-status="<?= $isComplete ? 'complete' : 'pending' ?>">
       <td class="no"><?= str_pad((string)($i+1),3,'0',STR_PAD_LEFT) ?></td>
       <td class="prod"><span class="prod-name"><?= esc($product['name']) ?></span><span class="prod-code"><?= esc($product['code']) ?></span><?php if ($i >= compressionBaseCount()): ?><span class="new-badge">NEW</span><?php endif; ?></td>
       <?php foreach ($fields as $key => $meta): ?>
        <td>
         <input class="data-input" type="text" inputmode="decimal"
          name="standards[<?= (int)$i ?>][<?= esc($key) ?>]"
          value="<?= esc($row[$key]) ?>"
          placeholder="Input <?= strtolower(esc($meta['label'])) ?>"
          aria-label="<?= esc($product['name'] . ' ' . $meta['label']) ?>"
          data-required="1"
          data-field="<?= esc($key) ?>">
         <?php if ($meta['unit'] !== ''): ?><div class="unit"><?= esc($meta['unit']) ?></div><?php endif; ?>
        </td>
       <?php endforeach; ?>
       <td><span class="status <?= $isComplete ? 'done' : 'wait' ?>"><?= $isComplete ? 'COMPLETE' : 'INCOMPLETE' ?></span></td>
       <td class="delete-cell"><button class="delete-product-btn" type="button" data-index="<?= (int)$i ?>" data-name="<?= esc($product['name']) ?>">DELETE</button></td>
      </tr>
     <?php endforeach; ?>
     </tbody>
    </table>
   </div>
   <div class="empty" id="emptyState">No matching products found.</div>
   <div class="table-foot"><span id="visibleCount">Showing <?= $total ?> products</span></div>
  </section>
 </form>

 <div class="footer">PANASONIC SMART PRODUCTION NODE · COMPRESSION DATABASE · LOCAL STORAGE</div>
</main>

<div class="savebar">
 <div class="save-info"><strong id="changeLabel">Changes not saved</strong></div>
 <button class="save-btn" type="submit" form="bulkForm" id="saveButton">SAVE ALL&nbsp; ✓</button>
</div>

<script>
(function(){
 document.querySelectorAll('.delete-product-btn').forEach(function(btn){
  btn.addEventListener('click',function(){
   var name=btn.getAttribute('data-name')||'produk ini';
   if(!confirm('Hapus produk "'+name+'" dari Master Product? Produk ini juga akan hilang dari WIP. Data standard produk ini akan dihapus; riwayat transaksi kompresi yang sudah tersimpan tidak dihapus.')) return;
   var f=document.createElement('form');f.method='post';f.action='compression_database.php?page=master';
   [['csrf',<?= json_encode($csrf) ?>],['action','delete_product'],['product_index',btn.getAttribute('data-index')]].forEach(function(x){
    var i=document.createElement('input');i.type='hidden';i.name=x[0];i.value=x[1];f.appendChild(i);
   });
   document.body.appendChild(f);f.submit();
  });
 });
})();
</script>
<script>
(function(){
 const clock=document.getElementById('clock');


 const search=document.getElementById('searchBox');
 const filter=document.getElementById('statusFilter');
 const rows=[...document.querySelectorAll('.product-row')];
 const visibleCount=document.getElementById('visibleCount');
 const empty=document.getElementById('emptyState');

 function applyFilter(){
  const q=search.value.trim().toLowerCase();
  const status=filter.value;
  let shown=0;
  rows.forEach(row=>{
   const matchText=row.dataset.search.includes(q);
   const matchStatus=status==='all'||row.dataset.status===status;
   const show=matchText&&matchStatus;
   row.style.display=show?'':'none';
   if(show)shown++;
  });
  visibleCount.textContent='Showing '+shown+' of '+rows.length+' products';
  empty.style.display=shown===0?'block':'none';
 }
 search.addEventListener('input',applyFilter);
 filter.addEventListener('change',applyFilter);

 const form=document.getElementById('bulkForm');
 const inputs=[...form.querySelectorAll('.data-input')];
 const saveButton=document.getElementById('saveButton');
 let dirty=false;
 inputs.forEach(input=>{
  input.addEventListener('input',()=>{
   dirty=true;
   document.getElementById('changeLabel').textContent='Unsaved changes';
   saveButton.textContent='SAVE ALL · CHANGES';
  });
 });
 form.addEventListener('submit',function(){
  saveButton.disabled=true;
  saveButton.textContent='SAVING...';
 });
})();
</script>
<?= compressionClockScript() ?>
</body>
</html>

<?php } elseif ($page === 'actual') { ?>
<?php

date_default_timezone_set('Asia/Jakarta');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

define('ACTUAL_FILE', __DIR__ . DIRECTORY_SEPARATOR . 'compression_actual_standard.json');
define('MASTER_FILE', __DIR__ . DIRECTORY_SEPARATOR . 'compression_product_database.json');
$products = compressionProducts();

$fields = [
    'cavity' => ['label' => 'CAVITY', 'hint' => 'Number of cavities aktual', 'unit' => ''],
    'bom' => ['label' => 'BOM', 'hint' => 'Berat / BOM aktual', 'unit' => 'g'],
    'cycle_time' => ['label' => 'CYCLE TIME', 'hint' => 'Process time aktual', 'unit' => 'sec'],
    'efficiency' => ['label' => 'EFFICIENCY', 'hint' => 'Production efficiency aktual', 'unit' => '%'],
];
$blank = array_fill_keys(array_keys($fields), '');
$data = array_fill(0, count($products), $blank);
$master = array_fill(0, count($products), $blank);
$shiftKeys = ['cavity', 'cycle_time', 'efficiency'];
$emptyShift = array_fill_keys($shiftKeys, '');
$shiftData = array_fill(0, count($products), [1 => $emptyShift, 2 => $emptyShift, 3 => $emptyShift]);
$notice = '';
$errors = [];

// Muat data actual product standard.
if (is_file(ACTUAL_FILE)) {
    $saved = json_decode((string)@file_get_contents(ACTUAL_FILE), true);
    if (is_array($saved)) {
        foreach ($products as $i => $product) {
            if (!isset($saved[$i]) || !is_array($saved[$i])) continue;
            foreach ($fields as $key => $meta) {
                if (isset($saved[$i][$key]) && is_scalar($saved[$i][$key])) {
                    $data[$i][$key] = (string)$saved[$i][$key];
                }
            }
            // Kompatibel dengan file lama yang belum mempunyai data per shift.
            foreach ([1, 2, 3] as $shiftNo) {
                foreach ($shiftKeys as $key) {
                    $value = $saved[$i]['shifts'][$shiftNo][$key] ?? '';
                    $shiftData[$i][$shiftNo][$key] = is_scalar($value) ? (string)$value : '';
                }
            }
        }
    }
}

// Muat Master Standard hanya sebagai acuan tampilan (tidak diubah di halaman ini).
if (is_file(MASTER_FILE)) {
    $savedMaster = json_decode((string)@file_get_contents(MASTER_FILE), true);
    if (is_array($savedMaster)) {
        foreach ($products as $i => $product) {
            if (!isset($savedMaster[$i]) || !is_array($savedMaster[$i])) continue;
            foreach ($fields as $key => $meta) {
                if (isset($savedMaster[$i][$key]) && is_scalar($savedMaster[$i][$key])) {
                    $master[$i][$key] = (string)$savedMaster[$i][$key];
                }
            }
        }
    }
}

if (empty($_SESSION['compression_actual_csrf'])) {
    $_SESSION['compression_actual_csrf'] = bin2hex(random_bytes(24));
}
$csrf = $_SESSION['compression_actual_csrf'];
compressionHandleAddProduct($csrf, 'actual', $errors);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'save_actual') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $errors[] = 'Invalid session. Reload the page.';
    } else {
        $posted = $_POST['actuals'] ?? [];
        if (!is_array($posted)) $posted = [];
        $newData = [];
        foreach ($products as $i => $product) {
            $newData[$i] = $blank;
            $row = isset($posted[$i]) && is_array($posted[$i]) ? $posted[$i] : [];
            // Pertahankan nilai legacy agar file actual lama tidak kehilangan data.
            foreach ($fields as $key => $meta) $newData[$i][$key] = $data[$i][$key];
            $newData[$i]['shifts'] = [];
            foreach ([1, 2, 3] as $shiftNo) {
                $newData[$i]['shifts'][$shiftNo] = [];
                foreach ($shiftKeys as $key) {
                    $value = trim((string)($row['shifts'][$shiftNo][$key] ?? ''));
                    if ($value !== '') {
                        $normalized = str_replace(',', '.', $value);
                        if (!is_numeric($normalized) || (float)$normalized < 0) {
                            $errors[] = $product['name'] . ' / Shift ' . $shiftNo . ' / ' . $key . ': wajib angka tidak negatif.';
                            continue;
                        }
                        if ($key === 'efficiency' && (float)$normalized > 100) {
                            $errors[] = $product['name'] . ' / Shift ' . $shiftNo . ': efficiency must not exceed 100%.';
                            continue;
                        }
                    }
                    $newData[$i]['shifts'][$shiftNo][$key] = $value;
                }
            }
        }
        if (!$errors) {
            $json = json_encode($newData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false && @file_put_contents(ACTUAL_FILE, $json, LOCK_EX) !== false) {
                header('Location: compression_database.php?page=actual&saved=1');
                exit;
            }
            $errors[] = 'Unable to save data. Check folder write permissions.';
        } else {
            $data = $newData;
            foreach ($newData as $idx => $savedRow) {
                foreach ([1, 2, 3] as $shiftNo) {
                    foreach ($shiftKeys as $key) $shiftData[$idx][$shiftNo][$key] = (string)($savedRow['shifts'][$shiftNo][$key] ?? '');
                }
            }
        }
    }
}
if (isset($_GET['saved'])) $notice = 'Actual standards saved successfully.';
if (isset($_GET['added'])) $notice = 'New product added at row ' . str_pad((string)(int)$_GET['added'], 3, '0', STR_PAD_LEFT) . ' (baris paling bawah). Isi datanya, lalu klik SAVE ALL.';

$total = count($products);
$complete = 0;
foreach ($shiftData as $shiftRow) {
    $all = true;
    foreach ([1, 2, 3] as $shiftNo) foreach ($shiftKeys as $key) {
        if (trim($shiftRow[$shiftNo][$key]) === '') $all = false;
    }
    if ($all) $complete++;
}
$pending = $total - $complete;

function esc(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0b4f9f">
<title>Actual Product Standard | Panasonic</title>
<style>
:root{
 --blue:#0754ad;--blue2:#0b66c2;--navy:#102e4d;--ink:#1b3b59;
 --muted:#7c91a7;--line:#dfe9f2;--pale:#f3f8fd;--green:#16835b;
 --amber:#b47a25;--shadow:0 12px 34px rgba(23,62,99,.07)
}
*{box-sizing:border-box}
body{margin:0;background:#f2f7fc;color:var(--ink);font-family:"Segoe UI",Arial,sans-serif;font-size:13px}
.wrap{max-width:1750px;margin:auto;padding:25px clamp(13px,2.5vw,36px) 100px}
.hero{position:relative;overflow:hidden;padding:29px 34px;border-radius:19px;color:white;background:linear-gradient(112deg,#0759aa,#123e69 65%,#0c2b4c);box-shadow:0 17px 35px rgba(7,70,130,.15)}
.hero-content{position:relative;z-index:1}
.eyebrow{display:flex;align-items:center;gap:10px;color:#c4e2ff;font-size:9px;font-weight:900;letter-spacing:2px}
.hero h1{margin:14px 0 9px;font-size:clamp(27px,3vw,39px);line-height:1.08;letter-spacing:-1.3px}
.hero p{max-width:790px;margin:0;color:#dcecff;font-size:12px;line-height:1.7}
.hero-hint{margin-top:17px;color:#b9d9f6;font-size:9px;font-weight:850;letter-spacing:1.1px}
.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;margin:17px 0 23px}
.stat{display:flex;align-items:center;gap:13px;background:white;border:1px solid var(--line);border-radius:12px;padding:13px 16px;min-height:76px;box-shadow:0 4px 16px #153e6507}
.stat-icon{width:37px;height:37px;display:grid;place-items:center;border-radius:10px;background:#edf5ff;color:var(--blue);font-size:17px;font-weight:900}
.stat-icon.green{background:#eaf7f0;color:var(--green)}.stat-icon.amber{background:#fff6e8;color:var(--amber)}
.stat-label{font-size:8px;color:#8799aa;font-weight:900;letter-spacing:1px}
.stat-value{margin-top:4px;font-size:22px;line-height:1;font-weight:850;color:#183d60;font-variant-numeric:tabular-nums}
.stat-note{margin-top:4px;color:#98a8b7;font-size:9px}
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:22px 0 12px}
.title h2{margin:0;font-size:19px;letter-spacing:-.4px}
.title p{margin:5px 0 0;color:#8295a8;font-size:10px}
.tools{display:flex;align-items:center;gap:9px}
.search{position:relative;width:min(380px,36vw)}
.search:before{content:"⌕";position:absolute;left:13px;top:6px;color:#7d94aa;font-size:21px}
.search input{width:100%;height:39px;border:1px solid #dbe6f0;border-radius:9px;background:white;padding:0 12px 0 38px;outline:none;color:var(--ink);font-size:11px}
.search input:focus{border-color:#7db2e4;box-shadow:0 0 0 3px #0754ad12}
.filter{height:39px;border:1px solid #dbe6f0;border-radius:9px;background:white;padding:0 10px;color:#58718a;font-size:10px;outline:none}
.shift-toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:14px 0;padding:13px 16px;background:#fff;border:1px solid var(--line);border-radius:12px}
.shift-live strong{display
/* ===== VISUAL REFRESH: CONTENT ONLY (shared header intentionally untouched) ===== */
:root{
 --ui-bg:#eef3f8;--ui-surface:#ffffff;--ui-ink:#17324d;--ui-muted:#637b91;
 --ui-line:#d5e0ea;--ui-blue:#0754ad;--ui-blue-dark:#10385f;
 --ui-shadow:0 10px 28px rgba(25,55,85,.08);
}
body{background:var(--ui-bg)!important;color:var(--ui-ink)!important;font-size:15px!important}
main,.wrap{max-width:1840px!important;padding-left:clamp(16px,3vw,48px)!important;padding-right:clamp(16px,3vw,48px)!important}
.hero{border-radius:20px!important;padding:clamp(25px,3.2vw,42px)!important;box-shadow:var(--ui-shadow)!important;margin-bottom:22px!important}
.hero h1{font-size:clamp(29px,3vw,42px)!important;line-height:1.15!important;letter-spacing:-.5px!important}
.hero p{font-size:15px!important;line-height:1.65!important;max-width:900px}
.stats{gap:16px!important;margin:20px 0!important}
.stat,.card,.panel,.sheet,.controls,.toolbar,.shift-toolbar,.table-card,.section-card{
 background:var(--ui-surface)!important;border:1px solid var(--ui-line)!important;
 border-radius:16px!important;box-shadow:var(--ui-shadow)!important
}
.stat{padding:18px!important;min-height:100px!important}
.stat-label{font-size:11px!important;letter-spacing:.8px!important}
.stat-value{font-size:27px!important;font-weight:850!important}
.stat-note{font-size:12px!important}
.toolbar,.controls,.shift-toolbar{padding:16px 18px!important;gap:14px!important;margin:18px 0!important}
input,select,textarea{font:inherit!important;min-height:44px!important;border:1px solid #cbd9e6!important;border-radius:9px!important;padding:10px 12px!important;background:#fff!important;color:var(--ui-ink)!important}
input:focus,select:focus,textarea:focus{outline:3px solid rgba(7,84,173,.13)!important;border-color:var(--ui-blue)!important}
button,.btn,.history-btn,.period-btn,.save-btn{min-height:42px!important;border-radius:9px!important;font-size:13px!important;font-weight:800!important;transition:filter .15s,transform .15s}
button:hover,.btn:hover,.history-btn:hover,.period-btn:hover{filter:brightness(1.05);transform:translateY(-1px)}
.table-scroll,.table-wrap,.sheet{width:100%!important;overflow:auto!important;border-radius:14px!important;border:1px solid var(--ui-line)!important;background:#fff!important;box-shadow:var(--ui-shadow)!important}
table{border-collapse:separate!important;border-spacing:0!important;width:100%;min-width:1200px;white-space:nowrap}
thead th,th{font-size:12px!important;font-weight:850!important;letter-spacing:.35px!important;padding:15px 14px!important;line-height:1.35!important;background:#e8f0f8!important;color:#193d60!important;border-bottom:2px solid #cbd9e7!important}
td{font-size:14px!important;padding:13px 14px!important;line-height:1.45!important;color:#243e56!important;border-bottom:1px solid #e5edf4!important}
tbody tr:nth-child(even){background:#f7fafd!important}
tbody tr:hover{background:#edf5fd!important}
.data-input,td input{width:100%!important;min-width:126px!important;min-height:46px!important;font-size:15px!important;font-weight:650!important;text-align:center!important}
.prod-name,.product-name{font-size:15px!important;font-weight:800!important}
.prod-code{font-size:12px!important;letter-spacing:.35px!important}
.status,.badge,.new-badge{font-size:11px!important;padding:6px 9px!important;border-radius:7px!important}
.notice{border-radius:12px!important;padding:14px 17px!important;font-size:14px!important}
.table-foot,.note,.period-note,.footer{font-size:12px!important}
.savebar{padding:14px clamp(16px,3vw,48px)!important;box-shadow:0 -8px 25px rgba(25,55,85,.08)!important}
.save-info strong{font-size:14px!important}.save-info span{font-size:12px!important}
@media(max-width:760px){
 main,.wrap{padding-left:12px!important;padding-right:12px!important}
 .hero{padding:23px 19px!important}
 .stats{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:9px!important}
 .stat{padding:12px!important;min-height:84px!important}
 .stat-value{font-size:23px!important}
 .toolbar,.controls,.shift-toolbar{align-items:stretch!important}
 .table-scroll,.table-wrap,.sheet{max-height:65vh!important}
 table{min-width:1150px!important}
 th{font-size:12px!important;padding:13px 12px!important}
 td{font-size:14px!important;padding:12px!important}
 .data-input,td input{min-width:130px!important}
}
@media(max-width:420px){.stats{grid-template-columns:1fr!important}}
:block;color:#0754ad;font-size:11px;letter-spacing:.5px}
.shift-live span{display:block;margin-top:4px;color:#36536e;font-size:10px;font-weight:750}
.history-actions{display:flex;gap:8px;flex-wrap:wrap}
.history-btn{display:inline-flex;align-items:center;justify-content:center;min-height:36px;padding:0 13px;border:1px solid #d7e5f2;border-radius:8px;background:#f3f8fd;color:#0754ad;font-size:9px;font-weight:900;letter-spacing:.4px;text-decoration:none}
.history-btn:hover{background:#e8f2fc}
@media(max-width:760px){.shift-toolbar{align-items:stretch;flex-direction:column}.history-actions{width:100%}.history-btn{flex:1}}
.table-card{overflow:hidden;border:1px solid #dce7f1;border-radius:14px;background:#fff;box-shadow:var(--shadow)}
.table-scroll{overflow:auto;max-height:calc(100vh - 360px);min-height:400px}
table{width:100%;min-width:960px;border-collapse:separate;border-spacing:0}
thead th{position:sticky;top:0;z-index:3;padding:13px 10px;background:#0754ad;color:#fff;text-align:left;font-size:8px;letter-spacing:.65px;font-weight:900;white-space:nowrap}
thead th:first-child{padding-left:17px}
tbody td{padding:8px 9px;border-bottom:1px solid #edf1f5;vertical-align:middle;background:#fff}
tbody tr:nth-child(even) td{background:#f9fbfe}
tbody tr:hover td{background:#eff6fd}
tbody tr:last-child td{border-bottom:0}
.no{width:45px;padding-left:17px!important;color:#9babb9;font-size:9px;font-weight:700}
.prod{min-width:190px}
.prod-name{display:block;color:#193d5e;font-size:10px;font-weight:800;white-space:nowrap}
.prod-code{display:block;margin-top:4px;color:#8094a7;font-family:Consolas,monospace;font-size:9px;white-space:nowrap}
.data-input{width:100%;min-width:88px;height:34px;border:1px solid #dce7f1;border-radius:7px;background:#fff;padding:0 9px;color:#1b4264;font-size:11px;font-weight:700;outline:none;font-variant-numeric:tabular-nums}
.data-input:focus{border-color:#70aee3;box-shadow:0 0 0 2px #0754ad12;background:#fbfdff}
.data-input::placeholder{color:#b0bdc9;font-size:9px;font-weight:500}
.status{display:inline-flex;align-items:center;gap:6px;font-size:8px;font-weight:900;white-space:nowrap}
.status:before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
.status.done{color:#16835b}.status.wait{color:#b17a2b}
.unit{margin-top:3px;color:#9aabba;font-size:8px}
.unit b{color:#0754ad;font-weight:800}
.notice{margin:0 0 12px;padding:10px 13px;border-radius:8px;font-size:11px;font-weight:700}
.notice.ok{background:#eaf7f0;border:1px solid #cdebdc;color:#176c4d}
.notice.bad{background:#fff0f0;border:1px solid #f1d0d0;color:#a13e3e}
.errors{margin:0;padding-left:17px}
.empty{display:none;padding:30px;text-align:center;color:#8295a8;font-size:11px}
.table-foot{display:flex;justify-content:space-between;align-items:center;padding:10px 15px;border-top:1px solid #eaf0f5;background:#fbfdff;color:#8a9bab;font-size:9px}
.savebar{position:fixed;z-index:10;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:space-between;gap:15px;padding:12px clamp(15px,3vw,44px);background:rgba(255,255,255,.96);border-top:1px solid #dce7f1;box-shadow:0 -8px 25px rgba(24,61,96,.07);backdrop-filter:blur(12px)}
.save-info strong{display:block;color:#244765;font-size:11px}.save-info span{display:block;margin-top:3px;color:#8b9eaf;font-size:9px}
.save-btn{height:41px;padding:0 22px;border:0;border-radius:8px;background:#0754ad;color:white;font-size:10px;font-weight:900;letter-spacing:.6px;cursor:pointer;box-shadow:0 5px 13px #0754ad2a}
.save-btn:hover{background:#06458f;transform:translateY(-1px)}
.save-btn:disabled{opacity:.55;cursor:wait;transform:none}
.footer{margin:15px 0 0;text-align:center;color:#9aabba;font-size:8px;letter-spacing:.6px}
@media(max-width:760px){
 .wrap{padding:14px 10px 92px}.hero{padding:23px 19px;border-radius:14px}.hero h1{font-size:28px}
 .stats{gap:7px}.stat{padding:9px;gap:7px;min-height:68px}.stat-icon{width:29px;height:29px;flex-basis:29px;font-size:13px}.stat-value{font-size:18px}.stat-label{font-size:7px;letter-spacing:.3px}.stat-note{font-size:8px}
 .toolbar{align-items:stretch;flex-direction:column}.tools{width:100%}.search{width:100%;flex:1}.filter{max-width:125px}
 .table-scroll{max-height:calc(100vh - 340px)}.savebar{padding:10px 12px}.save-btn{padding:0 15px}
}
@media(max-width:420px){.stats{grid-template-columns:1fr}.stat{min-height:58px}}

<?= compressionHeaderCss() ?>

/* ACTUAL SHIFT: grouped layout like Product Overview reference */
.shift-grid{min-width:940px!important;width:100%;table-layout:fixed}
.shift-grid th,.shift-grid td{text-align:center}
.shift-grid .shift-group th{background:#dceaf8!important;color:#103e68!important;border-bottom:1px solid #b9d3e8!important;font-size:13px!important;padding:13px 8px!important}
.shift-grid .shift-sub th{background:#edf4fb!important;color:#285780!important;font-size:11px!important;padding:11px 7px!important}
.shift-grid .shift-group th:nth-child(-n+2){position:sticky;left:0;z-index:6}
.shift-grid .no{width:44px;text-align:left}.shift-grid .prod{width:165px;text-align:left}
.shift-grid th:nth-child(1){width:44px}.shift-grid th:nth-child(2){width:165px}
.shift-grid .shift-input{width:100%!important;min-width:0!important;max-width:76px!important;height:29px!important;padding:3px 5px!important;text-align:center!important;background:#fff9ef!important;border:1px solid #f3ddba!important;color:#946c37!important;font-size:11px!important;font-weight:750!important}
.shift-grid .shift-input:focus{background:#fff!important}
.shift-grid tbody tr:nth-child(odd) td{background:#fff}.shift-grid tbody tr:nth-child(even) td{background:#f5f9fd}
.shift-grid .unit{font-size:9px!important}

/* COMPACT ENGLISH TOOLBAR: title, search and filter on one line */
#bulkForm > .toolbar, #actualForm > .toolbar {
  display:flex!important;align-items:center!important;justify-content:space-between!important;
  gap:10px!important;padding:8px 12px!important;margin:8px 0!important;
  min-height:56px!important;border-radius:11px!important;
}
#bulkForm > .toolbar .title h2, #actualForm > .toolbar .title h2 {font-size:17px!important;margin:0!important;line-height:1.15!important}
#bulkForm > .toolbar .title p, #actualForm > .toolbar .title p{display:none!important}
#bulkForm > .toolbar .tools, #actualForm > .toolbar .tools{display:flex!important;gap:8px!important;align-items:center!important;margin:0!important}
#bulkForm > .toolbar .search, #actualForm > .toolbar .search{width:clamp(220px,25vw,360px)!important}
#bulkForm > .toolbar .search input, #actualForm > .toolbar .search input{height:33px!important;font-size:11px!important;border-radius:7px!important}
#bulkForm > .toolbar .search:before, #actualForm > .toolbar .search:before{top:4px!important;font-size:18px!important}
#bulkForm > .toolbar .filter, #actualForm > .toolbar .filter{height:33px!important;padding:0 9px!important;font-size:11px!important;border-radius:7px!important}
@media(max-width:680px){#bulkForm > .toolbar,#actualForm > .toolbar{flex-wrap:wrap!important}#bulkForm > .toolbar .tools,#actualForm > .toolbar .tools{width:100%!important}#bulkForm > .toolbar .search,#actualForm > .toolbar .search{width:auto!important;flex:1!important}}
</style>
</head>
<body>
<?php compressionHeader(); ?>

<main class="wrap">
 <section class="hero">
  <div class="hero-content">
   <div class="eyebrow">COMPRESSION DATABASE / ACTUAL STANDARD</div>
   <h1>ACTUAL PRODUCT STANDARD</h1>
   
   <div class="hero-hint"><?= $total ?> PRODUCTS · BULK EDIT · SAVE ALL</div>
  </div>
 </section>
 <?php compressionBackButton(); ?>

 <section class="stats">
  <div class="stat"><div class="stat-icon">▦</div><div><div class="stat-label">TOTAL PRODUCT</div><div class="stat-value"><?= number_format($total) ?></div></div></div>
  <div class="stat"><div class="stat-icon green">✓</div><div><div class="stat-label">ACTUAL COMPLETE</div><div class="stat-value"><?= number_format($complete) ?></div></div></div>
  <div class="stat"><div class="stat-icon amber">◷</div><div><div class="stat-label">NEED INPUT</div><div class="stat-value"><?= number_format($pending) ?></div></div></div>
 </section>

 <?php if ($notice !== ''): ?><div class="notice ok"><?= esc($notice) ?></div><?php endif; ?>
 <?php if ($errors): ?><div class="notice bad"><ul class="errors"><?php foreach ($errors as $error): ?><li><?= esc($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
 <div class="shift-toolbar"><div class="shift-live"><strong>ACTUAL SETTINGS</strong></div><div class="history-actions"><a class="history-btn" href="compression_database.php?page=master">⚙ MASTER STANDARD</a><a class="history-btn" href="compression_database.php?page=dashboard">← BACK TO DASHBOARD</a></div></div>

 <?php compressionAddProductForm('actual', $csrf); ?>
 <form method="post" action="compression_database.php?page=actual" id="actualForm" autocomplete="off">
  <input type="hidden" name="csrf" value="<?
/* History content refresh; keep shared header unchanged */
body{background:#eef3f8!important;color:#17324d!important;font-size:15px!important}
main{max-width:1840px!important;padding:28px clamp(16px,3vw,48px)!important}
main .hero{border-radius:20px!important;padding:34px!important;box-shadow:0 10px 28px rgba(25,55,85,.08)!important}
main .hero h1{font-size:clamp(29px,3vw,42px)!important}
.controls{padding:18px!important;gap:14px!important;border-radius:16px!important;box-shadow:0 10px 28px rgba(25,55,85,.08)!important}
.controls label{font-size:12px!important;gap:8px!important}
.controls input{height:44px!important;min-width:170px!important;font-size:14px!important;padding:10px 12px!important}
.sheet{border-radius:15px!important;box-shadow:0 10px 28px rgba(25,55,85,.08)!important;max-height:70vh!important}
.sheet table{min-width:1100px!important}
.sheet th{font-size:12px!important;padding:15px!important}
.sheet td{font-size:14px!important;padding:13px 14px!important}
.note{font-size:13px!important}
@media(max-width:760px){main{padding:16px 12px!important}.controls{align-items:stretch!important}.controls input{width:100%!important}}
= esc($csrf) ?>">
  <input type="hidden" name="action" value="save_actual">

  <div class="toolbar">
   <div class="title"><h2>Actual Product Standard</h2></div>
   <div class="tools">
    <div class="search"><input type="search" id="searchBox" placeholder="Search product name or code..." aria-label="Search products"></div>
    <select class="filter" id="statusFilter" aria-label="Filter status">
     <option value="all">All statuses</option><option value="complete">Complete</option><option value="pending">Incomplete</option>
    </select>
   </div>
  </div>

  <section class="table-card">
   <div class="table-scroll">
    <table id="actualTable" class="shift-grid">
     <thead>
      <tr class="shift-group"><th rowspan="2">NO.</th><th rowspan="2">PRODUCT / CODE</th><th colspan="3">ACTUAL SHIFT 1</th><th colspan="3">ACTUAL SHIFT 2</th><th colspan="3">ACTUAL SHIFT 3</th><th rowspan="2">STATUS</th></tr>
      <tr class="shift-sub"><?php for ($s=1;$s<=3;$s++): ?><th>CAVITY</th><th>CYCLE TIME</th><th>EFFICIENCY</th><?php endfor; ?></tr>
     </thead>
     <tbody id="actualBody">
     <?php foreach ($products as $i => $product):
       $isComplete = true;
       foreach ([1,2,3] as $shiftNo) foreach ($shiftKeys as $key) if (trim($shiftData[$i][$shiftNo][$key]) === '') $isComplete = false;
       $searchText = strtolower($product['name'] . ' ' . $product['code']);
     ?>
      <tr class="product-row" data-search="<?= esc($searchText) ?>" data-status="<?= $isComplete ? 'complete' : 'pending' ?>">
       <td class="no"><?= str_pad((string)($i+1),3,'0',STR_PAD_LEFT) ?></td>
       <td class="prod"><span class="prod-name"><?= esc($product['name']) ?></span><span class="prod-code"><?= esc($product['code']) ?></span><?php if ($i >= compressionBaseCount()): ?><span class="new-badge">NEW</span><?php endif; ?></td>
       <?php foreach ([1,2,3] as $shiftNo): foreach ($shiftKeys as $key): ?>
       <td><input class="data-input shift-input" type="text" inputmode="decimal"
         name="actuals[<?= (int)$i ?>][shifts][<?= $shiftNo ?>][<?= esc($key) ?>]"
         value="<?= esc($shiftData[$i][$shiftNo][$key]) ?>"
         placeholder="—" aria-label="<?= esc($product['name'] . ' shift ' . $shiftNo . ' ' . $key) ?>">
         <?php if (trim($master[$i][$key]) !== ''): ?><div class="unit">Std: <b><?= esc($master[$i][$key]) ?></b></div><?php endif; ?>
       </td>
       <?php endforeach; endforeach; ?>
       <td><span class="status <?= $isComplete ? 'done' : 'wait' ?>"><?= $isComplete ? 'COMPLETE' : 'INCOMPLETE' ?></span></td>
      </tr>
     <?php endforeach; ?>
     </tbody>
    </table>
   </div>
   <div class="empty" id="emptyState">No matching products found.</div>
   <div class="table-foot"><span id="visibleCount">Showing <?= $total ?> products</span></div>
  </section>
 </form>

 <div class="footer">PANASONIC SMART PRODUCTION NODE · COMPRESSION DATABASE · ACTUAL PRODUCT STANDARD</div>
</main>

<div class="savebar">
 <div class="save-info"><strong id="changeLabel">Changes not saved</strong></div>
 <button class="save-btn" type="submit" form="actualForm" id="saveButton">SAVE ALL&nbsp; ✓</button>
</div>

<script>
(function(){
 const search=document.getElementById('searchBox');
 const filter=document.getElementById('statusFilter');
 const rows=[...document.querySelectorAll('.product-row')];
 const visibleCount=document.getElementById('visibleCount');
 const empty=document.getElementById('emptyState');

 function applyFilter(){
  const q=search.value.trim().toLowerCase();
  const status=filter.value;
  let shown=0;
  rows.forEach(row=>{
   const matchText=row.dataset.search.includes(q);
   const matchStatus=status==='all'||row.dataset.status===status;
   const show=matchText&&matchStatus;
   row.style.display=show?'':'none';
   if(show)shown++;
  });
  visibleCount.textContent='Showing '+shown+' of '+rows.length+' products';
  empty.style.display=shown===0?'block':'none';
 }
 search.addEventListener('input',applyFilter);
 filter.addEventListener('change',applyFilter);

 const form=document.getElementById('actualForm');
 const inputs=[...form.querySelectorAll('.data-input')];
 const saveButton=document.getElementById('saveButton');
 inputs.forEach(input=>{
  input.addEventListener('input',()=>{
   document.getElementById('changeLabel').textContent='Unsaved changes';
   saveButton.textContent='SAVE ALL · CHANGES';
  });
 });
 form.addEventListener('submit',function(){
  saveButton.disabled=true;
  saveButton.textContent='SAVING...';
 });
})();
</script>
<?= compressionClockScript() ?>
</body>
</html>

<?php } elseif ($page === "history") { ?>
<?php
// History transaksi KOMPRESI. Export berupa CSV UTF-8 yang kompatibel dengan Excel.
date_default_timezone_set('Asia/Jakarta');
$start = (string)($_GET['from'] ?? date('Y-m-d'));
$end = (string)($_GET['to'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !checkdate((int)substr($start,5,2),(int)substr($start,8,2),(int)substr($start,0,4))) $start=date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || !checkdate((int)substr($end,5,2),(int)substr($end,8,2),(int)substr($end,0,4))) $end=date('Y-m-d');
if ($start > $end) [$start,$end]=[$end,$start];
$isExport = ($_GET['export'] ?? '') === 'csv';
$records=[];$columns=[];$historyError='';
try {
 $pdo = new PDO('mysql:host=127.0.0.1;dbname=panasonic;charset=utf8mb4','root','', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $stmt=$pdo->prepare('SELECT * FROM kompresi_transaksi WHERE selesai_at >= :from AND selesai_at < :to ORDER BY selesai_at DESC LIMIT '.($isExport?'50000':'500'));
 $stmt->execute(['from'=>$start.' 00:00:00','to'=>(new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d').' 00:00:00']);
 $records=$stmt->fetchAll();
 if ($records) $columns=array_keys($records[0]);
 else { $columns=array_column($pdo->query('SHOW COLUMNS FROM kompresi_transaksi')->fetchAll(), 'Field'); }
} catch (Throwable $e) { $historyError='Unable to read production history. Check the database connection.';error_log('Compression history: '.$e->getMessage()); }
if ($isExport && !$historyError) {
 header('Content-Type: text/csv; charset=UTF-8');
 header('Content-Disposition: attachment; filename="compression_history_'.$start.'_sd_'.$end.'.csv"');
 header('Cache-Control: no-store');
 $out=fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF");
 fputcsv($out,$columns);
 foreach($records as $record) {
  $safe=[];
  foreach($columns as $column){$v=(string)($record[$column]??'');if(preg_match('/^[\s]*[=+@\-]/u',$v))$v="'".$v;$safe[]=$v;}
  fputcsv($out,$safe);
 }
 fclose($out);exit;
}
function h(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Compression History | Panasonic</title>
<style>*{box-sizing:border-box}body{margin:0;background:#f3f7fc;color:#173d61;font:13px 'Segoe UI',Arial,sans-serif}header{background:white;border-bottom:1px solid #dce7f1;padding:19px 3vw;display:flex;align-items:center;gap:25px}header strong{font-size:23px;color:#0754ad}a{text-decoration:none;color:#0754ad;font-weight:750}main{max-width:1600px;margin:auto;padding:25px 3vw}.hero{background:linear-gradient(110deg,#0754ad,#143c64);color:white;padding:30px;border-radius:16px}.hero h1{margin:0 0 7px;font-size:30px}.hero p{margin:0;color:#d9eafa}.controls{display:flex;flex-wrap:wrap;gap:10px;align-items:end;background:white;padding:16px;margin:17px 0;border:1px solid #dce7f1;border-radius:12px}.controls label{font-size:11px;font-weight:800;display:grid;gap:6px}.controls input{height:38px;padding:8px;border:1px solid #d4e1ed;border-radius:8px}.btn{border:0;border-radius:8px;padding:12px 16px;background:#0754ad;color:white;cursor:pointer;font-weight:800}.btn.export{background:#158057}.sheet{background:white;border:1px solid #dce7f1;border-radius:12px;overflow:auto;max-height:65vh}table{border-collapse:collapse;width:100%;white-space:nowrap}th{background:#0754ad;color:white;text-align:left;position:sticky;top:0;font-size:10px;padding:12px}td{border-bottom:1px solid #e7eef6;padding:11px;font-size:11px}tr:nth-child(even){background:#f8fbfe}.note{color:#71899d;margin:12px 0}.error{color:#b52b32}</style><style><?= compressionHeaderCss() ?></style></head><body>
<?php compressionHeader(); ?>
<main><section class="hero"><h1>PRODUCTION HISTORY</h1></section>
<?php compressionBackButton(); ?>
<form class="controls" method="get" action="compression_database.php"><input type="hidden" name="page" value="history"><label>FROM DATE<input type="date" name="from" value="<?= h($start) ?>"></label><label>TO DATE<input type="date" name="to" value="<?= h($end) ?>"></label><button class="btn" type="submit">SHOW</button><a class="btn export" href="compression_database.php?page=history&amp;from=<?= h($start) ?>&amp;to=<?= h($end) ?>&amp;export=csv">EXPORT EXCEL (CSV)</a></form>
<?php if($historyError):?><p class="error"><?= h($historyError) ?></p><?php else:?><p class="note"><?= count($records) ?> transactions shown (maximum 500). Export limit: 50,000 transactions.</p><div class="sheet"><table><thead><tr><?php foreach($columns as $c):?><th><?= h((string)$c) ?></th><?php endforeach;?></tr></thead><tbody><?php foreach($records as $r):?><tr><?php foreach($columns as $c):?><td><?= h((string)($r[$c]??'')) ?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><?php endif;?></main><?= compressionClockScript() ?>
</body></html>

<?php } else { ?>
<?php

date_default_timezone_set('Asia/Jakarta');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

define('DATA_FILE', __DIR__ . DIRECTORY_SEPARATOR . 'compression_product_database.json');
$products = compressionProducts();
$dashboardActualFile = __DIR__ . DIRECTORY_SEPARATOR . 'compression_actual_standard.json';
$dashboardShiftFields = ['cavity', 'cycle_time', 'efficiency'];
$dashboardShiftValues = array_fill(0, count($products), [1 => [], 2 => [], 3 => []]);
if (is_file($dashboardActualFile)) {
    $storedActual = json_decode((string)@file_get_contents($dashboardActualFile), true);
    if (is_array($storedActual)) foreach ($products as $i => $product) foreach ([1,2,3] as $shiftNo) foreach ($dashboardShiftFields as $key) {
        $raw = $storedActual[$i]['shifts'][$shiftNo][$key] ?? '';
        $dashboardShiftValues[$i][$shiftNo][$key] = is_scalar($raw) ? trim((string)$raw) : '';
    }
}

$fields = [
    'cavity' => ['label' => 'CAVITY', 'hint' => 'Number of cavities', 'unit' => ''],
    'bom' => ['label' => 'BOM', 'hint' => 'Standard weight / BOM', 'unit' => 'g'],
    'cycle_time' => ['label' => 'CYCLE TIME', 'hint' => 'Process time', 'unit' => 'sec'],
    'efficiency' => ['label' => 'EFFICIENCY', 'hint' => 'Production efficiency', 'unit' => '%'],
];
$blank = array_fill_keys(array_keys($fields), '');
$data = array_fill(0, count($products), $blank);
$notice = '';
$errors = [];

if (is_file(DATA_FILE)) {
    $saved = json_decode((string)@file_get_contents(DATA_FILE), true);
    if (is_array($saved)) {
        foreach ($products as $i => $product) {
            if (!isset($saved[$i]) || !is_array($saved[$i])) continue;
            foreach ($fields as $key => $meta) {
                if (isset($saved[$i][$key]) && is_scalar($saved[$i][$key])) {
                    $data[$i][$key] = (string)$saved[$i][$key];
                }
            }
        }
    }
}


/* Actual Shift dibaca langsung of transaksi KOMPRESI, bukan input manual. */
$shiftActual = array_fill(0, count($products), [1 => 0, 2 => 0, 3 => 0]);
$shiftProductMapped = array_fill(0, count($products), false);
$kompresiDbReady = false;
$kompresiDbError = '';
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$today = $now->format('Y-m-d');
$yesterday = $now->modify('-1 day')->format('Y-m-d');
$tomorrow = $now->modify('+1 day')->format('Y-m-d');

$clockNow = $now->format('H:i:s');
// Hari production dimulai pukul 06:55. Sebelum itu, masih termasuk hari sebelumnya.
$productionDay = $clockNow < '06:55:00' ? $yesterday : $today;
$productionNextDay = (new DateTimeImmutable($productionDay, new DateTimeZone('Asia/Jakarta')))->modify('+1 day')->format('Y-m-d');

// Filter periode: today | weekly | monthly (dihitung per hari production, mulai 06:55).
$period = (string)($_GET['period'] ?? 'today');
if (!in_array($period, ['today', 'weekly', 'monthly'], true)) {
    $period = 'today';
}
$productionDayObj = new DateTimeImmutable($productionDay, new DateTimeZone('Asia/Jakarta'));
if ($period === 'weekly') {
    $rangeStartDay = $productionDayObj->modify('-6 days')->format('Y-m-d');
} elseif ($period === 'monthly') {
    $rangeStartDay = $productionDayObj->modify('first day of this month')->format('Y-m-d');
} else {
    $rangeStartDay = $productionDay;
}
$rangeStart = $rangeStartDay . ' 06:55:00';
$rangeEnd = $productionNextDay . ' 06:55:00';
$rangeText = $rangeStartDay === $productionDay
    ? (new DateTimeImmutable($productionDay))->format('d-m-Y')
    : (new DateTimeImmutable($rangeStartDay))->format('d-m-Y') . ' s.d. ' . (new DateTimeImmutable($productionDay))->format('d-m-Y');

// Tentukan shift of jam selesai: S1 06:55-16:00, S2 16:00-23:30, S3 23:30-06:55.
function compressionShiftOf(string $time): int
{
    if ($time >= '06:55:00' && $time < '16:00:00') return 1;
    if ($time >= '16:00:00' && $time < '23:30:00') return 2;
    return 3;
}

try {
    $pdoKompresi = new PDO(
        'mysql:host=127.0.0.1;dbname=panasonic;charset=utf8mb4',
        'root',
        '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    $minStart = $rangeStart;
    $maxEnd = $rangeEnd;
    $knownProducts = $pdoKompresi->query("SELECT DISTINCT produk FROM kompresi_transaksi")->fetchAll(PDO::FETCH_COLUMN);
    $knownProductNames = [];
    foreach ($knownProducts as $knownName) {
        $knownProductNames[mb_strtolower(trim((string)$knownName))] = true;
    }
    foreach ($products as $i => $item) {
        $shiftProductMapped[$i] = isset($knownProductNames[mb_strtolower(trim($item['name']))]);
    }

    $actualStmt = $pdoKompresi->prepare("
        SELECT produk, qty, selesai_at
        FROM kompresi_transaksi
        WHERE status = 'SELESAI'
          AND selesai_at >= :start_at
          AND selesai_at < :end_at
        ORDER BY selesai_at ASC
    ");
    $actualStmt->execute([
        'start_at' => $minStart,
        'end_at' => $maxEnd
    ]);

    // Hanya nama products yang sama persis yang dijumlahkan. Tidak menebak varian products.
    $productIndex = [];
    foreach ($products as $i => $item) {
        $productIndex[mb_strtolower(trim($item['name']))] = $i;
    }

    foreach ($actualStmt->fetchAll() as $transaction) {
        $key = mb_strtolower(trim((string)$transaction['produk']));
        if (!isset($productIndex[$key])) {
            continue;
        }

        $completedAt = new DateTimeImmutable((string)$transaction['selesai_at'], new DateTimeZone('Asia/Jakarta'));
        $idx = $productIndex[$key];
        $qty = (int)$transaction['qty'];

        $shiftActual[$idx][compressionShiftOf($completedAt->format('H:i:s'))] += $qty;
    }

    $kompresiDbReady = true;
} catch (Throwable $dbError) {
    $kompresiDbError = 'Production data unavailable. Check the MySQL connection and kompresi_transaksi table.';
    error_log('Compression Database actual shift: ' . $dbError->getMessage());
}


$total = count($products);
$complete = 0;
foreach ($data as $row) {
    if (trim($row['cavity']) !== '' && trim($row['bom']) !== '' && trim($row['cycle_time']) !== '' && trim($row['efficiency']) !== '') $complete++;
}
$pending = $total - $complete;
function esc(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Compression Database | Panasonic</title><style>
:root{
 --blue:#0754ad;--blue2:#0b66c2;--navy:#102e4d;--ink:#1b3b59;
 --muted:#7c91a7;--line:#dfe9f2;--pale:#f3f8fd;--green:#16835b;
 --amber:#b47a25;--shadow:0 12px 34px rgba(23,62,99,.07)
}
*{box-sizing:border-box}
body{margin:0;background:#f2f7fc;color:var(--ink);font-family:"Segoe UI",Arial,sans-serif;font-size:13px}
.topbar{height:72px;background:#fff;bo
/* ===== VISUAL REFRESH: CONTENT ONLY (shared header intentionally untouched) ===== */
:root{
 --ui-bg:#eef3f8;--ui-surface:#ffffff;--ui-ink:#17324d;--ui-muted:#637b91;
 --ui-line:#d5e0ea;--ui-blue:#0754ad;--ui-blue-dark:#10385f;
 --ui-shadow:0 10px 28px rgba(25,55,85,.08);
}
body{background:var(--ui-bg)!important;color:var(--ui-ink)!important;font-size:15px!important}
main,.wrap{max-width:1840px!important;padding-left:clamp(16px,3vw,48px)!important;padding-right:clamp(16px,3vw,48px)!important}
.hero{border-radius:20px!important;padding:clamp(25px,3.2vw,42px)!important;box-shadow:var(--ui-shadow)!important;margin-bottom:22px!important}
.hero h1{font-size:clamp(29px,3vw,42px)!important;line-height:1.15!important;letter-spacing:-.5px!important}
.hero p{font-size:15px!important;line-height:1.65!important;max-width:900px}
.stats{gap:16px!important;margin:20px 0!important}
.stat,.card,.panel,.sheet,.controls,.toolbar,.shift-toolbar,.table-card,.section-card{
 background:var(--ui-surface)!important;border:1px solid var(--ui-line)!important;
 border-radius:16px!important;box-shadow:var(--ui-shadow)!important
}
.stat{padding:18px!important;min-height:100px!important}
.stat-label{font-size:11px!important;letter-spacing:.8px!important}
.stat-value{font-size:27px!important;font-weight:850!important}
.stat-note{font-size:12px!important}
.toolbar,.controls,.shift-toolbar{padding:16px 18px!important;gap:14px!important;margin:18px 0!important}
input,select,textarea{font:inherit!important;min-height:44px!important;border:1px solid #cbd9e6!important;border-radius:9px!important;padding:10px 12px!important;background:#fff!important;color:var(--ui-ink)!important}
input:focus,select:focus,textarea:focus{outline:3px solid rgba(7,84,173,.13)!important;border-color:var(--ui-blue)!important}
button,.btn,.history-btn,.period-btn,.save-btn{min-height:42px!important;border-radius:9px!important;font-size:13px!important;font-weight:800!important;transition:filter .15s,transform .15s}
button:hover,.btn:hover,.history-btn:hover,.period-btn:hover{filter:brightness(1.05);transform:translateY(-1px)}
.table-scroll,.table-wrap,.sheet{width:100%!important;overflow:auto!important;border-radius:14px!important;border:1px solid var(--ui-line)!important;background:#fff!important;box-shadow:var(--ui-shadow)!important}
table{border-collapse:separate!important;border-spacing:0!important;width:100%;min-width:1200px;white-space:nowrap}
thead th,th{font-size:12px!important;font-weight:850!important;letter-spacing:.35px!important;padding:15px 14px!important;line-height:1.35!important;background:#e8f0f8!important;color:#193d60!important;border-bottom:2px solid #cbd9e7!important}
td{font-size:14px!important;padding:13px 14px!important;line-height:1.45!important;color:#243e56!important;border-bottom:1px solid #e5edf4!important}
tbody tr:nth-child(even){background:#f7fafd!important}
tbody tr:hover{background:#edf5fd!important}
.data-input,td input{width:100%!important;min-width:126px!important;min-height:46px!important;font-size:15px!important;font-weight:650!important;text-align:center!important}
.prod-name,.product-name{font-size:15px!important;font-weight:800!important}
.prod-code{font-size:12px!important;letter-spacing:.35px!important}
.status,.badge,.new-badge{font-size:11px!important;padding:6px 9px!important;border-radius:7px!important}
.notice{border-radius:12px!important;padding:14px 17px!important;font-size:14px!important}
.table-foot,.note,.period-note,.footer{font-size:12px!important}
.savebar{padding:14px clamp(16px,3vw,48px)!important;box-shadow:0 -8px 25px rgba(25,55,85,.08)!important}
.save-info strong{font-size:14px!important}.save-info span{font-size:12px!important}
@media(max-width:760px){
 main,.wrap{padding-left:12px!important;padding-right:12px!important}
 .hero{padding:23px 19px!important}
 .stats{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:9px!important}
 .stat{padding:12px!important;min-height:84px!important}
 .stat-value{font-size:23px!important}
 .toolbar,.controls,.shift-toolbar{align-items:stretch!important}
 .table-scroll,.table-wrap,.sheet{max-height:65vh!important}
 table{min-width:1150px!important}
 th{font-size:12px!important;padding:13px 12px!important}
 td{font-size:14px!important;padding:12px!important}
 .data-input,td input{min-width:130px!important}
}
@media(max-width:420px){.stats{grid-template-columns:1fr!important}}
rder-bottom:1px solid var(--line);display:flex;align-items:center;padding:0 clamp(16px,3vw,44px);gap:22px}
.brand{font-size:25px;line-height:1;font-weight:900;letter-spacing:-1.3px;color:#0750b3}
.brand small{display:block;margin-top:6px;font-size:8px;letter-spacing:.6px;color:#8195aa;font-weight:700}
.top-sep{height:32px;width:1px;background:var(--line)}
.top-title{font-size:13px;font-weight:800;color:#2a4967}
.top-right{margin-left:auto;display:flex;align-items:center;gap:15px}
.live{display:flex;align-items:center;gap:8px;padding:8px 12px;border:1px solid var(--line);border-radius:20px;font-size:9px;font-weight:800;letter-spacing:1px;color:#6f8499}
.live i{width:7px;height:7px;border-radius:50%;background:#22a4dc;box-shadow:0 0 0 4px #e7f4fc}
.clock{font-size:12px;font-weight:800;color:#284965;font-variant-numeric:tabular-nums}
.wrap{max-width:1750px;margin:auto;padding:25px clamp(13px,2.5vw,36px) 100px}
.hero{position:relative;overflow:hidden;padding:29px 34px;border-radius:19px;color:white;background:linear-gradient(112deg,#0759aa,#123e69 65%,#0c2b4c);box-shadow:0 17px 35px rgba(7,70,130,.15)}
.hero:before{content:"";position:absolute;inset:0;background-image:linear-gradient(120deg,transparent 0 48%,rgba(255,255,255,.04) 48.2%,transparent 48.5%),linear-gradient(rgba(255,255,255,.055) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.055) 1px,transparent 1px);background-size:100% 100%,38px 38px,38px 38px;pointer-events:none}
.hero:after{content:"";position:absolute;width:290px;height:290px;border:1px solid #ffffff25;border-radius:50%;right:7%;top:-190px;box-shadow:0 0 0 22px #ffffff08,0 0 0 44px #ffffff06}
.hero-content{position:relative;z-index:1}
.eyebrow{display:flex;align-items:center;gap:10px;color:#c4e2ff;font-size:9px;font-weight:900;letter-spacing:2px}
.eyebrow:before{content:"";width:23px;height:3px;background:#8bd64a;border-radius:4px}
.hero h1{margin:14px 0 9px;font-size:clamp(27px,3vw,39px);line-height:1.08;letter-spacing:-1.3px}
.hero p{max-width:790px;margin:0;color:#dcecff;font-size:12px;line-height:1.7}
.hero-hint{margin-top:17px;color:#b9d9f6;font-size:9px;font-weight:850;letter-spacing:1.1px}
.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;margin:17px 0 23px}
.stat{display:flex;align-items:center;gap:13px;background:white;border:1px solid var(--line);border-radius:12px;padding:13px 16px;min-height:76px;box-shadow:0 4px 16px #153e6507}
.stat-icon{width:37px;height:37px;display:grid;place-items:center;border-radius:10px;background:#edf5ff;color:var(--blue);font-size:17px;font-weight:900}
.stat-icon.green{background:#eaf7f0;color:var(--green)}.stat-icon.amber{background:#fff6e8;color:var(--amber)}
.stat-label{font-size:8px;color:#8799aa;font-weight:900;letter-spacing:1px}
.stat-value{margin-top:4px;font-size:22px;line-height:1;font-weight:850;color:#183d60;font-variant-numeric:tabular-nums}
.stat-note{margin-top:4px;color:#98a8b7;font-size:9px}
.toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:22px 0 12px}
.title h2{margin:0;font-size:19px;letter-spacing:-.4px}
.title p{margin:5px 0 0;color:#8295a8;font-size:10px}
.tools{display:flex;align-items:center;gap:9px}
.search{position:relative;width:min(380px,36vw)}
.search:before{content:"⌕";position:absolute;left:13px;top:6px;color:#7d94aa;font-size:21px}
.search input{width:100%;height:39px;border:1px solid #dbe6f0;border-radius:9px;background:white;padding:0 12px 0 38px;outline:none;color:var(--ink);font-size:11px}
.search input:focus{border-color:#7db2e4;box-shadow:0 0 0 3px #0754ad12}
.filter{height:39px;border:1px solid #dbe6f0;border-radius:9px;background:white;padding:0 10px;color:#58718a;font-size:10px;outline:none}

.shift-toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:14px 0;padding:13px 16px;background:#fff;border:1px solid var(--line);border-radius:12px}
.shift-live strong{display:block;color:#0754ad;font-size:11px;letter-spacing:.5px}
.shift-live span{display:block;margin-top:4px;color:#36536e;font-size:10px;font-weight:750}
.shift-live small{display:block;margin-top:4px;color:#8a9bab;font-size:9px}
.history-actions{display:flex;gap:8px;flex-wrap:wrap}
.history-btn{display:inline-flex;align-items:center;justify-content:center;min-height:36px;padding:0 13px;border:1px solid #d7e5f2;border-radius:8px;background:#f3f8fd;color:#0754ad;font-size:9px;font-weight:900;letter-spacing:.4px}
.history-btn:hover{background:#e8f2fc}
.history-btn.excel{background:#eaf7f0;border-color:#ccebdc;color:#16704e}
@media(max-width:760px){.shift-toolbar{align-items:stretch;flex-direction:column}.history-actions{width:100%}.history-btn{flex:1}}
.table-card{overflow:hidden;border:1px solid #dce7f1;border-radius:14px;background:#fff;box-shadow:var(--shadow)}
.table-scroll{overflow:auto;max-height:calc(100vh - 360px);min-height:400px}
table{width:100%;min-width:1580px;border-collapse:separate;border-spacing:0}
thead th{position:sticky;top:0;z-index:3;padding:13px 10px;background:#0754ad;color:#fff;text-align:left;font-size:8px;letter-spacing:.65px;font-weight:900;white-space:nowrap}
thead th:first-child{padding-left:17px}
tbody td{padding:8px 9px;border-bottom:1px solid #edf1f5;vertical-align:middle;background:#fff}
tbody tr:nth-child(even) td{background:#f9fbfe}
tbody tr:hover td{background:#eff6fd}
tbody tr:last-child td{border-bottom:0}
.no{width:45px;padding-left:17px!important;color:#9babb9;font-size:9px;font-weight:700}
.prod{min-width:190px}
.prod-name{display:block;color:#193d5e;font-size:10px;font-weight:800;white-space:nowrap}
.prod-code{display:block;margin-top:4px;color:#8094a7;font-family:Consolas,monospace;font-size:9px;white-space:nowrap}
.data-input{width:100%;min-width:88px;height:34px;border:1px solid #dce7f1;border-radius:7px;background:#fff;padding:0 9px;color:#1b4264;font-size:11px;font-weight:700;outline:none;font-variant-numeric:tabular-nums}
.data-input:focus{border-color:#70aee3;box-shadow:0 0 0 2px #0754ad12;background:#fbfdff}
.actual-value{min-width:90px;padding:9px 8px;border:1px solid #e0eaf3;border-radius:7px;background:#f5f9fd;color:#17466f;font-size:10px;font-weight:850;font-variant-numeric:tabular-nums;white-space:nowrap}
.data-input::placeholder{color:#b0bdc9;font-size:9px;font-weight:500}
.status{display:inline-flex;align-items:center;gap:6px;font-size:8px;font-weight:900;white-space:nowrap}
.status:before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
.status.done{color:#16835b}.status.wait{color:#b17a2b}
.unit{margin-top:3px;color:#9aabba;font-size:8px}
.notice{margin:0 0 12px;padding:10px 13px;border-radius:8px;font-size:11px;font-weight:700}
.notice.ok{background:#eaf7f0;border:1px solid #cdebdc;color:#176c4d}
.notice.bad{background:#fff0f0;border:1px solid #f1d0d0;color:#a13e3e}
.errors{margin:0;padding-left:17px}
.empty{display:none;padding:30px;text-align:center;color:#8295a8;font-size:11px}
.table-foot{display:flex;justify-content:space-between;align-items:center;padding:10px 15px;border-top:1px solid #eaf0f5;background:#fbfdff;color:#8a9bab;font-size:9px}
.savebar{position:fixed;z-index:10;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:space-between;gap:15px;padding:12px clamp(15px,3vw,44px);background:rgba(255,255,255,.96);border-top:1px solid #dce7f1;box-shadow:0 -8px 25px rgba(24,61,96,.07);backdrop-filter:blur(12px)}
.save-info strong{display:block;color:#244765;font-size:11px}.save-info span{display:block;margin-top:3px;color:#8b9eaf;font-size:9px}
.save-btn{height:41px;padding:0 22px;border:0;border-radius:8px;background:#0754ad;color:white;font-size:10px;font-weight:900;letter-spacing:.6px;cursor:pointer;box-shadow:0 5px 13px #0754ad2a}
.save-btn:hover{background:#06458f;transform:translateY(-1px)}
.save-btn:disabled{opacity:.55;cursor:wait;transform:none}
.footer{margin:15px 0 0;text-align:center;color:#9aabba;font-size:8px;letter-spacing:.6px}
@media(max-width:760px){
 .topbar{height:63px;padding:8px 13px;gap:12px}.brand{font-size:21px}.top-sep,.top-title{display:none}.live{font-size:8px;padding:7px 9px}
 .wrap{padding:14px 10px 92px}.hero{padding:23px 19px;border-radius:14px}.hero h1{font-size:28px}
 .stats{gap:7px}.stat{padding:9px;gap:7px;min-height:68px}.stat-icon{width:29px;height:29px;flex-basis:29px;font-size:13px}.stat-value{font-size:18px}.stat-label{font-size:7px;letter-spacing:.3px}.stat-note{font-size:8px}
 .toolbar{align-items:stretch;flex-direction:column}.tools{width:100%}.search{width:100%;flex:1}.filter{max-width:125px}
 .table-scroll{max-height:calc(100vh - 340px)}.savebar{padding:10px 12px}.save-btn{padding:0 15px}
}
@media(max-width:420px){.stats{grid-template-columns:1fr}.stat{min-height:58px}.live{display:none}}
</style>
<style>
.wrap{padding-bottom:36px}.hero{padding:32px 36px}.table-scroll{max-height:calc(100vh - 310px)}
table{min-width:1250px}.metric{font-size:11px;font-weight:850;color:#1b4669;font-variant-numeric:tabular-nums}.metric-empty{color:#a4b4c4;font-weight:500}.actual-value{display:inline-block;min-width:90px;text-align:center}.actual-value.unmapped{background:#fff8eb;border-color:#f3e3c4;color:#a17b42;font-size:8px}.shift-active{background:#e8f4ff;color:#0754ad;padding:4px 9px;border-radius:6px;font-weight:900}
.period-filters{display:flex;flex-direction:column;gap:8px}
.period-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.period-btn{display:inline-flex;align-items:center;justify-content:center;border:1px solid #d9e6f2;padding:12px 20px;border-radius:9px;background:#fff;color:#193b5c;font-size:13px;font-weight:750;text-decoration:none;cursor:pointer}
.period-btn:hover{background:#f4f9ff}
.period-btn.active{background:#0755b5;color:#fff;border-color:#0755b5}
.period-note{color:#8a9bab;font-size:9px}
@media(max-width:760px){.period-btn{flex:1;padding:11px 10px}}.hero-hint{letter-spacing:.7px}.table-scroll{min-height:360px}

<?= compressionHeaderCss() ?>

/* PRODUCT OVERVIEW: master metrics preserved alongside 3 actual shift groups */
.overview-shifts{min-width:990px!important;width:100%!important;table-layout:fixed}
.overview-shifts th,.overview-shifts td{text-align:center!important}
.overview-shifts .group-head th{background:#dceaf8!important;color:#083f72!important;font-size:10px!important;border-bottom:1px solid #c4d8ea!important;padding:10px 3px!important}
.overview-shifts .metric-head th{background:#edf4fb!important;color:#285780!important;font-size:9px!important;letter-spacing:0!important;padding:9px 2px!important}
.overview-shifts .master-group{background:#0754ad!important;color:#fff!important}
.overview-shifts .metric-head th.master-col{background:#0754ad!important;color:#fff!important}
.overview-shifts .master-metric{display:inline-block;min-width:0;color:#1b4669;font-weight:800;font-size:10px;font-variant-numeric:tabular-nums}
.overview-shifts .master-metric.missing{color:#9fb0c0;font-weight:500}
.overview-shifts th:first-child{width:44px}.overview-shifts th:nth-child(2){width:170px}
.overview-shifts .no,.overview-shifts .prod{text-align:left!important}
.overview-value{display:inline-flex;justify-content:center;align-items:center;width:100%;max-width:72px;min-width:0;min-height:28px;padding:4px 3px;background:#fff8ed;border:1px solid #f3dcb8;border-radius:6px;color:#a5763f;font-weight:800;font-size:10px;white-space:nowrap}
.overview-value.missing{color:#ae885d}
.overview-shifts tbody tr:nth-child(even) td{background:#f4f9fe!important}
/* Compact dashboard: 4 master metrics + 9 actual metrics visible at desktop widths */
.overview-shifts tbody td{padding:7px 2px!important;font-size:10px!important;overflow:hidden;text-overflow:ellipsis}
.overview-shifts .no{padding-left:7px!important;font-size:10px!important}
.overview-shifts .prod{padding-left:5px!important}
.overview-shifts .prod-name{font-size:10px!important;overflow:hidden;text-overflow:ellipsis}
.overview-shifts .prod-code{font-size:8px!important}
@media(max-width:1100px){.overview-shifts{min-width:990px!important}}
</style></head><body>
<?php compressionHeader(); ?>
<main class="wrap">
<section class="hero"><div class="hero-content"><div class="eyebrow">PRODUCTION DATA / LIVE OVERVIEW</div><h1>COMPRESSION DATABASE</h1><div class="hero-hint"><?= (int)$total ?> PRODUCTS · LIVE ACTUAL · READ ONLY</div></div></section>
<?php compressionBackButton(); ?>
<section class="stats"><div class="stat"><div class="stat-icon">▦</div><div><div class="stat-label">TOTAL PRODUCT</div><div class="stat-value"><?= $total ?></div></div></div><div class="stat"><div class="stat-icon green">✓</div><div><div class="stat-label">STANDARD COMPLETE</div><div class="stat-value"><?= $complete ?></div></div></div><div class="stat"><div class="stat-icon amber">◷</div><div><div class="stat-label">NEED SETUP</div><div class="stat-value"><?= $pending ?></div></div></div></section>
<?php if (!$kompresiDbReady): ?><div class="notice bad"><?= esc($kompresiDbError) ?></div><?php endif; ?>
<div class="shift-toolbar"><div class="period-filters"><div class="period-row"><a class="period-btn<?= $period === 'today' ? ' active' : '' ?>" href="compression_database.php?page=dashboard&amp;period=today">TODAY</a><a class="period-btn<?= $period === 'weekly' ? ' active' : '' ?>" href="compression_database.php?page=dashboard&amp;period=weekly">WEEKLY</a><a class="period-btn<?= $period === 'monthly' ? ' active' : '' ?>" href="compression_database.php?page=dashboard&amp;period=monthly">MONTHLY</a></div><small class="period-note">Production period: <?= esc($rangeText) ?></small></div><div class="history-actions"><a class="history-btn" href="compression_database.php?page=history">HISTORY</a><a class="history-btn excel" href="compression_database.php?page=history&amp;export=csv">EXPORT EXCEL</a><a class="history-btn" href="compression_database.php?page=master">⚙ MASTER STANDARD</a><a class="history-btn" href="compression_database.php?page=actual">▣ ACTUAL PRODUCT STANDARD</a></div></div>
<div class="toolbar"><div class="title"><h2>Product Overview</h2></div><div class="tools"><div class="search"><input id="searchBox" type="search" placeholder="Search product name or code..." aria-label="Search products"></div><select class="filter" id="statusFilter"><option value="all">All products</option><option value="complete">Complete standards</option><option value="pending">Incomplete</option></select></div></div>
<section class="table-card"><div class="table-scroll"><table id="masterTable" class="overview-shifts"><thead><tr class="group-head"><th rowspan="2">NO.</th><th rowspan="2">PRODUCT / CODE</th><th colspan="4" class="master-group">MASTER STANDARD</th><th colspan="3">ACTUAL SHIFT 1</th><th colspan="3">ACTUAL SHIFT 2</th><th colspan="3">ACTUAL SHIFT 3</th></tr><tr class="metric-head"><th class="master-col">CAVITY</th><th class="master-col">BOM</th><th class="master-col">CYCLE TIME</th><th class="master-col">EFFICIENCY</th><?php for ($s=1;$s<=3;$s++): ?><th>CAVITY</th><th>CYCLE TIME</th><th>EFFICIENCY</th><?php endfor; ?></tr></thead><tbody id="masterBody">
<?php foreach ($products as $i => $product): $row = $data[$i]; $isComplete = trim($row['cavity']) !== '' && trim($row['bom']) !== '' && trim($row['cycle_time']) !== '' && trim($row['efficiency']) !== ''; $searchText = strtolower($product['name'].' '.$product['code']); ?>
<tr class="product-row" data-search="<?= esc($searchText) ?>" data-status="<?= $isComplete ? 'complete' : 'pending' ?>"><td class="no"><?= str_pad((string)($i+1),3,'0',STR_PAD_LEFT) ?></td><td class="prod"><span class="prod-name"><?= esc($product['name']) ?></span><span class="prod-code"><?= esc($product['code']) ?></span><?php if ($i >= compressionBaseCount()): ?><span class="new-badge">NEW</span><?php endif; ?></td>
<?php foreach (['cavity', 'bom', 'cycle_time', 'efficiency'] as $masterKey): $masterValue = trim((string)($row[$masterKey] ?? '')); ?>
<td><span class="master-metric <?= $masterValue === '' ? 'missing' : '' ?>"><?= $masterValue === '' ? '—' : esc($masterValue) . ($masterKey === 'efficiency' ? '%' : '') ?></span></td>
<?php endforeach; ?>
<?php foreach ([1,2,3] as $shiftNo): foreach ($dashboardShiftFields as $key): $value = $dashboardShiftValues[$i][$shiftNo][$key] ?? ''; ?>
<td><span class="overview-value <?= $value === '' ? 'missing' : '' ?>"><?= $value === '' ? '—' : esc($value) . ($key === 'efficiency' ? '%' : '') ?></span></td>
<?php endforeach; endforeach; ?></tr>
<?php endforeach; ?></tbody></table></div><div class="empty" id="emptyState">No matching products.</div><div class="table-foot"><span id="countLabel"><?= (int)$total ?> products</span><span>COMPRESSION DATABASE · LOCAL LAN</span></div></section><div class="footer">PANASONIC · SMART PRODUCTION NODE · OFFLINE</div></main>
<script>
(function(){const rows=[...document.querySelectorAll('.product-row')],search=document.getElementById('searchBox'),filter=document.getElementById('statusFilter'),count=document.getElementById('countLabel'),empty=document.getElementById('emptyState');function apply(){const q=search.value.toLowerCase().trim();let visible=0;rows.forEach(r=>{const show=r.dataset.search.includes(q)&&(filter.value==='all'||r.dataset.status===filter.value);r.style.display=show?'':'none';if(show)visible++;});count.textContent=visible+' of '+rows.length+' products';empty.style.display=visible?'none':'block';}search.addEventListener('input',apply);filter.addEventListener('change',apply);apply();let dirty=false;document.addEventListener('input',e=>{if(e.target.matches('input:not([type=search])'))dirty=true;});})();
</script><?= compressionClockScript() ?>
</body></html>
<?php } ?>