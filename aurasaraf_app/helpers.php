<?php
declare(strict_types=1);

// Fungsi PHP 8 untuk hosting yang masih PHP 7 — tiada kesan di PHP 8.
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $h, string $n): bool { return $n === '' || strncmp($h, $n, strlen($n)) === 0; }
    function str_ends_with(string $h, string $n): bool { return $n === '' || substr($h, -strlen($n)) === $n; }
    function str_contains(string $h, string $n): bool { return $n === '' || strpos($h, $n) !== false; }
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function money($n): string { return 'RM' . number_format((float)$n, 2); }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
/**
 * IP sebenar pelanggan.
 *
 * Di belakang Cloudflare Tunnel, cloudflared menyambung ke Apache dari localhost,
 * jadi REMOTE_ADDR sentiasa 127.0.0.1 untuk SEMUA pelawat — had kadar per-IP dalam
 * admin_login() dan checkout.php akan jadi global, dan seorang penyerang boleh
 * mengunci semua orang lain. Cloudflare menghantar IP asal dalam CF-Connecting-IP.
 *
 * Header itu hanya dipercayai apabila sambungan datang dari loopback, iaitu tempat
 * cloudflared berada. Tanpa syarat itu sesiapa yang capai Apache terus boleh
 * memalsukan header dan memintas had kadar sepenuhnya.
 */
function client_ip(): string
{
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

    if ($remote === '127.0.0.1' || $remote === '::1') {
        $cf = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) {
            return substr($cf, 0, 45);
        }
    }

    return substr($remote, 0, 45);
}

function url(string $path = ''): string
{
    global $CONFIG;
    return rtrim((string)$CONFIG['base_url'], '/') . '/' . ltrim($path, '/');
}
// URL fail statik (CSS/JS/gambar) dengan ?v=<masa ubah fail>, supaya cache pelayar/server
// dibatalkan secara automatik setiap kali fail baharu dimuat naik.
function asset(string $path): string
{
    $file = PUBLIC_PATH . '/' . ltrim($path, '/');
    $v = is_file($file) ? (string)filemtime($file) : '1';
    return url($path) . '?v=' . $v;
}
function redirect(string $path): never
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void
{
    $t = (string)($_POST['_csrf'] ?? '');
    if ($t === '' || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(419);
        exit('Sesi tamat atau token tidak sah. Sila kembali dan cuba semula.');
    }
}

/* ---------- Flash ---------- */
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

/* ---------- Tetapan (jadual settings) ---------- */
function settings_all(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = db()->query('SELECT skey, svalue FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $cache;
}
function setting(string $key, $default = '') { $s = settings_all(); return ($s[$key] ?? '') !== '' ? $s[$key] : $default; }
function setting_set(string $key, string $value): void
{
    db()->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')
        ->execute([$key, $value]);
}

/* ---------- Telefon / WhatsApp ---------- */
function norm_phone(string $p): string
{
    $d = preg_replace('/\D+/', '', $p);
    if (str_starts_with($d, '0')) $d = '6' . $d;       // 018... -> 6018...
    elseif (str_starts_with($d, '1')) $d = '60' . $d;  // 18...  -> 6018...
    return $d;
}
function wa_link(string $phone, string $text = ''): string
{
    return 'https://wa.me/' . norm_phone($phone) . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

/* ---------- Negeri & penghantaran ---------- */
function states(): array
{
    return [
        'Johor' => 'SM', 'Kedah' => 'SM', 'Kelantan' => 'SM', 'Melaka' => 'SM', 'Negeri Sembilan' => 'SM',
        'Pahang' => 'SM', 'Perak' => 'SM', 'Perlis' => 'SM', 'Pulau Pinang' => 'SM', 'Selangor' => 'SM',
        'Terengganu' => 'SM', 'W.P. Kuala Lumpur' => 'SM', 'W.P. Putrajaya' => 'SM',
        'Sabah' => 'SS', 'Sarawak' => 'SS', 'W.P. Labuan' => 'SS',
    ];
}
function shipping_fee(string $region, float $subtotal): float
{
    $freeMin = (float)setting('free_min', 0);
    if ($freeMin > 0 && $subtotal >= $freeMin) return 0.0;
    return (float)setting($region === 'SS' ? 'ship_ss' : 'ship_sm', $region === 'SS' ? 12 : 8);
}
/** Alamat pengirim (Tetapan → Penghantaran, dikongsi SPX & J&T) cukup untuk tempahan kurier. */
function ship_sender_ready(): bool
{
    return setting('spx_sender_name') !== '' && setting('spx_sender_phone') !== ''
        && setting('spx_sender_address') !== '' && preg_match('/^\d{5}$/', (string)setting('spx_sender_postcode')) === 1;
}

/**
 * Pos percuma bila jumlah ≥ free_min (RM) ATAU bilangan botol ≥ free_qty
 * (Tetapan → Penghantaran; 0 = tiada). $qty = jumlah unit semua produk.
 */
function ship_free(float $subtotal, int $qty): bool
{
    $freeMin = (float)setting('free_min', 0);
    $freeQty = (int)setting('free_qty', 0);
    return ($freeMin > 0 && $subtotal >= $freeMin) || ($freeQty > 0 && $qty >= $freeQty);
}

/** Ayat tawaran pos percuma untuk pembeli, cth. "3 botol atau RM100.00 ke atas"; '' bila tiada. */
function ship_free_text(): string
{
    $bah = [];
    if (($q = (int)setting('free_qty', 0)) > 0) $bah[] = $q . ' botol';
    if (($m = (float)setting('free_min', 0)) > 0) $bah[] = money($m);
    return $bah ? implode(' atau ', $bah) . ' ke atas' : '';
}

/**
 * Kurier utama untuk kadar pos di checkout: 'spx' | 'jnt', atau '' (kadar tetap)
 * bila tidak dipilih atau kurier itu belum diset sepenuhnya.
 */
function rate_courier(): string
{
    $c = (string)setting('rate_courier');
    if ($c === 'spx' && spx_ready()) return 'spx';
    if ($c === 'jnt' && jnt_ready()) return 'jnt';
    return '';
}

/** Cache anggaran kos pos (12 jam) ikut kurier + poskod + berat dibundar ke 100g. */
function quote_cache_get(string $courier, string $postcode, int $grams): ?float
{
    $st = db()->prepare('SELECT fee FROM shipping_quotes WHERE courier = ? AND postcode = ? AND grams = ? AND created_at > (NOW() - INTERVAL 12 HOUR)');
    $st->execute([$courier, $postcode, $grams]);
    $hit = $st->fetchColumn();
    return $hit === false ? null : (float)$hit;
}
function quote_cache_put(string $courier, string $postcode, int $grams, float $fee): float
{
    $fee = round($fee, 2);
    db()->prepare('REPLACE INTO shipping_quotes (courier, postcode, grams, fee, created_at) VALUES (?, ?, ?, ?, NOW())')
        ->execute([$courier, $postcode, $grams, $fee]);
    return $fee;
}

/**
 * Kos pos untuk pesanan: [RM, sumber] dengan sumber 'free' | 'spx' | 'jnt' | 'flat'.
 * Pos percuma (free_min atau free_qty, lihat ship_free()) didahulukan. Bila kurier utama dipilih, anggaran kurier
 * itu + markup kedai digunakan; jika kurier gagal atau tidak menjawab, kadar
 * tetap SM/SS diguna supaya checkout tidak pernah tersekat kerana kurier.
 * Dipanggil oleh checkout.php (yang dicaj) dan shipping-quote.php (yang
 * dipapar) — kedua-duanya mesti melalui fungsi ini supaya angkanya sama.
 */
function shipping_calc(string $state, string $postcode, string $city, float $subtotal, int $grams, int $qty = 0): array
{
    $region  = states()[$state] ?? 'SM';
    if (ship_free($subtotal, $qty)) return [0.0, 'free'];
    $c = rate_courier();
    if ($c !== '') {
        $q = $c === 'spx' ? spx_quote($postcode, $state, $city, $grams, $subtotal) : jnt_quote($postcode, $state, $city, $grams, $subtotal);
        if ($q !== null) return [round($q + max(0, (float)setting('rate_markup', 0)), 2), $c];
    }
    return [shipping_fee($region, $subtotal), 'flat'];
}

/* ---------- Media sosial ---------- */
/**
 * Akaun media sosial: kunci tetapan => [nama paparan, hos yang dibenarkan].
 * Hos disemak semasa simpan supaya pautan footer hanya menuju ke platform itu.
 */
function socials(): array
{
    return [
        'social_facebook'  => ['Facebook',  ['facebook.com', 'fb.com', 'fb.me']],
        'social_instagram' => ['Instagram', ['instagram.com']],
        'social_tiktok'    => ['TikTok',    ['tiktok.com']],
        'social_threads'   => ['Threads',   ['threads.net', 'threads.com']],
    ];
}

/** True jika $url ialah pautan https ke salah satu hos (atau subdomainnya). */
function social_url_ok(string $url, array $hosts): bool
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
    if (strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') return false;
    $h = strtolower((string)parse_url($url, PHP_URL_HOST));
    foreach ($hosts as $ok) if ($h === $ok || str_ends_with($h, '.' . $ok)) return true;
    return false;
}

/** Pautan media sosial yang diisi: [[nama, url], ...]. */
function social_links(): array
{
    $out = [];
    foreach (socials() as $k => [$label]) {
        $u = trim((string)setting($k));
        if ($u !== '') $out[] = [$label, $u];
    }
    return $out;
}

/* ---------- Kurier & penjejakan ---------- */
/**
 * Senarai kurier: kunci => [nama paparan, laman jejak, templat pautan terus].
 * Templat kosong bermakna laman kurier itu guna borang — nombor tidak boleh
 * dihantar melalui URL, jadi pelanggan kena tampal sendiri.
 * Tambah kurier baharu di sini sahaja; semua tempat lain ikut senarai ini.
 */
function couriers(): array
{
    return [
        'poslaju'  => ['Pos Laju / Pos Malaysia', 'https://tracking.pos.com.my/tracking/',            ''],
        'jnt'      => ['J&T Express',             'https://www.jtexpress.my/tracking',                ''],
        'ninjavan' => ['Ninja Van',               'https://www.ninjavan.co/en-my/tracking',           'https://www.ninjavan.co/en-my/tracking?id={no}'],
        'citylink' => ['City-Link Express',       'https://www.citylinkexpress.com/tracking-result/', ''],
        'dhl'      => ['DHL eCommerce',           'https://ecommerceportal.dhl.com/track/',           ''],
        'spx'      => ['Shopee Express (SPX)',    'https://spx.com.my/',                              'https://spx.com.my/track?{no}'],
        'skynet'   => ['Skynet',                  'https://www.skynet.com.my/',                       ''],
        'gdex'     => ['GDEX',                    'https://www.gdexpress.com/',                       ''],
    ];
}
/** Nama kurier untuk paparan. Nilai teks bebas lama dipulangkan seadanya. */
function courier_label(string $courier): string { return couriers()[$courier][0] ?? $courier; }

/** Pautan jejak untuk kurier. Pulang '' jika kurier tidak dikenali. */
function tracking_url(string $courier, string $trackingNo): string
{
    $c = couriers()[$courier] ?? null;
    if (!$c) return '';
    if ($c[2] !== '' && $trackingNo !== '') return str_replace('{no}', rawurlencode($trackingNo), $c[2]);
    return $c[1];
}
/** True jika pautan terus ke keputusan; false jika hanya laman borang. */
function tracking_is_direct(string $courier): bool { return (couriers()[$courier][2] ?? '') !== ''; }

/**
 * Tentukan nilai `orders.courier` daripada input borang.
 *
 * $selected ialah kunci daripada couriers(), atau 'lain' untuk membuka nama
 * bebas dalam $other. Kunci yang tidak dikenali dibuang menjadi '' — tanpa itu
 * sesiapa yang ubah <option> boleh menyimpan teks sampah sebagai nama kurier,
 * dan tracking_url() kemudiannya tidak akan jumpa padanan.
 */
function courier_resolve(string $selected, string $other = ''): string
{
    if ($selected === 'lain')         return mb_substr(trim($other), 0, 60);
    if (isset(couriers()[$selected])) return $selected;
    return '';
}

/* ---------- Kod bar (Code 128B) ---------- */
/**
 * Jana kod bar Code 128 subset B sebagai SVG inline.
 *
 * Ditulis tangan kerana projek ini tiada composer/pustaka luar, dan label
 * penghantaran mesti boleh dicetak walaupun mesin kedai tiada internet —
 * perkhidmatan penjana kod bar dalam talian juga bermakna nombor pesanan
 * pelanggan dihantar keluar, yang tidak perlu.
 *
 * Subset B meliputi ASCII 32–126, cukup untuk nombor pesanan (AS250928ABCD)
 * dan nombor tracking kurier. Aksara di luar julat itu ditolak — pemanggil
 * mesti menganggap '' sebagai "tidak boleh dijadikan kod bar".
 *
 * PENTING: kod bar ini HANYA mengekod teks yang diberi. Ia bukan consignment
 * note rasmi kurier; nombor tracking sebenar tetap datang daripada kurier.
 */
function barcode128_svg(string $data, float $heightMm = 13.0, float $moduleMm = 0.33): string
{
    // \z, bukan $ — $ membenarkan satu "\n" di hujung, dan ord("\n")-32 negatif
    // akan mengindeks jadual corak di luar julat.
    if ($data === '' || !preg_match('/^[\x20-\x7E]+\z/', $data)) return '';

    // Jadual rasmi Code 128: setiap corak = lebar 6 elemen (bar, jarak, bar, ...).
    $pat = [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
        '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
        '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
        '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
        '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
        '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
        '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
        '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
        '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
        '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
        '114131','311141','411131','211412','211214','211232','2331112',
    ];

    $codes = [104];              // Start B
    $sum   = 104;
    $i     = 1;
    foreach (str_split($data) as $ch) {
        $v       = ord($ch) - 32;
        $codes[] = $v;
        $sum    += $v * $i++;
    }
    $codes[] = $sum % 103;       // semakan
    $codes[] = 106;              // Stop

    // Unit lukisan = satu modul. Tinggi ditukar ke unit modul supaya nisbah
    // kekal betul tanpa preserveAspectRatio (bar senget = tidak boleh diimbas).
    $h     = $heightMm / $moduleMm;
    $quiet = 10;                 // zon senyap wajib, sekurang-kurangnya 10 modul
    $x     = $quiet;
    $rects = '';
    foreach ($codes as $c) {
        $bar = true;
        foreach (str_split($pat[$c]) as $w) {
            $w = (int)$w;
            if ($bar) $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="' . round($h, 2) . '"/>';
            $x  += $w;
            $bar = !$bar;
        }
    }
    $total = $x + $quiet;

    return '<svg class="bcode" viewBox="0 0 ' . $total . ' ' . round($h, 2) . '"'
        . ' width="' . round($total * $moduleMm, 2) . 'mm" height="' . $heightMm . 'mm"'
        . ' shape-rendering="crispEdges" fill="#000" role="img" aria-label="' . e($data) . '">'
        . $rects . '</svg>';
}

/* ---------- Status pesanan ---------- */
function order_statuses(): array
{
    return [
        'new'             => ['Baru',             'bg-amber-100 text-amber-800'],
        'pending_payment' => ['Menunggu bayaran', 'bg-slate-200 text-slate-700'],
        'paid'            => ['Dibayar',          'bg-emerald-100 text-emerald-800'],
        'shipped'         => ['Dihantar',         'bg-sky-100 text-sky-800'],
        'completed'       => ['Selesai',          'bg-green-700 text-white'],
        'cancelled'       => ['Batal',            'bg-rose-100 text-rose-800'],
    ];
}
function status_label(string $s): string { return order_statuses()[$s][0] ?? $s; }
function pay_label(string $m): string
{
    return ['fpx' => 'FPX (Billplz)', 'transfer' => 'Transfer / DuitNow QR', 'whatsapp' => 'WhatsApp'][$m] ?? $m;
}

/** True jika akaun bank atau gambar QR sudah diisi dalam Tetapan. */
function bank_configured(): bool { return setting('bank_acc') !== '' || setting('qr_image') !== ''; }

/**
 * Cara bayaran yang ditawarkan di checkout, mengikut susunan paparan.
 * Satu-satunya sumber kebenaran — borang (index.php) dan pengesahan
 * (checkout.php) kedua-duanya guna senarai ini.
 *
 * - FPX: bila Billplz aktif.
 * - Transfer: bila bank/QR diisi DAN (pemilik hidupkan pay_transfer ATAU
 *   Billplz belum aktif — ketika itu transfer ialah laluan bayaran utama).
 * - WhatsApp: hanya bila pemilik hidupkan pay_whatsapp.
 * Jika senarai kosong (tiada Billplz, tiada bank), WhatsApp dibuka sebagai
 * jalan terakhir supaya kedai tidak pernah tinggal tanpa cara bayaran.
 */
function payment_methods(): array
{
    $bp = bp_enabled();
    $m  = [];
    if ($bp) $m[] = 'fpx';
    if (bank_configured() && (!$bp || setting('pay_transfer') === '1')) $m[] = 'transfer';
    if (setting('pay_whatsapp') === '1') $m[] = 'whatsapp';
    return $m ?: ['whatsapp'];
}

/* ---------- Muat naik fail ---------- */
/** Tukar nilai php.ini seperti "8M" / "2G" kepada bait. */
function ini_bytes(string $key): int
{
    $v = trim((string)ini_get($key));
    $n = (int)$v;
    $unit = ['g' => 30, 'm' => 20, 'k' => 10][strtolower(substr($v, -1))] ?? 0;
    return $n << $unit;
}

/**
 * POST melebihi post_max_size? PHP membuang SEMUA $_POST dan $_FILES secara
 * senyap, jadi semak ini sebelum csrf_check() supaya admin dapat mesej yang betul.
 */
function upload_post_too_big(): bool
{
    $max = ini_bytes('post_max_size');
    return $_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && $max > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max;
}

/**
 * Simpan fail muat naik dengan nama rawak. Pulangkan nama fail, '' jika tiada fail.
 * @throws RuntimeException jika fail tidak sah
 */
function handle_upload(string $field, string $destDir, array $allowed, int $maxBytes = 5242880): string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    return upload_store($_FILES[$field], $destDir, $allowed, $maxBytes);
}

/**
 * Muat naik berbilang fail dari <input type="file" name="x[]" multiple>.
 * Paling banyak $limit fail diambil; slot kosong dilangkau. Jika satu fail
 * gagal, fail yang sudah disimpan dalam panggilan ini dipadam semula.
 */
function handle_upload_many(string $field, string $destDir, array $allowed, int $maxBytes, int $limit): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f['name'] ?? null)) return [];
    $saved = [];
    try {
        foreach (array_keys($f['name']) as $k) {
            if (($f['error'][$k] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            if (count($saved) >= $limit) break;
            $saved[] = upload_store(['name' => $f['name'][$k], 'tmp_name' => $f['tmp_name'][$k], 'error' => $f['error'][$k], 'size' => $f['size'][$k]], $destDir, $allowed, $maxBytes);
        }
    } catch (RuntimeException $ex) {
        foreach ($saved as $n) @unlink(rtrim($destDir, '/') . '/' . $n);
        throw $ex;
    }
    return $saved;
}

function upload_store(array $f, string $destDir, array $allowed, int $maxBytes): string
{
    if ($f['error'] !== UPLOAD_ERR_OK)  throw new RuntimeException('Muat naik gagal (kod ' . $f['error'] . ').');
    if ($f['size'] > $maxBytes)         throw new RuntimeException('Fail terlalu besar. Had ' . round($maxBytes / 1048576) . 'MB.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Fail tidak sah.');

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) throw new RuntimeException('Jenis fail tidak dibenarkan.');

    if (!is_dir($destDir) && !mkdir($destDir, 0755, true)) throw new RuntimeException('Folder simpanan tidak boleh dicipta.');
    $name = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], rtrim($destDir, '/') . '/' . $name)) {
        throw new RuntimeException('Fail tidak dapat disimpan. Semak permission folder.');
    }
    return $name;
}
const MIME_IMAGES  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const MIME_RECEIPT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

function product_image_url(?string $file): string { return $file ? url('uploads/products/' . rawurlencode($file)) : ''; }
function product_url(array $p): string { return url('product.php?id=' . (int)$p['id']); }

/** Gambar tambahan produk (products.gallery, JSON senarai nama fail). */
function product_gallery(array $p): array
{
    $g = json_decode((string)($p['gallery'] ?? ''), true);
    if (!is_array($g)) return [];
    return array_values(array_filter($g, fn($n) => is_string($n) && preg_match('/^[A-Za-z0-9._-]{1,120}$/', $n)));
}

/** Semua gambar produk untuk slide: gambar utama dahulu, kemudian tambahan. */
function product_images(array $p): array
{
    return array_values(array_unique(array_merge(!empty($p['image']) ? [(string)$p['image']] : [], product_gallery($p))));
}

/**
 * Pecahkan products.usage_steps kepada langkah: [[tajuk, teks], ...].
 * Satu langkah sebaris; nombor di depan ("1." / "2)") dibuang. Jika baris
 * berbentuk "Tajuk: teks", tajuk dipapar tebal — jika tidak, tajuk ''.
 */
function usage_steps(?string $raw): array
{
    $out = [];
    foreach (preg_split('/\R/', (string)$raw) as $l) {
        $l = trim(preg_replace('/^\s*\d+\s*[.)]\s*/u', '', $l));
        if ($l === '') continue;
        if (preg_match('/^([^:]{1,40}):\s*(.+)$/u', $l, $m)) $out[] = [trim($m[1]), trim($m[2])];
        else $out[] = ['', $l];
    }
    return $out;
}

/** Perenggan teks biasa → [perenggan, ...] (dipisah baris kosong). */
function paragraphs(?string $raw): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R\s*\R/', trim((string)$raw))), 'strlen'));
}

/* ---------- Testimoni ---------- */

function testimonial_image_url(?string $file): string { return $file ? url('uploads/testimonials/' . rawurlencode($file)) : ''; }

/**
 * Cabut ID video 11-aksara daripada apa sahaja bentuk pautan YouTube.
 * Menerima watch?v=, youtu.be/, /embed/, /shorts/, /live/, atau ID mentah.
 * Pulangkan '' jika tiada ID sah — pemanggil mesti menganggapnya input tidak sah.
 */
function youtube_id(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') return '';
    if (preg_match('~^[A-Za-z0-9_-]{11}$~', $raw)) return $raw;
    // (?!...) memastikan ID betul-betul tamat pada 11 aksara. Tanpanya, nilai
    // lebih panjang seperti ?v=terlalu_pendek akan dipotong menjadi ID palsu
    // dan menyemat video yang salah, bukannya ditolak.
    if (preg_match('~(?:youtu\.be/|/embed/|/shorts/|/live/|[?&]v=)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', $raw, $m)) return $m[1];
    return '';
}

/**
 * Gambar pemilik di hero halaman utama (Tetapan → Gambar pemilik). Pulang null
 * bila suis mati atau tiada gambar. side = 'kanan' | 'kiri' (skrin lebar);
 * frame = true untuk bingkai gerbang emas, false untuk gambar PNG lutsinar.
 */
function owner_photo(): ?array
{
    $img = basename((string)setting('owner_image'));
    if ((string)setting('owner_show') !== '1' || $img === '' || !is_file(PUBLIC_PATH . '/uploads/' . $img)) return null;
    return [
        'src'   => url('uploads/' . rawurlencode($img)),
        'name'  => trim((string)setting('owner_name')),
        'title' => trim((string)setting('owner_title')),
        'side'  => setting('owner_side') === 'kiri' ? 'kiri' : 'kanan',
        'frame' => setting('owner_frame') !== '0',
    ];
}

/**
 * Adakah bahagian testimoni dipaparkan di storefront.
 *
 * Dikawal oleh suis `testimonials_show` dalam Tetapan, bukan oleh nombor KKLIU.
 * Sebabnya: yang menentukan keperluan kelulusan KKLIU ialah ISI testimoni, bukan
 * kewujudannya — gambar "barang sampai cepat" bukan iklan ubat, manakala
 * screenshot "lega sakit lutut" ialah dakwaan terapeutik di bawah Akta Ubat
 * (Iklan dan Penjualan) 1956. Pemilik kedai yang menilai isinya; suis ini
 * lalai MATI supaya keputusan itu sentiasa dibuat secara sedar.
 */
function testimonials_enabled(): bool
{
    return (string)setting('testimonials_show') === '1';
}

function testimonials_list(bool $activeOnly = true): array
{
    $sql = 'SELECT id, kind, image, youtube_id, author, caption, sort_order, is_active, created_at FROM testimonials';
    if ($activeOnly) $sql .= ' WHERE is_active = 1';
    return db()->query($sql . ' ORDER BY sort_order, id DESC')->fetchAll();
}

/* ---------- Polisi kedai: penghantaran dan privasi ---------- */
/**
 * Setiap polisi dalam polisi_jenis() diurus di Tetapan (borangnya sendiri)
 * dengan tiga tetapan, {j} = kunci polisi:
 *   polisi_{j}_show  '1' papar / '0' sembunyi (tiada baris = papar)
 *   polisi_{j}_text  teks yang diedit pemilik ('' = teks asal dalam kod)
 *   polisi_{j}_date  Y-m-d, ditukar automatik setiap kali teks berubah
 * Format teks: setiap baris satu perenggan, "## " tajuk, "- " senarai,
 * **tebal**. Token diganti dengan nilai Tetapan semasa dipapar (polisi_html()
 * dalam _partials.php) supaya kos pos, nombor telefon dan butiran syarikat
 * sentiasa sama dengan bahagian lain kedai.
 */
const POLISI_SHIP_DATE_ASAL = '2026-12-14';
const POLISI_SHIP_MAX = 20000;   // aksara, bagi setiap polisi

/** Polisi yang ada. desc = penerangan meta ({kedai} diganti); wa = mesej WhatsApp yang diisi awal. */
function polisi_jenis(): array
{
    return [
        'ship' => [
            'tajuk' => 'Polisi Penghantaran', 'label' => 'Polisi penghantaran', 'fail' => 'polisi-penghantaran.php',
            'asal'  => POLISI_SHIP_DATE_ASAL,
            'desc'  => 'Kawasan, kos, kurier dan tempoh penghantaran {kedai}, serta apa yang berlaku jika bungkusan rosak atau hilang.',
            'wa'    => 'Salam, saya nak tanya pasal penghantaran pesanan saya.',
        ],
        'priv' => [
            'tajuk' => 'Polisi Privasi', 'label' => 'Polisi privasi', 'fail' => 'polisi-privasi.php',
            'asal'  => '2026-12-26',
            'desc'  => 'Data peribadi yang {kedai} kumpul semasa anda membeli, tujuannya, kepada siapa ia didedahkan dan hak anda di bawah PDPA 2010.',
            'wa'    => 'Salam, saya nak tanya pasal data peribadi saya.',
        ],
    ];
}

function polisi_on(string $j): bool
{
    return isset(polisi_jenis()[$j]) && (string)setting("polisi_{$j}_show", '1') !== '0';
}

/** Teks yang dipapar: suntingan pemilik, atau teks asal jika belum diedit. */
function polisi_text(string $j): string
{
    $t = (string)setting("polisi_{$j}_text");
    return $t !== '' ? $t : polisi_default($j);
}

/** Tarikh "Kemas kini terakhir" dalam Bahasa Melayu, cth. 14 Disember 2026. */
function polisi_date(string $j): string
{
    $asal = (string)(polisi_jenis()[$j]['asal'] ?? POLISI_SHIP_DATE_ASAL);
    $t = strtotime((string)setting("polisi_{$j}_date", $asal)) ?: strtotime($asal);
    $bulan = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    return (int)date('j', $t) . ' ' . $bulan[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
}

/** Teks asal polisi dalam kod. */
function polisi_default(string $j): string
{
    return $j === 'priv' ? polisi_priv_default() : polisi_ship_default();
}

// Nama asal untuk polisi penghantaran; masih dipanggil index.php.
function polisi_ship_on(): bool { return polisi_on('ship'); }
function polisi_ship_text(): string { return polisi_text('ship'); }
function polisi_ship_date(): string { return polisi_date('ship'); }

/** Token yang boleh diguna dalam teks polisi: token => penerangan untuk panel admin. */
function polisi_tokens(): array
{
    return [
        '{kos_pos}'  => 'kos pos semasa (kadar tetap / kadar kurier / pos percuma) — taip pada baris sendiri',
        '{hubungi}'  => 'senarai WhatsApp dan e-mel kedai — taip pada baris sendiri',
        '{semak}'    => 'pautan "Semak pesanan"',
        '{whatsapp}' => 'pautan "WhatsApp kami" ke WhatsApp utama',
        '{kedai}'    => 'nama kedai',
        '{syarikat}' => 'nama syarikat, dengan No. SSM jika diisi',
        '{alamat}'   => 'alamat kedai dalam satu baris',
        '{laman}'    => 'nama domain laman web ini',
    ];
}

/** Teks asal. Baris baru dinormalkan ke \n (fail ini disimpan dengan CRLF). */
function polisi_ship_default(): string
{
    return str_replace("\r\n", "\n", <<<'TEKS'
Setiap pesanan {kedai} dibungkus kemas dan dipos terus ke alamat anda. Berikut cara penghantaran kami berfungsi.

## 1. Kawasan penghantaran
Kami menghantar ke seluruh Malaysia sahaja: Semenanjung Malaysia, Sabah, Sarawak dan Labuan. Tiada penghantaran ke luar negara.

## 2. Kos penghantaran
{kos_pos}
Kos pos dipaparkan dalam **Ringkasan** sebelum anda menghantar pesanan, dan jumlah itu tidak berubah selepas pesanan dibuat.

## 3. Kurier
Pesanan dihantar melalui Shopee Express (SPX) atau J&T Express. Kami memilih kurier mengikut kawasan dan keadaan semasa; anda tidak perlu memilih.

## 4. Bila pesanan dipos
- Pesanan disediakan dan dipos dalam **1–2 hari bekerja** selepas bayaran disahkan.
- Bayaran FPX disahkan secara automatik sebaik bayaran berjaya. Bayaran melalui pindahan bank atau WhatsApp disahkan selepas kami menyemak bayaran anda.
- Pesanan yang dibayar pada hujung minggu atau cuti umum diproses pada hari bekerja berikutnya.
- Apabila bungkusan dipos, status pesanan bertukar kepada “Dihantar” dan nombor tracking dipaparkan di halaman status pesanan. Jika anda mengisi e-mel semasa memesan, nombor tracking juga dihantar melalui e-mel.
- Selepas dipos, masa bungkusan tiba bergantung kepada kurier dan lokasi anda. Kelewatan boleh berlaku pada musim perayaan, cuti umum, cuaca buruk atau gangguan kurier.

## 5. Jejak pesanan anda
- **Semak pesanan:** tekan {semak} di bahagian atas atau bawah halaman kedai, kemudian isi nombor pesanan (bermula “AS”) dan nombor telefon yang anda guna semasa memesan.
- **Jejak bungkusan:** halaman status pesanan menunjukkan kurier, nombor tracking dan butang “Jejak parcel” ke laman kurier. Anda juga boleh menyemak terus di laman web kurier dengan nombor tracking itu.

## 6. Alamat salah atau tidak lengkap
- Pastikan nama, nombor telefon, alamat dan poskod betul sebelum menghantar pesanan. Kurier akan menghubungi nombor telefon yang diberi.
- Jika anda tersilap alamat, {whatsapp} dengan nombor pesanan anda secepat mungkin, **sebelum bungkusan dipos**, dan kami akan membetulkannya.
- Selepas dipos, kami tidak dapat menjamin perubahan alamat. Kos penghantaran semula akibat alamat yang salah atau tidak lengkap ditanggung oleh pembeli.

## 7. Penghantaran gagal
- Jika tiada orang untuk menerima, kurier akan cuba semula atau meninggalkan notis mengikut prosedurnya.
- Jika bungkusan dipulangkan kepada kami kerana alamat salah, penerima tidak dapat dihubungi atau bungkusan tidak dituntut, kami akan menghubungi anda. Anda boleh memilih sama ada bungkusan dihantar semula (kos penghantaran semula ditanggung oleh pembeli) atau bayaran balik harga barang ditolak kos penghantaran.

## 8. Bungkusan rosak, bocor, tidak lengkap atau hilang
- Periksa bungkusan semasa menerimanya. Jika kotak luar rosak teruk, ambil gambar sebelum membukanya. Video semasa membuka bungkusan sangat membantu.
- Laporkan botol pecah, bocor, barang rosak atau tidak lengkap dalam **7 hari** dari tarikh diterima, bersama nombor pesanan dan gambar. Kami akan menghantar barang ganti atau memulangkan bayaran bagi barang yang terjejas.
- Jika status tracking tidak bergerak selama **7 hari bekerja**, atau kurier mengesahkan bungkusan hilang, maklumkan kami dengan nombor pesanan anda. Kami akan menyiasat bersama kurier dan menghantar barang ganti atau memulangkan bayaran penuh.
- Jika status menunjukkan bungkusan sudah diterima tetapi anda belum menerimanya, semak dengan jiran atau pengawal keselamatan dahulu, kemudian maklumkan kami dengan nombor pesanan anda dalam tempoh **3 hari**.
- Bayaran balik dibuat melalui pindahan bank ke akaun yang anda berikan.

## 9. Bantuan pesanan
Semak status pesanan dan nombor tracking anda bila-bila masa di {semak}. Untuk sebarang pertanyaan, hubungi kami dan sertakan nombor pesanan anda (cth: AS261214ABCD):
{hubungi}
TEKS
    );
}

/** Teks asal polisi privasi (PDPA 2010). Baris baru dinormalkan ke \n. */
function polisi_priv_default(): string
{
    return str_replace("\r\n", "\n", <<<'TEKS'
Notis ini menerangkan bagaimana kami mengumpul, menggunakan dan melindungi data peribadi anda apabila anda melayari dan membeli di {laman}, selaras dengan Akta Perlindungan Data Peribadi 2010 (PDPA).

## 1. Siapa kami
Pengguna data ialah **{syarikat}** (“kami”), yang menjalankan kedai {kedai}. Alamat: {alamat}.

## 2. Data yang kami kumpul
Kami hanya mengumpul data yang perlu untuk memproses dan menghantar pesanan anda. Anda memberikannya sendiri semasa membuat pesanan:
- **Nama penuh, no. telefon dan alamat penghantaran** (alamat, poskod, bandar, negeri): wajib. Tanpa data ini kami tidak dapat menghantar pesanan anda.
- **E-mel:** pilihan, untuk resit dan makluman pesanan. Jika tidak diisi, anda tidak menerima e-mel daripada kami, tetapi status pesanan masih boleh disemak di {semak}.
- **Nota:** pilihan, apa sahaja yang anda tulis dalam ruangan Nota semasa memesan.
- **Butiran pesanan:** produk, kuantiti, jumlah, nombor pesanan, status pesanan dan penghantaran, kurier dan nombor tracking.
- **Bayaran:** cara bayaran yang dipilih. Bagi FPX: nombor bil, status dan jumlah bayaran daripada gerbang pembayaran Billplz. Bagi pindahan bank atau DuitNow QR: resit bayaran yang anda muat naik.
- **WhatsApp:** jika anda menghubungi kami atau membuat pesanan melalui WhatsApp, nombor telefon dan mesej anda.
- **Parcel:** bagi pesanan melalui WhatsApp, leader atau agent, kami menyimpan nama, no. telefon, bilangan item, nombor tracking dan status parcel daripada rekod SPX supaya anda boleh menyemaknya di {semak}.
- **Data teknikal:** alamat IP semasa anda membuat pesanan dan menyemak pesanan, untuk mengehadkan cubaan berulang dan mencegah penyalahgunaan.
Kami tidak menerima dan tidak menyimpan nombor kad, nama pengguna atau kata laluan perbankan, TAC atau OTP anda. Butiran itu dimasukkan terus di halaman bank anda melalui Billplz.

## 3. Tujuan penggunaan
- Memproses pesanan dan bayaran, termasuk mengesahkan bayaran dan membuat bayaran balik;
- Membungkus dan menghantar pesanan, dan memberi nombor tracking;
- Menghantar resit dan makluman pesanan melalui e-mel (jika diisi) atau WhatsApp;
- Menjawab pertanyaan, aduan, pemulangan dan tuntutan;
- Mencegah penipuan dan penyalahgunaan, serta menjaga keselamatan laman web;
- Mematuhi kewajipan undang-undang, termasuk rekod perakaunan dan cukai.
Kami tidak menjual data anda dan tidak menggunakannya untuk pemasaran tanpa persetujuan anda.

## 4. Kepada siapa data didedahkan
Kami berkongsi data hanya setakat yang perlu dengan pihak yang membantu kami menjalankan kedai ini:
- **Billplz** (gerbang pembayaran FPX): nombor pesanan, jumlah, nama, no. telefon dan e-mel, untuk memproses bayaran;
- **Shopee Express (SPX) dan J&T Express** (kurier): nama, no. telefon dan alamat penghantaran, untuk label dan penghantaran;
- **Penyedia hosting** laman web dan e-mel kami: menempatkan laman web dan pangkalan data, dan menghantar e-mel pesanan;
- **WhatsApp:** perbualan anda dengan kami, jika anda menggunakan WhatsApp;
- **Google Fonts:** pelayar anda memuat fon laman ini dari pelayan Google, yang menerima alamat IP anda. Tiada data pesanan dihantar kepada Google;
- **Leader atau agent kami:** jika anda membeli melalui link jualan mereka, mereka hanya melihat nama pertama anda, tarikh, kuantiti, komisen dan status pesanan, untuk pengiraan komisen;
- Pihak berkuasa, jika dikehendaki oleh undang-undang.
Sesetengah penyedia ini, seperti Google dan WhatsApp, memproses data di luar Malaysia. Kami hanya menggunakan penyedia yang mempunyai langkah perlindungan data yang munasabah, seperti yang dikehendaki PDPA.

## 5. Tempoh simpanan
- Data pesanan, termasuk resit bayaran, disimpan selama **7 tahun** dari tarikh pesanan untuk tujuan perakaunan, cukai dan pertikaian, kemudian dipadam atau dijadikan tanpa nama.
- Rekod parcel SPX untuk semakan dipadam selepas 180 hari.
- Rekod semakan pesanan (alamat IP, dan no. telefon dalam bentuk kod sehala) dipadam secara berkala selepas 7 hari.
- Salinan sandaran pangkalan data disimpan untuk tempoh terhad dan digantikan dengan salinan yang lebih baharu.

## 6. Keselamatan
- Semua sambungan ke laman web disulitkan (HTTPS).
- Akses kepada data pesanan terhad kepada pemilik dan kakitangan kedai yang log masuk ke panel admin, dan setiap perubahan direkodkan dalam log audit.
- Resit bayaran disimpan di luar folder awam laman web dan hanya boleh dibuka oleh admin.
- Butiran penuh pesanan website hanya boleh dibuka dengan nombor pesanan **dan** no. telefon yang digunakan semasa memesan.
- Semakan parcel dengan no. telefon sahaja menunjukkan nama yang ditutup sebahagiannya, tarikh, bilangan item, status dan nombor tracking. Alamat tidak dipaparkan. Cubaan berulang dihadkan.
- Jika berlaku pelanggaran data yang menjejaskan anda, kami akan memaklumkan Pesuruhjaya Perlindungan Data Peribadi dan anda seperti yang dikehendaki undang-undang.

## 7. Kuki
- Kedai ini tidak menggunakan kuki pengiklanan atau penjejak pihak ketiga, dan tidak memaparkan iklan.
- Kami menggunakan kuki sesi yang perlu untuk keselamatan borang pesanan dan semakan pesanan. Kuki ini hanya mengandungi kod rawak, bukan data peribadi anda, dan dipadam apabila pelayar ditutup.
- Jika anda membuka kedai melalui link jualan leader atau agent kami, satu kuki menyimpan kod penjual itu selama 30 hari supaya jualan dikira untuknya. Kuki ini tidak mengandungi data peribadi anda.
- Jika video testimoni dipaparkan, video itu dimuat dari YouTube dalam mod privasi dipertingkat. YouTube mungkin menyimpan data apabila anda memainkan video tersebut.

## 8. Hak anda
Di bawah PDPA anda berhak:
- meminta akses kepada data peribadi anda yang kami simpan;
- meminta pembetulan data yang tidak tepat, tidak lengkap atau lapuk;
- menarik balik persetujuan atau mengehadkan pemprosesan (ini mungkin menyebabkan kami tidak dapat memproses atau menghantar pesanan);
- meminta data anda dipindahkan kepada pihak lain, setakat yang dibenarkan undang-undang.
Hantar permintaan melalui {whatsapp} atau secara bertulis ke alamat di bahagian 1, bersama nombor pesanan anda. Untuk melindungi anda, kami akan mengesahkan identiti anda (contohnya dengan no. telefon yang digunakan semasa membeli) sebelum memberi atau mengubah data. Kami akan membalas dalam tempoh 21 hari.

## 9. Pertanyaan dan aduan
Semak status pesanan anda bila-bila masa di {semak}. Untuk pertanyaan atau aduan tentang data peribadi anda, hubungi kami dan sertakan nombor pesanan anda (cth: AS261214ABCD):
{hubungi}
Alamat: {syarikat}, {alamat}.

## 10. Perubahan notis ini
Kami boleh mengemas kini notis ini. Tarikh “Kemas kini terakhir” di atas akan diubah. Jika notis ini diterjemahkan, versi Bahasa Melayu terpakai.
TEKS
    );
}
