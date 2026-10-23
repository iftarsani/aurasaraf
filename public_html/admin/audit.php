<?php
/**
 * Log trail — siapa buat apa, bila dan dari IP mana. Superadmin sahaja.
 * Jadual audit_logs hanya ditambah; halaman ini tidak menyediakan padam/sunting.
 */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
require_superadmin();

$cats  = audit_categories();
$q     = trim((string)($_GET['q'] ?? ''));
$who   = trim((string)($_GET['who'] ?? ''));
$cat   = (string)($_GET['cat'] ?? '');
$cat   = isset($cats[$cat]) ? $cat : '';
[$from, $to] = report_range($_GET, 30);
$per   = admin_per_page(50);
$page  = max(1, (int)($_GET['page'] ?? 1));

$where = ['created_at >= ?', 'created_at < (? + INTERVAL 1 DAY)'];
$args  = [$from, $to];
if ($cat !== '') { $where[] = 'action LIKE ?'; $args[] = $cat . '.%'; }
if ($who !== '') { $where[] = 'admin_username = ?'; $args[] = $who; }
if ($q !== '')   { $where[] = '(summary LIKE ? OR entity_id = ? OR ip = ?)'; array_push($args, '%' . $q . '%', $q, $q); }
$sqlWhere = implode(' AND ', $where);

if (($_GET['export'] ?? '') === 'csv') {
    $st = db()->prepare("SELECT created_at, admin_username, action, entity, entity_id, summary, ip, user_agent FROM audit_logs WHERE $sqlWhere ORDER BY id DESC LIMIT 50000");
    $st->execute($args);
    audit_log('backup.export', 'Eksport log trail CSV (' . $from . ' hingga ' . $to . ').', 'audit');
    $sel = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="log-trail-' . $from . '-hingga-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Masa', 'Admin', 'Tindakan', 'Entiti', 'ID', 'Keterangan', 'IP', 'Pelayar']);
    while ($r = $st->fetch(PDO::FETCH_NUM)) fputcsv($out, array_map($sel, $r));
    exit;
}

$st = db()->prepare("SELECT COUNT(*) FROM audit_logs WHERE $sqlWhere");
$st->execute($args);
$total = (int)$st->fetchColumn();
$st = db()->prepare("SELECT * FROM audit_logs WHERE $sqlWhere ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args);
$rows = $st->fetchAll();

$admins = db()->query('SELECT DISTINCT admin_username FROM audit_logs WHERE admin_username <> "" ORDER BY admin_username')->fetchAll(PDO::FETCH_COLUMN);
// Ringkasan 24 jam: log masuk gagal ialah tanda awal cubaan meneka kata laluan.
$gagal24 = (int)db()->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.failed' AND created_at > NOW() - INTERVAL 1 DAY")->fetchColumn();
$aktif24 = (int)db()->query("SELECT COUNT(*) FROM audit_logs WHERE created_at > NOW() - INTERVAL 1 DAY")->fetchColumn();

$warna = ['auth' => 'bg-slate-200 text-slate-700', 'order' => 'bg-emerald-100 text-emerald-800', 'ship' => 'bg-sky-100 text-sky-800',
          'product' => 'bg-violet-100 text-violet-800', 'stock' => 'bg-amber-100 text-amber-900', 'testimonial' => 'bg-pink-100 text-pink-800',
          'setting' => 'bg-orange-100 text-orange-800', 'admin' => 'bg-brand text-white', 'backup' => 'bg-brand-gold/20 text-brand-gold'];
// Pautan ke rekod berkaitan, jika masih wujud.
$link = function (array $r): string {
    $id = (string)$r['entity_id'];
    if ($id === '' || !ctype_digit($id)) return '';
    return match ($r['entity']) {
        'order'   => url('admin/order.php?id=' . $id),
        'product' => url('admin/product-edit.php?id=' . $id),
        default   => '',
    };
};
$keep = array_filter(['q' => $q, 'who' => $who, 'cat' => $cat, 'from' => $from, 'to' => $to, 'per' => $per !== 50 ? $per : null], fn($v) => $v !== '' && $v !== null);
admin_header('Log trail', 'audit.php');
?>
<div class="grid grid-cols-2 lg:grid-cols-3 gap-3 mb-4">
  <div class="bg-white rounded-xl border p-4"><p class="text-xs uppercase tracking-wide text-slate-500">Aktiviti 24 jam</p><p class="text-2xl font-bold mt-1"><?= $aktif24 ?></p></div>
  <a href="?<?= e(http_build_query(['cat' => 'auth', 'q' => 'gagal', 'from' => date('Y-m-d', strtotime('-1 day')), 'to' => date('Y-m-d')])) ?>" class="block bg-white rounded-xl border p-4 hover:border-brand-leaf <?= $gagal24 >= 5 ? 'border-rose-300 bg-rose-50' : '' ?>">
    <p class="text-xs uppercase tracking-wide text-slate-500">Log masuk gagal 24 jam</p><p class="text-2xl font-bold mt-1 <?= $gagal24 >= 5 ? 'text-rose-600' : '' ?>"><?= $gagal24 ?></p></a>
  <div class="bg-white rounded-xl border p-4 col-span-2 lg:col-span-1 text-sm text-slate-600">Setiap tindakan admin direkod: log masuk, pesanan, stok, produk, tetapan, akaun dan backup. Rekod tidak boleh dipadam.</div>
</div>

<form method="get" class="bg-white rounded-xl border p-4 mb-4 grid sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
  <div class="lg:col-span-2"><label class="lbl">Cari</label><input name="q" class="inp" value="<?= e($q) ?>" placeholder="no. pesanan, keterangan, IP…"></div>
  <div><label class="lbl">Kategori</label><select name="cat" class="inp"><option value="">Semua</option>
    <?php foreach ($cats as $k => $v): ?><option value="<?= e($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
  <div><label class="lbl">Admin</label><select name="who" class="inp"><option value="">Semua</option>
    <?php foreach ($admins as $u): ?><option value="<?= e($u) ?>" <?= $who === $u ? 'selected' : '' ?>><?= e($u) ?></option><?php endforeach; ?></select></div>
  <div><label class="lbl">Dari</label><input type="date" name="from" class="inp" value="<?= e($from) ?>"></div>
  <div><label class="lbl">Hingga</label><input type="date" name="to" class="inp" value="<?= e($to) ?>"></div>
  <div class="sm:col-span-2 lg:col-span-6 flex flex-wrap gap-2">
    <button class="btn bg-brand text-white">Tapis</button>
    <a href="<?= e(url('admin/audit.php')) ?>" class="btn bg-slate-100">Set semula</a>
    <a href="?<?= e(http_build_query($keep + ['export' => 'csv'])) ?>" class="btn bg-slate-200 text-slate-800">⬇ Eksport CSV</a>
  </div>
</form>

<section class="bg-white rounded-xl border overflow-x-auto">
  <table class="w-full text-sm">
    <thead class="text-left text-slate-500 bg-slate-50"><tr><th class="px-4 py-2">Masa</th><th class="px-4 py-2">Admin</th><th class="px-4 py-2">Kategori</th><th class="px-4 py-2">Keterangan</th><th class="px-4 py-2">IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $c = strstr($r['action'], '.', true) ?: $r['action']; $l = $link($r); ?>
      <tr class="border-t align-top <?= $r['action'] === 'auth.failed' ? 'bg-rose-50/60' : '' ?>">
        <td class="px-4 py-2 whitespace-nowrap text-slate-600"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?><br><span class="text-xs"><?= e(date('H:i:s', strtotime($r['created_at']))) ?></span></td>
        <td class="px-4 py-2 whitespace-nowrap font-semibold"><?= e($r['admin_username'] ?: '—') ?></td>
        <td class="px-4 py-2 whitespace-nowrap"><span class="inline-block text-xs font-semibold rounded-full px-2 py-0.5 <?= $warna[$c] ?? 'bg-slate-100' ?>"><?= e($cats[$c] ?? $c) ?></span>
          <div class="text-[11px] text-slate-400 font-mono mt-0.5"><?= e($r['action']) ?></div></td>
        <td class="px-4 py-2 min-w-[18rem]"><?= e($r['summary']) ?><?php if ($l): ?> <a href="<?= e($l) ?>" class="text-brand-leaf font-semibold whitespace-nowrap">Buka →</a><?php endif; ?></td>
        <td class="px-4 py-2 whitespace-nowrap font-mono text-xs text-slate-500" title="<?= e($r['user_agent']) ?>"><?= e($r['ip']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="px-4 py-6 text-slate-500">Tiada rekod untuk tapisan ini.</td></tr><?php endif; ?>
    </tbody>
  </table>
</section>
<?= admin_pager($total, $page, $per, $keep) ?>
<?php admin_footer();
