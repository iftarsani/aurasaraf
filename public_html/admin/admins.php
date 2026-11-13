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
 *
 * Senarai dipapar sebagai jadual (cari, tapis peranan, susun lajur, halaman);
 * borang tambah dan edit dibuka dalam modal <dialog>. Jika borang gagal disahkan,
 * input (tanpa kata laluan) disimpan sekali dalam sesi dan modal dibuka semula.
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

// Tapisan, susunan dan halaman (GET) — dikekalkan selepas POST supaya admin kembali ke paparan sama.
$susunan = [
    'nama'     => "COALESCE(NULLIF(name, ''), username)",
    'username' => 'username',
    'peranan'  => "FIELD(role, 'superadmin', 'owner', 'staff')",
    'login'    => 'last_login',
    'dicipta'  => 'created_at',
];
$q       = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$peranan = isset($roles[$_GET['peranan'] ?? '']) ? (string)$_GET['peranan'] : '';
$sort    = isset($susunan[$_GET['sort'] ?? '']) ? (string)$_GET['sort'] : 'peranan';
$arah    = ($_GET['arah'] ?? '') === 'desc' ? 'desc' : 'asc';
$page    = max(1, (int)($_GET['page'] ?? 1));
$per     = admin_per_page();
$keep    = array_filter(['q' => $q, 'peranan' => $peranan,
    'sort' => $sort === 'peranan' ? '' : $sort, 'arah' => $arah === 'asc' ? '' : $arah,
    'per' => $per === 25 ? '' : $per], fn($v) => $v !== '');
$kini    = $keep + ($page > 1 ? ['page' => $page] : []);
$di_sini = 'admin/admins.php' . ($kini ? '?' . http_build_query($kini) : '');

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
        if (!$target) { flash('error', 'Admin tidak dijumpai.'); redirect($di_sini); }
        if (!$boleh_urus($target)) { flash('error', 'Hanya Superadmin boleh mengubah akaun Superadmin.'); redirect($di_sini); }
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
            flash('success', $ubah ? 'Admin ' . $target['username'] . ' dikemas kini.' : 'Tiada perubahan untuk ' . $target['username'] . '.');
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

    // Borang gagal: simpan input (TANPA kata laluan) supaya modal dibuka semula berisi.
    $f     = $_SESSION['flash'] ?? [];
    $akhir = $f ? end($f) : null;
    if (in_array($action, ['create', 'update'], true) && $akhir && $akhir[0] === 'error') {
        $_SESSION['admins_borang'] = ['action' => $action, 'id' => $id, 'role' => $role]
            + array_map(fn($k) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, 190),
                ['username' => 'username', 'name' => 'name', 'email' => 'email', 'phone' => 'phone']);
    }
    redirect($di_sini);
}

$lama = $_SESSION['admins_borang'] ?? null;
unset($_SESSION['admins_borang']);

// Kiraan setiap peranan untuk cip tapisan (tidak terjejas oleh carian).
$kiraan = db()->query('SELECT role, COUNT(*) FROM admins GROUP BY role')->fetchAll(PDO::FETCH_KEY_PAIR);
$semua  = array_sum($kiraan);

$where = []; $args = [];
if ($peranan !== '') { $where[] = 'role = ?'; $args[] = $peranan; }
if ($q !== '') {
    $where[] = '(username LIKE ? OR name LIKE ? OR email LIKE ? OR phone LIKE ?)';
    array_push($args, "%$q%", "%$q%", "%$q%", "%$q%");
}
$w  = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$st = db()->prepare("SELECT COUNT(*) FROM admins $w"); $st->execute($args); $total = (int)$st->fetchColumn();
$page = min($page, max(1, (int)ceil($total / $per)));
$st = db()->prepare("SELECT id, username, name, email, phone, role, must_change_password, last_login, created_at
                       FROM admins $w ORDER BY {$susunan[$sort]} " . strtoupper($arah) . ", username
                      LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args);
$senarai = $st->fetchAll();

$warna = ['superadmin' => 'bg-brand text-white', 'owner' => 'bg-brand-gold/20 text-brand-gold', 'staff' => 'bg-slate-200 text-slate-700'];
$huraian = [
    'superadmin' => 'Semua kuasa, termasuk backup database, log trail dan urus akaun Pemilik/Superadmin.',
    'owner'      => 'Urus pesanan, produk, stok, tetapan, laporan, serta tambah/urus Pemilik dan Staf.',
    'staff'      => 'Urus pesanan, penghantaran, produk dan stok, serta tukar kata laluan sendiri.',
];
$tarikh = fn($t, string $f = 'd/m/Y'): string => $t ? date($f, strtotime((string)$t)) : '';
$aksi   = e(url($di_sini));

/** Pautan tajuk lajur: klik sekali menaik, klik lagi menurun. */
$th = function (string $k, string $label, string $cls = '') use ($keep, $sort, $arah): string {
    $on   = $sort === $k;
    $baru = $on && $arah === 'asc' ? 'desc' : 'asc';
    $p    = array_filter(['sort' => $k === 'peranan' ? '' : $k, 'arah' => $baru === 'asc' ? '' : $baru], fn($v) => $v !== '')
          + array_diff_key($keep, ['sort' => 1, 'arah' => 1]);
    $ikon = $on ? ($arah === 'asc' ? '▲' : '▼') : '<span class="opacity-0 group-hover:opacity-40">▲</span>';
    return '<th class="px-4 py-2 ' . $cls . '"' . ($on ? ' aria-sort="' . ($arah === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>'
         . '<a class="group inline-flex items-center gap-1 hover:text-slate-900' . ($on ? ' text-slate-900' : '') . '" href="?' . e(http_build_query($p)) . '">'
         . e($label) . ' <span class="text-[10px]">' . $ikon . '</span></a></th>';
};
$cip = function (string $k, string $label, int $n) use ($keep, $peranan): string {
    $p  = array_diff_key($keep, ['peranan' => 1]) + ($k !== '' ? ['peranan' => $k] : []);
    $on = $peranan === $k;
    return '<a href="?' . e(http_build_query($p)) . '" class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm '
         . ($on ? 'bg-brand text-white border-brand' : 'bg-white hover:bg-slate-50') . '">' . e($label)
         . ' <span class="text-xs rounded-full px-1.5 ' . ($on ? 'bg-white/20' : 'bg-slate-100 text-slate-600') . '">' . $n . '</span></a>';
};

admin_header('Admin & staf', 'admins.php');
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-3">
  <div class="flex flex-wrap gap-2">
    <?= $cip('', 'Semua', $semua) ?>
    <?php foreach ($roles as $k => $v): ?><?= $cip($k, $v, (int)($kiraan[$k] ?? 0)) ?><?php endforeach; ?>
  </div>
  <button type="button" data-buka="dlgTambah" class="btn bg-brand text-white">+ Tambah admin / staf</button>
</div>

<form class="flex flex-wrap gap-2 mb-3">
  <?php if ($peranan !== ''): ?><input type="hidden" name="peranan" value="<?= e($peranan) ?>"><?php endif; ?>
  <?php if (isset($keep['sort'])): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
  <?php if (isset($keep['arah'])): ?><input type="hidden" name="arah" value="<?= e($arah) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, username, e-mel, telefon" class="inp !w-72">
  <select name="per" class="inp !w-auto" onchange="this.form.submit()" aria-label="Baris sehalaman">
    <?php foreach ([25, 50, 100] as $n): ?><option value="<?= $n ?>" <?= $per === $n ? 'selected' : '' ?>><?= $n ?> sehalaman</option><?php endforeach; ?></select>
  <button class="btn bg-slate-800 text-white">Cari</button>
  <?php if ($keep): ?><a class="btn bg-slate-100" href="admins.php">Set semula</a><?php endif; ?>
  <details class="relative ml-auto text-sm">
    <summary class="cursor-pointer select-none py-2 text-slate-600 hover:text-slate-900">Apa beza peranan?</summary>
    <div class="absolute right-0 z-10 mt-1 w-80 space-y-2 rounded-xl border bg-white p-4 shadow-lg">
      <?php foreach ($roles as $k => $v): ?><p><span class="text-xs font-semibold rounded-full px-2 py-0.5 <?= $warna[$k] ?? 'bg-slate-200' ?>"><?= e($v) ?></span>
        <span class="block mt-1 text-slate-600"><?= e($huraian[$k] ?? '') ?></span></p><?php endforeach; ?>
    </div>
  </details>
</form>

<div class="bg-white rounded-xl border overflow-x-auto">
<table class="w-full text-sm">
  <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr>
    <?= $th('nama', 'Nama') ?>
    <th class="px-4 py-2">Hubungi</th>
    <?= $th('peranan', 'Peranan') ?>
    <?= $th('login', 'Log masuk terakhir') ?>
    <?= $th('dicipta', 'Dicipta', 'hidden md:table-cell') ?>
    <th class="px-4 py-2 text-right">Tindakan</th>
  </tr></thead>
  <tbody>
  <?php foreach ($senarai as $a):
      $saya  = (int)$a['id'] === (int)$admin['id'];
      $urus  = $boleh_urus($a);
      $label = trim((string)$a['name']) !== '' ? $a['name'] : $a['username'];
      $awal  = mb_strtoupper(mb_substr(preg_replace('/^(mohd?|mohamad|muhammad|muhamad|nur|siti)\s+/iu', '', trim($label)), 0, 1));
      $data  = ['id' => (int)$a['id'], 'username' => $a['username'], 'name' => $a['name'], 'email' => $a['email'], 'phone' => $a['phone'],
                'role' => $a['role'], 'saya' => $saya,
                'meta' => '@' . $a['username'] . ' · dicipta ' . $tarikh($a['created_at'])
                        . ' · ' . ($a['last_login'] ? 'log masuk terakhir ' . $tarikh($a['last_login'], 'd/m/Y H:i') : 'belum pernah log masuk')]; ?>
    <tr class="border-t hover:bg-slate-50 <?= $saya ? 'bg-emerald-50/40' : '' ?>">
      <td class="px-4 py-3">
        <div class="flex items-center gap-3">
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full font-semibold <?= $warna[$a['role']] ?? 'bg-slate-200' ?>"><?= e($awal) ?></span>
          <div class="min-w-0">
            <div class="font-semibold"><?= e($label) ?>
              <?php if ($saya): ?><span class="ml-1 text-xs font-normal rounded-full px-2 py-0.5 bg-emerald-100 text-emerald-800">Anda</span><?php endif; ?></div>
            <div class="text-xs text-slate-500">@<?= e($a['username']) ?>
              <?php if (!empty($a['must_change_password'])): ?><span class="ml-1 rounded-full px-2 py-0.5 bg-amber-100 text-amber-900">Perlu tukar kata laluan</span><?php endif; ?></div>
          </div>
        </div>
      </td>
      <td class="px-4 py-3 text-slate-600">
        <?= $a['email'] !== '' && $a['email'] !== null ? '<a class="hover:underline" href="mailto:' . e($a['email']) . '">' . e($a['email']) . '</a>' : '<span class="text-slate-300">—</span>' ?>
        <?php if ((string)$a['phone'] !== ''): ?><div class="text-xs"><a class="hover:underline" href="tel:<?= e(preg_replace('/[^0-9+]/', '', $a['phone'])) ?>"><?= e($a['phone']) ?></a></div><?php endif; ?>
      </td>
      <td class="px-4 py-3"><span class="text-xs font-semibold rounded-full px-2.5 py-0.5 <?= $warna[$a['role']] ?? 'bg-slate-200' ?>"><?= e($roles[$a['role']] ?? $a['role']) ?></span></td>
      <td class="px-4 py-3 whitespace-nowrap"><?= $a['last_login'] ? e($tarikh($a['last_login'], 'd/m/Y H:i')) : '<span class="text-slate-400">Belum pernah</span>' ?></td>
      <td class="px-4 py-3 whitespace-nowrap hidden md:table-cell text-slate-500"><?= e($tarikh($a['created_at'])) ?></td>
      <td class="px-4 py-3">
        <?php if (!$urus): ?>
          <div class="text-right text-xs text-slate-400" title="Akaun Superadmin hanya boleh diubah oleh Superadmin.">🔒 Superadmin sahaja</div>
        <?php else: ?>
        <div class="flex justify-end gap-1.5">
          <button type="button" class="btn !px-3 !py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800" data-edit="<?= e(json_encode($data)) ?>">Edit</button>
          <form method="post" action="<?= $aksi ?>" data-confirm="Reset kata laluan <?= e($a['username']) ?>? Kata laluan semasa akan dibatalkan serta-merta." data-confirm-ok="Reset"><?= csrf_field() ?>
            <input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <button class="btn !px-3 !py-1.5 bg-amber-100 hover:bg-amber-200 text-amber-900" title="Jana kata laluan sementara">Reset</button></form>
          <?php if (!$saya): ?>
            <form method="post" action="<?= $aksi ?>" data-confirm="Padam admin <?= e($a['username']) ?>? Tindakan ini tidak boleh dibatalkan." data-confirm-ok="Padam"><?= csrf_field() ?>
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <button class="btn !px-3 !py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700">Padam</button></form>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$senarai): ?>
    <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">Tiada akaun sepadan<?= $q !== '' ? ' dengan "' . e($q) . '"' : '' ?>.</td></tr>
  <?php endif; ?>
  </tbody>
</table>
</div>
<?= admin_pager($total, $page, $per, $keep) ?>

<!-- Modal tambah -->
<dialog id="dlgTambah" class="w-full max-w-lg rounded-xl p-0 shadow-xl backdrop:bg-black/50">
  <form method="post" action="<?= $aksi ?>" class="p-5 space-y-3"><?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="flex items-center justify-between"><h2 class="font-bold text-lg">Tambah admin / staf</h2>
      <button type="button" data-tutup class="text-2xl leading-none text-slate-400 hover:text-slate-700" aria-label="Tutup">×</button></div>
    <div class="grid sm:grid-cols-2 gap-3">
      <div><label class="lbl">Username</label><input name="username" class="inp" required maxlength="50" pattern="[A-Za-z0-9_.\-]{3,50}" placeholder="cth. aisyah" autocomplete="off"></div>
      <div><label class="lbl">Peranan</label>
        <select name="role" class="inp"><?php foreach (array_reverse($boleh_beri, true) as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
      <div class="sm:col-span-2"><label class="lbl">Nama penuh</label><input name="name" class="inp" maxlength="100"></div>
      <div><label class="lbl">E-mel</label><input name="email" type="email" class="inp" maxlength="190"></div>
      <div><label class="lbl">No. telefon</label><input name="phone" type="tel" class="inp" maxlength="30"></div>
      <div class="sm:col-span-2"><label class="lbl">Kata laluan permulaan (min 10)</label>
        <div class="flex gap-2"><div class="flex-1"><?= pw_input('password', 'Kata laluan permulaan') ?></div>
          <button type="button" id="janaPw" class="btn bg-slate-100 hover:bg-slate-200 text-slate-800 shrink-0">Jana</button></div>
        <p class="text-xs text-slate-500 mt-1">Serahkan kepada pengguna. Mereka boleh menukarnya sendiri selepas log masuk.</p></div>
    </div>
    <p class="text-xs text-slate-500" data-huraian></p>
    <div class="flex justify-end gap-2 pt-2 border-t">
      <button type="button" data-tutup class="btn bg-slate-200 text-slate-800">Batal</button>
      <button class="btn bg-brand text-white">Tambah</button>
    </div>
  </form>
</dialog>

<!-- Modal edit (diisi oleh JS daripada data-edit baris yang diklik) -->
<dialog id="dlgEdit" class="w-full max-w-lg rounded-xl p-0 shadow-xl backdrop:bg-black/50">
  <form method="post" action="<?= $aksi ?>" class="p-5 space-y-3"><?= csrf_field() ?>
    <input type="hidden" name="action" value="update"><input type="hidden" name="id" value="">
    <div class="flex items-start justify-between gap-3"><div>
        <h2 class="font-bold text-lg">Edit <span data-isi="label"></span></h2>
        <p class="text-xs text-slate-500" data-isi="meta"></p></div>
      <button type="button" data-tutup class="text-2xl leading-none text-slate-400 hover:text-slate-700" aria-label="Tutup">×</button></div>
    <div class="grid sm:grid-cols-2 gap-3">
      <div class="sm:col-span-2"><label class="lbl">Nama penuh</label><input name="name" class="inp" maxlength="100"></div>
      <div><label class="lbl">E-mel</label><input name="email" type="email" class="inp" maxlength="190"></div>
      <div><label class="lbl">No. telefon</label><input name="phone" type="tel" class="inp" maxlength="30"></div>
      <div class="sm:col-span-2"><label class="lbl">Peranan</label>
        <select name="role" class="inp"><?php foreach ($boleh_beri as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
    </div>
    <p class="text-xs text-slate-500" data-huraian></p>
    <p class="hidden text-xs rounded-lg bg-amber-50 text-amber-900 p-2" data-amaran-diri>Ini akaun anda sendiri — menurunkan peranan akan mengehadkan akses anda serta-merta.</p>
    <div class="flex justify-end gap-2 pt-2 border-t">
      <button type="button" data-tutup class="btn bg-slate-200 text-slate-800">Batal</button>
      <button class="btn bg-brand text-white" data-simpan>Simpan</button>
    </div>
  </form>
</dialog>

<script>
(function () {
  var huraian = <?= json_encode($huraian, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      lama    = <?= json_encode($lama, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      dTambah = document.getElementById('dlgTambah'),
      dEdit   = document.getElementById('dlgEdit'),
      asal    = '';

  function buka(d, fokus) {
    d.showModal();
    var f = fokus || d.querySelector('input:not([type=hidden]), select');
    if (f) f.focus();
  }
  function isi(form, v) {
    ['username', 'name', 'email', 'phone', 'role'].forEach(function (k) {
      var el = form.elements[k];
      if (el && v[k] !== undefined && v[k] !== null) el.value = v[k];
    });
    segarPeranan(form);
  }
  // Huraian peranan di bawah select, dikemas kini ketika ditukar.
  function segarPeranan(form) {
    var p = form.querySelector('[data-huraian]');
    if (p) p.textContent = huraian[form.elements.role.value] || '';
  }
  // Butang Simpan hanya aktif jika ada perubahan.
  function cap(form) { return ['name', 'email', 'phone', 'role'].map(function (k) { return form.elements[k].value; }).join('\u0001'); }
  function segarSimpan() {
    var f = dEdit.querySelector('form'), b = f.querySelector('[data-simpan]'), ubah = cap(f) !== asal;
    b.disabled = !ubah; b.classList.toggle('opacity-40', !ubah);
  }

  function bukaEdit(a, ganti) {
    var f = dEdit.querySelector('form');
    f.reset();
    f.elements.id.value = a.id;
    isi(f, a);
    asal = cap(f);
    if (ganti) isi(f, ganti);          // input lama selepas ralat — kekalkan "asal" daripada DB
    dEdit.querySelector('[data-isi=label]').textContent = a.name || a.username;
    dEdit.querySelector('[data-isi=meta]').textContent = a.meta;
    dEdit.querySelector('[data-amaran-diri]').classList.toggle('hidden', !a.saya);
    segarSimpan();
    buka(dEdit, f.elements.name);
  }

  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-edit]');
    if (b) { bukaEdit(JSON.parse(b.dataset.edit)); return; }
    b = ev.target.closest('[data-buka]');
    if (b) { buka(document.getElementById(b.dataset.buka)); return; }
    b = ev.target.closest('[data-tutup]');
    if (b) b.closest('dialog').close();
  });
  // Klik latar gelap menutup modal.
  [dTambah, dEdit].forEach(function (d) {
    d.addEventListener('click', function (ev) { if (ev.target === d) d.close(); });
    var f = d.querySelector('form');
    f.elements.role.addEventListener('change', function () { segarPeranan(f); });
  });
  dEdit.querySelector('form').addEventListener('input', segarSimpan);
  dEdit.querySelector('form').addEventListener('change', segarSimpan);
  segarPeranan(dTambah.querySelector('form'));

  // Jana kata laluan rawak 14 aksara (tanpa aksara yang mudah tertukar: 0 O 1 l I).
  document.getElementById('janaPw').addEventListener('click', function () {
    var abjad = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789', r = new Uint32Array(14), s = '';
    crypto.getRandomValues(r);
    for (var i = 0; i < r.length; i++) s += abjad[r[i] % abjad.length];
    var inp = dTambah.querySelector('input[name=password]'), t = inp.parentNode.querySelector('.pw-toggle');
    inp.value = s; inp.type = 'text';
    if (t) t.textContent = 'Sembunyi';
    inp.select();
  });

  // Elak hantar dua kali.
  [dTambah, dEdit].forEach(function (d) {
    d.querySelector('form').addEventListener('submit', function (ev) {
      var b = ev.target.querySelector('button:not([type=button])');
      setTimeout(function () { b.disabled = true; b.textContent = 'Menyimpan…'; }, 0);
    });
  });

  // Buka semula modal selepas ralat pengesahan, berisi input terdahulu.
  if (lama && lama.action === 'create') {
    isi(dTambah.querySelector('form'), lama);
    buka(dTambah, dTambah.querySelector('input[name=password]'));
  } else if (lama && lama.action === 'update') {
    var btn = Array.prototype.find.call(document.querySelectorAll('[data-edit]'), function (b) { return JSON.parse(b.dataset.edit).id === lama.id; });
    if (btn) bukaEdit(JSON.parse(btn.dataset.edit), lama);
  }
})();
</script>
<?php admin_footer();
