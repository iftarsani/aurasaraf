<?php
/** Poster doa untuk disimpan dan dikongsi. Diurus di admin/posters.php. */
require __DIR__ . '/../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_partials.php';

$kedai = (string)setting('shop_name', 'Minyak Aura Saraf');
$papar = posters_enabled();
if (!$papar && !admin_current()) {
    http_response_code(404);
    page_head('Halaman tiada — ' . $kedai);
    page_top(); ?>
<main class="wrap narrow">
  <div class="status-card">
    <h2>Halaman tiada</h2>
    <p class="lead">Halaman ini tidak tersedia buat masa ini.</p>
    <p><a href="<?= e(url()) ?>">← Kembali ke kedai</a></p>
  </div>
</main>
<?php page_foot(); exit;
}

$posters = posters_list();
page_head('Poster doa — ' . $kedai, 'Poster doa untuk disimpan dan dikongsi.');
page_top('<a class="keep" href="' . e(url()) . '">Kedai</a>');
?>
<main class="wrap doa">
  <?php if (!$papar): ?><div class="alert"><p><b>Belum dipaparkan.</b> Pelawat tidak nampak page ini; anda nampak kerana log masuk sebagai admin. Hidupkan di admin → Poster Doa.</p></div><?php endif; ?>
  <h1>Poster doa</h1>
  <p class="lead">Simpan ke telefon atau kongsi dengan keluarga dan kawan.</p>
  <div class="doa-grid">
  <?php foreach ($posters as $i => $p):
      $src = poster_url($p); $wh = @getimagesize(PUBLIC_PATH . POSTER_DIR . '/' . basename($p['image'])); ?>
    <figure id="p<?= (int)$p['id'] ?>">
      <a href="<?= e($src) ?>" target="_blank" rel="noopener"><img src="<?= e($src) ?>" alt="<?= e($p['title']) ?>"<?= $wh ? ' ' . $wh[3] : '' ?><?= $i ? ' loading="lazy"' : '' ?>></a>
      <figcaption>
        <h2><?= e($p['title']) ?></h2>
        <p><a class="btn btn-sm" href="<?= e($src) ?>" download="<?= e('poster-doa-' . (int)$p['id'] . '.' . pathinfo($p['image'], PATHINFO_EXTENSION)) ?>">Simpan gambar</a>
          <a class="btn btn-sm btn-wa" target="_blank" rel="noopener" href="https://wa.me/?text=<?= e(rawurlencode($p['title'] . "\n" . url('doa.php') . '#p' . (int)$p['id'])) ?>">Kongsi di WhatsApp</a></p>
      </figcaption>
    </figure>
  <?php endforeach; ?>
  </div>
</main>
<?php page_foot();
