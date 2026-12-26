<?php
/** Parcel SPX: muat naik Excel SPX supaya pembeli boleh semak di semak.php. */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
$admin = require_admin();
parcel_schema();

if (upload_post_too_big()) { flash('error', 'Fail terlalu besar.'); redirect('admin/parcels.php'); }
if (is_post()) {
    csrf_check();
    try {
        if (($_POST['action'] ?? '') === 'delete') {
            $st = db()->prepare('SELECT * FROM parcels WHERE id = ?'); $st->execute([(int)($_POST['id'] ?? 0)]);
            if (!($p = $st->fetch())) throw new RuntimeException('Parcel tidak dijumpai.');
            db()->prepare('DELETE FROM parcels WHERE id = ?')->execute([$p['id']]);
            audit_log('parcel.delete', 'Padam parcel ' . $p['tracking_no'] . ' dari senarai semakan.', 'parcel', $p['id']);
            flash('success', 'Parcel ' . $p['tracking_no'] . ' dipadam dari senarai.');
        } else {
            $f = $_FILES['fail'] ?? null;
            if (!$f || is_array($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Sila pilih fail Excel SPX.');
            if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Muat naik gagal. Cuba lagi.');
            if ($f['size'] > PARCEL_MAX_FILE) throw new RuntimeException('Fail terlalu besar. Had 5MB.');
            // Fail dibaca terus dari folder sementara dan tidak disimpan di server.
            $h = parcel_import((string)file_get_contents($f['tmp_name']));
            $msg = $h['baru'] . ' parcel baru, ' . $h['kemas'] . ' dikemas kini, ' . $h['sama'] . ' tiada perubahan.';
            audit_log('parcel.import', 'Import Excel SPX: ' . $msg, 'parcel');
            flash('success', $msg);
            if ($h['langkau']) flash('error', 'Tidak dimasukkan: ' . implode(', ', array_map(fn($s, $n) => $n . ' baris ' . $s, array_keys($h['langkau']), $h['langkau'])) . '.');
        }
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) { error_log('parcels: ' . $ex->getMessage()); flash('error', 'Tidak dapat disimpan. Sila cuba lagi.'); }
        else flash('error', $ex->getMessage());
    }
    redirect('admin/parcels.php');
}

$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';
$w = ''; $a = [];
if ($q !== '') {
    $lk = '%' . addcslashes($q, '%_\\') . '%'; $dg = preg_replace('/\D/', '', $q);
    $w = ' WHERE tracking_no LIKE ? OR name LIKE ?'; $a = [$lk, $lk];
    if (strlen($dg) >= 4) { $w .= ' OR phone LIKE ?'; $a[] = '%' . ltrim($dg, '0') . '%'; }
}
$st = db()->prepare('SELECT * FROM parcels' . $w . ' ORDER BY COALESCE(spx_at, created_at) DESC, id DESC LIMIT 100'); $st->execute($a);
$senarai = $st->fetchAll();
[$jum, $akhir] = db()->query('SELECT COUNT(*), MAX(updated_at) FROM parcels')->fetch(PDO::FETCH_NUM);
$cls = ['ok' => 'bg-emerald-100 text-emerald-800', 'bad' => 'bg-rose-100 text-rose-800', '' => 'bg-amber-100 text-amber-800'];
admin_header('Parcel SPX', 'parcels.php');
?>
<div class="grid lg:grid-cols-3 gap-4">
  <section class="lg:col-span-2 space-y-3 order-2 lg:order-1">
    <form class="flex gap-2"><input name="q" class="inp" value="<?= e($q) ?>" placeholder="Cari tracking, nama atau telefon" aria-label="Cari"><button class="btn bg-white border">Cari</button></form>
    <div class="bg-white rounded-xl border overflow-x-auto"><table class="w-full text-sm">
      <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Tarikh</th><th class="px-3 py-2">Pelanggan</th><th class="px-3 py-2">Tracking</th><th class="px-3 py-2 text-right">Item</th><th class="px-3 py-2">Status</th><th></th></tr></thead><tbody>
      <?php foreach ($senarai as $p): [, $label, $c] = parcel_stage($p); ?><tr class="border-t">
        <td class="px-3 py-2 whitespace-nowrap"><?= e(parcel_day($p['spx_at'])) ?></td>
        <td class="px-3 py-2"><?= e($p['name']) ?><span class="block text-xs text-slate-500"><?= e($p['phone']) ?></span></td>
        <td class="px-3 py-2 font-mono"><a class="text-brand-leaf" target="_blank" rel="noopener" href="<?= e(tracking_url('spx', $p['tracking_no'])) ?>"><?= e($p['tracking_no']) ?></a></td>
        <td class="px-3 py-2 text-right"><?= (int)$p['qty'] ?></td>
        <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-semibold <?= $cls[$c] ?>" title="<?= e($p['status']) ?>"><?= e($label) ?></span></td>
        <td class="px-3 py-2"><form method="post" data-confirm="Padam parcel <?= e($p['tracking_no']) ?> dari senarai semakan? Parcel di SPX tidak terjejas." data-confirm-ok="Padam"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="text-rose-700 underline">Padam</button></form></td></tr><?php endforeach; ?>
      <?php if (!$senarai): ?><tr><td colspan="6" class="px-3 py-6 text-center text-slate-500"><?= $q !== '' ? 'Tiada padanan.' : 'Belum ada parcel. Muat naik fail Excel SPX yang pertama.' ?></td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if (count($senarai) === 100): ?><p class="text-xs text-slate-500">100 parcel terbaru sahaja. Guna carian untuk yang lain.</p><?php endif; ?>
  </section>
  <aside class="space-y-4 order-1 lg:order-2">
    <form method="post" enctype="multipart/form-data" class="bg-white rounded-xl border p-5 space-y-3"><?= csrf_field() ?>
      <h2 class="font-semibold">Muat naik Excel SPX</h2>
      <input type="file" name="fail" required accept=".xlsx" class="text-sm w-full" aria-label="Fail Excel SPX (.xlsx)">
      <button class="btn bg-brand text-white">Muat naik</button>
      <p class="text-xs text-slate-500">Guna fail .xlsx asal dari SPX. Muat naik fail terbaru setiap hari supaya status ikut berubah; parcel yang sama tidak akan berganda.</p>
    </form>
    <div class="bg-white rounded-xl border p-5 text-sm space-y-1">
      <p><b><?= (int)$jum ?></b> parcel dalam senarai<?= $akhir ? ', dikemas kini ' . e(date('d/m/Y H:i', strtotime($akhir))) : '' ?>.</p>
      <p>Pelanggan semak di: <a class="text-brand-leaf underline break-all" target="_blank" rel="noopener" href="<?= e(url('semak.php')) ?>"><?= e(url('semak.php')) ?></a></p>
      <p class="text-xs text-slate-500">Pelanggan hanya nampak nama bertutup, tarikh, bilangan item, status dan no. tracking. Parcel dipadam automatik selepas <?= PARCEL_KEEP_DAYS ?> hari.</p>
    </div>
  </aside>
</div>
<?php admin_footer();
