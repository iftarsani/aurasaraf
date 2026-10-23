<?php
/**
 * Backup database — Superadmin sahaja.
 * Cipta backup baharu, muat turun atau padam backup lama. Fail disimpan di luar
 * web root (aurasaraf_app/storage/backups) dan hanya dihantar melalui halaman ini.
 */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
require_superadmin();

// Muat turun (GET supaya pautan biasa berfungsi; nama fail disemak ketat).
if (isset($_GET['download'])) {
    $name = (string)$_GET['download'];
    $path = backup_dir() . '/' . $name;
    if (!backup_name_ok($name) || !is_file($path)) { flash('error', 'Fail backup tidak dijumpai.'); redirect('admin/backup.php'); }
    audit_log('backup.download', 'Muat turun backup ' . $name . ' (' . backup_size((int)filesize($path)) . ').', 'backup', $name);
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        try {
            $name = backup_create();
            audit_log('backup.create', 'Backup database dicipta: ' . $name . '.', 'backup', $name);
            flash('success', 'Backup dicipta: ' . $name . '. Muat turun dan simpan salinan di tempat lain (Google Drive / komputer).');
        } catch (Throwable $ex) {
            error_log('backup: ' . $ex->getMessage());
            flash('error', 'Backup gagal: ' . $ex->getMessage());
        }
    } elseif ($action === 'schedule') {
        $mode = (string)($_POST['backup_schedule'] ?? '');
        $baru = [
            'backup_schedule' => isset(backup_schedules()[$mode]) ? $mode : '',
            'backup_hour'     => (string)max(0, min(23, (int)($_POST['backup_hour'] ?? 3))),
            'backup_weekday'  => (string)max(1, min(7, (int)($_POST['backup_weekday'] ?? 7))),
            'backup_keep'     => (string)max(3, min(365, (int)($_POST['backup_keep'] ?? BACKUP_KEEP))),
        ];
        $lama = settings_all(true);
        $ubah = [];
        foreach ($baru as $k => $v) {
            if ((string)($lama[$k] ?? '') !== $v) $ubah[] = $k . ' "' . ($lama[$k] ?? '') . '" → "' . $v . '"';
            setting_set($k, $v);
        }
        // Jadual baharu bermula dengan bersih: tiada tempoh tunggu daripada kegagalan lama.
        setting_set('backup_retry_at', '0');
        settings_all(true);
        if ($ubah) audit_log('setting.backup', 'Jadual backup diubah: ' . implode('; ', $ubah) . '.', 'setting');
        $next = backup_next();
        flash('success', $baru['backup_schedule'] === '' ? 'Backup automatik dimatikan.'
            : 'Jadual disimpan. Backup automatik seterusnya: ' . date('d/m/Y H:i', (int)$next) . ($next <= time() ? ' (sebentar lagi)' : '') . '.');
    } elseif ($action === 'delete') {
        $name = (string)($_POST['name'] ?? '');
        if (backup_name_ok($name) && @unlink(backup_dir() . '/' . $name)) {
            audit_log('backup.delete', 'Padam backup ' . $name . '.', 'backup', $name);
            flash('success', 'Backup ' . $name . ' dipadam.');
        } else {
            flash('error', 'Fail backup tidak dijumpai.');
        }
    }
    redirect('admin/backup.php');
}

$list = backup_list();
$s = settings_all(true);
$mode     = (string)($s['backup_schedule'] ?? '');
$lastAuto = (int)($s['backup_last_auto'] ?? 0);
$next     = backup_next();
$lastErr  = (string)($s['backup_last_error'] ?? '');
// Terlepas: slot sudah lepas lebih 2 jam tetapi belum dibackup (tiada cron dan tiada admin buka panel).
$terlepas = $mode !== '' && $next !== null && $next < time() - 7200;
$jadual = db()->query("SELECT table_name n, table_rows r, data_length + index_length b FROM information_schema.tables
                        WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY b DESC")->fetchAll();
$jumlah = array_sum(array_column($jadual, 'b'));
admin_header('Backup database', 'backup.php');
?>
<div class="grid lg:grid-cols-3 gap-4">
  <div class="lg:col-span-2 space-y-4">
    <section class="bg-white rounded-xl border p-5">
      <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div>
          <h2 class="font-semibold">Backup automatik</h2>
          <p class="text-sm text-slate-600">Backup dibuat sendiri mengikut jadual. Fail bertanda <span class="text-xs font-semibold rounded-full px-2 py-0.5 bg-emerald-100 text-emerald-800">Auto</span> dalam senarai di bawah.</p>
        </div>
        <?php if ($mode === ''): ?>
          <span class="text-xs font-semibold rounded-full px-3 py-1 bg-slate-200 text-slate-700">MATI</span>
        <?php elseif ($lastErr !== ''): ?>
          <span class="text-xs font-semibold rounded-full px-3 py-1 bg-rose-100 text-rose-800">GAGAL — akan dicuba semula</span>
        <?php else: ?>
          <span class="text-xs font-semibold rounded-full px-3 py-1 bg-emerald-100 text-emerald-800">AKTIF · <?= e(strtoupper(backup_schedules()[$mode])) ?></span>
        <?php endif; ?>
      </div>

      <?php if ($mode !== ''): ?>
      <dl class="grid sm:grid-cols-2 gap-3 text-sm mb-4">
        <div class="rounded-lg bg-slate-50 p-3"><dt class="text-slate-500 text-xs">Backup automatik terakhir</dt>
          <dd class="font-semibold"><?= $lastAuto ? e(date('d/m/Y H:i', $lastAuto)) : 'Belum pernah' ?></dd></div>
        <div class="rounded-lg bg-slate-50 p-3"><dt class="text-slate-500 text-xs">Seterusnya</dt>
          <dd class="font-semibold"><?= e(date('d/m/Y H:i', (int)$next)) ?><?= $next <= time() ? ' <span class="font-normal text-slate-500">(menunggu pencetus)</span>' : '' ?></dd></div>
      </dl>
      <?php if ($lastErr !== ''): ?><p class="text-sm rounded-lg bg-rose-50 text-rose-800 px-3 py-2 mb-4">Ralat terakhir: <?= e($lastErr) ?></p><?php endif; ?>
      <?php if ($terlepas): ?><p class="text-sm rounded-lg bg-amber-50 text-amber-900 px-3 py-2 mb-4">Backup terlepas — tiada cron dan tiada admin membuka panel sejak masanya tiba. Ia akan dibuat sebaik halaman ini habis dimuat. Pasang cron (lihat kanan) supaya tepat pada masanya.</p><?php endif; ?>
      <?php endif; ?>

      <form method="post" class="grid sm:grid-cols-4 gap-3 items-end"><?= csrf_field() ?><input type="hidden" name="action" value="schedule">
        <div><label class="lbl">Kekerapan</label><select name="backup_schedule" id="bkMode" class="inp">
          <?php foreach (backup_schedules() as $k => $v): ?><option value="<?= e($k) ?>" <?= $mode === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
        <div id="bkDay"><label class="lbl">Hari</label><select name="backup_weekday" class="inp">
          <?php foreach (backup_weekdays() as $k => $v): ?><option value="<?= $k ?>" <?= (int)($s['backup_weekday'] ?? 7) === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
        <div><label class="lbl">Jam</label><select name="backup_hour" class="inp">
          <?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>" <?= (int)($s['backup_hour'] ?? 3) === $h ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?></select></div>
        <div><label class="lbl">Simpan berapa fail</label><input type="number" name="backup_keep" min="3" max="365" class="inp" value="<?= backup_keep() ?>"></div>
        <div class="sm:col-span-4 flex flex-wrap items-center gap-3">
          <button class="btn bg-brand text-white">Simpan jadual</button>
          <span class="text-xs text-slate-500">Cadangan: <b>Harian jam 03:00</b>, simpan 30 (sebulan). Mingguan: simpan 12 (3 bulan).</span>
        </div>
      </form>
    </section>
    <script>
    (function () {
      var m = document.getElementById('bkMode'), d = document.getElementById('bkDay');
      function ikut() { d.style.visibility = m.value === 'weekly' ? 'visible' : 'hidden'; }
      m.addEventListener('change', ikut); ikut();
    })();
    </script>

    <section class="bg-white rounded-xl border p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="font-semibold">Cipta backup sekarang</h2>
          <p class="text-sm text-slate-600">Semua jadual (struktur + data) dalam satu fail <code>.sql.gz</code>. Saiz database semasa ±<?= e(backup_size((int)$jumlah)) ?>.</p>
        </div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
          <button class="btn bg-brand text-white">⬇ Cipta backup</button></form>
      </div>
    </section>

    <section class="bg-white rounded-xl border overflow-x-auto">
      <h2 class="font-semibold p-4 pb-2">Backup tersimpan <span class="font-normal text-sm text-slate-500">(<?= count($list) ?>, <?= backup_keep() ?> terbaharu dikekalkan)</span></h2>
      <table class="w-full text-sm">
        <thead class="text-left text-slate-500"><tr><th class="px-4 py-2">Fail</th><th class="px-4 py-2">Tarikh</th><th class="px-4 py-2 text-right">Saiz</th><th class="px-4 py-2"></th></tr></thead>
        <tbody>
        <?php foreach ($list as [$name, $bytes, $mtime]): ?>
          <tr class="border-t">
            <td class="px-4 py-2 font-mono text-xs"><?= e($name) ?>
              <span class="font-sans ml-1 text-[11px] font-semibold rounded-full px-2 py-0.5 <?= backup_is_auto($name) ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' ?>"><?= backup_is_auto($name) ? 'Auto' : 'Manual' ?></span></td>
            <td class="px-4 py-2 whitespace-nowrap"><?= e(date('d/m/Y H:i', $mtime)) ?></td>
            <td class="px-4 py-2 text-right whitespace-nowrap"><?= e(backup_size($bytes)) ?></td>
            <td class="px-4 py-2 text-right whitespace-nowrap">
              <a class="btn bg-brand-leaf text-white !py-1 !px-3" href="?download=<?= e(rawurlencode($name)) ?>">Muat turun</a>
              <form method="post" class="inline" data-confirm="Padam backup <?= e($name) ?>? Fail ini tidak boleh dipulihkan." data-confirm-ok="Padam"><?= csrf_field() ?>
                <input type="hidden" name="action" value="delete"><input type="hidden" name="name" value="<?= e($name) ?>">
                <button class="btn bg-rose-50 text-rose-700 !py-1 !px-3">Padam</button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$list): ?><tr><td colspan="4" class="px-4 py-6 text-slate-500">Belum ada backup. Tekan "Cipta backup".</td></tr><?php endif; ?>
        </tbody>
      </table>
    </section>
  </div>

  <div class="space-y-4">
    <section class="bg-amber-50 border border-amber-200 rounded-xl p-5 text-sm text-amber-900 space-y-2">
      <h2 class="font-semibold">Penting</h2>
      <p>Backup disimpan di server yang sama. Jika server rosak, backup turut hilang — <b>muat turun dan simpan salinan di tempat lain</b> sekurang-kurangnya seminggu sekali.</p>
      <p>Fail ini mengandungi data pelanggan (nama, telefon, alamat). Jangan kongsi.</p>
    </section>
    <section class="bg-white rounded-xl border p-5 text-sm space-y-2">
      <h2 class="font-semibold">Cara pulihkan (restore)</h2>
      <ol class="list-decimal pl-5 space-y-1 text-slate-700">
        <li>cPanel → <b>phpMyAdmin</b> → pilih database kedai.</li>
        <li>Tab <b>Import</b> → pilih fail <code>.sql.gz</code> → <b>Go</b>.</li>
        <li>Semua jadual diganti dengan isi backup itu.</li>
      </ol>
      <p class="text-slate-500">Restore tidak disediakan di panel ini dengan sengaja — tersilap tekan boleh memadam pesanan terkini.</p>
    </section>
    <section class="bg-white rounded-xl border p-5 text-sm space-y-2">
      <h2 class="font-semibold">Cron (disyorkan)</h2>
      <p class="text-slate-700">Tanpa cron, backup automatik dibuat bila admin pertama membuka panel selepas masanya tiba. Untuk tepat pada masa walaupun tiada siapa log masuk, tambah di cPanel → <b>Cron Jobs</b> (setiap jam — jadual di sebelah yang menentukan bila backup sebenarnya dibuat):</p>
      <code class="block bg-slate-100 rounded p-2 text-xs break-all">0 * * * * php <?= e(APP_PATH) ?>/cron-backup.php</code>
      <p class="text-slate-500">E-mel dihantar ke e-mel notifikasi jika backup automatik gagal; sistem cuba semula setiap jam.</p>
    </section>
    <section class="bg-white rounded-xl border overflow-hidden">
      <h2 class="font-semibold p-4 pb-2 text-sm">Jadual dalam database</h2>
      <table class="w-full text-xs"><tbody>
        <?php foreach ($jadual as $t): ?><tr class="border-t"><td class="px-4 py-1.5 font-mono"><?= e($t['n']) ?></td><td class="px-4 py-1.5 text-right text-slate-500">~<?= (int)$t['r'] ?> baris</td><td class="px-4 py-1.5 text-right"><?= e(backup_size((int)$t['b'])) ?></td></tr><?php endforeach; ?>
      </tbody></table>
    </section>
  </div>
</div>
<?php admin_footer();
