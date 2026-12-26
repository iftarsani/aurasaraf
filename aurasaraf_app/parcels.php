<?php
declare(strict_types=1);

/**
 * Parcel SPX yang dibuat di luar website (WhatsApp, leader/agent), diimport dari
 * fail Excel SPX di admin/parcels.php supaya pembeli boleh semak di semak.php
 * dengan no. telefon sahaja. Jadual ini berasingan: ia tidak menyentuh orders,
 * stok, laporan atau komisen.
 */
const PARCEL_MAX_FILE = 5 * 1048576;
const PARCEL_MAX_XML  = 40 * 1048576;   // had selepas dinyahmampat (zip bomb)
const PARCEL_MAX_ROWS = 20000;
const PARCEL_KEEP_DAYS = 180;           // dipadam selepas ini; sama dengan teks polisi privasi
const PARCEL_IP_HOUR  = 30;             // no. telefon berlainan yang boleh disemak satu IP sejam

/** Tajuk lajur SPX (huruf kecil) => medan. Empat yang pertama wajib. */
const PARCEL_COLS = [
    'tracking no.' => 'tracking', 'tracking status' => 'status', 'recipient name' => 'name', 'recipient phone number' => 'phone',
    'create time' => 'created', 'delivered time' => 'delivered', 'item in parcel' => 'item', 'no. of item in parcel' => 'qty',
];

/** Cipta jadual jika belum ada. Halaman admin sahaja; jangan panggil dalam transaction. */
function parcel_schema(): void
{
    if (setting('parcel_schema') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS parcels (
        id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tracking_no  VARCHAR(40)  NOT NULL UNIQUE,
        status       VARCHAR(60)  NOT NULL DEFAULT '',
        name         VARCHAR(120) NOT NULL DEFAULT '',
        phone        VARCHAR(20)  NOT NULL,
        item         VARCHAR(190) NOT NULL DEFAULT '',
        qty          INT UNSIGNED NOT NULL DEFAULT 0,
        spx_at       DATETIME NULL,
        delivered_at DATETIME NULL,
        created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_phone (phone, spx_at), KEY idx_spx_at (spx_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    setting_set('parcel_schema', '1');
    settings_all(true);
}

/* ---------- Baca .xlsx (tanpa ZipArchive, yang tiada di sesetengah server) ---------- */

/** Satu fail di dalam zip; null jika tiada. */
function xlsx_part(string $zip, string $name): ?string
{
    $end = strrpos($zip, "PK\x05\x06");
    if ($end === false || strlen($zip) < $end + 22) throw new RuntimeException('Fail ini bukan Excel .xlsx yang sah.');
    $e = unpack('vn/Vsize/Vofs', substr($zip, $end + 10, 10));
    $p = $e['ofs'];
    for ($i = 0; $i < $e['n']; $i++) {
        if (substr($zip, $p, 4) !== "PK\x01\x02" || strlen($zip) < $p + 46) break;
        $h = unpack('vmethod/x8/Vcsize/Vsize/vnlen/vxlen/vclen/x8/Vofs', substr($zip, $p + 10, 36));
        if (substr($zip, $p + 46, $h['nlen']) === $name) {
            if ($h['size'] > PARCEL_MAX_XML) throw new RuntimeException('Fail Excel terlalu besar.');
            $l   = unpack('vn/vx', substr($zip, $h['ofs'] + 26, 4));
            $raw = substr($zip, $h['ofs'] + 30 + $l['n'] + $l['x'], $h['csize']);
            if ($h['method'] === 0) return $raw;
            $out = $h['method'] === 8 ? @gzinflate($raw, PARCEL_MAX_XML) : false;
            if ($out === false) throw new RuntimeException('Fail Excel rosak. Muat turun semula dari SPX.');
            return $out;
        }
        $p += 46 + $h['nlen'] + $h['xlen'] + $h['clen'];
    }
    return null;
}

function xlsx_xml(string $s): SimpleXMLElement
{
    $x = @simplexml_load_string($s, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
    if ($x === false) throw new RuntimeException('Fail Excel rosak. Muat turun semula dari SPX.');
    return $x;
}

/** Teks <si>/<is>: <t> terus atau beberapa <r><t>. */
function xlsx_text(SimpleXMLElement $n): string
{
    $s = (string)$n->t;
    foreach ($n->r as $r) $s .= (string)$r->t;
    return $s;
}

/** Baris helaian pertama: [[huruf lajur => teks], ...]. */
function xlsx_rows(string $zip): array
{
    if (strncmp($zip, "PK", 2) !== 0) throw new RuntimeException('Fail ini bukan Excel .xlsx. Jika fail .xls atau .csv, buka dalam Excel dan simpan semula sebagai .xlsx.');
    // Laluan helaian pertama dibaca dari workbook; ada pengeksport yang tidak guna nama sheet1.xml.
    $path = 'xl/worksheets/sheet1.xml';
    $wb = xlsx_part($zip, 'xl/workbook.xml'); $rel = xlsx_part($zip, 'xl/_rels/workbook.xml.rels');
    if ($wb !== null && $rel !== null) {
        $sheet = xlsx_xml($wb)->sheets->sheet[0] ?? null;
        $rid = $sheet ? (string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
        foreach (xlsx_xml($rel)->Relationship as $r) {
            if ((string)$r['Id'] === $rid) { $t = (string)$r['Target']; $path = $t[0] === '/' ? substr($t, 1) : 'xl/' . $t; }
        }
    }
    $xml = xlsx_part($zip, $path);
    if ($xml === null) throw new RuntimeException('Tiada helaian dalam fail Excel ini.');
    $ss = [];
    if (($s = xlsx_part($zip, 'xl/sharedStrings.xml')) !== null) foreach (xlsx_xml($s)->si as $si) $ss[] = xlsx_text($si);
    $rows = [];
    foreach (xlsx_xml($xml)->sheetData->row as $row) {
        if (count($rows) > PARCEL_MAX_ROWS) throw new RuntimeException('Terlalu banyak baris. Pecahkan kepada beberapa fail.');
        $r = []; $i = 0;
        foreach ($row->c as $c) {
            $i++;
            $k = preg_replace('/\d+/', '', (string)$c['r']) ?: chr(64 + min($i, 26));
            $r[$k] = trim(match ((string)$c['t']) {
                's' => $ss[(int)$c->v] ?? '', 'inlineStr' => xlsx_text($c->is), default => (string)$c->v,
            });
        }
        $rows[] = $r;
    }
    return $rows;
}

/** "2026-12-24 11:30" atau nombor siri Excel => Y-m-d H:i:s; null jika kosong / tidak dikenali. */
function parcel_date(string $s): ?string
{
    if ($s === '') return null;
    if (is_numeric($s)) return (float)$s > 20000 && (float)$s < 80000 ? gmdate('Y-m-d H:i:s', (int)round(((float)$s - 25569) * 86400)) : null;
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y/m/d H:i:s', 'Y/m/d H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd-m-Y H:i:s', 'd-m-Y H:i', 'Y-m-d', 'd/m/Y'] as $f) {
        $d = DateTime::createFromFormat('!' . $f, $s);
        if ($d && $d->format($f) === $s) return $d->format('Y-m-d H:i:s');
    }
    return null;
}

/**
 * Import fail SPX. Fail sama boleh dimuat naik berulang kali: setiap no. tracking
 * satu baris sahaja, statusnya dikemas kini. Fail lama tidak boleh mengundurkan
 * parcel yang sudah diterima. Pulang ['baru','kemas','sama','langkau' => [sebab => bil]].
 */
function parcel_import(string $zip): array
{
    $rows = xlsx_rows($zip); $map = []; $mula = 0;
    foreach (array_slice($rows, 0, 15, true) as $i => $r) {   // tajuk mungkin bukan di baris pertama
        $m = [];
        foreach ($r as $k => $v) { $f = PARCEL_COLS[mb_strtolower(preg_replace('/\s+/u', ' ', $v))] ?? null; if ($f !== null) $m[$f] ??= $k; }
        if (count($m) > count($map)) { $map = $m; $mula = $i + 1; }
    }
    $tiada = [];
    foreach (array_slice(PARCEL_COLS, 0, 4, true) as $t => $f) if (!isset($map[$f])) $tiada[] = ucwords($t);
    if ($tiada) throw new RuntimeException('Lajur ini tiada dalam fail: ' . implode(', ', $tiada) . '. Guna fail Excel asal dari SPX.');

    $h = ['baru' => 0, 'kemas' => 0, 'sama' => 0, 'langkau' => []];
    $pdo = db(); $pdo->beginTransaction();
    try {
        $cari = $pdo->prepare('SELECT * FROM parcels WHERE tracking_no = ?');
        $ins  = $pdo->prepare('INSERT INTO parcels (status, name, phone, item, qty, spx_at, delivered_at, tracking_no) VALUES (?,?,?,?,?,?,?,?)');
        $upd  = $pdo->prepare('UPDATE parcels SET status=?, name=?, phone=?, item=?, qty=?, spx_at=?, delivered_at=? WHERE tracking_no=?');
        foreach (array_slice($rows, $mula) as $r) {
            $g = fn(string $f): string => isset($map[$f]) ? (string)($r[$map[$f]] ?? '') : '';
            if (implode('', $r) === '') continue;
            $no = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $g('tracking')));
            $tp = $g('phone');
            if (preg_match('/^\d(\.\d+)?E\+?\d+$/i', $tp)) $tp = number_format((float)$tp, 0, '', '');   // sel nombor
            $tel = str_contains($tp, '*') ? '' : norm_phone($tp);
            $sebab = strlen($no) < 6 || strlen($no) > 40 ? 'tiada no. tracking'
                : (str_contains($tp, '*') ? 'no. telefon bertutup ***' : (strlen($tel) < 10 || strlen($tel) > 15 ? 'no. telefon tidak lengkap' : ''));
            if ($sebab !== '') { $h['langkau'][$sebab] = ($h['langkau'][$sebab] ?? 0) + 1; continue; }
            $d = [mb_substr($g('status'), 0, 60), mb_substr($g('name'), 0, 120), $tel, mb_substr($g('item'), 0, 190), max(0, min(9999, (int)$g('qty'))),
                  parcel_date($g('created')), parcel_date($g('delivered'))];
            $cari->execute([$no]); $ada = $cari->fetch();
            if (!$ada) { $ins->execute([...$d, $no]); $h['baru']++; continue; }
            $lama = [$ada['status'], $ada['name'], $ada['phone'], $ada['item'], (int)$ada['qty'], $ada['spx_at'], $ada['delivered_at']];
            if ($lama === $d || (parcel_stage($ada)[0] === 3 && parcel_stage(['status' => $d[0], 'delivered_at' => $d[6]])[0] !== 3)) { $h['sama']++; continue; }
            $upd->execute([...$d, $no]); $h['kemas']++;
        }
        $pdo->exec('DELETE FROM parcels WHERE COALESCE(spx_at, created_at) < (NOW() - INTERVAL ' . PARCEL_KEEP_DAYS . ' DAY)');
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    return $h;
}

/* ---------- Paparan ---------- */

/** [aras 1 dibungkus / 2 dipos / 3 diterima / null bermasalah, label Melayu, kelas badge]. */
function parcel_stage(array $p): array
{
    $s = strtolower((string)$p['status']);
    if (preg_match('/cancel/', $s))                       return [null, 'Dibatalkan', 'bad'];
    if (preg_match('/return/', $s))                       return [null, 'Dipulangkan ke pengirim', 'bad'];
    if (preg_match('/lost|damag/', $s))                   return [null, 'Ada masalah, hubungi kami', 'bad'];
    if (preg_match('/undeliver|fail|hold|unsuccess/', $s)) return [preg_match('/pickup/', $s) ? 1 : 2, preg_match('/pickup/', $s) ? 'Menunggu kurier' : 'Penghantaran tertangguh', ''];
    if (!empty($p['delivered_at']) || preg_match('/^delivered|^completed/', $s)) return [3, 'Telah diterima', 'ok'];
    if ($s === '' || preg_match('/pending|created|ready|await|waiting/', $s)) return [1, 'Menunggu kurier', ''];
    if (preg_match('/out for delivery|delivering/', $s))  return [2, 'Sedang dihantar kepada anda', ''];
    return [2, 'Dalam penghantaran', ''];
}

/** "Nur Aisyah" => "Nur** A." Nama penuh tidak pernah dipaparkan kepada orang awam. */
function parcel_mask(string $n): string
{
    $w = preg_split('/\s+/u', trim($n), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$w) return 'Pelanggan';
    $a = mb_substr($w[0], 0, mb_strlen($w[0]) >= 3 ? 3 : 1) . '**';
    return $a . (isset($w[1]) ? ' ' . mb_strtoupper(mb_substr($w[1], 0, 1)) . '.' : '');
}

function parcel_day(?string $d): string
{
    if (!$d) return '';
    $t = strtotime($d);
    return date('j', $t) . ' ' . ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ogos', 'Sep', 'Okt', 'Nov', 'Dis'][(int)date('n', $t) - 1] . ' ' . date('Y', $t);
}

/** Semakan pembeli dengan no. telefon sahaja. Pulang [parcel[], mesej ralat]. Had kadar sama jadual dengan order_lookup(). */
function parcel_lookup(string $phone): array
{
    $tel = norm_phone($phone);
    if (strlen($tel) < 10 || strlen($tel) > 15) return [[], 'Sila isi nombor telefon yang lengkap.'];
    $ip = client_ip(); $hash = hash('sha256', $tel); $kunci = 'T' . substr($hash, 0, 19);
    try {
        $sibuk = order_lookup_blocked($ip, $kunci, $hash);
        if (!$sibuk) {
            $st = db()->prepare('SELECT COUNT(DISTINCT phone_hash) FROM order_lookups WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
            $st->execute([$ip]); $sibuk = (int)$st->fetchColumn() >= PARCEL_IP_HOUR;
        }
        if ($sibuk) return [[], 'Terlalu banyak cubaan. Sila cuba lagi kemudian atau hubungi kami melalui WhatsApp.'];
        $rows = [];
        if (setting('parcel_schema') === '1') {
            $st = db()->prepare('SELECT * FROM parcels WHERE phone = ? ORDER BY spx_at DESC, id DESC LIMIT 10');
            $st->execute([$tel]); $rows = $st->fetchAll();
        }
        db()->prepare('INSERT INTO order_lookups (ip, order_no, phone_hash, success) VALUES (?, ?, ?, ?)')->execute([$ip, $kunci, $hash, $rows ? 1 : 0]);
        if (random_int(1, 50) === 1) db()->exec('DELETE FROM order_lookups WHERE created_at < (NOW() - INTERVAL 7 DAY)');
    } catch (Throwable $ex) {
        error_log('parcel_lookup: ' . $ex->getMessage());
        return [[], 'Semakan tidak tersedia buat masa ini. Sila hubungi kami melalui WhatsApp.'];
    }
    return $rows ? [$rows, ''] : [[], 'Tiada parcel dijumpai untuk nombor ini. Jika baru memesan, cuba lagi esok. Jika anda memesan di website, isi nombor pesanan juga.'];
}
