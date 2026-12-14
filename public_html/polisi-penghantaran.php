<?php
/**
 * Polisi Penghantaran (halaman awam). Teks, suis papar/sembunyi dan tarikh
 * kemas kini diurus di Tetapan → Polisi penghantaran (helpers.php). Bila
 * disembunyikan, pelawat dapat 404 tetapi admin yang log masuk masih nampak
 * page ini (dengan amaran) supaya boleh semak sebelum memaparkannya semula.
 */
require __DIR__ . '/../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_partials.php';

$kedai = (string)setting('shop_name', 'Minyak Aura Saraf');
$papar = polisi_ship_on();
$admin = admin_current();

if (!$papar && !$admin) {
    http_response_code(404);
    page_head('Halaman tiada — ' . $kedai);
    page_top();
    ?>
<main class="wrap narrow">
  <div class="status-card">
    <h2>Halaman tiada</h2>
    <p class="lead">Halaman ini tidak tersedia buat masa ini. Untuk pertanyaan tentang penghantaran, hubungi kami melalui WhatsApp.</p>
    <p><a href="<?= e(url()) ?>">← Kembali ke kedai</a></p>
  </div>
</main>
<?php
    page_foot();
    exit;
}

page_head('Polisi Penghantaran — ' . $kedai, 'Kawasan, kos, kurier dan tempoh penghantaran ' . $kedai . ', serta apa yang berlaku jika bungkusan rosak atau hilang.');
page_top('<a class="keep" href="' . e(url('semak.php')) . '">Semak pesanan</a><a href="' . e(url()) . '#pesan" class="btn btn-sm">Pesan</a>');
?>
<main class="wrap narrow">
  <?php if (!$papar): ?><div class="alert"><p><b>Disembunyikan.</b> Pelawat tidak nampak page ini; anda nampak kerana log masuk sebagai admin. Paparkan semula di Tetapan → Polisi penghantaran.</p></div><?php endif; ?>
  <article class="status-card polisi">
    <p class="eyebrow">Polisi</p>
    <h2>Polisi Penghantaran</h2>
    <p class="muted">Kemas kini terakhir: <?= e(polisi_ship_date()) ?></p>
    <?= polisi_html(polisi_ship_text()) ?>
    <p><a href="<?= e(url()) ?>">← Kembali ke kedai</a></p>
  </article>
</main>
<?php page_foot();
