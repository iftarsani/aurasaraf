<?php
/**
 * Urus akaun admin. Pemilik dan Superadmin sahaja.
 *
 * Superadmin boleh mengurus semua akaun dan memberi apa-apa peranan. Pemilik
 * boleh mengurus pemilik dan staf, tetapi tidak boleh mengusik akaun superadmin
 * atau mencipta superadmin.
 *
 * Reset kata laluan tidak menghantar e-mel — ia menjana kata laluan sementara,
 * memaparkannya SEKALI kepada pemilik untuk diserahkan, dan menaikkan bendera
 * must_change_password supaya pemiliknya wajib menukarnya sebelum guna panel.
 * Kata laluan itu tidak pernah ditulis ke log trail.
 */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
$admin = require_owner();

/** Bilangan admin berperanan tertentu — menghalang pemilik/superadmin terakhir hilang. */
$role_count = function (array $roles): int {
    $st = db()->prepare('SELECT COUNT(*) FROM admins WHERE role IN (' . implode(',', array_fill(0, count($roles), '?')) . ')');
    $st->execute($roles);
    return (int)$st->fetchColumn();
};
$roles      = admin_roles();
$boleh_beri = admin_roles_assignable($admin);
$boleh_urus = fn(array $t): bool => admin_is_superadmin($admin) || $t['role'] !== 'superadmin';

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);
    $role   = (string)($_POST['role'] ?? 'staff');

    // Sasaran mesti wujud (dan boleh diurus oleh admin ini) untuk semua tindakan kecuali cipta.
    $target = null;
    if ($action !== 'create') {
        $st = db()->prepare('SELECT id, username, name, email, phone, role FROM admins WHERE id = ?');
        $st->execute([$id]);
        $target = $st->fetch() ?: null;
        if (!$target) { flash('error', 'Admin tidak dijumpai.'); redirect('admin/admins.php'); }
        if (!$boleh_urus($target)) { flash('error', 'Hanya Superadmin boleh mengubah akaun Superadmin.'); redirect('admin/admins.php'); }
    }

    if ($action === 'create') {
        $username = trim((string)($_POST['username'] ?? ''));
        $pass     = (string)($_POST['password'] ?? '');
        $nama     = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        $emel     = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 190);
        $fon      = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 30);

        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            flash('error', 'Username 3–50 aksara (huruf, nombor, _ . -).');
        } elseif (!isset($boleh_beri[$role])) {
            flash('error', 'Anda tidak boleh memberi peranan itu.');
        } elseif (strlen($pass) < 10) {
            flash('error', 'Kata laluan sekurang-kurangnya 10 aksara.');
        } elseif ($emel !== '' && !filter_var($emel, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'E-mel tidak sah.');
        } else {
            $dup = db()->prepare('SELECT 1 FROM admins WHERE username = ?');
            $dup->execute([$username]);
            if ($dup->fetchColumn()) {
                flash('error', 'Username itu sudah digunakan.');
            } else {
                try {
                    db()->prepare('INSERT INTO admins (username, password_hash, name, email, phone, role)
                                   VALUES (?, ?, ?, ?, ?, ?)')
                        ->execute([$username, password_hash($pass, PASSWORD_DEFAULT), $nama, $emel, $fon, $role]);
                    audit_log('admin.create', 'Tambah akaun ' . $username . ' sebagai ' . $roles[$role] . ($nama !== '' ? ' (' . $nama . ')' : '') . '.',
                        'admin', db()->lastInsertId());
                    flash('success', 'Admin ' . $username . ' ditambah.');
                } catch (PDOException $ex) {
                    // Lazimnya database live belum dinaik taraf — import semula schema.sql.
                    error_log('admin create: ' . $ex->getMessage());
                    flash('error', 'Admin gagal disimpan ke database: ' . $ex->getMessage() . ' — import semula database/schema.sql di phpMyAdmin.');
                }
            }
        }

    } elseif ($action === 'update') {
        $nama = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        $emel = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 190);
        $fon  = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 30);

        if ($emel !== '' && !filter_var($emel, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'E-mel tidak sah — tiada perubahan disimpan.');
        } elseif (!isset($boleh_beri[$role])) {
            flash('error', 'Anda tidak boleh memberi peranan itu.');
        } elseif ($target['role'] === 'superadmin' && $role !== 'superadmin' && $role_count(['superadmin']) <= 1) {
            flash('error', 'Tidak boleh menurunkan Superadmin terakhir — lantik Superadmin lain dahulu.');
        } elseif ($target['role'] !== 'staff' && $role === 'staff' && $role_count(['owner', 'superadmin']) <= 1) {
            flash('error', 'Tidak boleh menurunkan pemilik terakhir — lantik pemilik lain dahulu.');
        } else {
            db()->prepare('UPDATE admins SET name = ?, email = ?, phone = ?, role = ? WHERE id = ?')
                ->execute([$nama, $emel, $fon, $role, $target['id']]);
            // Log trail hanya merekod medan yang benar-benar berubah.
            $ubah = [];
            foreach (['name' => [$nama, 'nama'], 'email' => [$emel, 'e-mel'], 'phone' => [$fon, 'telefon']] as $k => [$v, $l]) {
                if ((string)$target[$k] !== $v) $ubah[] = $l . ' "' . $target[$k] . '" → "' . $v . '"';
            }
            if ($target['role'] !== $role) $ubah[] = 'peranan ' . $roles[$target['role']] . ' → ' . $roles[$role];
            if ($ubah) audit_log('admin.update', 'Kemas kini ' . $target['username'] . ': ' . implode('; ', $ubah) . '.', 'admin', $target['id']);
            flash('success', 'Admin ' . $target['username'] . ' dikemas kini.');
        }

    } elseif ($action === 'reset') {
        $baharu = admin_temp_password();
        db()->prepare('UPDATE admins SET password_hash = ?, must_change_password = 1 WHERE id = ?')
            ->execute([password_hash($baharu, PASSWORD_DEFAULT), $target['id']]);
        // Buang sekatan kadar supaya pemiliknya boleh terus log masuk.
        db()->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([$target['username']]);
        audit_log('admin.reset', 'Reset kata laluan ' . $target['username'] . ' (kata laluan sementara dijana).', 'admin', $target['id']);
        flash('success', 'Kata laluan sementara untuk ' . $target['username'] . ' — SALIN SEKARANG, ia tidak dipapar lagi: ' . $baharu);

    } elseif ($action === 'delete') {
        if ((int)$target['id'] === (int)$admin['id']) {
            flash('error', 'Anda tidak boleh memadam akaun sendiri.');
        } elseif ($target['role'] === 'superadmin' && $role_count(['superadmin']) <= 1) {
            flash('error', 'Tidak boleh memadam Superadmin terakhir.');
        } elseif ($target['role'] !== 'staff' && $role_count(['owner', 'superadmin']) <= 1) {
            flash('error', 'Tidak boleh memadam pemilik terakhir.');
        } else {
            db()->prepare('DELETE FROM admins WHERE id = ?')->execute([$target['id']]);
            audit_log('admin.delete', 'Padam akaun ' . $target['username'] . ' (' . $roles[$target['role']] . ').', 'admin', $target['id']);
            flash('success', 'Admin ' . $target['username'] . ' dipadam.');
        }
    }
    redirect('admin/admins.php');
}

$senarai = db()->query('SELECT id, username, name, email, phone, role, must_change_password, last_login, created_at
                          FROM admins ORDER BY FIELD(role, "superadmin", "owner", "staff"), username')->fetchAll();
$warna = ['superadmin' => 'bg-brand text-white', 'owner' => 'bg-brand-gold/20 text-brand-gold', 'staff' => 'bg-slate-200 text-slate-700'];
admin_header('Admin & staf', 'admins.php');
?>
<div class="grid sm:grid-cols-3 gap-3 mb-4 text-sm">
  <div class="bg-white rounded-xl border p-4"><b class="block mb-1">Superadmin</b><span class="text-slate-600">Semua kuasa, termasuk backup database, log trail dan urus akaun Pemilik/Superadmin.</span></div>
  <div class="bg-white rounded-xl border p-4"><b class="block mb-1">Pemilik</b><span class="text-slate-600">Urus pesanan, produk, stok, tetapan, laporan, serta tambah/urus Pemilik dan Staf.</span></div>
  <div class="bg-white rounded-xl border p-4"><b class="block mb-1">Staf</b><span class="text-slate-600">Urus pesanan, penghantaran, produk dan stok, serta tukar kata laluan sendiri.</span></div>
</div>

<div class="grid lg:grid-cols-3 gap-4">
  <div class="lg:col-span-2 space-y-3">
    <?php foreach ($senarai as $a):
        $saya  = (int)$a['id'] === (int)$admin['id'];
        $urus  = $boleh_urus($a);
        $label = trim((string)$a['name']) !== '' ? $a['name'] : $a['username']; ?>
      <div class="bg-white rounded-xl border p-5">
        <div class="flex items-start justify-between gap-3 mb-3">
          <div>
            <h2 class="font-semibold"><?= e($label) ?>
              <span class="text-xs font-normal rounded-full px-2 py-0.5 <?= $warna[$a['role']] ?? 'bg-slate-200' ?>"><?= e($roles[$a['role']] ?? $a['role']) ?></span>
              <?php if ($saya): ?><span class="text-xs font-normal rounded-full px-2 py-0.5 bg-emerald-100 text-emerald-800">Anda</span><?php endif; ?>
              <?php if (!empty($a['must_change_password'])): ?><span class="text-xs font-normal rounded-full px-2 py-0.5 bg-amber-100 text-amber-900">Perlu tukar kata laluan</span><?php endif; ?>
            </h2>
            <p class="text-xs text-slate-500"><?= e($a['username']) ?> · dicipta <?= e(date('d/m/Y', strtotime((string)$a['created_at']))) ?>
              · <?= $a['last_login'] ? 'log masuk terakhir ' . e(date('d/m/Y H:i', strtotime((string)$a['last_login']))) : 'belum pernah log masuk' ?></p>
          </div>
        </div>

        <?php if (!$urus): ?>
          <p class="text-sm text-slate-500">Akaun Superadmin hanya boleh diubah oleh Superadmin.</p>
        <?php else: ?>
        <form method="post" class="grid sm:grid-cols-2 gap-3"><?= csrf_field() ?>
          <input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
          <div><label class="lbl">Nama penuh</label><input name="name" class="inp" maxlength="100" value="<?= e($a['name']) ?>"></div>
          <div><label class="lbl">E-mel</label><input name="email" type="email" class="inp" maxlength="190" value="<?= e($a['email']) ?>"></div>
          <div><label class="lbl">No. telefon</label><input name="phone" class="inp" maxlength="30" value="<?= e($a['phone']) ?>"></div>
          <div><label class="lbl">Peranan</label>
            <select name="role" class="inp">
              <?php foreach ($boleh_beri as $k => $v): ?><option value="<?= e($k) ?>" <?= $a['role'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select></div>
          <div class="sm:col-span-2"><button class="btn bg-brand text-white">Simpan</button></div>
        </form>

        <div class="flex flex-wrap gap-2 mt-3 pt-3 border-t">
          <form method="post" data-confirm="Reset kata laluan <?= e($a['username']) ?>? Kata laluan semasa akan dibatalkan serta-merta." data-confirm-ok="Reset"><?= csrf_field() ?>
            <input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <button class="btn bg-amber-500 text-white">Reset kata laluan</button></form>
          <?php if (!$saya): ?>
            <form method="post" data-confirm="Padam admin <?= e($a['username']) ?>? Tindakan ini tidak boleh dibatalkan." data-confirm-ok="Padam"><?= csrf_field() ?>
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <button class="btn bg-rose-600 text-white">Padam</button></form>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <form method="post" class="bg-white rounded-xl border p-5 space-y-3 self-start"><?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <h2 class="font-semibold">Tambah admin / staf</h2>
    <div><label class="lbl">Username</label><input name="username" class="inp" required maxlength="50" pattern="[A-Za-z0-9_.\-]{3,50}" placeholder="cth. aisyah"></div>
    <div><label class="lbl">Nama penuh</label><input name="name" class="inp" maxlength="100"></div>
    <div><label class="lbl">E-mel</label><input name="email" type="email" class="inp" maxlength="190"></div>
    <div><label class="lbl">No. telefon</label><input name="phone" class="inp" maxlength="30"></div>
    <div><label class="lbl">Peranan</label>
      <select name="role" class="inp"><?php foreach (array_reverse($boleh_beri, true) as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div><label class="lbl">Kata laluan (min 10)</label><?= pw_input('password', 'Kata laluan permulaan') ?></div>
    <button class="btn bg-brand text-white">Tambah</button>
  </form>
</div>
<?php admin_footer();
