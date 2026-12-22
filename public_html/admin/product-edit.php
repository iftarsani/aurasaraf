<?php
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
$admin = require_admin();
seller_schema();   // lajur price_leader / price_agent
$id = (int)($_GET['id'] ?? 0);
$p = ['id' => 0, 'sku' => '', 'name' => '', 'size' => '', 'short_desc' => '', 'description' => '', 'usage_steps' => '', 'warning' => '', 'price' => '', 'compare_price' => '', 'price_leader' => null, 'price_agent' => null,
      'image' => '', 'stock' => 0, 'weight_g' => 100, 'low_stock' => 10, 'active' => 1, 'sort' => 0];
if ($id) {
    $st = db()->prepare('SELECT * FROM products WHERE id = ?'); $st->execute([$id]);
    $p = $st->fetch() ?: null;
    if (!$p) { flash('error', 'Produk tidak dijumpai.'); redirect('admin/products.php'); }
}
$errors = [];
if (upload_post_too_big()) {
    flash('error', 'Jumlah gambar terlalu besar untuk server (had ' . round(ini_bytes('post_max_size') / 1048576) . 'MB sekali simpan) — tiada apa disimpan. Pilih kurang gambar dan simpan beberapa kali.');
    redirect('admin/product-edit.php' . ($id ? '?id=' . $id : ''));
}
if (is_post()) {
    csrf_check();
    $hargaJual = function (string $k) use ($p) {
        if (!admin_is_owner() || !isset($_POST[$k])) return $p[$k];
        $v = trim((string)$_POST[$k]);
        return $v === '' ? null : number_format(max(0, (float)$v), 2, '.', '');
    };
    $d = [
        'sku'  => strtoupper(mb_substr(trim((string)($_POST['sku'] ?? '')), 0, 40)),
        'name' => mb_substr(trim((string)($_POST['name'] ?? '')), 0, 150),
        'size' => mb_substr(trim((string)($_POST['size'] ?? '')), 0, 40),
        'short_desc'  => mb_substr(trim((string)($_POST['short_desc'] ?? '')), 0, 255),
        'description' => trim((string)($_POST['description'] ?? '')),
        'usage_steps' => trim((string)($_POST['usage_steps'] ?? '')),
        'warning'     => trim((string)($_POST['warning'] ?? '')),
        'price'         => round((float)($_POST['price'] ?? 0), 2),
        'compare_price' => round((float)($_POST['compare_price'] ?? 0), 2),
        // Kosong = tiada komisen bagi jenis itu. Hanya Pemilik boleh mengubahnya.
        'price_leader'  => $hargaJual('price_leader'),
        'price_agent'   => $hargaJual('price_agent'),
        'low_stock' => max(0, (int)($_POST['low_stock'] ?? 0)),
        'weight_g'  => max(1, min(30000, (int)($_POST['weight_g'] ?? 100))),
        'sort'      => (int)($_POST['sort'] ?? 0),
        'active'    => isset($_POST['active']) ? 1 : 0,
    ];
    if (!preg_match('/^[A-Z0-9._-]{2,40}$/', $d['sku'])) $errors[] = 'SKU 2–40 aksara (huruf besar, nombor, - _ .).';
    if ($d['name'] === '') $errors[] = 'Nama produk diperlukan.';
    if ($d['price'] <= 0)  $errors[] = 'Harga mesti lebih daripada 0.';
    foreach (['price_leader' => 'leader', 'price_agent' => 'agent'] as $k => $l) {
        if ($d[$k] !== null && (float)$d[$k] > $d['price']) $errors[] = "Harga $l tidak boleh melebihi harga jualan.";
    }
    $st = db()->prepare('SELECT id FROM products WHERE sku = ? AND id <> ?'); $st->execute([$d['sku'], $id]);
    if ($st->fetchColumn()) $errors[] = 'SKU sudah digunakan.';

    $image   = $p['image'];
    $gallery = product_gallery($p);
    $dir     = PUBLIC_PATH . '/uploads/products';
    $uploaded = $trash = [];   // fail baharu (padam jika gagal simpan) / fail lama (padam selepas berjaya)
    if (!$errors) {
        try {
            $new = handle_upload('image', $dir, MIME_IMAGES, 3 * 1048576);
            if ($new !== '') { $uploaded[] = $new; if ($image) $trash[] = $image; $image = $new; }
            elseif (isset($_POST['remove_image']) && $image) { $trash[] = $image; $image = null; }

            // Susunan baharu dari borang (tarik-lepas). Hanya nama yang memang ada dalam
            // galeri diterima; yang tidak disebut dikekalkan di hujung.
            $order = array_values(array_intersect(array_map('strval', (array)($_POST['gallery_order'] ?? [])), $gallery));
            $gallery = array_values(array_unique(array_merge($order, $gallery)));

            // Gambar tambahan: buang yang ditanda, kemudian tambah yang baharu (tiada had;
            // sekali simpan dihadkan oleh max_file_uploads PHP)
            $drop = array_map('strval', (array)($_POST['remove_gallery'] ?? []));
            foreach ($gallery as $i => $g) if (in_array($g, $drop, true)) { $trash[] = $g; unset($gallery[$i]); }
            $gallery = array_values($gallery);
            $more = handle_upload_many('gallery', $dir, MIME_IMAGES, 3 * 1048576, PHP_INT_MAX);
            $uploaded = array_merge($uploaded, $more);
            $gallery  = array_merge($gallery, $more);

            // "Jadikan utama": tukar tempat gambar tambahan dengan gambar utama
            $cover = (string)($_POST['cover'] ?? '');
            if ($cover !== '' && ($i = array_search($cover, $gallery, true)) !== false) {
                if ($image) $gallery[$i] = $image; else unset($gallery[$i]);
                $image = $cover;
                $gallery = array_values($gallery);
            }
            // Tiada gambar utama tetapi ada tambahan: yang pertama jadi utama
            if (!$image && $gallery) $image = array_shift($gallery);
        } catch (RuntimeException $ex) {
            foreach ($uploaded as $n) @unlink($dir . '/' . basename($n));
            $errors[] = $ex->getMessage();
        }
    }
    $galleryJson = $gallery ? json_encode(array_values($gallery)) : null;
    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($id) {
                $pdo->prepare('UPDATE products SET sku=?, name=?, size=?, short_desc=?, description=?, usage_steps=?, warning=?, price=?, compare_price=?, price_leader=?, price_agent=?, image=?, gallery=?, weight_g=?, low_stock=?, sort=?, active=? WHERE id=?')
                    ->execute([$d['sku'], $d['name'], $d['size'], $d['short_desc'], $d['description'], $d['usage_steps'], $d['warning'], $d['price'], $d['compare_price'], $d['price_leader'], $d['price_agent'], $image ?: null, $galleryJson, $d['weight_g'], $d['low_stock'], $d['sort'], $d['active'], $id]);
            } else {
                $pdo->prepare('INSERT INTO products (sku, name, size, short_desc, description, usage_steps, warning, price, compare_price, price_leader, price_agent, image, gallery, weight_g, low_stock, sort, active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$d['sku'], $d['name'], $d['size'], $d['short_desc'], $d['description'], $d['usage_steps'], $d['warning'], $d['price'], $d['compare_price'], $d['price_leader'], $d['price_agent'], $image ?: null, $galleryJson, $d['weight_g'], $d['low_stock'], $d['sort'], $d['active']]);
                $id = (int)$pdo->lastInsertId();
                $open = max(0, (int)($_POST['opening_stock'] ?? 0));
                if ($open > 0) stock_move($id, $open, 'in', ['admin_id' => (int)$admin['id'], 'note' => 'Stok permulaan']);
            }
            $pdo->commit();
            stock_alert_check($id, false); // paras peringatan atau stok permulaan mungkin berubah
            foreach ($trash as $n) @unlink($dir . '/' . basename($n));
            // Log trail: produk baharu, atau senarai medan yang berubah (harga paling penting).
            if (empty($p['id'])) {
                audit_log('product.create', 'Tambah produk ' . $d['name'] . ' (' . $d['sku'] . '), harga ' . money($d['price'])
                    . (!empty($open) ? ', stok permulaan ' . $open : '') . '.', 'product', $id);
            } else {
                $label = ['sku' => 'SKU', 'name' => 'nama', 'size' => 'saiz', 'price' => 'harga', 'compare_price' => 'harga asal', 'price_leader' => 'harga leader', 'price_agent' => 'harga agent', 'low_stock' => 'amaran stok',
                          'weight_g' => 'berat (g)', 'sort' => 'susunan', 'active' => 'papar', 'short_desc' => 'penerangan ringkas'];
                $ubah = [];
                foreach ($label as $k => $l) if ((string)$p[$k] != (string)$d[$k]) $ubah[] = $l . ' "' . mb_substr((string)$p[$k], 0, 60) . '" → "' . mb_substr((string)$d[$k], 0, 60) . '"';
                foreach (['description' => 'penerangan', 'usage_steps' => 'cara penggunaan', 'warning' => 'amaran'] as $k => $l) if (trim((string)$p[$k]) !== $d[$k]) $ubah[] = $l . ' diubah';
                if (($image ?: null) !== ($p['image'] ?: null) || $galleryJson !== ($p['gallery'] ?: null)) $ubah[] = 'gambar diubah (' . count(product_images(['image' => $image, 'gallery' => $galleryJson])) . ' gambar)';
                if ($ubah) audit_log('product.update', $d['name'] . ': ' . implode('; ', $ubah) . '.', 'product', $id);
            }
            flash('success', 'Produk disimpan.');
            redirect('admin/products.php');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            foreach ($uploaded as $n) @unlink($dir . '/' . basename($n));
            error_log('product save: ' . $ex->getMessage()); $errors[] = 'Gagal simpan produk.';
        }
    }
    $p = array_merge($p, $d);
}
admin_header($id ? 'Sunting produk' : 'Tambah produk', 'products.php');
?>
<?php if ($errors): ?><div class="mb-4 rounded-lg px-4 py-3 text-sm bg-rose-100 text-rose-800"><?php foreach ($errors as $er) echo '<p>' . e($er) . '</p>'; ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="bg-white rounded-xl border p-5 grid md:grid-cols-2 gap-4 max-w-4xl">
  <?= csrf_field() ?>
  <div><label class="lbl">Nama produk *</label><input name="name" class="inp" required value="<?= e($p['name']) ?>"></div>
  <div class="grid grid-cols-2 gap-4"><div><label class="lbl">SKU *</label><input name="sku" class="inp font-mono uppercase" required value="<?= e($p['sku']) ?>" placeholder="MAS-30"></div>
    <div><label class="lbl">Saiz</label><input name="size" class="inp" value="<?= e($p['size']) ?>" placeholder="30ml"></div></div>
  <div class="grid grid-cols-2 gap-4"><div><label class="lbl">Harga jualan (RM) *</label><input name="price" type="number" step="0.01" min="0.01" class="inp" required value="<?= e($p['price']) ?>"></div>
    <div><label class="lbl">Harga asal (RM) <span class="font-normal">dipotong</span></label><input name="compare_price" type="number" step="0.01" min="0" class="inp" value="<?= e((float)$p['compare_price'] ?: '') ?>"></div></div>
  <?php if (admin_is_owner($admin)): ?><div class="grid grid-cols-2 gap-4"><div><label class="lbl">Harga leader (RM)</label><input name="price_leader" type="number" step="0.01" min="0" class="inp" value="<?= e($p['price_leader']) ?>"></div>
    <div><label class="lbl">Harga agent (RM)</label><input name="price_agent" type="number" step="0.01" min="0" class="inp" value="<?= e($p['price_agent']) ?>"></div>
    <p class="col-span-2 -mt-2 text-xs text-slate-500">Komisen = harga jualan tolak harga ini. Tidak dipaparkan kepada pelanggan. Kosong = tiada komisen.</p></div><?php endif; ?>
  <div class="grid grid-cols-2 gap-4"><div><label class="lbl">Ingatkan bila stok tinggal (unit)</label><input name="low_stock" type="number" min="0" class="inp" value="<?= (int)$p['low_stock'] ?>"></div>
    <div><label class="lbl">Susunan</label><input name="sort" type="number" class="inp" value="<?= (int)$p['sort'] ?>"></div></div>
  <div><label class="lbl">Berat sebotol (gram) <span class="font-normal">termasuk kotak — untuk kadar pos &amp; SPX</span></label><input name="weight_g" type="number" min="1" step="1" class="inp" value="<?= (int)$p['weight_g'] ?>"></div>
  <div class="md:col-span-2"><label class="lbl">Penerangan ringkas</label><input name="short_desc" class="inp" maxlength="255" value="<?= e($p['short_desc']) ?>"></div>
  <div class="md:col-span-2 rounded-lg bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-900">
    <b>Elakkan tuntutan perubatan</b> dalam teks di bawah — contohnya "sakit lutut", "sakit kepala", "susah tidur", "merawat" atau "menyembuhkan".
    Tuntutan begini ialah iklan ubat di bawah Akta Iklan dan Jualan Ubat 1956 dan perlukan kelulusan KKLIU. Guna nama bahagian badan dan perkataan seperti "lenguh" atau "tegang".
  </div>
  <div class="md:col-span-2"><label class="lbl">Penerangan produk <span class="font-normal">(baris kosong = perenggan baharu)</span></label><textarea name="description" rows="6" class="inp"><?= e($p['description'] ?? '') ?></textarea></div>
  <div class="md:col-span-2"><label class="lbl">Cara penggunaan <span class="font-normal">(satu langkah sebaris; tulis "Tajuk: arahan" untuk tajuk tebal)</span></label>
    <textarea name="usage_steps" rows="6" class="inp" placeholder="Lutut: Sapu di bawah pelipat lutut dan di atas kepala lutut.&#10;Leher &amp; bahu: Sapu dari belakang telinga, turun ke leher hingga ke bahu."><?= e($p['usage_steps'] ?? '') ?></textarea></div>
  <div class="md:col-span-2"><label class="lbl">Amaran penggunaan</label><textarea name="warning" rows="2" class="inp" placeholder="Untuk sapuan luaran sahaja dan bukan untuk diminum."><?= e($p['warning'] ?? '') ?></textarea></div>
  <div><label class="lbl">Gambar utama (JPG/PNG/WEBP, maks 3MB)</label><input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="text-sm">
    <?php if ($p['image']): ?><div class="flex items-center gap-3 mt-2"><img src="<?= e(product_image_url($p['image'])) ?>" class="w-20 h-20 rounded object-cover border" alt=""><label class="text-sm"><input type="checkbox" name="remove_image"> Buang gambar</label></div><?php endif; ?>
    <?php $gal = product_gallery($p); $batch = (int)ini_get('max_file_uploads') ?: 20; ?>
    <label class="lbl mt-4">Gambar tambahan untuk slide <span class="font-normal">(<?= count($gal) ?> gambar · tiada had)</span></label>
    <?php if ($gal): ?><p class="text-xs text-slate-500 mb-2">Tarik gambar (atau tekan ◀ ▶) untuk ubah susunan slide. Susunan disimpan bila tekan Simpan.</p>
    <div id="galSort" class="grid grid-cols-3 sm:grid-cols-4 gap-2 mb-3">
      <?php foreach ($gal as $g): ?><div class="gal-item rounded-lg border bg-slate-50 p-1.5 text-xs space-y-1 cursor-move" draggable="true">
        <input type="hidden" name="gallery_order[]" value="<?= e($g) ?>">
        <img src="<?= e(product_image_url($g)) ?>" class="w-full aspect-square rounded object-cover pointer-events-none" alt="">
        <div class="flex justify-between"><button type="button" class="gal-left px-1.5 rounded hover:bg-slate-200" aria-label="Ke kiri">◀</button><button type="button" class="gal-right px-1.5 rounded hover:bg-slate-200" aria-label="Ke kanan">▶</button></div>
        <label class="flex items-center gap-1"><input type="checkbox" name="remove_gallery[]" value="<?= e($g) ?>"> Buang</label>
        <label class="flex items-center gap-1"><input type="radio" name="cover" value="<?= e($g) ?>"> Jadikan utama</label></div><?php endforeach; ?>
    </div><?php endif; ?>
    <input type="file" name="gallery[]" multiple accept="image/jpeg,image/png,image/webp" class="text-sm">
    <p class="text-xs text-slate-500 mt-1">Boleh pilih beberapa gambar sekali gus (sehingga <?= $batch ?> sekali simpan) — simpan dan tambah lagi jika perlu. Gambar besar dikecilkan secara automatik sebelum dihantar. Gambar dipapar sebagai slide di halaman produk dan bahagian atas kedai.</p>
    <p id="upInfo" class="text-xs mt-1"></p></div>
  <div class="space-y-3">
    <?php if (!$id): ?><div><label class="lbl">Stok permulaan</label><input name="opening_stock" type="number" min="0" class="inp" value="0"><p class="text-xs text-slate-500 mt-1">Direkod sebagai “stok masuk”.</p></div>
    <?php else: ?><p class="text-sm">Stok semasa: <b><?= (int)$p['stock'] ?></b>. Ubah melalui <a class="text-brand-leaf font-semibold" href="<?= e(url('admin/stock.php?product_id=' . $id)) ?>">halaman Stok</a> supaya ada rekod.</p><?php endif; ?>
    <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="active" <?= $p['active'] ? 'checked' : '' ?>> Papar di kedai</label>
  </div>
  <div class="md:col-span-2 flex gap-2"><button id="btnSimpan" class="btn bg-brand text-white">Simpan</button><a href="<?= e(url('admin/products.php')) ?>" class="btn bg-slate-100">Batal</a></div>
</form>
<script>
// Susun gambar galeri: tarik-lepas di komputer, butang ◀ ▶ di telefon.
(function () {
  var box = document.getElementById('galSort');
  if (!box) return;
  var seret = null;
  box.addEventListener('dragstart', function (ev) { seret = ev.target.closest('.gal-item'); if (seret) seret.style.opacity = .4; });
  box.addEventListener('dragend', function () { if (seret) seret.style.opacity = ''; seret = null; });
  box.addEventListener('dragover', function (ev) {
    var atas = ev.target.closest('.gal-item');
    if (!seret || !atas || atas === seret) return;
    ev.preventDefault();
    var r = atas.getBoundingClientRect();
    box.insertBefore(seret, ev.clientX > r.left + r.width / 2 ? atas.nextSibling : atas);
  });
  box.addEventListener('click', function (ev) {
    var b = ev.target.closest('.gal-left, .gal-right');
    if (!b) return;
    var it = b.closest('.gal-item');
    if (b.classList.contains('gal-left') && it.previousElementSibling) box.insertBefore(it, it.previousElementSibling);
    if (b.classList.contains('gal-right') && it.nextElementSibling) box.insertBefore(it.nextElementSibling, it);
  });
})();

// Kecilkan gambar dalam pelayar sebelum dihantar: gambar telefon 3–5MB jadi
// ~300KB, supaya banyak gambar muat dalam had upload hosting (post_max_size).
(function () {
  var HAD = <?= json_encode(['post' => ini_bytes('post_max_size'), 'fail' => min(3 * 1048576, ini_bytes('upload_max_filesize') ?: PHP_INT_MAX), 'bil' => $batch]) ?>;
  var SISI = 1600, MB = 1048576;
  var form = document.querySelector('form[enctype]'), info = document.getElementById('upInfo'), btn = document.getElementById('btnSimpan');
  var inputs = form.querySelectorAll('input[type=file]');
  if (!window.DataTransfer || !HTMLCanvasElement.prototype.toBlob) return;   // pelayar lama: hantar seperti biasa

  function kecil(f) {
    return new Promise(function (ok) {
      if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return ok(f);
      var img = new Image(), u = URL.createObjectURL(f);
      img.onerror = function () { URL.revokeObjectURL(u); ok(f); };
      img.onload = function () {
        URL.revokeObjectURL(u);
        var s = Math.min(1, SISI / Math.max(img.naturalWidth, img.naturalHeight));
        if (s === 1 && f.size <= 500 * 1024) return ok(f);                    // sudah kecil
        var c = document.createElement('canvas');
        c.width = Math.round(img.naturalWidth * s); c.height = Math.round(img.naturalHeight * s);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        var jenis = f.type === 'image/png' ? 'image/webp' : 'image/jpeg';      // webp kekalkan latar lutsinar PNG
        c.toBlob(function (b) {
          if (!b || b.size >= f.size) return ok(f);
          ok(new File([b], f.name.replace(/\.\w+$/, '') + (jenis === 'image/webp' ? '.webp' : '.jpg'), { type: jenis }));
        }, jenis, 0.85);
      };
      img.src = u;
    });
  }

  function jumlah() { var t = 0, n = 0; inputs.forEach(function (i) { Array.prototype.forEach.call(i.files, function (f) { t += f.size; n++; }); }); return { t: t, n: n }; }
  function papar(siap) {
    var j = jumlah();
    if (!j.n) { info.textContent = ''; return; }
    var lebih = j.t > HAD.post * 0.95;
    info.className = 'text-xs mt-1 ' + (lebih ? 'text-rose-600 font-semibold' : 'text-slate-500');
    info.textContent = j.n + ' gambar dipilih · ' + (j.t / MB).toFixed(1) + 'MB' + (siap ? ' selepas dikecilkan' : '')
      + ' (had server ' + Math.round(HAD.post / MB) + 'MB sekali simpan)' + (lebih ? ' — terlalu besar, kurangkan gambar.' : '');
  }

  var sibuk = false;
  inputs.forEach(function (input) {
    input.addEventListener('change', function () {
      if (!input.files.length) return papar();
      sibuk = true; btn.disabled = true; info.className = 'text-xs mt-1 text-slate-500'; info.textContent = 'Mengecilkan gambar…';
      Promise.all(Array.prototype.map.call(input.files, kecil)).then(function (fail) {
        var dt = new DataTransfer();
        fail.forEach(function (f) { dt.items.add(f); });
        input.files = dt.files;
        sibuk = false; btn.disabled = false; papar(true);
      });
    });
  });

  form.addEventListener('submit', function (ev) {
    var j = jumlah(), besar = [];
    inputs.forEach(function (i) { Array.prototype.forEach.call(i.files, function (f) { if (f.size > HAD.fail) besar.push(f.name); }); });
    var masalah = sibuk ? 'Tunggu sebentar — gambar masih dikecilkan.'
      : j.t > HAD.post * 0.95 ? 'Jumlah gambar ' + (j.t / MB).toFixed(1) + 'MB melebihi had server ' + Math.round(HAD.post / MB) + 'MB. Pilih kurang gambar, simpan, kemudian tambah lagi.'
      : (inputs[1] && inputs[1].files.length > HAD.bil) ? 'Paling banyak ' + HAD.bil + ' gambar sekali simpan.'
      : besar.length ? 'Gambar terlalu besar (had ' + Math.round(HAD.fail / MB) + 'MB): ' + besar.join(', ') : '';
    if (masalah) { ev.preventDefault(); alert(masalah); }
  });
})();
</script>
<?php admin_footer();
