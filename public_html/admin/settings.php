<?php
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
$admin = require_admin();
// Nota: testimonials_show ialah checkbox — bila tidak ditanda ia langsung tidak
// dihantar, jadi gelung di bawah menyimpannya sebagai '' iaitu MATI. Itu memang
// kelakuan yang dikehendaki.
$keys = ['shop_name', 'company', 'shop_address', 'shop_email', 'whatsapp', 'whatsapp2', 'notify_email', 'ship_sm', 'ship_ss', 'free_min', 'free_qty', 'bank_name', 'bank_acc', 'bank_holder', 'ssm_no', 'not_no', 'mal_no', 'kkliu_no', 'testimonials_show', 'pay_transfer', 'pay_whatsapp', ...array_keys(socials()),
    'spx_sender_name', 'spx_sender_phone', 'spx_sender_address', 'spx_sender_postcode', 'spx_sender_city', 'spx_sender_state',
    'spx_collect', 'spx_pack_g', 'rate_courier', 'rate_markup', 'jnt_service', 'jnt_paytype',
    'owner_show', 'owner_name', 'owner_title', 'owner_side', 'owner_frame'];

if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'password') {
        $st = db()->prepare('SELECT password_hash FROM admins WHERE id = ?'); $st->execute([$admin['id']]);
        $new = (string)($_POST['new_password'] ?? '');
        if (!password_verify((string)($_POST['current_password'] ?? ''), (string)$st->fetchColumn())) flash('error', 'Kata laluan semasa salah.');
        elseif (strlen($new) < 10)                       flash('error', 'Kata laluan baharu sekurang-kurangnya 10 aksara.');
        elseif ($new !== ($_POST['new_password2'] ?? '')) flash('error', 'Kata laluan baharu tidak sepadan.');
        else {
            // Menukar kata laluan juga melepaskan paksaan selepas reset oleh pemilik.
            db()->prepare('UPDATE admins SET password_hash = ?, must_change_password = 0 WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
            session_regenerate_id(true);
            audit_log('auth.password', 'Tukar kata laluan sendiri.', 'admin', $admin['id']);
            flash('success', 'Kata laluan ditukar.');
        }
    } elseif (($_POST['action'] ?? '') === 'spx_verify') {
        try {
            spx_verify_account() ? flash('success', 'SPX: kelayakan sah — sambungan berjaya.') : flash('error', 'SPX: user_id / user_secret tidak sepadan.');
        } catch (Throwable $ex) {
            flash('error', $ex->getMessage());
        }
    } elseif (($_POST['action'] ?? '') === 'jnt_verify') {
        try {
            jnt_verify_account();
            flash('success', 'J&T: kelayakan sah — sambungan berjaya' . (jnt_sandbox() ? ' (sandbox)' : '') . '.');
        } catch (Throwable $ex) {
            flash('error', $ex->getMessage());
        }
    } elseif (($_POST['action'] ?? '') === 'mail_test') {
        // Hantar terus (bukan selepas respons) supaya sebab kegagalan SMTP dapat dipapar.
        $ke = trim((string)($_POST['to'] ?? ''));
        if (!admin_is_owner($admin)) {
            flash('error', 'Hanya Pemilik atau Superadmin boleh menghantar e-mel ujian.');
        } elseif (!filter_var($ke, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Alamat e-mel ujian tidak sah.');
        } else {
            try {
                mail_deliver($ke, 'E-mel ujian — ' . setting('shop_name', 'Minyak Aura Saraf'),
                    "Ini e-mel ujian dari panel admin.

Jika anda menerimanya, tetapan e-mel kedai berfungsi.

"
                  . 'Kaedah : ' . (smtp_enabled() ? 'SMTP ' . mail_cfg()['host'] . ':' . (int)mail_cfg()['port'] : 'mail() PHP') . "
"
                  . 'Masa   : ' . date('d/m/Y H:i:s') . "
");
                audit_log('setting.mail_test', 'Hantar e-mel ujian ke ' . $ke . '.');
                flash('success', 'E-mel ujian dihantar ke ' . $ke . '. Semak peti masuk (dan folder Spam).');
            } catch (Throwable $ex) {
                flash('error', 'E-mel ujian gagal: ' . $ex->getMessage());
            }
        }
    } elseif (($_POST['action'] ?? '') === 'polisi') {
        // Satu borang bagi setiap polisi: teks panjang, tidak melalui had 255 aksara tetapan biasa.
        $pj   = (string)($_POST['jenis'] ?? '');
        $pd   = polisi_jenis()[$pj] ?? null;
        $show = ($_POST['polisi_show'] ?? '') === '1' ? '1' : '0';
        $teks = trim(str_replace("\r\n", "\n", (string)($_POST['polisi_text'] ?? '')));
        if ($pd === null) {
            flash('error', 'Polisi tidak dikenali — tidak disimpan.');
        } elseif (!mb_check_encoding($teks, 'UTF-8')) {
            flash('error', 'Teks polisi mengandungi aksara yang tidak sah — tidak disimpan.');
        } elseif (mb_strlen($teks) > POLISI_SHIP_MAX) {
            flash('error', 'Teks polisi terlalu panjang (maksimum ' . POLISI_SHIP_MAX . ' aksara) — tidak disimpan.');
        } else {
            // Teks yang sama dengan teks asal disimpan sebagai '' supaya kemas kini teks asal dalam kod ikut sekali.
            if (($_POST['polisi_reset'] ?? '') === '1' || $teks === trim(polisi_default($pj))) $teks = '';
            $ubah = [];
            if ($show !== (polisi_on($pj) ? '1' : '0')) {
                setting_set("polisi_{$pj}_show", $show);
                $ubah[] = $show === '1' ? 'dipaparkan' : 'disembunyikan';
            }
            if ($teks !== (string)setting("polisi_{$pj}_text")) {
                setting_set("polisi_{$pj}_text", $teks);
                setting_set("polisi_{$pj}_date", date('Y-m-d'));
                $ubah[] = $teks === '' ? 'teks dipulihkan ke teks asal' : 'teks dikemas kini (' . mb_strlen($teks) . ' aksara)';
            }
            if ($ubah) audit_log('setting.update', $pd['label'] . ': ' . implode('; ', $ubah) . '.', 'setting');
            flash('success', $ubah ? $pd['label'] . ' disimpan: ' . implode('; ', $ubah) . '.' : 'Tiada perubahan pada ' . mb_strtolower($pd['label']) . '.');
        }
    } elseif (($_POST['action'] ?? '') === 'profile') {
        $nama  = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        $emel  = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 190);
        $fon   = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 30);
        if ($emel !== '' && !filter_var($emel, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'E-mel tidak sah — profil tidak disimpan.');
        } else {
            db()->prepare('UPDATE admins SET name = ?, email = ?, phone = ? WHERE id = ?')
                ->execute([$nama, $emel, $fon, $admin['id']]);
            $ubah = [];
            foreach (['name' => [$nama, 'nama'], 'email' => [$emel, 'e-mel'], 'phone' => [$fon, 'telefon']] as $k => [$v, $l]) {
                if ((string)$admin[$k] !== $v) $ubah[] = $l . ' "' . $admin[$k] . '" → "' . $v . '"';
            }
            if ($ubah) audit_log('admin.profile', 'Kemas kini profil sendiri: ' . implode('; ', $ubah) . '.', 'admin', $admin['id']);
            flash('success', 'Profil disimpan.');
        }
    } else {
        $sebelum = settings_all(true);   // untuk log trail: hanya tetapan yang berubah direkod
        foreach ($keys as $k) {
            $v = mb_substr(trim((string)($_POST[$k] ?? '')), 0, 255);
            if (in_array($k, ['ship_sm', 'ship_ss', 'free_min', 'rate_markup'], true)) $v = (string)max(0, round((float)$v, 2));
            if ($k === 'spx_pack_g')  $v = (string)max(0, min(5000, (int)$v));
            if ($k === 'free_qty')    $v = (string)max(0, min(99, (int)$v));   // 0 = tiada
            if ($k === 'spx_collect') $v = $v === '1' ? '1' : '2';
            if ($k === 'jnt_service') $v = $v === '1' ? '1' : '6';
            if ($k === 'jnt_paytype') $v = $v === 'PP_CASH' ? 'PP_CASH' : 'PP_PM';
            if ($k === 'owner_show')  $v = $v === '1' ? '1' : '';
            if ($k === 'owner_side')  $v = $v === 'kiri' ? 'kiri' : 'kanan';
            if ($k === 'owner_frame') $v = $v === '0' ? '0' : '1';
            if (in_array($k, ['owner_name', 'owner_title'], true)) $v = mb_substr($v, 0, 60);
            if ($k === 'rate_courier' && !in_array($v, ['spx', 'jnt'], true)) $v = '';
            if ($k === 'spx_sender_state' && $v !== '' && !isset(states()[$v])) $v = '';
            if ($k === 'spx_sender_postcode' && $v !== '' && !preg_match('/^\d{5}$/', $v)) {
                flash('error', 'Poskod pengirim mesti 5 digit — nilai lama dikekalkan.');
                continue;
            }
            // Kedua-dua medan e-mel disahkan; shop_email dipapar pada invois/resit.
            if (in_array($k, ['notify_email', 'shop_email'], true) && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                flash('error', ($k === 'notify_email' ? 'E-mel notifikasi' : 'E-mel kedai') . ' tidak sah — nilai lama dikekalkan.');
                continue;
            }
            // Pautan media sosial mesti https ke platform itu sendiri.
            if (isset(socials()[$k]) && $v !== '' && !social_url_ok($v, socials()[$k][1])) {
                flash('error', 'Pautan ' . socials()[$k][0] . ' tidak sah — mesti bermula https:// dan menuju ke ' . socials()[$k][1][0] . '. Nilai lama dikekalkan.');
                continue;
            }
            setting_set($k, $v);
        }
        try {
            $qr = handle_upload('qr_image', PUBLIC_PATH . '/uploads', MIME_IMAGES, 3 * 1048576);
            $old = (string)setting('qr_image');
            if ($qr !== '') { if ($old) @unlink(PUBLIC_PATH . '/uploads/' . basename($old)); setting_set('qr_image', $qr); }
            elseif (isset($_POST['remove_qr']) && $old) { @unlink(PUBLIC_PATH . '/uploads/' . basename($old)); setting_set('qr_image', ''); }
            // Gambar pemilik di hero halaman utama: gambar baharu menggantikan yang lama.
            $ow  = handle_upload('owner_image', PUBLIC_PATH . '/uploads', MIME_IMAGES, 5 * 1048576);
            $old = (string)setting('owner_image');
            if ($ow !== '') { if ($old) @unlink(PUBLIC_PATH . '/uploads/' . basename($old)); setting_set('owner_image', $ow); }
            elseif (isset($_POST['remove_owner']) && $old) { @unlink(PUBLIC_PATH . '/uploads/' . basename($old)); setting_set('owner_image', ''); }
            flash('success', 'Tetapan disimpan.');
        } catch (RuntimeException $ex) { flash('error', $ex->getMessage()); }
        $ubah = [];
        foreach (settings_all(true) as $k => $v) {
            $lama = (string)($sebelum[$k] ?? '');
            if ($lama !== (string)$v) $ubah[] = $k . ' "' . mb_substr($lama, 0, 60) . '" → "' . mb_substr((string)$v, 0, 60) . '"';
        }
        if ($ubah) audit_log('setting.update', 'Tetapan diubah: ' . implode('; ', $ubah) . '.', 'setting');
    }
    redirect('admin/settings.php');
}
$s = settings_all(true);
$f = fn($k, $label, $type = 'text', $ph = '') => '<div><label class="lbl">' . e($label) . '</label><input name="' . $k . '" type="' . $type . '" ' . ($type === 'number' ? 'step="0.01" min="0" ' : '') . 'class="inp" placeholder="' . e($ph) . '" value="' . e($s[$k] ?? '') . '"></div>';
admin_header('Tetapan', 'settings.php');
?>
<div class="grid lg:grid-cols-3 gap-4">
<form method="post" enctype="multipart/form-data" class="lg:col-span-2 bg-white rounded-xl border p-5 space-y-5">
  <?= csrf_field() ?>
  <fieldset class="grid md:grid-cols-2 gap-4"><legend class="font-semibold mb-2">Kedai</legend>
    <?= $f('shop_name', 'Nama kedai') ?><?= $f('company', 'Nama syarikat') ?><?= $f('whatsapp', 'WhatsApp utama', 'text', '0183775941') ?><?= $f('whatsapp2', 'WhatsApp kedua') ?>
    <?= $f('notify_email', 'E-mel notifikasi pesanan', 'email', 'pemilik@domain.com.my') ?>
    <?= $f('shop_email', 'E-mel dipapar pada invois', 'email', 'kedai@domain.com.my') ?>
    <div class="md:col-span-2"><label class="lbl">Alamat perniagaan <span class="font-normal">(dipapar pada invois/resit)</span></label>
      <textarea name="shop_address" rows="3" maxlength="255" class="inp" placeholder="No 12, Jalan Perusahaan 3&#10;08000 Sungai Petani&#10;Kedah"><?= e($s['shop_address'] ?? '') ?></textarea></div></fieldset>
  <fieldset class="grid md:grid-cols-2 gap-4" id="pemilik"><legend class="font-semibold mb-2">Gambar pemilik (halaman utama)</legend>
    <div class="md:col-span-2 flex flex-wrap items-start gap-4">
      <?php if (!empty($s['owner_image'])): ?>
        <img src="<?= e(url('uploads/' . rawurlencode($s['owner_image']))) ?>" class="w-28 h-36 object-cover object-top rounded-t-full border-2 border-amber-400 bg-slate-100" alt="Gambar pemilik sekarang">
      <?php endif; ?>
      <div class="flex-1 min-w-[14rem] space-y-2">
        <label class="lbl"><?= empty($s['owner_image']) ? 'Muat naik gambar' : 'Tukar gambar' ?></label>
        <input type="file" name="owner_image" accept="image/jpeg,image/png,image/webp" class="text-sm">
        <p class="text-xs text-slate-500">JPG, PNG atau WebP, maksimum 5MB. Gambar menegak (potret) paling cantik. Untuk "Tanpa bingkai", guna PNG yang latarnya sudah dibuang.</p>
        <?php if (!empty($s['owner_image'])): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remove_owner"> Buang gambar</label><?php endif; ?>
      </div>
    </div>
    <?= $f('owner_name', 'Nama (bawah gambar)', 'text', 'cth. Puan Aminah') ?><?= $f('owner_title', 'Gelaran', 'text', 'cth. Pengasas') ?>
    <div><label class="lbl">Kedudukan di skrin komputer</label><select name="owner_side" class="inp">
      <option value="kanan" <?= ($s['owner_side'] ?? 'kanan') !== 'kiri' ? 'selected' : '' ?>>Sebelah kanan</option>
      <option value="kiri" <?= ($s['owner_side'] ?? '') === 'kiri' ? 'selected' : '' ?>>Sebelah kiri</option></select>
      <p class="text-xs text-slate-500 mt-1">Di telefon, gambar dipapar di bawah butang Pesan.</p></div>
    <div><label class="lbl">Gaya</label><select name="owner_frame" class="inp">
      <option value="1" <?= ($s['owner_frame'] ?? '1') !== '0' ? 'selected' : '' ?>>Bingkai gerbang emas</option>
      <option value="0" <?= ($s['owner_frame'] ?? '') === '0' ? 'selected' : '' ?>>Tanpa bingkai (PNG latar dibuang)</option></select></div>
    <label class="md:col-span-2 flex items-center gap-2 text-sm"><input type="checkbox" name="owner_show" value="1" <?= ($s['owner_show'] ?? '') === '1' ? 'checked' : '' ?>>
      <b>Papar gambar pemilik di halaman utama</b><?php if (($s['owner_show'] ?? '') === '1' && empty($s['owner_image'])): ?> <span class="text-amber-700">— belum ada gambar</span><?php endif; ?></label>
    <p class="md:col-span-2 text-xs text-slate-500">Nama dan gelaran sahaja — jangan tulis dakwaan kesihatan di sini (lihat nota Testimoni).
      <a class="underline" target="_blank" href="<?= e(url('')) ?>">Lihat halaman utama ↗</a></p>
  </fieldset>
  <fieldset class="grid md:grid-cols-3 gap-4"><legend class="font-semibold mb-2">Media sosial (dipapar di footer bila diisi)</legend>
    <?php foreach (socials() as $k => [$label, $hosts]): ?><?= $f($k, $label, 'url', 'https://www.' . $hosts[0] . '/…') ?><?php endforeach; ?></fieldset>
  <fieldset class="grid md:grid-cols-3 gap-4"><legend class="font-semibold mb-2">Penghantaran</legend>
    <?= $f('ship_sm', 'Semenanjung (RM)', 'number') ?><?= $f('ship_ss', 'Sabah/Sarawak/Labuan (RM)', 'number') ?><?= $f('free_min', 'Pos percuma bila beli ≥ RM (0 = tiada)', 'number') ?>
    <div><label class="lbl">Pos percuma bila beli ≥ botol</label><select name="free_qty" class="inp">
      <?php $fq = (int)($s['free_qty'] ?? 0); foreach (array_unique(array_merge(range(0, 10), [$fq])) as $n): ?>
        <option value="<?= (int)$n ?>" <?= $fq === (int)$n ? 'selected' : '' ?>><?= $n === 0 ? 'Tiada' : ($n === 1 ? '1 botol (semua pesanan percuma pos)' : (int)$n . ' botol atau lebih') ?></option><?php endforeach; ?></select>
      <p class="text-xs text-slate-500 mt-1">Dikira ikut jumlah botol dalam satu pesanan. Jika kedua-dua diisi, pos percuma bila salah satu dicapai.</p></div>
    <div class="md:col-span-2"><label class="lbl">Kos pos di checkout</label><select name="rate_courier" class="inp">
      <?php foreach (['' => 'Kadar tetap di atas', 'spx' => 'Ikut kadar SPX Express (poskod + berat)', 'jnt' => 'Ikut kadar J&T Express (poskod + berat)'] as $rk => $rl): ?>
        <option value="<?= e($rk) ?>" <?= ($s['rate_courier'] ?? '') === $rk ? 'selected' : '' ?>><?= e($rl) ?></option><?php endforeach; ?></select></div>
    <?= $f('rate_markup', 'Markup atas kadar kurier (RM)', 'number', '0') ?>
    <p class="md:col-span-3 text-xs text-slate-500">Kurier utama hanya menentukan harga yang dicaj kepada pembeli — anda tetap boleh hantar setiap pesanan guna mana-mana kurier di halaman pesanan.
      Kadar tetap dipakai bila tiada kurier utama, dan sebagai sandaran bila kurier itu tidak menjawab.
      Teks polisi untuk pembeli: <a class="underline" href="#polisi-ship">Polisi penghantaran ↓</a></p></fieldset>
  <fieldset class="grid md:grid-cols-3 gap-4" id="pengirim"><legend class="font-semibold mb-2">Alamat pengirim (untuk tempahan SPX &amp; J&amp;T)</legend>
    <?= $f('spx_sender_name', 'Nama pengirim') ?><?= $f('spx_sender_phone', 'Telefon pengirim', 'text', '0183775941') ?><?= $f('spx_sender_postcode', 'Poskod pengirim', 'text', '08000') ?>
    <div class="md:col-span-3"><label class="lbl">Alamat pengirim (alamat pickup / pemulangan)</label>
      <input name="spx_sender_address" class="inp" maxlength="255" value="<?= e($s['spx_sender_address'] ?? '') ?>" placeholder="No 12, Jalan Perusahaan 3"></div>
    <?= $f('spx_sender_city', 'Bandar pengirim') ?>
    <div><label class="lbl">Negeri pengirim</label><select name="spx_sender_state" class="inp"><option value="">— pilih —</option>
      <?php foreach (states() as $st => $_r): ?><option value="<?= e($st) ?>" <?= ($s['spx_sender_state'] ?? '') === $st ? 'selected' : '' ?>><?= e($st) ?></option><?php endforeach; ?></select></div>
    <div><label class="lbl">Berat bungkusan (gram)</label><input name="spx_pack_g" type="number" min="0" step="1" class="inp" value="<?= e($s['spx_pack_g'] ?? '50') ?>">
      <p class="text-xs text-slate-500 mt-1">Ditambah kepada berat produk (diset pada setiap produk).</p></div>
  </fieldset>
  <fieldset class="grid md:grid-cols-3 gap-4" id="spx"><legend class="font-semibold mb-2">SPX Express</legend>
    <?php if (!spx_enabled()): ?><p class="md:col-span-3 text-sm bg-amber-50 text-amber-900 rounded p-2">Kelayakan API SPX belum diisi dalam <code>aurasaraf_app/config.php</code>.</p><?php endif; ?>
    <div><label class="lbl">Cara serah parcel</label><select name="spx_collect" class="inp">
      <option value="2" <?= ($s['spx_collect'] ?? '2') !== '1' ? 'selected' : '' ?>>Drop-off di kaunter SPX</option>
      <option value="1" <?= ($s['spx_collect'] ?? '') === '1' ? 'selected' : '' ?>>Pickup — kurier datang ambil (slot terawal)</option></select></div>
  </fieldset>
  <fieldset class="grid md:grid-cols-3 gap-4" id="jnt"><legend class="font-semibold mb-2">J&amp;T Express</legend>
    <?php if (!jnt_enabled()): ?><p class="md:col-span-3 text-sm bg-amber-50 text-amber-900 rounded p-2">Blok <code>'jnt'</code> belum ada dalam <code>aurasaraf_app/config.php</code>.</p><?php endif; ?>
    <div><label class="lbl">Cara serah parcel</label><select name="jnt_service" class="inp">
      <option value="6" <?= ($s['jnt_service'] ?? '6') !== '1' ? 'selected' : '' ?>>Drop-off di kaunter J&amp;T</option>
      <option value="1" <?= ($s['jnt_service'] ?? '') === '1' ? 'selected' : '' ?>>Pickup — kurier datang ambil</option></select></div>
    <div><label class="lbl">Cara bayar J&amp;T</label><select name="jnt_paytype" class="inp">
      <option value="PP_PM" <?= ($s['jnt_paytype'] ?? 'PP_PM') !== 'PP_CASH' ? 'selected' : '' ?>>Bulanan (akaun kontrak)</option>
      <option value="PP_CASH" <?= ($s['jnt_paytype'] ?? '') === 'PP_CASH' ? 'selected' : '' ?>>Tunai semasa serah</option></select>
      <p class="text-xs text-slate-500 mt-1">Ikut perjanjian dengan cawangan J&amp;T anda.</p></div>
  </fieldset>
  <fieldset class="space-y-2"><legend class="font-semibold mb-2">Cara bayaran di checkout</legend>
    <p class="text-sm text-slate-600">Ditawarkan sekarang: <b><?= e(implode(', ', array_map('pay_label', payment_methods()))) ?></b></p>
    <?php if (bp_enabled()): ?>
      <p class="text-sm text-slate-500">Billplz aktif — pembeli hanya nampak FPX. Tanda di bawah jika mahu tawarkan pilihan tambahan:</p>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pay_transfer" value="1" <?= ($s['pay_transfer'] ?? '') === '1' ? 'checked' : '' ?>> Transfer bank / DuitNow QR <span class="text-slate-500">(perlu akaun bank atau QR di bawah)</span></label>
    <?php else: ?>
      <p class="text-sm text-slate-500">Billplz belum diset — transfer bank ditawarkan sementara (jika akaun bank atau QR diisi). Sebaik sahaja Billplz diset, hanya FPX akan ditawarkan.</p>
      <?php /* Kekalkan pilihan sedia ada — kotak yang tidak dipapar tidak dihantar dan akan dikira MATI. */ ?>
      <?php if (($s['pay_transfer'] ?? '') === '1'): ?><input type="hidden" name="pay_transfer" value="1"><?php endif; ?>
    <?php endif; ?>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pay_whatsapp" value="1" <?= ($s['pay_whatsapp'] ?? '') === '1' ? 'checked' : '' ?>> Tawarkan juga "Urus melalui WhatsApp"</label>
  </fieldset>
  <fieldset class="grid md:grid-cols-3 gap-4"><legend class="font-semibold mb-2">Transfer bank / DuitNow QR</legend>
    <?= $f('bank_name', 'Bank') ?><?= $f('bank_acc', 'No. akaun') ?><?= $f('bank_holder', 'Nama pemegang') ?>
    <div class="md:col-span-3"><label class="lbl">Gambar DuitNow QR</label><input type="file" name="qr_image" accept="image/jpeg,image/png,image/webp" class="text-sm">
      <?php if (!empty($s['qr_image'])): ?><div class="flex items-center gap-3 mt-2"><img src="<?= e(url('uploads/' . rawurlencode($s['qr_image']))) ?>" class="w-24 rounded border" alt=""><label class="text-sm"><input type="checkbox" name="remove_qr"> Buang QR</label></div><?php endif; ?></div></fieldset>
  <fieldset class="grid md:grid-cols-3 gap-4"><legend class="font-semibold mb-2">Pematuhan (dipapar di kedai bila diisi)</legend>
    <?= $f('ssm_no', 'No. SSM') ?><?= $f('not_no', 'No. notifikasi kosmetik (NOT)', 'text', 'NOT…K') ?><?= $f('mal_no', 'No. pendaftaran produk (MAL)') ?><?= $f('kkliu_no', 'No. kelulusan iklan (KKLIU)') ?>
    <p class="md:col-span-3 text-xs text-slate-500">Nama syarikat, No. SSM dan alamat kedai juga dipapar dalam <a class="underline" href="#polisi-priv">Polisi privasi ↓</a></p></fieldset>
  <fieldset><legend class="font-semibold mb-2">Testimoni</legend>
    <label class="flex items-start gap-2 text-sm">
      <input type="checkbox" name="testimonials_show" value="1" class="mt-1" <?= ($s['testimonials_show'] ?? '') === '1' ? 'checked' : '' ?>>
      <span><b>Papar bahagian testimoni di kedai</b>
        <span class="block text-slate-500 mt-1">Isinya diurus dalam tab <b>Testimoni</b>. Gambar yang sekadar menunjukkan produk, bungkusan atau kepuasan servis tidak memerlukan kelulusan iklan.
        Testimoni yang mendakwa kesan kesihatan — contohnya "lega sakit lutut" — ialah iklan ubat di bawah Akta Ubat (Iklan dan Penjualan) 1956 dan memerlukan kelulusan KKLIU.
        Nombor KKLIU di atas dipapar bersama bahagian itu apabila diisi.</span></span>
    </label></fieldset>
  <button class="btn bg-brand text-white">Simpan tetapan</button>
</form>
<div class="space-y-4">
  <div class="bg-white rounded-xl border p-5 text-sm space-y-1">
    <h2 class="font-semibold mb-1">Billplz (FPX)</h2>
    <p>Status: <b class="<?= bp_enabled() ? 'text-emerald-700' : 'text-rose-700' ?>"><?= bp_enabled() ? 'AKTIF' : 'BELUM DISET' ?></b><?php if (bp_enabled()): ?> · mod <b><?= !empty(bp_cfg()['sandbox']) ? 'SANDBOX (ujian)' : 'LIVE' ?></b><?php endif; ?></p>
    <p class="text-slate-500">API secret key dan collection ID disimpan dalam <code>aurasaraf_app/config.php</code>, bukan di database.</p>
    <p class="text-slate-500 break-all">Callback URL: <code><?= e(url('payment-callback.php')) ?></code></p>
  </div>
  <div class="bg-white rounded-xl border p-5 text-sm space-y-2">
    <h2 class="font-semibold mb-1">SPX Express</h2>
    <p>API: <b class="<?= spx_enabled() ? 'text-emerald-700' : 'text-rose-700' ?>"><?= spx_enabled() ? 'DISET' : 'BELUM DISET' ?></b><?php if (spx_enabled()): ?> · mod <b><?= !empty(spx_cfg()['sandbox']) ? 'UJIAN (test-stable)' : 'LIVE' ?></b><?php endif; ?></p>
    <p>Alamat pengirim: <b class="<?= ship_sender_ready() ? 'text-emerald-700' : 'text-rose-700' ?>"><?= ship_sender_ready() ? 'LENGKAP' : 'BELUM LENGKAP' ?></b></p>
    <p class="text-slate-500">app_id, app_secret, user_id dan user_secret disimpan dalam <code>aurasaraf_app/config.php</code>.</p>
    <p class="text-slate-500 break-all">Webhook URL (beri kepada PIC SPX): <code><?= e(url('spx-webhook.php')) ?></code></p>
    <?php if (spx_enabled()): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="spx_verify"><button class="btn bg-slate-100">Uji sambungan SPX</button></form><?php endif; ?>
  </div>
  <div class="bg-white rounded-xl border p-5 text-sm space-y-2">
    <h2 class="font-semibold mb-1">J&amp;T Express</h2>
    <p>API: <b class="<?= jnt_enabled() ? 'text-emerald-700' : 'text-rose-700' ?>"><?= jnt_enabled() ? 'DISET' : 'BELUM DISET' ?></b><?php if (jnt_enabled()): ?> · mod <b><?= jnt_sandbox() ? 'SANDBOX (ujian)' : 'LIVE' ?></b><?php endif; ?></p>
    <?php if (jnt_enabled() && jnt_sandbox()): ?><p class="text-xs bg-amber-50 text-amber-900 rounded p-2">Sandbox: tempahan pergi ke server ujian J&amp;T — tiada kurier datang dan label tidak sah untuk parcel sebenar.</p><?php endif; ?>
    <p>Alamat pengirim: <b class="<?= ship_sender_ready() ? 'text-emerald-700' : 'text-rose-700' ?>"><?= ship_sender_ready() ? 'LENGKAP' : 'BELUM LENGKAP' ?></b></p>
    <p class="text-slate-500">api_account, private_key, customer_code dan password disimpan dalam <code>aurasaraf_app/config.php</code>.</p>
    <p class="text-slate-500 break-all">URL tolak status (isi di konsol J&amp;T semasa mohon live): <code><?= e(url('jnt-webhook.php')) ?></code></p>
    <?php if (jnt_enabled()): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="jnt_verify"><button class="btn bg-slate-100">Uji sambungan J&amp;T</button></form><?php endif; ?>
  </div>
  <div class="bg-white rounded-xl border p-5 text-sm space-y-2">
    <h2 class="font-semibold mb-1">E-mel (SMTP)</h2>
    <?php $mc = mail_cfg(); [$fromE, $fromN] = mail_from(); ?>
    <p>Kaedah: <b class="<?= smtp_enabled() ? 'text-emerald-700' : 'text-amber-700' ?>"><?= smtp_enabled() ? 'SMTP' : 'mail() PHP' ?></b>
      <?php if (smtp_enabled()): ?> · <code><?= e($mc['host']) ?>:<?= (int)$mc['port'] ?></code> · <?= e(['ssl' => 'SSL', 'tls' => 'STARTTLS'][strtolower((string)$mc['secure'])] ?? 'tanpa enkripsi') ?><?php endif; ?></p>
    <p>Pengirim: <b><?= e($fromN) ?></b> &lt;<?= e($fromE) ?>&gt;</p>
    <?php if (!smtp_enabled()): ?><p class="text-xs bg-amber-50 text-amber-900 rounded p-2">mail() PHP kerap masuk Spam atau tidak sampai. Isi blok <code>mail</code> dalam config.php dengan akaun e-mel domain kedai.</p><?php endif; ?>
    <p class="text-slate-500">Host, port, username dan kata laluan SMTP disimpan dalam <code>aurasaraf_app/config.php</code>. Digunakan untuk notifikasi pesanan, e-mel pembeli dan lupa kata laluan.</p>
    <?php if (admin_is_owner($admin)): ?>
    <form method="post" class="flex gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="mail_test">
      <input name="to" type="email" required class="inp" value="<?= e($admin['email'] ?: ($s['notify_email'] ?? '')) ?>" placeholder="e-mel penerima ujian">
      <button class="btn bg-slate-100 shrink-0">Hantar ujian</button></form>
    <?php endif; ?>
  </div>
  <div class="bg-white rounded-xl border p-5 text-sm space-y-1">
    <h2 class="font-semibold mb-1">Kos pos di checkout</h2>
    <p>Sekarang: <b><?= ($rc = rate_courier()) !== '' ? 'Ikut kadar ' . e(courier_label($rc)) : 'Kadar tetap' ?></b></p>
    <p>Pos percuma: <b><?= ship_free_text() !== '' ? e(ship_free_text()) : 'tiada' ?></b></p>
    <?php if (($s['rate_courier'] ?? '') !== '' && $rc === ''): ?><p class="text-xs text-rose-700">Kurier yang dipilih belum diset sepenuhnya — kadar tetap digunakan.</p><?php endif; ?>
  </div>
  <form method="post" class="bg-white rounded-xl border p-5 space-y-3"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
    <h2 class="font-semibold">Profil saya</h2>
    <p class="text-xs text-slate-500">Log masuk sebagai <b><?= e($admin['username']) ?></b> · <?= e(admin_roles()[$admin['role']] ?? $admin['role']) ?></p>
    <div><label class="lbl">Nama penuh</label><input name="name" class="inp" maxlength="100" value="<?= e($admin['name']) ?>"></div>
    <div><label class="lbl">E-mel</label><input name="email" type="email" class="inp" maxlength="190" value="<?= e($admin['email']) ?>"></div>
    <div><label class="lbl">No. telefon</label><input name="phone" class="inp" maxlength="30" value="<?= e($admin['phone']) ?>" placeholder="0183775941"></div>
    <button class="btn bg-brand text-white">Simpan profil</button></form>

  <form method="post" class="bg-white rounded-xl border p-5 space-y-3" id="tukar-kata-laluan"><?= csrf_field() ?><input type="hidden" name="action" value="password">
    <h2 class="font-semibold">Tukar kata laluan</h2>
    <?php if (!empty($admin['must_change_password'])): ?>
      <p class="bg-amber-100 text-amber-900 text-sm rounded-lg px-3 py-2">Kata laluan anda telah di-reset. Tetapkan yang baharu untuk membuka semula panel.</p>
    <?php endif; ?>
    <?= pw_input('current_password', 'Kata laluan semasa', 'current-password') ?>
    <?= pw_input('new_password', 'Kata laluan baharu (min 10)') ?>
    <?= pw_input('new_password2', 'Ulang kata laluan baharu') ?>
    <button class="btn bg-slate-800 text-white">Tukar</button></form>
</div></div>

<?php foreach (polisi_jenis() as $pj => $pd): $pAsal = (string)setting("polisi_{$pj}_text") === ''; ?>
<form method="post" id="polisi-<?= e($pj) ?>" class="bg-white rounded-xl border p-5 space-y-3 mt-4 scroll-mt-20"><?= csrf_field() ?><input type="hidden" name="action" value="polisi"><input type="hidden" name="jenis" value="<?= e($pj) ?>">
  <div class="flex flex-wrap items-baseline justify-between gap-2">
    <h2 class="font-semibold"><?= e($pd['label']) ?></h2>
    <a class="text-sm underline" target="_blank" href="<?= e(url($pd['fail'])) ?>">Lihat page ↗</a>
  </div>
  <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="polisi_show" value="1" class="mt-1" <?= polisi_on($pj) ? 'checked' : '' ?>>
    <span><b>Papar <?= e(mb_strtolower($pd['label'])) ?> di kedai</b>
      <span class="block text-slate-500"><?= $pj === 'priv' ? 'Pautan muncul di footer dan pada ayat persetujuan di bawah butang Hantar Pesanan.' : 'Pautan muncul di footer dan dalam Soalan lazim.' ?> Bila dimatikan, pelawat dapat "Halaman tiada"; admin yang log masuk masih boleh melihatnya.</span></span></label>
  <p class="text-sm text-slate-600">Kemas kini terakhir: <b><?= e(polisi_date($pj)) ?></b> · <?= $pAsal ? 'teks asal' : 'teks telah diedit' ?>
    <span class="text-slate-500">— tarikh ini bertukar sendiri setiap kali teks diubah.</span></p>
  <textarea name="polisi_text" rows="26" maxlength="<?= (int)POLISI_SHIP_MAX ?>" class="inp font-mono text-sm leading-relaxed" spellcheck="false"><?= e(polisi_text($pj)) ?></textarea>
  <div class="text-xs text-slate-500 space-y-1">
    <p>Format: setiap baris ialah satu perenggan. <code>## Tajuk</code> untuk tajuk bahagian, <code>- </code> di depan baris untuk senarai, <code>**teks**</code> untuk huruf tebal. HTML tidak dijalankan.</p>
    <p>Token, diganti dengan nilai Tetapan semasa supaya polisi sentiasa sama dengan checkout:</p>
    <ul class="list-disc pl-5"><?php foreach (polisi_tokens() as $tk => $td): ?><li><code><?= e($tk) ?></code> — <?= e($td) ?></li><?php endforeach; ?></ul>
  </div>
  <?php if (!$pAsal): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="polisi_reset" value="1"> Pulihkan teks asal (suntingan di atas dibuang)</label><?php endif; ?>
  <button class="btn bg-brand text-white">Simpan <?= e(mb_strtolower($pd['label'])) ?></button>
</form>
<?php endforeach; ?>
<?php admin_footer();
