<?php
/**
 * Laporan jualan: ringkasan, carta, pecahan ikut produk/bayaran/negeri, dan eksport CSV.
 * Jualan = pesanan Dibayar/Dihantar/Selesai, dikira pada tarikh bayaran (paid_at).
 */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
require_admin();

[$from, $to] = report_range($_GET);

if (($_GET['export'] ?? '') === 'csv') {
    [$w, $p] = report_where($from, $to);
    $st = db()->prepare("SELECT o.order_no, o.paid_at, o.customer_name, o.phone, o.state, o.payment_method, o.status,
            (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) unit, o.subtotal, o.shipping, o.total, o.courier, o.tracking_no
        FROM orders o WHERE $w ORDER BY o.paid_at");
    $st->execute($p);
    audit_log('backup.export', 'Eksport laporan jualan CSV (' . $from . ' hingga ' . $to . ') — mengandungi data pelanggan.', 'report');
    // Elak formula disuntik melalui nama pelanggan apabila dibuka dalam Excel.
    $sel = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="jualan-' . $from . '-hingga-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel baca UTF-8
    fputcsv($out, ['No. pesanan', 'Tarikh bayar', 'Pelanggan', 'Telefon', 'Negeri', 'Bayaran', 'Status', 'Unit', 'Subjumlah', 'Pos', 'Jumlah', 'Kurier', 'No. tracking']);
    while ($r = $st->fetch()) {
        fputcsv($out, array_map($sel, [$r['order_no'], $r['paid_at'], $r['customer_name'], $r['phone'], $r['state'],
            pay_label($r['payment_method']), status_label($r['status']), (int)$r['unit'], $r['subtotal'], $r['shipping'], $r['total'],
            $r['courier'] !== '' ? courier_label($r['courier']) : '', $r['tracking_no']]));
    }
    exit;
}

$hari = (int)(new DateTime($from))->diff(new DateTime($to))->days + 1;
$by   = $hari > 62 ? 'month' : 'day';
$sum      = report_summary($from, $to);
$series   = report_series($from, $to, $by);
$produk   = report_by_product($from, $to);
$bayaran  = report_by('payment_method', $from, $to);
$negeri   = report_by('state', $from, $to);
$statuses = report_status_counts($from, $to);

// Perbandingan dengan tempoh sama panjang sebelumnya.
$prevTo   = (new DateTime($from))->modify('-1 day')->format('Y-m-d');
$prevFrom = (new DateTime($from))->modify("-$hari days")->format('Y-m-d');
$prev     = report_summary($prevFrom, $prevTo);
$beza = function ($kini, $dulu): string {
    if ((float)$dulu <= 0) return (float)$kini > 0 ? '<span class="text-emerald-700">baharu</span>' : '—';
    $pct = ((float)$kini - (float)$dulu) / (float)$dulu * 100;
    return '<span class="' . ($pct >= 0 ? 'text-emerald-700' : 'text-rose-600') . '">' . ($pct >= 0 ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '% berbanding sebelum</span>';
};

$today = new DateTime('today');
$presets = [
    '7 hari'      => [(clone $today)->modify('-6 days'), $today],
    '30 hari'     => [(clone $today)->modify('-29 days'), $today],
    'Bulan ini'   => [new DateTime('first day of this month'), $today],
    'Bulan lepas' => [new DateTime('first day of last month'), new DateTime('last day of last month')],
    '12 bulan'    => [(new DateTime('first day of this month'))->modify('-11 months'), $today],
    'Tahun ini'   => [new DateTime(date('Y') . '-01-01'), $today],
];

$labels = array_map(fn($k) => $by === 'month' ? date('m/Y', strtotime($k . '-01')) : date('d/m', strtotime($k)), array_keys($series));
$chart  = ['labels' => $labels, 'hasil' => array_column($series, 'hasil'), 'pesanan' => array_column($series, 'pesanan')];
$jumlahHasil = max(0.01, (float)$sum['hasil']);

admin_header('Laporan jualan', 'reports.php');
?>
<form method="get" class="bg-white rounded-xl border p-4 mb-4 flex flex-wrap items-end gap-3">
  <div><label class="lbl">Dari</label><input type="date" name="from" class="inp" value="<?= e($from) ?>"></div>
  <div><label class="lbl">Hingga</label><input type="date" name="to" class="inp" value="<?= e($to) ?>"></div>
  <button class="btn bg-brand text-white">Papar</button>
  <a class="btn bg-slate-200 text-slate-800" href="?<?= e(http_build_query(['from' => $from, 'to' => $to, 'export' => 'csv'])) ?>">⬇ Eksport CSV</a>
  <div class="flex flex-wrap gap-1 text-sm w-full">
    <?php foreach ($presets as $nama => [$f, $t]): $q = ['from' => $f->format('Y-m-d'), 'to' => $t->format('Y-m-d')];
        $on = $q['from'] === $from && $q['to'] === $to; ?>
      <a href="?<?= e(http_build_query($q)) ?>" class="px-3 py-1 rounded-full border <?= $on ? 'bg-brand text-white border-brand' : 'bg-white hover:bg-slate-50' ?>"><?= e($nama) ?></a>
    <?php endforeach; ?>
  </div>
</form>

<p class="text-xs text-slate-500 mb-3"><?= e(date('d/m/Y', strtotime($from))) ?> – <?= e(date('d/m/Y', strtotime($to))) ?> (<?= $hari ?> hari) · dibanding dengan <?= e(date('d/m/Y', strtotime($prevFrom))) ?> – <?= e(date('d/m/Y', strtotime($prevTo))) ?>. Jualan dikira pada tarikh bayaran, tidak termasuk pesanan batal atau belum bayar.</p>

<div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-4">
  <?php foreach ([
      ['Hasil jualan', money($sum['hasil']), $beza($sum['hasil'], $prev['hasil'])],
      ['Pesanan', (int)$sum['pesanan'], $beza($sum['pesanan'], $prev['pesanan'])],
      ['Unit terjual', (int)$sum['unit'], $beza($sum['unit'], $prev['unit'])],
      ['Purata / pesanan', money($sum['purata']), $beza($sum['purata'], $prev['purata'])],
      ['Caj pos dikutip', money($sum['pos']), 'termasuk dalam hasil'],
  ] as [$l, $v, $s]): ?>
    <div class="bg-white rounded-xl border p-4"><p class="text-xs uppercase tracking-wide text-slate-500"><?= e($l) ?></p>
      <p class="text-2xl font-bold mt-1"><?= e((string)$v) ?></p><p class="text-xs text-slate-500"><?= $s ?></p></div>
  <?php endforeach; ?>
</div>

<section class="bg-white rounded-xl border p-4 mb-4">
  <h2 class="font-semibold mb-2">Jualan <?= $by === 'month' ? 'bulanan' : 'harian' ?></h2>
  <div class="h-72"><canvas id="cartaJualan"></canvas></div>
</section>

<div class="grid lg:grid-cols-2 gap-4 mb-4">
  <section class="bg-white rounded-xl border overflow-x-auto">
    <h2 class="font-semibold p-4 pb-2">Ikut produk</h2>
    <table class="w-full text-sm"><thead class="text-left text-slate-500"><tr><th class="px-4 py-2">Produk</th><th class="px-4 py-2 text-right">Unit</th><th class="px-4 py-2 text-right">Hasil</th></tr></thead><tbody>
    <?php foreach ($produk as $r): ?><tr class="border-t"><td class="px-4 py-2"><?= e($r['name']) ?> <span class="text-slate-400"><?= e($r['sku']) ?></span></td>
      <td class="px-4 py-2 text-right"><?= (int)$r['unit'] ?></td><td class="px-4 py-2 text-right"><?= e(money($r['hasil'])) ?></td></tr><?php endforeach; ?>
    <?php if (!$produk): ?><tr><td class="px-4 py-4 text-slate-500" colspan="3">Tiada jualan dalam tempoh ini.</td></tr><?php endif; ?>
    </tbody></table>
  </section>

  <section class="bg-white rounded-xl border p-4">
    <h2 class="font-semibold mb-2">Kaedah bayaran</h2>
    <?php if (!$bayaran): ?><p class="text-sm text-slate-500">Tiada jualan dalam tempoh ini.</p><?php else: ?>
      <div class="h-48 mb-3"><canvas id="cartaBayaran"></canvas></div>
      <?php foreach ($bayaran as $r): ?><div class="flex justify-between text-sm py-1.5 border-b last:border-0"><span><?= e(pay_label($r['k'])) ?> · <?= (int)$r['pesanan'] ?> pesanan</span><b><?= e(money($r['hasil'])) ?></b></div><?php endforeach; ?>
    <?php endif; ?>
  </section>

  <section class="bg-white rounded-xl border p-4">
    <h2 class="font-semibold mb-2">Ikut negeri</h2>
    <?php if (!$negeri): ?><p class="text-sm text-slate-500">Tiada jualan dalam tempoh ini.</p><?php endif; ?>
    <?php foreach ($negeri as $r): $pct = (float)$r['hasil'] / $jumlahHasil * 100; ?>
      <div class="text-sm py-1.5">
        <div class="flex justify-between"><span><?= e($r['k']) ?> · <?= (int)$r['pesanan'] ?> pesanan</span><b><?= e(money($r['hasil'])) ?></b></div>
        <div class="h-1.5 bg-slate-100 rounded mt-1"><div class="h-1.5 bg-brand-leaf rounded" style="width:<?= number_format($pct, 1, '.', '') ?>%"></div></div>
      </div>
    <?php endforeach; ?>
  </section>

  <section class="bg-white rounded-xl border p-4">
    <h2 class="font-semibold mb-1">Pesanan dicipta ikut status</h2>
    <p class="text-xs text-slate-500 mb-2">Semua pesanan yang dibuat dalam tempoh ini, termasuk yang belum bayar dan batal.</p>
    <?php $semua = array_sum($statuses); if (!$semua): ?><p class="text-sm text-slate-500">Tiada pesanan.</p><?php endif; ?>
    <?php foreach (order_statuses() as $k => $_): if (empty($statuses[$k])) continue; ?>
      <div class="flex justify-between items-center text-sm py-1.5 border-b last:border-0"><span><?= status_badge($k) ?></span>
        <b><?= (int)$statuses[$k] ?> <span class="font-normal text-slate-400">(<?= number_format($statuses[$k] / $semua * 100, 0) ?>%)</span></b></div>
    <?php endforeach; ?>
  </section>
</div>

<?php admin_chart_js(); ?>
<script>
(function () {
  var d = <?= json_encode($chart, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  carta_jualan(document.getElementById('cartaJualan'), d.labels, d.hasil, d.pesanan);
  var b = <?= json_encode(['labels' => array_map(fn($r) => pay_label($r['k']), $bayaran), 'data' => array_map(fn($r) => (float)$r['hasil'], $bayaran)], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var el = document.getElementById('cartaBayaran');
  if (el) carta_donat(el, b.labels, b.data);
})();
</script>
<?php admin_footer();
