<?php
/** Leader & Agent: daftar penjual, link jualan, PIN dan bayaran komisen. Pemilik sahaja. */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
$admin = require_admin();
if (!admin_is_owner($admin)) { flash('error', 'Halaman Leader & Agent hanya untuk Pemilik.'); redirect('admin/index.php'); }
seller_schema();

$id = (int)($_GET['id'] ?? 0);
$s  = $id ? seller_find($id) : null;
if ($id && !$s) { flash('error', 'Penjual tidak dijumpai.'); redirect('admin/sellers.php'); }

if (is_post()) {
    csrf_check();
    $act = (string)($_POST['action'] ?? '');
    $ke  = 'admin/sellers.php' . ($s ? '?id=' . $id : '');
    try {
        if ($act === 'save') {
            $nama = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
            $tel  = norm_phone((string)($_POST['phone'] ?? ''));
            $type = (string)($_POST['type'] ?? '');
            if (mb_strlen($nama) < 2)                  throw new RuntimeException('Sila isi nama.');
            if (!preg_match('/^60\d{8,11}$/', $tel))   throw new RuntimeException('No. telefon tidak sah.');
            if (!isset(seller_types()[$type]))         throw new RuntimeException('Sila pilih Leader atau Agent.');
            $st = db()->prepare('SELECT 1 FROM sellers WHERE phone = ? AND id <> ?'); $st->execute([$tel, $id]);
            if ($st->fetchColumn()) throw new RuntimeException('No. telefon ini sudah didaftarkan.');
            if ($s) {
                db()->prepare('UPDATE sellers SET name = ?, phone = ?, type = ? WHERE id = ?')->execute([$nama, $tel, $type, $id]);
                $ubah = [];
                foreach (['name' => [$nama, 'nama'], 'phone' => [$tel, 'telefon'], 'type' => [$type, 'jenis']] as $k => [$v, $l]) {
                    if ($s[$k] !== $v) $ubah[] = $l . ' "' . $s[$k] . '" → "' . $v . '"';
                }
                if ($ubah) audit_log('seller.update', $s['code'] . ': ' . implode('; ', $ubah) . '.', 'seller', $id);
                flash('success', 'Disimpan.');
            } else {
                $asal = trim((string)($_POST['code'] ?? ''));
                $kod  = seller_code_clean($asal !== '' ? $asal : (string)preg_split('/\s+/', $nama)[0]);
                if (strlen($kod) < 2) throw new RuntimeException('Sila isi kod link (sekurang-kurangnya 2 huruf atau nombor).');
                $st = db()->prepare('SELECT 1 FROM sellers WHERE code = ?');
                $st->execute([$kod]);
                if ($st->fetchColumn()) {
                    if ($asal !== '') throw new RuntimeException('Kod ' . $kod . ' sudah digunakan.');
                    $asas = substr($kod, 0, 16);
                    for ($i = 2; ; $i++) { $kod = $asas . $i; $st->execute([$kod]); if (!$st->fetchColumn()) break; }
                }
                $pin = seller_pin_new();
                db()->prepare('INSERT INTO sellers (code, name, phone, type, pin_hash) VALUES (?,?,?,?,?)')
                    ->execute([$kod, $nama, $tel, $type, password_hash($pin, PASSWORD_DEFAULT)]);
                $id = (int)db()->lastInsertId();
                audit_log('seller.create', 'Daftar ' . seller_type_label($type) . ' ' . $nama . ' (' . $kod . ').', 'seller', $id);
                $_SESSION['seller_pin'] = [$id, $pin];
                flash('success', $nama . ' didaftarkan.');
                $ke = 'admin/sellers.php?id=' . $id;
            }
        } elseif ($act === 'pin' && $s) {
            $pin = seller_pin_new();
            db()->prepare('UPDATE sellers SET pin_hash = ? WHERE id = ?')->execute([password_hash($pin, PASSWORD_DEFAULT), $id]);
            db()->prepare('DELETE FROM seller_logins WHERE phone_hash = ?')->execute([hash('sha256', $s['phone'])]);
            audit_log('seller.pin', $s['code'] . ': PIN baharu dikeluarkan.', 'seller', $id);
            $_SESSION['seller_pin'] = [$id, $pin];
        } elseif ($act === 'toggle' && $s) {
            $on = (int)$s['active'] ? 0 : 1;
            db()->prepare('UPDATE sellers SET active = ? WHERE id = ?')->execute([$on, $id]);
            audit_log('seller.' . ($on ? 'enable' : 'disable'), $s['code'] . ($on ? ': dibuka semula.' : ': ditutup.'), 'seller', $id);
            flash('success', $on ? 'Link dan akaun dibuka semula.' : 'Link dan akaun ditutup. Komisen sedia ada masih boleh dibayar.');
        } elseif ($act === 'pay' && $s) {
            $ref = trim((string)($_POST['reference'] ?? ''));
            $jum = seller_pay($id, (float)($_POST['amount'] ?? 0), $ref, (int)$admin['id']);
            audit_log('seller.pay', $s['code'] . ': komisen ' . money($jum) . ' direkod sebagai dibayar' . ($ref !== '' ? ', rujukan ' . mb_substr($ref, 0, 80) : '') . '.', 'seller', $id);
            flash('success', 'Bayaran komisen ' . money($jum) . ' direkod.');
        } else {
            flash('error', 'Tindakan tidak dikenali.');
        }
    } catch (RuntimeException $ex) {
        if ($ex instanceof PDOException) { error_log('sellers: ' . $ex->getMessage()); flash('error', 'Tidak dapat disimpan. Sila cuba lagi.'); }
        else flash('error', $ex->getMessage());
        if (!$s && $act === 'save') $_SESSION['seller_old'] = array_intersect_key(array_filter($_POST, 'is_string'), ['name' => 1, 'phone' => 1, 'type' => 1, 'code' => 1]);
    }
    redirect($ke);
}

$borang = function (array $v, bool $baru): void { ?>
  <form method="post" class="space-y-3"><?= csrf_field() ?><input type="hidden" name="action" value="save">
    <div><label class="lbl" for="fName">Nama</label><input id="fName" name="name" class="inp" required maxlength="120" value="<?= e($v['name'] ?? '') ?>"></div>
    <div><label class="lbl" for="fPhone">No. telefon</label><input id="fPhone" name="phone" class="inp" required maxlength="20" inputmode="tel" value="<?= e($v['phone'] ?? '') ?>"></div>
    <div><label class="lbl" for="fType">Jenis</label><select id="fType" name="type" class="inp">
      <?php foreach (seller_types() as $k => [$l]): ?><option value="<?= e($k) ?>" <?= ($v['type'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <?php if ($baru): ?><div><label class="lbl" for="fCode">Kod link (pilihan)</label><input id="fCode" name="code" class="inp font-mono uppercase" maxlength="20" placeholder="Kosongkan untuk guna nama" value="<?= e($v['code'] ?? '') ?>"></div><?php endif; ?>
    <button class="btn bg-brand text-white"><?= $baru ? 'Daftar' : 'Simpan' ?></button>
  </form>
<?php };

if ($s):
    $t = seller_total($id); $boleh = round((float)$t['boleh'], 2);
    $pin = ($_SESSION['seller_pin'][0] ?? 0) === $id ? $_SESSION['seller_pin'][1] : ''; unset($_SESSION['seller_pin']);
    $link = seller_link($s);
    header('Cache-Control: no-store');
    admin_header($s['name'] . ' (' . seller_type_label($s['type']) . ')', 'sellers.php'); ?>
<p class="mb-4"><a class="text-brand-leaf underline text-sm" href="<?= e(url('admin/sellers.php')) ?>">← Semua leader &amp; agent</a></p>
<?php if ($pin !== ''): $msg = "Salam {$s['name']}. Link jualan anda: {$link}\n\nSemak jualan dan komisen: " . url('penjual.php') . "\nNo. telefon: {$s['phone']}\nPIN: {$pin}\n\nJangan kongsi PIN ini."; ?>
  <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-4 flex flex-wrap items-center gap-4">
    <p>PIN <?= e($s['name']) ?>: <b class="font-mono text-xl" id="pinBaru"><?= e($pin) ?></b><span class="block text-xs text-slate-600">Dipaparkan sekali sahaja.</span></p>
    <a class="btn bg-green-700 text-white" target="_blank" rel="noopener" href="<?= e(wa_link($s['phone'], $msg)) ?>">Hantar link dan PIN melalui WhatsApp</a>
  </div>
<?php endif; ?>
<div class="grid lg:grid-cols-3 gap-4">
  <section class="lg:col-span-2 space-y-4">
    <div class="bg-white rounded-xl border p-4">
      <p class="text-sm text-slate-500">Link jualan<?= (int)$s['active'] ? '' : ' (DITUTUP)' ?></p>
      <p class="font-mono break-all select-all"><?= e($link) ?></p>
      <dl class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-4 text-sm">
        <?php foreach (['Botol terjual' => (int)$t['units'], 'Menunggu parcel sampai' => money($t['menunggu']), 'Boleh dibayar' => money($boleh), 'Sudah dibayar' => money($t['dibayar'])] as $l => $v): ?>
          <div><dt class="text-slate-500"><?= e($l) ?></dt><dd class="text-lg font-bold"><?= e($v) ?></dd></div><?php endforeach; ?>
      </dl>
    </div>
    <div class="bg-white rounded-xl border overflow-x-auto"><table class="w-full text-sm">
      <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Pesanan</th><th class="px-3 py-2">Pelanggan</th><th class="px-3 py-2 text-right">Botol</th><th class="px-3 py-2 text-right">Komisen</th><th class="px-3 py-2">Status komisen</th></tr></thead><tbody>
      <?php foreach ($sales = seller_sales($id) as $r): ?><tr class="border-t"><td class="px-3 py-2 font-mono"><a class="text-brand-leaf" href="<?= e(url('admin/order.php?id=' . (int)$r['order_id'])) ?>"><?= e($r['order_no']) ?></a></td>
        <td class="px-3 py-2"><?= e($r['customer_name']) ?></td><td class="px-3 py-2 text-right"><?= (int)$r['units'] ?></td><td class="px-3 py-2 text-right"><?= e(money($r['amount'])) ?></td><td class="px-3 py-2"><?= e(seller_sale_state($r)) ?></td></tr><?php endforeach; ?>
      <?php if (!$sales): ?><tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">Belum ada jualan melalui link ini.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($pays = seller_payouts($id)): ?><div class="bg-white rounded-xl border p-4 text-sm"><h2 class="font-semibold mb-2">Bayaran direkod</h2>
      <?php foreach ($pays as $b): ?><p class="border-t py-1.5 flex gap-4"><span><?= e(date('d/m/Y H:i', strtotime($b['created_at']))) ?></span><b><?= e(money($b['amount'])) ?></b><span class="text-slate-500"><?= e($b['reference']) ?></span></p><?php endforeach; ?></div><?php endif; ?>
  </section>
  <aside class="space-y-4">
    <div class="bg-white rounded-xl border p-4"><h2 class="font-semibold mb-2">Bayar komisen</h2>
      <?php if ($boleh > 0): ?><form method="post" class="space-y-2" data-confirm="Sahkan <?= e(money($boleh)) ?> sudah ditransfer kepada <?= e($s['name']) ?>?" data-confirm-ok="Ya, sudah transfer"><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="amount" value="<?= e(number_format($boleh, 2, '.', '')) ?>">
        <p class="text-sm">Transfer <b><?= e(money($boleh)) ?></b> melalui bank dahulu, kemudian rekod di sini.</p>
        <input name="reference" class="inp" maxlength="80" placeholder="Rujukan transfer (pilihan)" aria-label="Rujukan transfer">
        <button class="btn bg-emerald-600 text-white w-full justify-center">Dah bayar <?= e(money($boleh)) ?></button></form>
      <?php else: ?><p class="text-sm text-slate-500"><?= $boleh < 0 ? 'Tolakan ' . e(money(-$boleh)) . ' daripada pesanan yang dibatalkan akan ditolak daripada komisen seterusnya.' : 'Tiada komisen untuk dibayar sekarang.' ?></p><?php endif; ?></div>
    <div class="bg-white rounded-xl border p-4"><h2 class="font-semibold mb-2">Maklumat</h2><?php $borang($s, false); ?></div>
    <div class="bg-white rounded-xl border p-4 flex flex-wrap gap-2">
      <form method="post" data-confirm="Keluarkan PIN baharu? PIN lama tidak boleh digunakan lagi." data-confirm-ok="PIN baharu"><?= csrf_field() ?><input type="hidden" name="action" value="pin"><button class="btn bg-slate-100">PIN baharu</button></form>
      <form method="post" data-confirm="<?= (int)$s['active'] ? 'Tutup link dan akaun penjual ini?' : 'Buka semula link dan akaun penjual ini?' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><button class="btn <?= (int)$s['active'] ? 'bg-rose-100 text-rose-800' : 'bg-slate-100' ?>"><?= (int)$s['active'] ? 'Tutup link' : 'Buka semula' ?></button></form>
    </div>
  </aside>
</div>
<?php admin_footer(); exit; endif;

$old  = (array)($_SESSION['seller_old'] ?? []); unset($_SESSION['seller_old']);
$list = db()->query('SELECT * FROM sellers ORDER BY active DESC, type, name')->fetchAll();
$tot  = seller_totals();
$prod = db()->query('SELECT * FROM products WHERE active = 1 ORDER BY sort, id')->fetchAll();
admin_header('Leader & Agent', 'sellers.php'); ?>
<div class="grid lg:grid-cols-3 gap-4">
  <section class="lg:col-span-2 space-y-4">
    <div class="bg-white rounded-xl border overflow-x-auto"><table class="w-full text-sm">
      <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Nama</th><th class="px-3 py-2">Jenis</th><th class="px-3 py-2">Kod</th><th class="px-3 py-2 text-right">Botol</th><th class="px-3 py-2 text-right">Menunggu</th><th class="px-3 py-2 text-right">Boleh dibayar</th></tr></thead><tbody>
      <?php foreach ($list as $r): $t = $tot[(int)$r['id']] ?? []; ?><tr class="border-t<?= (int)$r['active'] ? '' : ' text-slate-400' ?>">
        <td class="px-3 py-2"><a class="text-brand-leaf font-semibold" href="<?= e(url('admin/sellers.php?id=' . (int)$r['id'])) ?>"><?= e($r['name']) ?></a><?= (int)$r['active'] ? '' : ' (ditutup)' ?></td>
        <td class="px-3 py-2"><?= e(seller_type_label($r['type'])) ?></td><td class="px-3 py-2 font-mono"><?= e($r['code']) ?></td>
        <td class="px-3 py-2 text-right"><?= (int)($t['units'] ?? 0) ?></td><td class="px-3 py-2 text-right"><?= e(money($t['menunggu'] ?? 0)) ?></td><td class="px-3 py-2 text-right font-semibold"><?= e(money($t['boleh'] ?? 0)) ?></td></tr><?php endforeach; ?>
      <?php if (!$list): ?><tr><td colspan="6" class="px-3 py-6 text-center text-slate-500">Belum ada leader atau agent. Daftar yang pertama di borang.</td></tr><?php endif; ?>
    </tbody></table></div>
    <div class="bg-white rounded-xl border p-4 text-sm"><h2 class="font-semibold mb-2">Komisen sebotol</h2>
      <?php foreach ($prod as $p): ?><p class="border-t py-2 flex flex-wrap gap-x-4 gap-y-1"><b><?= e($p['name'] . ' ' . $p['size']) ?></b><span>Customer <?= e(money($p['price'])) ?></span>
        <?php foreach (seller_types() as $k => [$l, $c]): ?><span><?= e($l) ?>: <?= $p[$c] === null ? '<span class="text-rose-700">harga belum diisi</span>' : e(money(seller_unit_commission($p, $k))) ?></span><?php endforeach; ?>
        <a class="text-brand-leaf underline" href="<?= e(url('admin/product-edit.php?id=' . (int)$p['id'])) ?>">Tukar harga</a></p><?php endforeach; ?></div>
  </section>
  <aside><div class="bg-white rounded-xl border p-4"><h2 class="font-semibold mb-2">Daftar leader / agent</h2><?php $borang($old, true); ?></div></aside>
</div>
<?php admin_footer();
