<?php
declare(strict_types=1);

/**
 * Leader & Agent: link jualan (?r=KOD) dan komisen.
 *
 * Pembeli sentiasa membayar harga biasa. Komisen penjual = harga jualan tolak
 * harga leader/agent produk itu, dikira di server masa checkout dan disimpan
 * dalam commissions, jadi harga yang ditukar kemudian tidak mengubah pesanan lama.
 *
 * Keadaan komisen TIDAK disimpan; ia dibaca daripada orders.status (lihat
 * SELLER_SQL_*). Pesanan boleh berubah status dari banyak tempat (webhook SPX,
 * J&T, admin, batal), jadi salinan status di sini pasti akan tersasar.
 */
const SELLER_REF_COOKIE = 'ASREF';
const SELLER_REF_DAYS   = 30;
const SELLER_PIN_FAILS  = 5;    // cubaan gagal bagi satu telefon dalam 15 minit
const SELLER_PIN_DAILY  = 20;   // cubaan gagal bagi satu telefon dalam 24 jam
const SELLER_IP_FAILS   = 20;   // cubaan gagal bagi satu IP dalam 15 minit

/** Boleh dibayar: parcel sudah sampai (SELESAI) dan belum masuk mana-mana bayaran. */
const SELLER_SQL_EARNED = "(o.status = 'completed' AND c.payout_id IS NULL)";
/** Sudah dibayar tetapi pesanan kemudiannya dibatalkan: ditolak daripada bayaran seterusnya. */
const SELLER_SQL_CLAW   = "(o.status = 'cancelled' AND c.payout_id IS NOT NULL AND c.claw_payout_id IS NULL)";

/** Jenis penjual => [label, lajur harga dalam products]. */
function seller_types(): array
{
    return ['leader' => ['Leader', 'price_leader'], 'agent' => ['Agent', 'price_agent']];
}
function seller_type_label(string $t): string { return seller_types()[$t][0] ?? $t; }

/**
 * Cipta jadual dan lajur jika belum ada (DB live tidak menerima schema.sql secara
 * automatik). Dipanggil dari halaman admin sahaja. Mengandungi DDL, jadi jangan
 * panggil di dalam transaction.
 */
function seller_schema(): void
{
    if (setting('seller_schema') === '1') return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS sellers (
        id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code       VARCHAR(20)  NOT NULL UNIQUE,
        name       VARCHAR(120) NOT NULL,
        phone      VARCHAR(20)  NOT NULL UNIQUE,
        type       ENUM('leader','agent') NOT NULL,
        pin_hash   VARCHAR(255) NOT NULL,
        active     TINYINT(1) NOT NULL DEFAULT 1,
        last_login DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS commissions (
        id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        order_id       INT UNSIGNED NOT NULL UNIQUE,
        seller_id      INT UNSIGNED NOT NULL,
        seller_type    ENUM('leader','agent') NOT NULL,
        units          INT NOT NULL,
        amount         DECIMAL(10,2) NOT NULL,
        payout_id      INT UNSIGNED NULL,
        claw_payout_id INT UNSIGNED NULL,
        created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_seller (seller_id, payout_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS commission_payouts (
        id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        seller_id  INT UNSIGNED NOT NULL,
        amount     DECIMAL(10,2) NOT NULL,
        reference  VARCHAR(80) NOT NULL DEFAULT '',
        admin_id   INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_seller (seller_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS seller_logins (
        id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ip         VARCHAR(45) NOT NULL,
        phone_hash CHAR(64)    NOT NULL,
        success    TINYINT(1)  NOT NULL DEFAULT 0,
        created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ip_time (ip, created_at), KEY idx_phone_time (phone_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ada = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'products' AND COLUMN_NAME IN ('price_leader','price_agent')")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['price_agent', 'price_leader'] as $c) {
        if (!in_array($c, $ada, true)) $pdo->exec("ALTER TABLE products ADD COLUMN $c DECIMAL(10,2) NULL AFTER compare_price");
    }
    setting_set('seller_schema', '1');
    settings_all(true);
}

function seller_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM sellers WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function seller_code_clean(string $s): string
{
    return substr(strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $s)), 0, 20);
}

/** Penjual aktif bagi satu kod; null jika tiada atau jika ciri ini belum disediakan. */
function seller_by_code(string $code): ?array
{
    $code = seller_code_clean($code);
    if ($code === '') return null;
    try {
        $st = db()->prepare('SELECT * FROM sellers WHERE code = ? AND active = 1');
        $st->execute([$code]);
        return $st->fetch() ?: null;
    } catch (PDOException $ex) {
        if ($ex->getCode() === '42S02') return null;   // jadual belum wujud
        throw $ex;
    }
}

function seller_link(array $s): string { return url('?r=' . rawurlencode($s['code'])); }

/** Komisen sebotol; 0 jika harga jenis itu belum diisi atau tidak lebih rendah. */
function seller_unit_commission(array $product, string $type): float
{
    $harga = $product[seller_types()[$type][1] ?? ''] ?? null;
    if ($harga === null) return 0.0;
    return max(0.0, round((float)$product['price'] - (float)$harga, 2));
}

/* ---------- Link jualan ---------- */

/** Ingat penjual daripada ?r=KOD selama 30 hari. Link terakhir yang ditekan menang. Panggil sebelum sebarang output. */
function seller_ref_capture(): void
{
    $r = $_GET['r'] ?? '';
    if (!is_string($r) || $r === '') return;
    try { $s = seller_by_code($r); } catch (Throwable $ex) { error_log('seller_ref: ' . $ex->getMessage()); return; }
    if (!$s) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie(SELLER_REF_COOKIE, $s['code'], ['expires' => time() + SELLER_REF_DAYS * 86400, 'path' => '/',
        'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
}

/**
 * Rekod komisen bagi pesanan baharu. $lines = [[baris products, kuantiti], ...].
 * Kegagalan di sini tidak boleh menggagalkan pesanan pembeli; ia dicatat sahaja.
 */
function seller_record_sale(int $orderId, array $lines): void
{
    $code = $_COOKIE[SELLER_REF_COOKIE] ?? '';
    if (!is_string($code) || $code === '') return;
    try {
        $s = seller_by_code($code);
        if (!$s) return;
        $units = 0; $jum = 0.0;
        foreach ($lines as [$p, $q]) {
            $units += (int)$q;
            $jum   += (int)$q * seller_unit_commission($p, $s['type']);
        }
        db()->prepare('INSERT INTO commissions (order_id, seller_id, seller_type, units, amount) VALUES (?,?,?,?,?)')
            ->execute([$orderId, $s['id'], $s['type'], $units, round($jum, 2)]);
    } catch (Throwable $ex) {
        error_log('seller_record_sale pesanan ' . $orderId . ': ' . $ex->getMessage());
    }
}

/** Komisen + penjual bagi satu pesanan (halaman pesanan admin). */
function seller_of_order(int $orderId): ?array
{
    try {
        $st = db()->prepare('SELECT c.*, s.name, s.code FROM commissions c JOIN sellers s ON s.id = c.seller_id WHERE c.order_id = ?');
        $st->execute([$orderId]);
        return $st->fetch() ?: null;
    } catch (PDOException $ex) {
        if ($ex->getCode() === '42S02') return null;
        throw $ex;
    }
}

/* ---------- Baki dan bayaran komisen ---------- */

/** [seller_id => ['units','menunggu','boleh','dibayar']]; $id = satu penjual sahaja. 'boleh' boleh jadi negatif (tolakan). */
function seller_totals(?int $id = null): array
{
    $st = db()->prepare('SELECT c.seller_id,
            SUM(IF(' . SQL_JUALAN . ', c.units, 0)) units,
            SUM(IF(o.status IN (\'paid\',\'shipped\') AND c.payout_id IS NULL, c.amount, 0)) menunggu,
            SUM(IF(' . SELLER_SQL_EARNED . ', c.amount, 0)) - SUM(IF(' . SELLER_SQL_CLAW . ', c.amount, 0)) boleh
        FROM commissions c JOIN orders o ON o.id = c.order_id' . ($id !== null ? ' WHERE c.seller_id = ?' : '') . ' GROUP BY c.seller_id');
    $st->execute($id !== null ? [$id] : []);
    $out = [];
    foreach ($st->fetchAll() as $r) $out[(int)$r['seller_id']] = $r + ['dibayar' => 0];
    $st = db()->prepare('SELECT seller_id, SUM(amount) FROM commission_payouts' . ($id !== null ? ' WHERE seller_id = ?' : '') . ' GROUP BY seller_id');
    $st->execute($id !== null ? [$id] : []);
    foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $sid => $v) $out[(int)$sid]['dibayar'] = $v;
    return $out;
}
function seller_total(int $id): array
{
    return (seller_totals($id)[$id] ?? []) + ['units' => 0, 'menunggu' => 0, 'boleh' => 0, 'dibayar' => 0];
}

/**
 * Rekod bahawa komisen sudah ditransfer. $expected ialah jumlah yang dilihat admin
 * di skrin: jika baki sudah berubah (parcel lain sampai, pesanan batal, atau butang
 * ditekan dua kali) tiada apa direkod, supaya jumlah transfer dan rekod sentiasa sama.
 */
function seller_pay(int $sellerId, float $expected, string $ref, ?int $adminId): float
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT id FROM sellers WHERE id = ? FOR UPDATE');
        $st->execute([$sellerId]);
        if (!$st->fetchColumn()) throw new RuntimeException('Penjual tidak dijumpai.');
        $st = $pdo->prepare('SELECT c.id, c.amount, ' . SELLER_SQL_EARNED . ' earned FROM commissions c JOIN orders o ON o.id = c.order_id
            WHERE c.seller_id = ? AND (' . SELLER_SQL_EARNED . ' OR ' . SELLER_SQL_CLAW . ') FOR UPDATE');
        $st->execute([$sellerId]);
        $sen = 0; $bayar = $tolak = [];
        foreach ($st->fetchAll() as $r) {
            $a = (int)round((float)$r['amount'] * 100);
            if ((int)$r['earned']) { $sen += $a; $bayar[] = (int)$r['id']; } else { $sen -= $a; $tolak[] = (int)$r['id']; }
        }
        if ($sen !== (int)round($expected * 100)) {
            throw new RuntimeException('Baki komisen sudah berubah kepada ' . money($sen / 100) . '. Semak semula sebelum merekod bayaran.');
        }
        if ($sen <= 0) throw new RuntimeException('Tiada komisen untuk dibayar.');
        $pdo->prepare('INSERT INTO commission_payouts (seller_id, amount, reference, admin_id) VALUES (?,?,?,?)')
            ->execute([$sellerId, $sen / 100, mb_substr($ref, 0, 80), $adminId]);
        $pid = (int)$pdo->lastInsertId();
        if ($bayar) $pdo->exec("UPDATE commissions SET payout_id = $pid WHERE id IN (" . implode(',', $bayar) . ')');
        if ($tolak) $pdo->exec("UPDATE commissions SET claw_payout_id = $pid WHERE id IN (" . implode(',', $tolak) . ')');
        $pdo->commit();
        return $sen / 100;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}

function seller_sales(int $sellerId, int $limit = 200): array
{
    $st = db()->prepare('SELECT c.*, o.order_no, o.customer_name, o.status, o.created_at order_at FROM commissions c JOIN orders o ON o.id = c.order_id
        WHERE c.seller_id = ? ORDER BY c.id DESC LIMIT ' . max(1, $limit));
    $st->execute([$sellerId]);
    return $st->fetchAll();
}
function seller_payouts(int $sellerId): array
{
    $st = db()->prepare('SELECT * FROM commission_payouts WHERE seller_id = ? ORDER BY id DESC LIMIT 100');
    $st->execute([$sellerId]);
    return $st->fetchAll();
}

/** Label keadaan komisen bagi satu baris seller_sales(). */
function seller_sale_state(array $r): string
{
    if ($r['status'] === 'cancelled') return $r['payout_id'] ? 'Batal, komisen ditolak semula' : 'Batal';
    if ($r['payout_id'])              return 'Komisen dibayar';
    if ($r['status'] === 'completed') return 'Boleh dibayar';
    if (in_array($r['status'], ['paid', 'shipped'], true)) return 'Menunggu parcel sampai';
    return 'Customer belum bayar';
}

/** Nama pertama sahaja: penjual tidak perlu data peribadi penuh pembeli. */
function seller_short_name(string $n): string
{
    $w = preg_split('/\s+/u', trim($n)) ?: [''];
    return mb_substr($w[0], 0, 20);
}

/* ---------- Akses penjual (penjual.php): telefon + PIN ---------- */

function seller_pin_new(): string { return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT); }

/** Pulang mesej ralat, atau '' jika berjaya. Mesej sama untuk telefon tiada, PIN salah dan akaun ditutup. */
function seller_login(string $phone, string $pin): string
{
    $tel = norm_phone($phone); $ip = client_ip(); $h = hash('sha256', $tel);
    try {
        $st = db()->prepare('SELECT
            (SELECT COUNT(*) FROM seller_logins WHERE phone_hash = ? AND success = 0 AND created_at > (NOW() - INTERVAL 15 MINUTE)),
            (SELECT COUNT(*) FROM seller_logins WHERE phone_hash = ? AND success = 0 AND created_at > (NOW() - INTERVAL 1 DAY)),
            (SELECT COUNT(*) FROM seller_logins WHERE ip = ? AND success = 0 AND created_at > (NOW() - INTERVAL 15 MINUTE))');
        $st->execute([$h, $h, $ip]);
        $c = $st->fetch(PDO::FETCH_NUM);
        if ((int)$c[0] >= SELLER_PIN_FAILS || (int)$c[1] >= SELLER_PIN_DAILY || (int)$c[2] >= SELLER_IP_FAILS) {
            return 'Terlalu banyak cubaan. Cuba lagi kemudian atau hubungi HQ.';
        }
        $st = db()->prepare('SELECT * FROM sellers WHERE phone = ?');
        $st->execute([$tel]);
        $s  = $st->fetch() ?: null;
        // Sentiasa jalankan password_verify supaya masa respons sekata.
        $ok = password_verify($pin, $s['pin_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuJ3Zr0m4c8m8i0l1b7y0c8m8i0l1b7y0') && $s && (int)$s['active'];
        db()->prepare('INSERT INTO seller_logins (ip, phone_hash, success) VALUES (?,?,?)')->execute([$ip, $h, $ok ? 1 : 0]);
        if (random_int(1, 50) === 1) db()->exec('DELETE FROM seller_logins WHERE created_at < (NOW() - INTERVAL 7 DAY)');
        if (!$ok) return 'No. telefon atau PIN tidak betul.';
        session_regenerate_id(true);
        $_SESSION['seller_id']  = (int)$s['id'];
        $_SESSION['seller_key'] = hash('sha256', $s['pin_hash']);
        db()->prepare('UPDATE sellers SET last_login = NOW() WHERE id = ?')->execute([$s['id']]);
        return '';
    } catch (Throwable $ex) {
        error_log('seller_login: ' . $ex->getMessage());
        return 'Log masuk tidak tersedia buat masa ini. Sila hubungi HQ.';
    }
}

/** Penjual yang sedang log masuk. PIN yang di-reset atau akaun yang ditutup terus menamatkan sesi. */
function seller_current(): ?array
{
    if (empty($_SESSION['seller_id'])) return null;
    $s = seller_find((int)$_SESSION['seller_id']);
    if ($s && (int)$s['active'] && hash_equals((string)($_SESSION['seller_key'] ?? ''), hash('sha256', $s['pin_hash']))) return $s;
    seller_logout();
    return null;
}
function seller_logout(): void { unset($_SESSION['seller_id'], $_SESSION['seller_key']); }
