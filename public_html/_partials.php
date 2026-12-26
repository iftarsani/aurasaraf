<?php
/** Komponen kongsi untuk halaman awam. */
function bottle_svg(): string
{
    return '<svg viewBox="0 0 200 380" role="img" aria-label="Botol Minyak Aura Saraf 30ml" class="bottle">
<defs><linearGradient id="cap" x1="0" x2="1"><stop offset="0" stop-color="#8a6416"/><stop offset=".35" stop-color="#f1d27a"/><stop offset=".7" stop-color="#b4841a"/><stop offset="1" stop-color="#7a560f"/></linearGradient>
<linearGradient id="oil" x1="0" x2="1"><stop offset="0" stop-color="#e6d37a"/><stop offset=".5" stop-color="#f6ebaa"/><stop offset="1" stop-color="#d9c25c"/></linearGradient></defs>
<rect x="62" y="6" width="76" height="70" rx="8" fill="url(#cap)"/><g stroke="#7a560f" stroke-opacity=".35"><line x1="62" y1="52" x2="138" y2="52"/><line x1="62" y1="60" x2="138" y2="60"/><line x1="62" y1="68" x2="138" y2="68"/></g>
<rect x="70" y="76" width="60" height="22" fill="#eef3ea" opacity=".9"/>
<path d="M70 98 C40 108 30 124 30 150 V340 a26 26 0 0 0 26 26 H144 a26 26 0 0 0 26-26 V150 C170 124 160 108 130 98 Z" fill="url(#oil)" stroke="#cdbb63"/>
<rect x="30" y="160" width="140" height="166" fill="#5c1424"/><rect x="30" y="160" width="140" height="5" fill="#e8b54d"/><rect x="30" y="321" width="140" height="5" fill="#e8b54d"/>
<text x="100" y="196" text-anchor="middle" font-family="Gloock,Georgia,serif" font-size="13" letter-spacing="2" fill="#e8b54d">MINYAK</text>
<text x="100" y="228" text-anchor="middle" font-family="Gloock,Georgia,serif" font-size="31" fill="#fff4d9">AURA</text>
<text x="100" y="259" text-anchor="middle" font-family="Gloock,Georgia,serif" font-size="31" fill="#fff4d9">SARAF</text>
<path d="M62 274H92M108 274H138" stroke="#e8b54d"/><path d="M100 268l6 6-6 6-6-6Z" fill="#e8b54d"/>
<text x="100" y="302" text-anchor="middle" font-family="Poppins,sans-serif" font-size="9" fill="#fff4d9">Kegunaan luaran sahaja · 30ml</text>
<rect x="44" y="120" width="10" height="220" rx="5" fill="#fff" opacity=".28"/></svg>';
}

/** Ikon garis kecil (24×24) untuk storefront; warna ikut teks. */
function ikon(string $nama): string
{
    static $path = [
        'lori'    => '<path d="M2.5 6h11v10h-11zM13.500 9.500H18l3.500 3.500v3h-8z"/><circle cx="7" cy="17.500" r="2"/><circle cx="17" cy="17.500" r="2"/>',
        'kunci'   => '<rect x="4.500" y="10.500" width="15" height="10" rx="2"/><path d="M8 10.500V7.500a4 4 0 0 1 8 0v3M12 14.500v2.500"/>',
        'daun'    => '<path d="M5 19C4 10 9 4.500 20 4c.5 10.500-5 16-13.500 14.500M5 19c2-5 5-8 9.500-10"/>',
        'sembang' => '<path d="M4 5h16v11h-9l-4.500 4v-4H4zM8 9.500h8M8 12.500h5"/>',
        'lari'    => '<circle cx="14.500" cy="4.500" r="2"/><path d="M6 9.500l4-2 4 1.500 2 3 3.500 1M14 9l-2.500 5 3.500 2.500-.5 5M11.500 14 9 17H4.500"/>',
        'bahu'    => '<circle cx="12" cy="5.500" r="3"/><path d="M4 21v-5c0-3.500 3-5 8-5s8 1.500 8 5v5M8 21v-4M16 21v-4"/>',
        'lutut'   => '<path d="M9 2.500 8 10c-.3 2 .5 3 1.500 4.500L8.500 21.500M15 2.500l1 7c.5 3-1.500 4-2 6l.5 6"/><path d="M9.800 11.500c1.500-1.200 3-1.200 4.200 0"/>',
        'bulan'   => '<path d="M19.500 14.500A8 8 0 0 1 9.500 4.500a8 8 0 1 0 10 10zM16 4v3M14.500 5.500h3"/>',
        'botol'   => '<path d="M9.500 2.500h5M10.500 2.500v6L5.500 18a2.500 2.500 0 0 0 2.200 3.500h8.600a2.500 2.500 0 0 0 2.200-3.500l-5-9.500v-6M7.800 14.500h8.400"/><path d="M11.500 18.500c.2-1.600 1.200-2.400 3-2.400-.1 1.700-1.200 2.600-3 2.400z"/>',
        'amaran'  => '<path d="M12 3.500 22 20.500H2zM12 10v5M12 17.500v.1"/>',
        'kilang'  => '<path d="M3 21V10.500L9 14v-3.500l6 3.500V4h4l1.500 17zM7 17.500h2M12 17.500h2"/>',
        'Facebook'  => '<path fill="currentColor" stroke="none" d="M13.800 21v-8h2.700l.5-3.300h-3.200V7.600c0-1 .4-1.800 1.900-1.800h1.500V2.900c-.4-.1-1.300-.2-2.300-.2-2.600 0-4.400 1.600-4.400 4.500v2.500H7.600V13h2.900v8z"/>',
        'Instagram' => '<rect x="3.500" y="3.500" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17" cy="7" r=".6" fill="currentColor"/>',
        'TikTok'    => '<path fill="currentColor" stroke="none" d="M16 2.500c.3 2.500 1.800 4.200 4.300 4.400v3.200c-1.600.1-3-.4-4.300-1.200v6.200c0 4.200-2.900 6.400-5.900 6.400-3.300 0-5.900-2.600-5.900-5.800 0-3.600 3-6.100 6.700-5.700v3.300c-1.800-.4-3.400.7-3.400 2.400 0 1.500 1.200 2.500 2.500 2.500 1.600 0 2.600-1.100 2.600-3V2.500z"/>',
        'Threads'   => '<path d="M18.600 9C17.800 5 15.500 3 12 3c-5 0-7.500 3.500-7.500 9s2.500 9 7.500 9c4 0 6.800-2 6.800-5.200 0-3-2.800-4.800-6.600-4.600-2.500.1-4 1.300-3.900 3 .1 1.500 1.400 2.500 3.200 2.400 2.500-.1 3.700-2 3.400-5-.2-2-1.300-3.100-3-3.100-1.300 0-2.300.5-2.900 1.500"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.500" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($path[$nama] ?? '') . '</svg>';
}

/** Nombor telefon untuk paparan: 0187681205 → 018-768 1205. Format lain dikekalkan. */
function tel_papar(string $no): string
{
    $d = preg_replace('/\D/', '', $no);
    if (strncmp($d, '60', 2) === 0) $d = substr($d, 1);
    return preg_match('/^(01\d)(\d{3,4})(\d{4})$/', $d, $m) ? "$m[1]-$m[2] $m[3]" : $no;
}

function page_head(string $title, string $desc = ''): void
{ ?>
<!doctype html>
<html lang="ms">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#400a0c">
<title><?= e($title) ?></title>
<?php if ($desc): ?><meta name="description" content="<?= e($desc) ?>"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Gloock&family=Poppins:wght@400;500;600&family=Young+Serif&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('assets/style.css')) ?>">
<link rel="icon" type="image/png" href="<?= e(asset('assets/ikon.png')) ?>"><link rel="apple-touch-icon" href="<?= e(asset('assets/ikon.png')) ?>">
</head>
<body>
<?php }

/** Bar atas storefront. $nav = HTML pautan (sudah di-escape oleh pemanggil). */
function page_top(string $nav = ''): void
{ ?>
<header class="top">
  <div class="wrap top-in">
    <a class="logo" href="<?= e(url()) ?>"><img src="<?= e(asset('assets/logo-krim.png')) ?>" alt="<?= e(setting('company', 'Warisan Maktok Empire')) ?>" width="720" height="191"></a>
    <?php if ($nav !== ''): ?><nav><?= $nav ?></nav><?php endif; ?>
  </div>
</header>
<?php }

/**
 * Maklumat pada label produk (2026): bahan, penyimpanan dan pengedar.
 * Nama, alamat, telefon dan no. notifikasi diambil dari Tetapan. Senarai bahan
 * mesti sama dengan label. Jangan tambah dakwaan kesihatan di sini (rujuk CLAUDE.md).
 */
function label_info(?array $produk = null): void
{
    $alamat = trim((string)setting('shop_address')); ?>
<section id="label" class="sec sec-maroon">
  <div class="wrap">
    <p class="eyebrow">Pada label</p>
    <h2>Lima bahan, satu botol</h2>
    <div class="label-grid">
      <div class="kertas">
        <h3><?= ikon('botol') ?>Bahan-bahan</h3>
        <ul class="bahan">
          <li><b>Minyak bidara</b><span>Daripada bidara, bahan tradisi turun-temurun.</span></li>
          <li><b>Minyak kelapa</b><span>Asas minyak urut yang licin di kulit.</span></li>
          <li><b>Akar herba</b><span>Campuran akar kayu terpilih.</span></li>
          <li><b>Essential oil</b><span>Memberi haruman pada minyak.</span></li>
          <li><b>Menthol crystal</b><span>Memberi rasa sejuk di kulit.</span></li>
        </ul>
      </div>
      <div class="kertas">
        <h3><?= ikon('amaran') ?>Cara penyimpanan</h3>
        <p>Simpan di tempat kering pada suhu bilik (tidak melebihi 30°C).</p>
        <p>Jauhkan dari kanak-kanak.</p>
        <?php if ($produk): ?><h4>Harga</h4><p class="harga"><?= e(money($produk['price'])) ?><?= $produk['size'] !== '' ? ' | ' . e(mb_strtolower($produk['size'])) : '' ?></p><?php endif; ?>
        <p class="luaran">Kegunaan luaran sahaja!</p>
      </div>
      <div class="kertas">
        <h3><?= ikon('kilang') ?>Diedarkan oleh</h3>
        <p class="besar"><?= e(mb_strtoupper((string)setting('company', 'Warisan Maktok Empire'))) ?></p>
        <?php if ($alamat !== ''): ?><p class="alamat"><?= e($alamat) ?></p><?php endif; ?>
        <?php if (setting('not_no')): ?><p class="notifikasi"><small>No. notifikasi</small><?= e(setting('not_no')) ?></p><?php endif; ?>
        <?php if (setting('whatsapp')): ?><h4>Hubungi kami</h4><p><a href="<?= e(wa_link(setting('whatsapp'), 'Salam, saya nak tanya pasal Minyak Aura Saraf')) ?>" target="_blank" rel="noopener">WhatsApp <?= e(tel_papar((string)setting('whatsapp'))) ?></a></p><?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php }

function page_foot(): void
{
    $wa = (string)setting('whatsapp'); $wa2 = (string)setting('whatsapp2'); $alamat = trim((string)setting('shop_address')); ?>
<footer class="foot">
  <div class="wrap foot-grid">
    <div>
      <img class="foot-logo" src="<?= e(asset('assets/logo-krim.png')) ?>" alt="" width="720" height="191" loading="lazy">
      <p><?= e(setting('company', 'Warisan Maktok Empire')) ?><?php if (setting('ssm_no')): ?> · SSM <?= e(setting('ssm_no')) ?><?php endif; ?></p>
      <?php if ($alamat !== ''): ?><p class="alamat"><?= e($alamat) ?></p><?php endif; ?>
      <?php
      $no = [];
      if (setting('not_no'))   $no[] = 'No. notifikasi: ' . setting('not_no');
      if (setting('mal_no'))   $no[] = 'No. Pendaftaran: ' . setting('mal_no');
      if (setting('kkliu_no')) $no[] = 'KKLIU ' . setting('kkliu_no');
      if ($no): ?><p class="muted"><?= e(implode(' · ', $no)) ?></p><?php endif; ?>
    </div>
    <div>
      <strong class="foot-h">Hubungi kami</strong>
      <?php if ($wa !== ''): ?><a class="foot-link" href="<?= e(wa_link($wa, 'Salam, saya nak tanya pasal Minyak Aura Saraf')) ?>" target="_blank" rel="noopener">WhatsApp <?= e(tel_papar($wa)) ?></a><?php endif; ?>
      <?php if ($wa2 !== ''): ?><a class="foot-link" href="<?= e(wa_link($wa2)) ?>" target="_blank" rel="noopener">WhatsApp <?= e(tel_papar($wa2)) ?></a><?php endif; ?>
      <a class="foot-link" href="<?= e(url('semak.php')) ?>">Semak pesanan</a>
      <?php if (function_exists('posters_enabled') && posters_enabled()): ?><a class="foot-link" href="<?= e(url('doa.php')) ?>">Poster doa</a><?php endif; ?>
      <?php foreach (function_exists('polisi_jenis') ? polisi_jenis() : [] as $pj => $pd): /* function_exists: helpers.php mungkin belum tiba di live */
        if (polisi_on($pj)): ?><a class="foot-link" href="<?= e(url($pd['fail'])) ?>"><?= e($pd['label']) ?></a><?php endif; endforeach; ?>
    </div>
    <?php if ($sosial = social_links()): ?>
    <div>
      <strong class="foot-h">Ikuti kami</strong>
      <div class="sosial"><?php foreach ($sosial as [$label, $u]): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="<?= e($label) ?>" title="<?= e($label) ?>"><?= ikon($label) ?></a><?php endforeach; ?></div>
      <p><?= e(mb_strtolower((string)setting('company', 'Warisan Maktok Empire'))) ?></p>
    </div>
    <?php endif; ?>
  </div>
  <p class="wrap foot-note">Kegunaan luaran sahaja. Produk ini bukan pengganti rawatan perubatan. Dapatkan nasihat doktor jika sakit berpanjangan. © <?= date('Y') ?></p>
</footer>
</body></html>
<?php }

/**
 * Teks polisi (format ringkas dari Tetapan) → HTML. Setiap baris satu
 * perenggan; "## " tajuk, "- " senarai, **tebal**. Setiap baris di-escape
 * dahulu, jadi HTML yang ditaip di panel admin tidak pernah dijalankan;
 * hanya token dalam polisi_tokens() diganti dengan HTML kedai. $j memilih
 * mesej WhatsApp yang diisi awal (polisi_jenis()).
 */
function polisi_html(string $teks, string $j = 'ship'): string
{
    $wa  = (string)setting('whatsapp');
    $msg = (string)(polisi_jenis()[$j]['wa'] ?? '');
    $ssm = trim((string)setting('ssm_no'));
    // Alamat berbilang baris di Tetapan → satu baris; titik akhir dibuang kerana teks polisi meletakkan tanda bacaannya sendiri.
    $baris  = array_filter(array_map(fn($b) => rtrim(trim($b), ','), preg_split('/\R/u', (string)setting('shop_address')) ?: []), 'strlen');
    $alamat = rtrim(implode(', ', $baris), '. ');
    $host   = (string)preg_replace('/^www\./i', '', (string)parse_url(url(), PHP_URL_HOST));
    $ganti = [
        '{kedai}'    => e((string)setting('shop_name', 'Minyak Aura Saraf')),
        '{syarikat}' => e((string)setting('company', 'Warisan Maktok Empire')) . ($ssm !== '' ? ' (No. SSM ' . e($ssm) . ')' : ''),
        '{alamat}'   => $alamat !== '' ? e($alamat) : '—',
        '{laman}'    => e($host),
        '{semak}'    => '<a href="' . e(url('semak.php')) . '">Semak pesanan</a>',
        '{whatsapp}' => $wa !== '' ? '<a href="' . e(wa_link($wa, $msg)) . '" target="_blank" rel="noopener">WhatsApp kami</a>' : 'hubungi kami',
    ];
    $sebaris = function (string $s) use ($ganti): string {
        $s = (string)preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', e($s));
        return strtr($s, $ganti);
    };
    $out = ''; $ul = false;
    foreach (preg_split('/\R/u', $teks) ?: [] as $baris) {
        $b = trim($baris);
        $li = preg_match('/^[-•]\s+(.+)$/u', $b, $m) === 1;
        if ($ul && !$li) { $out .= "</ul>\n"; $ul = false; }
        if ($b === '') continue;
        if ($li) {
            if (!$ul) { $out .= "<ul>\n"; $ul = true; }
            $out .= '<li>' . $sebaris($m[1]) . "</li>\n";
        } elseif (preg_match('/^#{1,3}\s*(.+)$/u', $b, $m) === 1) {
            $out .= '<h3>' . $sebaris($m[1]) . "</h3>\n";
        } elseif ($b === '{kos_pos}') {
            $out .= polisi_kos_pos_html();
        } elseif ($b === '{hubungi}') {
            $out .= polisi_hubungi_html($msg);
        } else {
            $out .= '<p>' . $sebaris($b) . "</p>\n";
        }
    }
    if ($ul) $out .= "</ul>\n";
    return $out;
}

/** {kos_pos}: kos pos ikut Tetapan, sama dengan yang dikira di checkout. */
function polisi_kos_pos_html(): string
{
    $rc = rate_courier();
    if ($rc !== '') {
        $h = '<p>Kos pos dikira mengikut kadar ' . e(courier_label($rc)) . " berdasarkan poskod dan berat pesanan anda.</p>\n";
    } else {
        $h = "<p>Kos pos ialah kadar tetap bagi setiap pesanan:</p>\n<ul>\n"
           . '<li>Semenanjung Malaysia: <b>' . e(money(setting('ship_sm', 8))) . "</b></li>\n"
           . '<li>Sabah, Sarawak dan Labuan: <b>' . e(money(setting('ship_ss', 12))) . "</b></li>\n</ul>\n";
    }
    $free = function_exists('ship_free_text') ? ship_free_text() : '';   // bilangan botol dan/atau RM
    if ($free !== '') $h .= '<p>Pos <b>percuma</b> untuk pembelian ' . e($free) . ".</p>\n";
    return $h;
}

/** {hubungi}: WhatsApp utama, WhatsApp kedua dan e-mel kedai yang diisi di Tetapan. */
function polisi_hubungi_html(string $msg = ''): string
{
    $li = [];
    foreach (['whatsapp', 'whatsapp2'] as $k) {
        $no = (string)setting($k);
        if ($no !== '') $li[] = '<a href="' . e(wa_link($no, $msg)) . '" target="_blank" rel="noopener">WhatsApp ' . e(tel_papar($no)) . '</a>';
    }
    $em = trim((string)setting('shop_email'));
    if ($em !== '') $li[] = 'E-mel: <a href="mailto:' . e($em) . '">' . e($em) . '</a>';
    return $li ? "<ul>\n<li>" . implode("</li>\n<li>", $li) . "</li>\n</ul>\n" : '';
}

/**
 * Halaman awam satu polisi (polisi-penghantaran.php, polisi-privasi.php).
 * Bila disembunyikan di Tetapan, pelawat dapat 404 tetapi admin yang log
 * masuk masih nampak page itu (dengan amaran) supaya boleh semak sebelum
 * memaparkannya semula.
 */
function polisi_page(string $j): void
{
    $p = polisi_jenis()[$j];
    $kedai = (string)setting('shop_name', 'Minyak Aura Saraf');
    $papar = polisi_on($j);
    if (!$papar && !admin_current()) {
        http_response_code(404);
        page_head('Halaman tiada — ' . $kedai);
        page_top(); ?>
<main class="wrap narrow">
  <div class="status-card">
    <h2>Halaman tiada</h2>
    <p class="lead">Halaman ini tidak tersedia buat masa ini. Untuk sebarang pertanyaan, hubungi kami melalui WhatsApp.</p>
    <p><a href="<?= e(url()) ?>">← Kembali ke kedai</a></p>
  </div>
</main>
<?php   page_foot();
        return;
    }
    page_head($p['tajuk'] . ' — ' . $kedai, str_replace('{kedai}', $kedai, $p['desc']));
    page_top('<a class="keep" href="' . e(url('semak.php')) . '">Semak pesanan</a><a href="' . e(url()) . '#pesan" class="btn btn-sm">Pesan</a>'); ?>
<main class="wrap narrow">
  <?php if (!$papar): ?><div class="alert"><p><b>Disembunyikan.</b> Pelawat tidak nampak page ini; anda nampak kerana log masuk sebagai admin. Paparkan semula di Tetapan → <?= e($p['label']) ?>.</p></div><?php endif; ?>
  <article class="status-card polisi">
    <p class="eyebrow">Polisi</p>
    <h2><?= e($p['tajuk']) ?></h2>
    <p class="muted">Kemas kini terakhir: <?= e(polisi_date($j)) ?></p>
    <?= polisi_html(polisi_text($j), $j) ?>
    <p><a href="<?= e(url()) ?>">← Kembali ke kedai</a></p>
  </article>
</main>
<?php page_foot();
}
