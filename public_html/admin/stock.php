<?php
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
$admin = require_admin();
$products = db()->query('SELECT id, name, size, sku, stock, low_stock, active FROM products ORDER BY active DESC, sort, id')->fetchAll();
$byId = array_column($products, null, 'id');
$pid = (int)($_GET['product_id'] ?? 0);

if (is_post()) {
    csrf_check();
    $productId = (int)($_POST['product_id'] ?? 0);
    $pn = isset($byId[$productId]) ? $byId[$productId]['name'] : '#' . $productId;
    $pdo = db();

    // Paras peringatan stok rendah (medan yang sama dengan "Amaran stok rendah" di halaman produk).
    if (($_POST['action'] ?? '') === 'threshold') {
        if (!isset($byId[$productId])) { flash('error', 'Produk tidak dijumpai.'); redirect('admin/stock.php'); }
        $lama = (int)$byId[$productId]['low_stock'];
        $min  = max(0, min(100000, (int)($_POST['low_stock'] ?? 0)));
        if ($min !== $lama) {
            $pdo->prepare('UPDATE products SET low_stock = ? WHERE id = ?')->execute([$min, $productId]);
            audit_log('stock.threshold', $pn . ': peringatan stok rendah ' . $lama . ' → ' . $min . ' unit.', 'product', $productId);
            stock_alert_check($productId, false);
        }
        flash('success', 'Peringatan ditetapkan: bila tinggal ' . $min . ' unit atau kurang.');
        redirect('admin/stock.php?product_id=' . $productId);
    }

    $type = (string)($_POST['type'] ?? '');
    $qty  = (int)($_POST['qty'] ?? 0);
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255);
    try {
        if (!in_array($type, ['in', 'out', 'adjust'], true)) throw new RuntimeException('Jenis pergerakan tidak sah.');
        if ($type !== 'adjust' && $qty <= 0) throw new RuntimeException('Kuantiti mesti lebih daripada 0.');
        if ($type === 'adjust' && $qty < 0)  throw new RuntimeException('Baki sebenar tidak boleh negatif.');
        $pdo->beginTransaction();
        if ($type === 'adjust') { // qty = baki sebenar selepas kiraan fizikal
            $st = $pdo->prepare('SELECT stock FROM products WHERE id = ? FOR UPDATE'); $st->execute([$productId]);
            $cur = $st->fetchColumn();
            if ($cur === false) throw new RuntimeException('Produk tidak dijumpai.');
            $delta = $qty - (int)$cur;
        } else {
            $delta = $type === 'in' ? $qty : -$qty;
        }
        // Batch, tarikh luput, kos dan pembekal tidak lagi diminta (pilihan pemilik, 2026-11-30);
        // lajur itu kekal dalam stock_movements untuk rekod lama.
        stock_move($productId, $delta, $type, ['note' => $note !== '' ? $note : null, 'admin_id' => (int)$admin['id']]);
        $pdo->commit();
        audit_log('stock.' . $type, $pn . ': ' . ['in' => 'stok masuk', 'out' => 'stok keluar', 'adjust' => 'pelarasan kiraan fizikal'][$type]
            . ' ' . ($delta >= 0 ? '+' : '') . $delta . ($type === 'adjust' ? ' (baki sebenar ' . $qty . ')' : '')
            . ($note !== '' ? ' — ' . mb_substr($note, 0, 120) : '') . '.', 'product', $productId);
        stock_alert_check($productId);
        flash('success', 'Stok dikemas kini (' . ($delta >= 0 ? '+' : '') . $delta . ').');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', $ex->getMessage());
    }
    redirect('admin/stock.php?product_id=' . $productId);
}

$args = []; $w = '';
if ($pid) { $w = 'WHERE m.product_id = ?'; $args[] = $pid; }
$per = admin_per_page(50);
$st = db()->prepare("SELECT COUNT(*) FROM stock_movements m $w"); $st->execute($args); $total = (int)$st->fetchColumn();
$page = min(max(1, (int)($_GET['page'] ?? 1)), max(1, (int)ceil($total / $per)));
$keep = array_filter(['product_id' => $pid ?: '', 'per' => $per === 50 ? '' : $per], fn($v) => $v !== '');
$st = db()->prepare("SELECT m.*, p.name, p.sku, a.username, o.order_no FROM stock_movements m JOIN products p ON p.id = m.product_id
    LEFT JOIN admins a ON a.id = m.admin_id LEFT JOIN orders o ON o.id = m.order_id $w ORDER BY m.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args); $moves = $st->fetchAll();
$types = ['in' => ['Masuk', 'text-emerald-700'], 'out' => ['Keluar', 'text-rose-700'], 'adjust' => ['Pelarasan', 'text-slate-700'], 'sale' => ['Jualan', 'text-sky-700'], 'return' => ['Pulangan', 'text-amber-700']];
$aktif  = array_filter($products, fn($p) => (int)$p['active'] === 1);
$pilih  = $pid ?: (int)(reset($aktif)['id'] ?? ($products[0]['id'] ?? 0));
$notify = trim((string)setting('notify_email'));
admin_header('Stok', 'stock.php');
?>
<div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4 mb-3">
  <?php foreach ($aktif as $p):
    $s = (int)$p['stock']; $min = (int)$p['low_stock'];
    [$tag, $tagCls, $numCls] = $s <= 0 ? ['Habis', 'bg-rose-100 text-rose-800', 'text-rose-700']
        : ($s <= $min ? ['Stok rendah', 'bg-amber-100 text-amber-900', 'text-amber-700'] : ['Cukup', 'bg-emerald-100 text-emerald-800', 'text-slate-900']); ?>
  <section class="bg-white rounded-xl border p-4">
    <div class="flex items-start justify-between gap-2">
      <h2 class="font-semibold leading-snug"><?= e(trim($p['name'] . ' ' . $p['size'])) ?></h2>
      <span class="shrink-0 text-xs font-semibold rounded-full px-2.5 py-1 <?= $tagCls ?>"><?= $tag ?></span>
    </div>
    <p class="mt-1"><b class="text-4xl font-bold tabular-nums <?= $numCls ?>"><?= $s ?></b> <span class="text-sm text-slate-500">unit dalam stok</span></p>
    <form method="post" class="mt-3 flex items-end gap-2"><?= csrf_field() ?>
      <input type="hidden" name="action" value="threshold"><input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
      <label class="flex-1"><span class="lbl">Ingatkan bila tinggal (unit)</span><input name="low_stock" type="number" min="0" class="inp" value="<?= $min ?>"></label>
      <button class="btn bg-slate-100 shrink-0">Simpan</button>
    </form>
  </section>
  <?php endforeach; ?>
  <?php if (!$aktif): ?><p class="text-sm text-slate-500">Tiada produk aktif.</p><?php endif; ?>
</div>
<p class="text-xs mb-5 <?= $notify !== '' ? 'text-slate-500' : 'text-amber-800' ?>">
  <?php if ($notify !== ''): ?>Peringatan e-mel dihantar ke <b><?= e($notify) ?></b> sekali bila stok jatuh ke paras ini, dan sekali lagi bila habis.
  <?php else: ?>E-mel notifikasi belum diisi di <a class="underline font-semibold" href="<?= e(url('admin/settings.php')) ?>">Tetapan</a> — peringatan hanya dipapar di sini dan di papan pemuka.<?php endif; ?>
</p>

<div class="grid lg:grid-cols-3 gap-4">
  <form method="post" class="bg-white rounded-xl border p-4 space-y-3 self-start">
    <?= csrf_field() ?>
    <h2 class="font-semibold">Tambah atau betulkan stok</h2>
    <?php if (count($products) > 1): ?>
    <div><label class="lbl">Produk</label><select name="product_id" class="inp" required><?php foreach ($products as $p): ?>
      <option value="<?= (int)$p['id'] ?>" <?= $pilih === (int)$p['id'] ? 'selected' : '' ?>><?= e(trim($p['name'] . ' ' . $p['size'])) ?> (baki <?= (int)$p['stock'] ?>)<?= (int)$p['active'] ? '' : ' — tidak aktif' ?></option><?php endforeach; ?></select></div>
    <?php else: ?><input type="hidden" name="product_id" value="<?= $pilih ?>"><?php endif; ?>
    <div><label class="lbl">Jenis</label><select name="type" id="mtype" class="inp">
      <option value="in">Tambah stok (stok masuk)</option><option value="out">Tolak stok (rosak / sampel)</option><option value="adjust">Betulkan baki (kiraan fizikal)</option></select></div>
    <div><label class="lbl" id="qlabel">Kuantiti</label><input name="qty" type="number" min="0" inputmode="numeric" class="inp" required></div>
    <div><label class="lbl">Catatan <span class="font-normal text-slate-400">(pilihan)</span></label><input name="note" class="inp" maxlength="255" placeholder="cth. Terima 50 botol dari kilang"></div>
    <button class="btn bg-brand text-white">Simpan</button>
    <p class="text-xs text-slate-500">Jualan ditolak automatik bila pesanan ditanda Dibayar, dan dipulangkan bila pesanan dibatalkan.</p>
  </form>

  <section class="lg:col-span-2 bg-white rounded-xl border overflow-x-auto">
    <div class="flex items-center justify-between p-4 pb-2"><h2 class="font-semibold">Sejarah pergerakan</h2>
      <form><select name="product_id" class="inp !w-auto text-sm" onchange="this.form.submit()"><option value="0">Semua produk</option>
        <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $pid === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></form></div>
    <table class="w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase text-slate-500"><tr><th class="px-3 py-2">Tarikh</th><th class="px-3 py-2">Produk</th><th class="px-3 py-2">Jenis</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2 text-right">Baki</th><th class="px-3 py-2">Butiran</th></tr></thead><tbody>
    <?php foreach ($moves as $m): ?><tr class="border-t align-top">
      <td class="px-3 py-2 whitespace-nowrap text-slate-500"><?= e(date('d/m/y H:i', strtotime($m['created_at']))) ?></td>
      <td class="px-3 py-2"><?= e($m['name']) ?></td>
      <td class="px-3 py-2 font-semibold <?= $types[$m['type']][1] ?>"><?= e($types[$m['type']][0]) ?></td>
      <td class="px-3 py-2 text-right font-mono"><?= ((int)$m['qty'] > 0 ? '+' : '') . (int)$m['qty'] ?></td>
      <td class="px-3 py-2 text-right font-mono"><?= (int)$m['balance_after'] ?></td>
      <td class="px-3 py-2 text-xs text-slate-600"><?= e(implode(' · ', array_filter([
          $m['batch_no'] ? 'Batch ' . $m['batch_no'] : '', $m['expiry_date'] ? 'Luput ' . date('d/m/Y', strtotime($m['expiry_date'])) : '',
          $m['unit_cost'] !== null ? 'Kos ' . money($m['unit_cost']) : '', $m['supplier'], $m['order_no'], $m['note'], $m['username'] ? 'oleh ' . $m['username'] : '']))) ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$moves): ?><tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Belum ada pergerakan stok.</td></tr><?php endif; ?>
    </tbody></table>
    <div class="px-4 pb-4"><?= admin_pager($total, $page, $per, $keep) ?></div>
  </section>
</div>
<script>document.getElementById('mtype').addEventListener('change',function(){document.getElementById('qlabel').textContent=this.value==='adjust'?'Baki sebenar (unit)':'Kuantiti';});</script>
<?php admin_footer();
