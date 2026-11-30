<?php
declare(strict_types=1);

function order_no_generate(): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $r = '';
        for ($i = 0; $i < 4; $i++) $r .= $chars[random_int(0, strlen($chars) - 1)];
        $no = 'AS' . date('ymd') . $r;
        $st = db()->prepare('SELECT 1 FROM orders WHERE order_no = ?');
        $st->execute([$no]);
    } while ($st->fetchColumn());
    return $no;
}
function order_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM orders WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function order_find_by_no(string $no): ?array
{
    $st = db()->prepare('SELECT * FROM orders WHERE order_no = ?');
    $st->execute([$no]);
    return $st->fetch() ?: null;
}
function order_items(int $orderId): array
{
    $st = db()->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
    $st->execute([$orderId]);
    return $st->fetchAll();
}
function order_public_url(array $o): string
{
    return url('order.php?no=' . rawurlencode($o['order_no']) . '&t=' . rawurlencode($o['access_token']));
}
/** Pautan invois/resit untuk pelanggan (guna access_token yang sama). */
function order_invoice_url(array $o): string
{
    return url('invoice.php?no=' . rawurlencode($o['order_no']) . '&t=' . rawurlencode($o['access_token']));
}

/* ---------- Semak pesanan oleh pembeli (semak.php) ---------- */
const LOOKUP_IP_MAX  = 8;   // cubaan gagal bagi satu IP dalam 15 minit
const LOOKUP_KEY_MAX = 10;  // cubaan gagal bagi satu no. pesanan / satu no. telefon dalam 1 jam

/** Jadual had kadar semakan. Juga ada dalam schema.sql; dicipta di sini jika belum wujud. */
function order_lookup_table(): void
{
    db()->exec("CREATE TABLE IF NOT EXISTS order_lookups (
        id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ip         VARCHAR(45) NOT NULL,
        order_no   VARCHAR(20) NOT NULL,
        phone_hash CHAR(64)    NOT NULL,
        success    TINYINT(1)  NOT NULL DEFAULT 0,
        created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ip_time (ip, created_at),
        KEY idx_no_time (order_no, created_at),
        KEY idx_phone_time (phone_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Terlalu banyak cubaan gagal dari IP ini, atau terhadap no. pesanan / no. telefon ini. */
function order_lookup_blocked(string $ip, string $no, string $phoneHash): bool
{
    $sql = 'SELECT
        (SELECT COUNT(*) FROM order_lookups WHERE ip = ? AND success = 0 AND created_at > (NOW() - INTERVAL 15 MINUTE)),
        (SELECT COUNT(*) FROM order_lookups WHERE order_no = ? AND success = 0 AND created_at > (NOW() - INTERVAL 1 HOUR)),
        (SELECT COUNT(*) FROM order_lookups WHERE phone_hash = ? AND success = 0 AND created_at > (NOW() - INTERVAL 1 HOUR))';
    try {
        $st = db()->prepare($sql);
        $st->execute([$ip, $no, $phoneHash]);
    } catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') throw $ex;   // 42S02 = jadual belum wujud
        order_lookup_table();
        $st = db()->prepare($sql);
        $st->execute([$ip, $no, $phoneHash]);
    }
    $c = $st->fetch(PDO::FETCH_NUM);
    return (int)$c[0] >= LOOKUP_IP_MAX || (int)$c[1] >= LOOKUP_KEY_MAX || (int)$c[2] >= LOOKUP_KEY_MAX;
}

/**
 * Pembeli yang hilang pautan pesanan: cari dengan no. pesanan + no. telefon yang
 * diguna semasa memesan. Pulang [pesanan, ''] atau [null, mesej ralat].
 *
 * Kedua-duanya mesti padan dan mesej gagal adalah sama bagi "no. pesanan tiada"
 * dan "telefon tidak padan", supaya borang ini tidak boleh diguna untuk meneka
 * no. pesanan yang wujud. Setiap cubaan direkod dalam order_lookups (telefon
 * disimpan sebagai hash sahaja) untuk had kadar. Jika rekod itu gagal ditulis,
 * semakan ditolak — had kadar tidak boleh dipintas dengan merosakkan jadual.
 */
function order_lookup(string $orderNo, string $phone): array
{
    $no  = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $orderNo));
    $tel = norm_phone($phone);
    if (strlen($no) < 6 || strlen($no) > 20 || strlen($tel) < 10 || strlen($tel) > 15) {
        return [null, 'Sila isi nombor pesanan dan nombor telefon yang lengkap.'];
    }
    $ip   = client_ip();
    $hash = hash('sha256', $tel);
    try {
        if (order_lookup_blocked($ip, $no, $hash)) {
            return [null, 'Terlalu banyak cubaan. Sila cuba lagi kemudian atau hubungi kami melalui WhatsApp.'];
        }
        $o  = order_find_by_no($no);
        $ok = $o !== null && hash_equals(norm_phone((string)$o['phone']), $tel);
        db()->prepare('INSERT INTO order_lookups (ip, order_no, phone_hash, success) VALUES (?, ?, ?, ?)')
            ->execute([$ip, $no, $hash, $ok ? 1 : 0]);
        if (random_int(1, 50) === 1) db()->exec('DELETE FROM order_lookups WHERE created_at < (NOW() - INTERVAL 7 DAY)');
    } catch (Throwable $ex) {
        error_log('order_lookup: ' . $ex->getMessage());
        return [null, 'Semakan tidak tersedia buat masa ini. Sila hubungi kami melalui WhatsApp.'];
    }
    return $ok ? [$o, ''] : [null, 'Pesanan tidak dijumpai. Semak semula nombor pesanan dan nombor telefon yang anda guna semasa memesan.'];
}

/**
 * Ubah stok + rekod pergerakan. MESTI dipanggil di dalam transaction.
 * $delta positif = masuk, negatif = keluar.
 *
 * Baki negatif ditolak secara lalai kerana ia mustahil secara fizikal dan
 * lazimnya berpunca daripada silap taip admin. $allowNegative dibuka HANYA
 * untuk jualan pesanan yang sudah dibayar — menolak pergerakan di situ
 * bermakna bayaran yang sudah diterima gagal direkod, jauh lebih buruk
 * daripada baki negatif yang memang jujur menunjukkan stok terlebih jual.
 */
function stock_move(int $productId, int $delta, string $type, array $meta = [], bool $allowNegative = false): int
{
    $pdo = db();
    $st = $pdo->prepare('SELECT stock FROM products WHERE id = ? FOR UPDATE');
    $st->execute([$productId]);
    $cur = $st->fetchColumn();
    if ($cur === false) throw new RuntimeException('Produk tidak dijumpai.');
    $new = (int)$cur + $delta;
    if ($new < 0 && !$allowNegative) {
        throw new RuntimeException('Baki stok tidak mencukupi (baki ' . (int)$cur . ', diminta ' . abs($delta) . ').');
    }
    $pdo->prepare('UPDATE products SET stock = ? WHERE id = ?')->execute([$new, $productId]);
    $pdo->prepare('INSERT INTO stock_movements
        (product_id, type, qty, balance_after, batch_no, expiry_date, unit_cost, supplier, note, order_id, admin_id)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute([
        $productId, $type, $delta, $new,
        $meta['batch_no'] ?? null, $meta['expiry_date'] ?? null, $meta['unit_cost'] ?? null,
        $meta['supplier'] ?? null, $meta['note'] ?? null, $meta['order_id'] ?? null, $meta['admin_id'] ?? null,
    ]);
    return $new;
}

/**
 * Peringatan stok rendah / habis kepada pemilik (notify_email).
 *
 * Panggil SELEPAS commit supaya baki yang dibaca ialah baki yang sudah disimpan.
 * Paras: '' (cukup) < 'low' (baki <= products.low_stock) < 'out' (baki <= 0).
 * Paras terakhir disimpan dalam tetapan stock_alert_<id>, dan e-mel hanya dihantar
 * bila paras bertambah teruk — jualan seterusnya di bawah paras tidak menghantar
 * e-mel berulang. Stok yang ditambah semula di atas paras menetapkan semula, jadi
 * penurunan seterusnya diingatkan lagi. UPDATE bersyarat memastikan hanya satu
 * proses menghantar e-mel walaupun dua bayaran diproses serentak.
 * $notify = false: kemas kini paras sahaja (contoh: admin menukar paras peringatan).
 */
function stock_alert_check(int $productId, bool $notify = true): void
{
    $pdo = db();
    $st = $pdo->prepare('SELECT name, size, stock, low_stock, active FROM products WHERE id = ?');
    $st->execute([$productId]);
    $p = $st->fetch();
    if (!$p) return;

    $baki  = (int)$p['stock'];
    $level = $baki <= 0 ? 'out' : ($baki <= (int)$p['low_stock'] ? 'low' : '');
    $key   = 'stock_alert_' . $productId;
    $pdo->prepare("INSERT IGNORE INTO settings (skey, svalue) VALUES (?, '')")->execute([$key]);
    $st = $pdo->prepare('SELECT svalue FROM settings WHERE skey = ?');
    $st->execute([$key]);
    $old = (string)$st->fetchColumn();
    if ($level === $old) return;

    $upd = $pdo->prepare('UPDATE settings SET svalue = ? WHERE skey = ? AND svalue = ?');
    $upd->execute([$level, $key, $old]);
    if ($upd->rowCount() === 0) return; // proses lain sudah mengemas kini paras ini

    $rank = ['' => 0, 'low' => 1, 'out' => 2];
    if (!$notify || !(int)$p['active'] || $rank[$level] <= ($rank[$old] ?? 0)) return;

    $nama = trim($p['name'] . ' ' . $p['size']);
    if ($level === 'out') {
        $subject = "Stok HABIS: {$nama}";
        $body = "Stok {$nama} sudah habis (baki {$baki}). Kedai kini memaparkan \"Habis stok\" dan pembeli tidak boleh membuat pesanan.";
    } else {
        $subject = "Stok rendah: {$nama} tinggal {$baki}";
        $body = "Baki stok {$nama} kini {$baki} unit. Peringatan ini dihantar bila baki {$p['low_stock']} unit atau kurang.";
    }
    notify_owner($subject, $body . "\n\nTambah stok:\n" . url('admin/stock.php?product_id=' . $productId) . "\n");
}

/** Semak paras peringatan bagi setiap produk dalam pesanan (selepas stok berubah). */
function stock_alert_order(int $orderId): void
{
    foreach (order_items($orderId) as $it) {
        if ($it['product_id']) stock_alert_check((int)$it['product_id']);
    }
}

/** Tanda dibayar + tolak stok. Idempotent: selamat dipanggil berkali-kali (callback + return + admin). */
function order_mark_paid(int $orderId, string $ref = '', ?int $adminId = null): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o || !in_array($o['status'], ['new', 'pending_payment'], true)) { $pdo->rollBack(); return false; }

        if (!(int)$o['stock_deducted']) {
            foreach (order_items($orderId) as $it) {
                if ($it['product_id']) {
                    // allowNegative: bayaran sudah diterima, jadi pergerakan ini
                    // tidak boleh gagal walaupun stok sudah kehabisan sementara.
                    stock_move((int)$it['product_id'], -(int)$it['qty'], 'sale',
                        ['order_id' => $orderId, 'admin_id' => $adminId, 'note' => 'Pesanan ' . $o['order_no']], true);
                }
            }
        }
        $pdo->prepare("UPDATE orders SET status='paid', paid_at=NOW(), stock_deducted=1,
            payment_ref = IF(? <> '', ?, payment_ref) WHERE id = ?")->execute([$ref, $ref, $orderId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    notify_owner('Bayaran diterima: ' . $o['order_no'],
        "Pesanan {$o['order_no']} telah DIBAYAR.\nJumlah: " . money($o['total']) . "\nRujukan: {$ref}\n\n" . url('admin/order.php?id=' . $orderId));
    notify_customer_paid($o);
    stock_alert_order($orderId);
    return true;
}

/**
 * Tanda pesanan DIHANTAR dan simpan kurier + no. tracking.
 *
 * Urutan status dikuatkuasakan di sini, bukan di halaman: hanya 'paid' (kali
 * pertama) atau 'shipped' (kemas kini tracking) dibenarkan. Diletakkan di sini
 * kerana lebih daripada satu skrin menandakan penghantaran — halaman pesanan
 * dan skrin pos pukal — dan peraturannya mesti sama di kedua-duanya.
 *
 * Tidak menyentuh stok: stok ditolak masa order_mark_paid(), bukan masa pos.
 */
function order_mark_shipped(int $orderId, string $courier, string $trackingNo): bool
{
    $o = order_find($orderId);
    if (!$o || !in_array($o['status'], ['paid', 'shipped'], true)) return false;

    $courier    = mb_substr($courier, 0, 60);
    $trackingNo = mb_substr(trim($trackingNo), 0, 60);
    db()->prepare("UPDATE orders SET status = 'shipped', courier = ?, tracking_no = ? WHERE id = ?")
        ->execute([$courier, $trackingNo, $orderId]);

    // E-mel pembeli hanya bila baru dipos, atau bila kurier/tracking berubah
    // (contoh: tracking ditambah kemudian atau dibetulkan). Simpan semula
    // nilai yang sama tidak menghantar e-mel berulang.
    if ($o['status'] === 'paid' || $o['courier'] !== $courier || $o['tracking_no'] !== $trackingNo) {
        notify_customer_shipped(['courier' => $courier, 'tracking_no' => $trackingNo] + $o);
    }
    return true;
}

/** Batal pesanan; pulangkan stok jika sudah ditolak. */
function order_cancel(int $orderId, ?int $adminId = null): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $st->execute([$orderId]);
        $o = $st->fetch();
        if (!$o || $o['status'] === 'cancelled') { $pdo->rollBack(); return false; }
        if ((int)$o['stock_deducted']) {
            foreach (order_items($orderId) as $it) {
                if ($it['product_id']) {
                    stock_move((int)$it['product_id'], (int)$it['qty'], 'return',
                        ['order_id' => $orderId, 'admin_id' => $adminId, 'note' => 'Batal ' . $o['order_no']]);
                }
            }
        }
        $pdo->prepare("UPDATE orders SET status='cancelled', stock_deducted=0 WHERE id = ?")->execute([$orderId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    if ((int)$o['stock_deducted']) stock_alert_order($orderId); // stok dipulangkan: tetapkan semula paras
    return true;
}

function payment_log(?int $orderId, string $source, $payload): void
{
    db()->prepare('INSERT INTO payment_logs (order_id, source, payload, ip) VALUES (?,?,?,?)')
        ->execute([$orderId, $source, is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_UNICODE), client_ip()]);
}

/**
 * Hantar e-mel teks biasa melalui SMTP (atau mail() jika SMTP tidak diset) —
 * lihat mailer.php. Gagal hantar tidak menjejaskan pesanan — hanya dicatat
 * dalam error_log. Alamat disahkan dengan filter_var dan subjek/nama dikod
 * base64 supaya input pelanggan tidak boleh menyuntik header.
 */
function send_mail(string $to, string $subject, string $body, string $replyTo = ''): bool
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    try {
        mail_deliver($to, $subject, $body, $replyTo);
        return true;
    } catch (Throwable $ex) {
        error_log('send_mail gagal ke ' . $to . ': ' . $subject . ' — ' . $ex->getMessage());
        return false;
    }
}

/** E-mel ringkas kepada pemilik (jika notify_email ditetapkan). */
function notify_owner(string $subject, string $body): void
{
    send_mail((string)setting('notify_email'), $subject, $body);
}

/** Senarai item pesanan sebagai teks untuk e-mel. */
function order_items_text(int $orderId): string
{
    $t = '';
    foreach (order_items($orderId) as $it) $t .= "  - {$it['name']} x {$it['qty']} = " . money($it['line_total']) . "\n";
    return $t;
}

/**
 * E-mel pembeli sebaik pesanan dibuat, sebagai [to, subject, body, replyTo] untuk
 * mail_after_response(); null jika pesanan tiada e-mel.
 *
 * Alamat e-mel di sini belum disahkan milik pembeli, jadi teks yang ditaip pembeli
 * (nama, alamat, nota) SENGAJA tidak dimasukkan — jika tidak, borang pesanan boleh
 * digunakan untuk menghantar mesej orang lain dari domain kedai.
 */
function order_new_mail(array $o): ?array
{
    if (trim((string)$o['email']) === '') return null;
    $shop = (string)setting('shop_name', 'Minyak Aura Saraf');
    $wa   = trim((string)setting('whatsapp'));

    if ($o['payment_method'] === 'fpx')          $next = 'Jika bayaran FPX belum selesai, buka pautan di bawah dan tekan "Bayar sekarang".';
    elseif ($o['payment_method'] === 'transfer') $next = 'Resit anda akan kami semak. Anda akan menerima e-mel sebaik sahaja bayaran disahkan.';
    else                                         $next = 'Sila hubungi kami di WhatsApp' . ($wa !== '' ? " ({$wa})" : '') . ' untuk urusan bayaran.';

    $body = "Salam,\n\n"
          . "Terima kasih! Pesanan anda di {$shop} telah kami terima.\n\n"
          . "No. pesanan : {$o['order_no']}\n"
          . "Cara bayaran: " . pay_label($o['payment_method']) . "\n\n"
          . "Item:\n" . order_items_text((int)$o['id']) . "\n"
          . "Subtotal     : " . money($o['subtotal']) . "\n"
          . "Penghantaran : " . money($o['shipping']) . "\n"
          . "Jumlah       : " . money($o['total']) . "\n\n"
          . $next . "\n\n"
          . "Semak progress pesanan:\n" . order_public_url($o) . "\n\n"
          . "Simpan e-mel ini. Pautan hilang? Buka " . url('semak.php') . " dan isi nombor pesanan serta nombor telefon anda.\n\n"
          . "Jika anda tidak membuat pesanan ini, abaikan e-mel ini.\n\n"
          . "Terima kasih,\n{$shop}\n";

    return [(string)$o['email'], "Pesanan diterima — {$o['order_no']}", $body, (string)setting('shop_email')];
}

/**
 * E-mel pengesahan kepada pembeli apabila bayaran diterima. Dipanggil oleh
 * order_mark_paid() hanya pada peralihan pertama ke 'paid', jadi pembeli
 * menerima satu e-mel sahaja walaupun callback, return dan admin semuanya
 * mengesahkan bayaran yang sama. Pesanan tanpa e-mel dilangkau.
 */
function notify_customer_paid(array $o): void
{
    if (trim((string)$o['email']) === '') return;

    $lines = order_items_text((int)$o['id']);
    $shop = (string)setting('shop_name', 'Minyak Aura Saraf');
    $wa   = trim((string)setting('whatsapp'));

    $body = "Salam {$o['customer_name']},\n\n"
          . "Terima kasih! Bayaran untuk pesanan anda telah kami terima.\n\n"
          . "No. pesanan : {$o['order_no']}\n"
          . "Cara bayaran: " . pay_label($o['payment_method']) . "\n\n"
          . "Item:\n{$lines}\n"
          . "Subtotal     : " . money($o['subtotal']) . "\n"
          . "Penghantaran : " . money($o['shipping']) . "\n"
          . "Jumlah       : " . money($o['total']) . "\n\n"
          . "Dihantar kepada:\n{$o['customer_name']} ({$o['phone']})\n{$o['address']}\n{$o['postcode']} {$o['city']}, {$o['state']}\n\n"
          . "Pesanan akan diproses dalam 1–2 hari bekerja. Nombor tracking boleh disemak di halaman status pesanan sebaik sahaja barang dipos.\n\n"
          . "Status pesanan : " . order_public_url($o) . "\n"
          . "Invois / resit : " . order_invoice_url($o) . "\n\n"
          . ($wa !== '' ? "Ada pertanyaan? WhatsApp kami di {$wa}.\n\n" : '')
          . "Terima kasih kerana membeli,\n{$shop}\n";

    send_mail((string)$o['email'], "Bayaran diterima — Pesanan {$o['order_no']}", $body, (string)setting('shop_email'));
}

/** E-mel kepada pembeli apabila pesanan dipos, dengan kurier dan no. tracking. */
function notify_customer_shipped(array $o): void
{
    if (trim((string)$o['email']) === '') return;

    $shop = (string)setting('shop_name', 'Minyak Aura Saraf');
    $wa   = trim((string)setting('whatsapp'));
    $cour = $o['courier'] !== '' ? courier_label($o['courier']) : '';
    $jejak = tracking_url($o['courier'], $o['tracking_no']);

    $info = '';
    if ($cour !== '')            $info .= "Kurier      : {$cour}\n";
    if ($o['tracking_no'] !== '') $info .= "No. tracking: {$o['tracking_no']}\n";
    if ($jejak !== '' && $o['tracking_no'] !== '') {
        $info .= tracking_is_direct($o['courier'])
            ? "Jejak       : {$jejak}\n"
            : "Jejak       : {$jejak}\n              (salin no. tracking di atas ke laman ini)\n";
    }
    if ($o['tracking_no'] === '') $info .= "No. tracking akan dimaklumkan sebaik sahaja tersedia.\n";

    $body = "Salam {$o['customer_name']},\n\n"
          . "Berita baik! Pesanan {$o['order_no']} anda telah dipos.\n\n"
          . $info . "\n"
          . "Dihantar kepada:\n{$o['customer_name']} ({$o['phone']})\n{$o['address']}\n{$o['postcode']} {$o['city']}, {$o['state']}\n\n"
          . "Status pesanan : " . order_public_url($o) . "\n\n"
          . ($wa !== '' ? "Ada pertanyaan? WhatsApp kami di {$wa}.\n\n" : '')
          . "Terima kasih kerana membeli,\n{$shop}\n";

    send_mail((string)$o['email'], "Pesanan {$o['order_no']} telah dipos", $body, (string)setting('shop_email'));
}

/* ---------- Laporan jualan ---------- */

/** Status yang dikira sebagai jualan (sudah dibayar dan tidak dibatalkan). */
const SQL_JUALAN = "o.status IN ('paid','shipped','completed')";

/**
 * Julat tarikh laporan dari ?from=&to= (Y-m-d). Tarikh tidak sah jatuh balik
 * kepada $defaultDays hari terakhir; julat dihadkan kepada 366 hari.
 * Pulangkan [from, to] — kedua-duanya inklusif.
 */
function report_range(array $q, int $defaultDays = 30): array
{
    $sah = fn($d) => is_string($d) && ($t = DateTime::createFromFormat('!Y-m-d', $d)) && $t->format('Y-m-d') === $d ? $t : null;
    $to   = $sah($q['to'] ?? null) ?? new DateTime('today');
    $from = $sah($q['from'] ?? null) ?? (clone $to)->modify('-' . ($defaultDays - 1) . ' days');
    if ($from > $to) [$from, $to] = [$to, $from];
    if ($from->diff($to)->days > 365) $from = (clone $to)->modify('-365 days');
    return [$from->format('Y-m-d'), $to->format('Y-m-d')];
}

/** Syarat + parameter jualan dalam julat tarikh bayaran [from, to]. */
function report_where(string $from, string $to): array
{
    return [SQL_JUALAN . ' AND o.paid_at >= ? AND o.paid_at < (? + INTERVAL 1 DAY)', [$from, $to]];
}

/** Ringkasan: hasil, pesanan, unit, caj pos dan purata nilai pesanan. */
function report_summary(string $from, string $to): array
{
    [$w, $p] = report_where($from, $to);
    $st = db()->prepare("SELECT COALESCE(SUM(o.total),0) hasil, COUNT(*) pesanan, COALESCE(SUM(o.shipping),0) pos,
            COALESCE(SUM((SELECT SUM(qty) FROM order_items WHERE order_id = o.id)),0) unit
        FROM orders o WHERE $w");
    $st->execute($p);
    $r = $st->fetch();
    $r['purata'] = $r['pesanan'] > 0 ? $r['hasil'] / $r['pesanan'] : 0;
    return $r;
}

/**
 * Siri masa jualan, termasuk tempoh tanpa jualan (nilai 0) supaya carta tidak terlompat.
 * $by = 'day' atau 'month'. Pulangkan [label => ['hasil'=>, 'pesanan'=>, 'unit'=>]].
 */
function report_series(string $from, string $to, string $by = 'day'): array
{
    [$w, $p] = report_where($from, $to);
    $fmt = $by === 'month' ? '%Y-%m' : '%Y-%m-%d';
    $st = db()->prepare("SELECT DATE_FORMAT(o.paid_at, '$fmt') k, SUM(o.total) hasil, COUNT(*) pesanan,
            SUM((SELECT SUM(qty) FROM order_items WHERE order_id = o.id)) unit
        FROM orders o WHERE $w GROUP BY k");
    $st->execute($p);
    $ada = [];
    foreach ($st->fetchAll() as $r) $ada[$r['k']] = $r;

    $out = [];
    $d = new DateTime($by === 'month' ? substr($from, 0, 7) . '-01' : $from);
    $akhir = new DateTime($to);
    while ($d <= $akhir) {
        $k = $d->format($by === 'month' ? 'Y-m' : 'Y-m-d');
        $out[$k] = [
            'hasil'   => (float)($ada[$k]['hasil'] ?? 0),
            'pesanan' => (int)($ada[$k]['pesanan'] ?? 0),
            'unit'    => (int)($ada[$k]['unit'] ?? 0),
        ];
        $d->modify($by === 'month' ? '+1 month' : '+1 day');
    }
    return $out;
}

/** Jualan mengikut produk (dari order_items, jadi nama/SKU ikut masa jualan). */
function report_by_product(string $from, string $to): array
{
    [$w, $p] = report_where($from, $to);
    $st = db()->prepare("SELECT oi.sku, MAX(oi.name) name, SUM(oi.qty) unit, SUM(oi.line_total) hasil
        FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE $w GROUP BY oi.sku ORDER BY hasil DESC");
    $st->execute($p);
    return $st->fetchAll();
}

/** Jualan dikumpul ikut satu lajur orders yang dibenarkan (payment_method, state, region, courier). */
function report_by(string $col, string $from, string $to): array
{
    if (!in_array($col, ['payment_method', 'state', 'region', 'courier'], true)) return [];
    [$w, $p] = report_where($from, $to);
    $st = db()->prepare("SELECT o.$col k, COUNT(*) pesanan, SUM(o.total) hasil FROM orders o WHERE $w GROUP BY o.$col ORDER BY hasil DESC");
    $st->execute($p);
    return $st->fetchAll();
}

/** Bilangan pesanan dicipta dalam julat, ikut status (termasuk batal dan belum bayar). */
function report_status_counts(string $from, string $to): array
{
    $st = db()->prepare('SELECT status, COUNT(*) c FROM orders WHERE created_at >= ? AND created_at < (? + INTERVAL 1 DAY) GROUP BY status');
    $st->execute([$from, $to]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}
