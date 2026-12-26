<?php
/** Urus poster doa: tambah, tukar gambar, sorok, padam, dan suis page doa.php. */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
$admin = require_admin();
poster_schema();

if (upload_post_too_big()) {
    flash('error', 'Gambar terlalu besar. Had ' . round(POSTER_MAX / 1048576) . 'MB.');
    redirect('admin/posters.php');
}
if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $teks   = fn(string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    $tajuk  = mb_substr($teks('title'), 0, 150);
    $susun  = max(-9999, min(9999, (int)$teks('sort_order')));
    try {
        if ($action === 'suis') {
            $on = $teks('on') === '1' ? '1' : '0';
            setting_set('doa_show', $on);
            audit_log('poster.show', $on === '1' ? 'Page poster doa dipaparkan.' : 'Page poster doa disorok.', 'poster');
            flash('success', $on === '1' ? 'Page poster doa dihidupkan.' : 'Page poster doa disorok.');
        } elseif ($action === 'popup') {
            $on = $teks('on') === '1' ? '1' : '0';
            setting_set('doa_popup', $on);
            audit_log('poster.popup', $on === '1' ? 'Popup poster doa dihidupkan.' : 'Popup poster doa dimatikan.', 'poster');
            flash('success', $on === '1' ? 'Popup dihidupkan.' : 'Popup dimatikan.');
        } elseif ($action === 'create') {
            if ($tajuk === '') throw new RuntimeException('Sila isi tajuk.');
            $file = handle_upload('image', PUBLIC_PATH . POSTER_DIR, MIME_IMAGES, POSTER_MAX);
            if ($file === '') throw new RuntimeException('Sila pilih gambar poster.');
            db()->prepare('INSERT INTO posters (image, title, sort_order) VALUES (?,?,?)')->execute([$file, $tajuk, $susun]);
            audit_log('poster.create', 'Tambah poster "' . $tajuk . '".', 'poster', db()->lastInsertId());
            flash('success', 'Poster ditambah.');
        } else {
            $st = db()->prepare('SELECT * FROM posters WHERE id = ?');
            $st->execute([(int)($_POST['id'] ?? 0)]);
            $p = $st->fetch();
            if (!$p) throw new RuntimeException('Poster tidak dijumpai.');
            if ($action === 'update') {
                if ($tajuk === '') throw new RuntimeException('Sila isi tajuk.');
                $file = handle_upload('image', PUBLIC_PATH . POSTER_DIR, MIME_IMAGES, POSTER_MAX);
                db()->prepare('UPDATE posters SET title = ?, sort_order = ?, image = ? WHERE id = ?')->execute([$tajuk, $susun, $file ?: $p['image'], $p['id']]);
                if ($file !== '') poster_unlink($p['image']);
                audit_log('poster.update', 'Kemas kini poster "' . $tajuk . '"' . ($file !== '' ? ' (gambar baharu)' : '') . '.', 'poster', $p['id']);
                flash('success', 'Poster disimpan.');
            } elseif ($action === 'toggle') {
                $on = (int)$p['is_active'] ? 0 : 1;
                db()->prepare('UPDATE posters SET is_active = ? WHERE id = ?')->execute([$on, $p['id']]);
                audit_log('poster.toggle', 'Poster "' . $p['title'] . '" ' . ($on ? 'dipaparkan.' : 'disorok.'), 'poster', $p['id']);
                flash('success', $on ? 'Poster dipaparkan.' : 'Poster disorok.');
            } elseif ($action === 'delete') {
                db()->prepare('DELETE FROM posters WHERE id = ?')->execute([$p['id']]);
                poster_unlink($p['image']);
                audit_log('poster.delete', 'Padam poster "' . $p['title'] . '".', 'poster', $p['id']);
                flash('success', 'Poster dipadam.');
            }
        }
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) { error_log('posters: ' . $ex->getMessage()); flash('error', 'Tidak dapat disimpan. Sila cuba lagi.'); }
        else flash('error', $ex->getMessage());
    }
    redirect('admin/posters.php');
}

$senarai = posters_list(false);
$hidup   = (string)setting('doa_show') === '1';
$nampak  = posters_enabled();
$popup   = (string)setting('doa_popup') === '1';
$atas    = posters_list()[0] ?? null;
admin_header('Poster Doa', 'posters.php');
?>
<div class="mb-4 rounded-lg px-4 py-3 text-sm flex flex-wrap items-center gap-3 <?= $nampak ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900' ?>">
  <p class="flex-1 min-w-[16rem]"><?php if ($nampak): ?><b>Dipaparkan di kedai.</b> Pautannya ada di bahagian bawah website.
    <?php elseif ($hidup): ?><b>Pelanggan belum nampak page ini</b> kerana tiada poster yang dipaparkan.
    <?php else: ?><b>Page masih disorok.</b> Tambah poster dan semak dahulu, kemudian hidupkan.<?php endif; ?>
    <a class="underline font-semibold" href="<?= e(url('doa.php')) ?>" target="_blank" rel="noopener">Lihat page</a></p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="suis"><input type="hidden" name="on" value="<?= $hidup ? '0' : '1' ?>">
    <button class="btn <?= $hidup ? 'bg-white text-slate-700' : 'bg-brand text-white' ?>"><?= $hidup ? 'Sorok page' : 'Hidupkan page' ?></button></form>
</div>
<div class="mb-4 rounded-lg px-4 py-3 text-sm flex flex-wrap items-center gap-3 <?= $popup && $atas ? 'bg-emerald-100 text-emerald-800' : 'bg-white border' ?>">
  <p class="flex-1 min-w-[16rem]"><b>Popup di halaman utama: <?= $popup ? 'hidup' : 'mati' ?>.</b>
    <?php if (!$atas): ?>Tiada poster yang dipaparkan, jadi popup tidak akan keluar.
    <?php else: ?><?= $popup ? 'Setiap kali halaman utama dibuka, poster ini naik' : 'Jika dihidupkan, poster ini akan naik setiap kali halaman utama dibuka' ?>: <b><?= e($atas['title']) ?></b>. Pelanggan boleh tutup. Untuk tukar, beri poster lain susunan paling kecil.<?php endif; ?></p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="popup"><input type="hidden" name="on" value="<?= $popup ? '0' : '1' ?>">
    <button class="btn <?= $popup ? 'bg-white text-slate-700' : 'bg-brand text-white' ?>"><?= $popup ? 'Matikan popup' : 'Hidupkan popup' ?></button></form>
</div>
<?php if (trim((string)setting('kkliu_no')) === ''): ?>
<div class="mb-4 rounded-lg bg-slate-100 text-slate-700 px-4 py-3 text-sm">
  Tiada nombor KKLIU diisi. Elakkan poster yang mengaitkan doa atau produk dengan penyembuhan penyakit, contohnya "memulihkan urat saraf".
  Di laman kedai, ayat begitu boleh dianggap iklan ubat di bawah Akta Ubat (Iklan dan Penjualan) 1956.
</div>
<?php endif; ?>

<div class="grid lg:grid-cols-3 gap-4">
  <div class="lg:col-span-2 space-y-3">
    <?php if (!$senarai): ?><div class="bg-white rounded-xl border p-5 text-sm text-slate-600">Belum ada poster. Tambah yang pertama di borang.</div><?php endif; ?>
    <?php foreach ($senarai as $p): $id = (int)$p['id']; $on = (int)$p['is_active']; ?>
      <div class="bg-white rounded-xl border p-5 flex flex-wrap sm:flex-nowrap gap-4">
        <div class="w-32 shrink-0"><a href="<?= e(poster_url($p)) ?>" target="_blank" rel="noopener"><img src="<?= e(poster_url($p)) ?>" alt="" loading="lazy" class="w-full rounded-lg border<?= $on ? '' : ' opacity-40' ?>"></a>
          <p class="text-xs mt-1 <?= $on ? 'text-emerald-700' : 'text-slate-500' ?>"><?= $on ? 'Dipaparkan' : 'Disorok' ?></p></div>
        <div class="flex-1 min-w-0 space-y-3">
          <form method="post" enctype="multipart/form-data" class="space-y-3"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= $id ?>">
            <div><label class="lbl" for="t<?= $id ?>">Tajuk</label><input id="t<?= $id ?>" name="title" class="inp" required maxlength="150" value="<?= e($p['title']) ?>"></div>
            <div class="grid sm:grid-cols-2 gap-3">
              <div><label class="lbl" for="s<?= $id ?>">Susunan (kecil dahulu)</label><input id="s<?= $id ?>" name="sort_order" type="number" class="inp" value="<?= (int)$p['sort_order'] ?>"></div>
              <div><label class="lbl" for="g<?= $id ?>">Tukar gambar (pilihan)</label><input id="g<?= $id ?>" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="text-sm w-full"></div>
            </div>
            <button class="btn bg-brand text-white">Simpan</button>
          </form>
          <div class="flex gap-2 pt-3 border-t">
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn bg-slate-100"><?= $on ? 'Sorok' : 'Paparkan' ?></button></form>
            <form method="post" data-confirm="Padam poster ini? Gambarnya turut dibuang dan tidak boleh dikembalikan." data-confirm-ok="Padam"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn bg-rose-600 text-white">Padam</button></form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <form method="post" enctype="multipart/form-data" class="bg-white rounded-xl border p-5 space-y-3 self-start"><?= csrf_field() ?><input type="hidden" name="action" value="create">
    <h2 class="font-semibold">Tambah poster</h2>
    <div><label class="lbl" for="gBaru">Gambar (JPG/PNG/WEBP, maks <?= (int)round(POSTER_MAX / 1048576) ?>MB)</label><input id="gBaru" type="file" name="image" required accept="image/jpeg,image/png,image/webp" class="text-sm w-full"></div>
    <div><label class="lbl" for="tBaru">Tajuk</label><input id="tBaru" name="title" class="inp" required maxlength="150" placeholder="Surah At-Talaq: Ayat 9-10"></div>
    <div><label class="lbl" for="sBaru">Susunan (kecil dahulu)</label><input id="sBaru" name="sort_order" type="number" class="inp" value="0"></div>
    <button class="btn bg-brand text-white">Tambah</button>
  </form>
</div>
<?php admin_footer();
