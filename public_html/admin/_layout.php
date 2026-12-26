<?php
/** Susun atur admin (Tailwind CDN). */
/** Ikon garis (Heroicons outline) untuk sidebar — hanya path, dibungkus oleh admin_icon(). */
const ADMIN_ICONS = [
    'home'   => 'M2.25 12l8.954-8.955a1.126 1.126 0 011.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75',
    'chart'  => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
    'bag'    => 'M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007z',
    'truck'  => 'M8.25 18.75a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 01-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 00-3.213-9.193 2.056 2.056 0 00-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 00-10.026 0 1.106 1.106 0 00-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12',
    'tag'    => 'M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3zM6 6h.008v.008H6V6z',
    'cube'   => 'M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9',
    'chat'   => 'M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 01.865-.501 48.172 48.172 0 003.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0012 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018z',
    'cog'    => 'M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
    'users'  => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
    'store'  => 'M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z',
    'list'   => 'M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z',
    'db'     => 'M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125',
    'photo'  => 'M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 19.5h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25z',
    'logout' =>'M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9',
];
function admin_icon(string $name, string $cls = 'w-5 h-5'): string
{
    return '<svg class="' . $cls . ' shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . (ADMIN_ICONS[$name] ?? '') . '"/></svg>';
}

function admin_header(string $title, string $active = ''): void
{
    // Kumpulan menu sidebar: tajuk => [fail => [label, ikon]]
    $groups = [
        ''        => ['index.php' => ['Papan pemuka', 'home'], 'reports.php' => ['Laporan', 'chart']],
        'Jualan'  => ['orders.php' => ['Pesanan', 'bag'], 'shipping.php' => ['Pos harian', 'truck']],
        'Katalog' => ['products.php' => ['Produk', 'tag'], 'stock.php' => ['Stok', 'cube'], 'testimonials.php' => ['Testimoni', 'chat']],
        'Sistem'  => ['settings.php' => ['Tetapan', 'cog']],
    ];
    if (function_exists('poster_schema')) $groups['Katalog']['posters.php'] = ['Poster Doa', 'photo'];
    if (function_exists('parcel_schema')) $groups['Jualan']['parcels.php'] = ['Parcel SPX', 'cube'];
    if (admin_is_owner() && function_exists('seller_schema')) $groups['Jualan']['sellers.php'] = ['Leader & Agent', 'users'];
    if (admin_is_owner()) $groups['Sistem']['admins.php'] = ['Admin & staf', 'users'];
    if (admin_is_superadmin()) {
        $groups['Sistem']['audit.php']  = ['Log trail', 'list'];
        $groups['Sistem']['backup.php'] = ['Backup database', 'db'];
    }
    // Satu pertanyaan untuk kedua-dua lencana nav.
    $kira = db()->query("SELECT status, COUNT(*) c FROM orders WHERE status IN ('new','paid') GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
    $badge = ['orders.php' => (int)($kira['new'] ?? 0), 'shipping.php' => (int)($kira['paid'] ?? 0),
              // Stok: tanda "!" bila mana-mana produk aktif sampai paras peringatan.
              'stock.php' => (int)db()->query('SELECT COUNT(*) FROM products WHERE active = 1 AND stock <= low_stock')->fetchColumn()];
    $nama = admin_name(); ?>
<!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><link rel="icon" type="image/png" href="<?= e(asset('assets/ikon.png')) ?>"><title><?= e($title) ?> · Admin Aura Saraf</title>
<script src="https://cdn.tailwindcss.com"></script>
<script>tailwind.config={theme:{extend:{colors:{brand:{DEFAULT:'#5c1424',leaf:'#9d1a2f',gold:'#a8741a',cream:'#fbf3e4'}}}}}</script>
<style>.inp{width:100%;border:1px solid #d6d3c4;border-radius:.6rem;padding:.55rem .75rem;background:#fff}.inp:focus{outline:2px solid #9d1a2f44;border-color:#9d1a2f}
.btn{display:inline-flex;align-items:center;gap:.4rem;border-radius:.6rem;padding:.55rem 1rem;font-weight:600;font-size:.9rem}.lbl{display:block;font-size:.8rem;font-weight:600;color:#4b5563;margin-bottom:.25rem}
#sidebar{transition:transform .2s ease}body.nav-open #sidebar{transform:translateX(0)}body.nav-open #navShade{display:block}</style>
</head><body class="bg-brand-cream text-slate-800 min-h-screen">

<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 bg-brand text-white flex flex-col -translate-x-full lg:translate-x-0">
  <a href="<?= e(url('admin/index.php')) ?>" class="flex items-center gap-2 h-16 px-5 border-b border-white/10">
    <img src="<?= e(asset('assets/ikon.png')) ?>" alt="" class="w-9 h-9 rounded-lg ring-1 ring-white/20">
    <span class="leading-tight"><b class="block">Aura Saraf</b><span class="text-xs text-white/60">Panel admin</span></span>
  </a>
  <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 text-sm">
    <?php foreach ($groups as $tajuk => $items): ?>
      <div>
        <?php if ($tajuk !== ''): ?><p class="px-3 mb-1 text-[11px] font-semibold uppercase tracking-wider text-white/40"><?= e($tajuk) ?></p><?php endif; ?>
        <?php foreach ($items as $file => [$label, $ikon]): $on = $active === $file; ?>
          <a href="<?= e(url('admin/' . $file)) ?>" class="flex items-center gap-3 px-3 py-2 rounded-lg <?= $on ? 'bg-white text-brand font-semibold shadow-sm' : 'text-white/75 hover:bg-white/10 hover:text-white' ?>"<?= $on ? ' aria-current="page"' : '' ?>>
            <?= admin_icon($ikon, 'w-5 h-5' . ($on ? ' text-brand-leaf' : '')) ?><span class="flex-1"><?= e($label) ?></span>
            <?php if (!empty($badge[$file]) && $file === 'stock.php'): ?><span class="bg-rose-600 text-white text-xs font-bold rounded-full px-2 py-0.5" title="Stok rendah">!</span>
            <?php elseif (!empty($badge[$file])): ?><span class="bg-brand-gold text-white text-xs font-semibold rounded-full px-2 py-0.5"><?= (int)$badge[$file] ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </nav>
  <div class="border-t border-white/10 p-3 space-y-1 text-sm">
    <a href="<?= e(url()) ?>" target="_blank" class="flex items-center gap-3 px-3 py-2 rounded-lg text-white/75 hover:bg-white/10 hover:text-white"><?= admin_icon('store') ?>Lihat kedai ↗</a>
    <div class="flex items-center gap-3 px-3 py-2">
      <span class="grid place-items-center w-8 h-8 rounded-full bg-white/15 font-semibold"><?= e(mb_strtoupper(mb_substr($nama, 0, 1))) ?></span>
      <span class="flex-1 min-w-0 leading-tight"><b class="block truncate"><?= e($nama) ?></b><span class="text-xs text-white/60"><?= e(admin_roles()[admin_current()['role'] ?? ''] ?? '') ?></span></span>
      <form method="post" action="<?= e(url('admin/logout.php')) ?>" data-confirm="Anda pasti mahu log keluar?" data-confirm-ok="Log keluar"><?= csrf_field() ?>
        <button class="p-2 rounded-lg text-white/70 hover:bg-white/10 hover:text-white" title="Log keluar" aria-label="Log keluar"><?= admin_icon('logout') ?></button></form>
    </div>
  </div>
</aside>
<div id="navShade" class="fixed inset-0 z-30 bg-black/40 hidden lg:hidden"></div>

<div class="lg:pl-64">
  <header class="lg:hidden sticky top-0 z-20 bg-brand text-white flex items-center gap-3 h-14 px-4">
    <button type="button" id="navOpen" class="p-1.5 -ml-1.5 rounded hover:bg-white/10" aria-label="Buka menu">
      <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg></button>
    <span class="font-semibold truncate"><?= e($title) ?></span>
  </header>
<main class="max-w-6xl mx-auto px-4 lg:px-8 py-6">
<?php foreach (flashes() as [$t, $m]): ?>
  <div class="mb-4 rounded-lg px-4 py-3 text-sm <?= $t === 'error' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' ?>"><?= e($m) ?></div>
<?php endforeach; ?>
<h1 class="text-2xl font-bold mb-4"><?= e($title) ?></h1>
<?php }

function admin_footer(): void
{
    echo '</main></div>'; admin_scripts(); echo '</body></html>';
    // Backup berjadual untuk hosting tanpa cron — berjalan selepas halaman dihantar.
    backup_after_response();
}

/**
 * Medan kata laluan dengan butang tunjuk/sembunyi.
 * Butang itu dikendalikan oleh JS dalam admin_scripts().
 */
function pw_input(string $name, string $placeholder, string $autocomplete = 'new-password', bool $required = true): string
{
    return '<div class="relative">'
        . '<input type="password" name="' . e($name) . '" class="inp pr-20" placeholder="' . e($placeholder) . '"'
        . ($required ? ' required' : '') . ' autocomplete="' . e($autocomplete) . '">'
        . '<button type="button" class="pw-toggle absolute inset-y-0 right-0 px-3 text-xs font-semibold text-slate-500 hover:text-slate-900">Tunjuk</button>'
        . '</div>';
}

/**
 * Modal pengesahan + toggle kata laluan.
 *
 * Sebarang <form data-confirm="Soalan?"> akan dipintas dan meminta pengesahan
 * dahulu. Nota: form.submit() TIDAK menghantar name/value butang submit, jadi
 * borang begitu mesti membawa tindakannya dalam <input type="hidden">.
 */
function admin_scripts(): void
{ ?>
<div id="confirmModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
  <div class="bg-white rounded-xl shadow-xl w-full max-w-sm p-5" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
    <h2 id="confirmTitle" class="font-bold text-lg mb-1">Anda pasti?</h2>
    <p id="confirmMsg" class="text-sm text-slate-600 mb-4"></p>
    <div class="flex justify-end gap-2">
      <button type="button" id="confirmNo" class="btn bg-slate-200 text-slate-800">Batal</button>
      <button type="button" id="confirmYes" class="btn bg-rose-600 text-white">Teruskan</button>
    </div>
  </div>
</div>
<script>
(function () {
  // Sidebar di telefon: butang ☰ buka, klik latar gelap atau Escape tutup.
  var openBtn = document.getElementById('navOpen'), shade = document.getElementById('navShade');
  if (openBtn) openBtn.addEventListener('click', function () { document.body.classList.add('nav-open'); });
  if (shade) shade.addEventListener('click', function () { document.body.classList.remove('nav-open'); });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') document.body.classList.remove('nav-open'); });

  document.addEventListener('click', function (ev) {
    var t = ev.target.closest('.pw-toggle');
    if (!t) return;
    var inp = t.parentNode.querySelector('input');
    if (!inp) return;
    var tunjuk = inp.type === 'password';
    inp.type = tunjuk ? 'text' : 'password';
    t.textContent = tunjuk ? 'Sembunyi' : 'Tunjuk';
  });

  var modal = document.getElementById('confirmModal'),
      msg   = document.getElementById('confirmMsg'),
      yes   = document.getElementById('confirmYes'),
      no    = document.getElementById('confirmNo'),
      menunggu = null;

  function tutup() {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    menunggu = null;
  }

  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f.dataset || !f.dataset.confirm || f.dataset.confirmed === '1') return;
    ev.preventDefault();
    menunggu = f;
    msg.textContent = f.dataset.confirm;
    yes.textContent = f.dataset.confirmOk || 'Teruskan';
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    yes.focus();
  });

  yes.addEventListener('click', function () {
    if (!menunggu) return;
    var f = menunggu;
    f.dataset.confirmed = '1';
    tutup();
    f.submit();
  });
  no.addEventListener('click', tutup);
  modal.addEventListener('click', function (ev) { if (ev.target === modal) tutup(); });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && menunggu) tutup(); });
})();
</script>
<?php }

/**
 * Chart.js (CDN) + dua pembina carta yang dikongsi papan pemuka dan laporan:
 * carta_jualan() = bar hasil (RM) + garis bilangan pesanan; carta_donat() = pecahan.
 */
function admin_chart_js(): void
{ ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
Chart.defaults.font.family = 'ui-sans-serif, system-ui, sans-serif';
Chart.defaults.color = '#64748b';
var RM = function (v) { return 'RM' + Number(v).toLocaleString('ms-MY', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
function carta_jualan(el, labels, hasil, pesanan) {
  return new Chart(el, {
    data: { labels: labels, datasets: [
      { type: 'bar', label: 'Hasil', data: hasil, backgroundColor: '#8a2033', borderRadius: 3, yAxisID: 'y', order: 2 },
      { type: 'line', label: 'Pesanan', data: pesanan, borderColor: '#d99a1f', backgroundColor: '#d99a1f', pointRadius: 2, tension: .3, yAxisID: 'y1', order: 1 }
    ]},
    options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
      plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: function (c) {
        return c.dataset.label + ': ' + (c.dataset.yAxisID === 'y' ? RM(c.parsed.y) : c.parsed.y); } } } },
      scales: { x: { grid: { display: false } },
        y: { beginAtZero: true, ticks: { callback: function (v) { return 'RM' + v; } }, grid: { color: '#e2e8f0' } },
        y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { precision: 0 } } } }
  });
}
function carta_donat(el, labels, data) {
  return new Chart(el, { type: 'doughnut',
    data: { labels: labels, datasets: [{ data: data, backgroundColor: ['#5c1424', '#e8b54d', '#b8575d', '#94a3b8'], borderWidth: 2, borderColor: '#fff' }] },
    options: { maintainAspectRatio: false, cutout: '60%', plugins: { legend: { position: 'right' },
      tooltip: { callbacks: { label: function (c) { return c.label + ': ' + RM(c.parsed); } } } } }
  });
}
</script>
<?php }

function status_badge(string $s): string
{
    $st = order_statuses()[$s] ?? [$s, 'bg-slate-200'];
    return '<span class="inline-block text-xs font-semibold rounded-full px-2.5 py-0.5 ' . $st[1] . '">' . e($st[0]) . '</span>';
}

/** Bilangan baris sehalaman dari ?per=, dihadkan kepada pilihan yang dibenarkan. */
function admin_per_page(int $default = 25): int
{
    $per = (int)($_GET['per'] ?? $default);
    return in_array($per, [25, 50, 100], true) ? $per : $default;
}

/**
 * Navigasi halaman: "Menunjukkan X–Y daripada N", Sebelum/Seterusnya dan nombor halaman
 * bertingkap (1 … 4 5 6 … 20). $keep = parameter GET yang dikekalkan (tapisan, carian).
 */
function admin_pager(int $total, int $page, int $per, array $keep): string
{
    if ($total === 0) return '';
    $pages = (int)ceil($total / $per);
    $from = ($page - 1) * $per + 1; $to = min($total, $page * $per);
    $link = function (int $p, string $label, bool $on = false, bool $off = false) use ($keep): string {
        if ($off) return '<span class="px-3 py-1 rounded border bg-white text-slate-300">' . $label . '</span>';
        $cls = $on ? 'bg-brand text-white border-brand' : 'bg-white hover:bg-slate-50';
        return '<a class="px-3 py-1 rounded border ' . $cls . '" href="?' . e(http_build_query($keep + ['page' => $p])) . '">' . $label . '</a>';
    };
    $nums = array_unique(array_filter([1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages],
        fn($p) => $p >= 1 && $p <= $pages));
    sort($nums);
    $out = ''; $prev = 0;
    foreach ($nums as $p) {
        if ($p - $prev > 1) $out .= '<span class="px-1 text-slate-400">…</span>';
        $out .= $link($p, (string)$p, $p === $page);
        $prev = $p;
    }
    return '<div class="flex flex-wrap items-center justify-between gap-2 mt-3 text-sm">'
         . '<span class="text-slate-500">Menunjukkan ' . $from . '–' . $to . ' daripada ' . $total . '</span>'
         . ($pages > 1 ? '<div class="flex flex-wrap items-center gap-1">' . $link($page - 1, '‹ Sebelum', false, $page <= 1)
           . $out . $link($page + 1, 'Seterusnya ›', false, $page >= $pages) . '</div>' : '')
         . '</div>';
}

/** Syarat SQL pesanan yang ada resit tetapi belum disahkan — dikongsi oleh tapisan dan kiraan. */
const SQL_PERLU_SEMAK = "status IN ('new','pending_payment') AND receipt_file IS NOT NULL AND receipt_file <> ''";

/**
 * Label keadaan bayaran untuk pesanan yang belum Dibayar, supaya admin tahu tindakan
 * seterusnya. Hanya petunjuk: status bayaran tetap ditukar oleh "Tanda DIBAYAR" atau Billplz.
 */
function pay_hint(array $o): string
{
    if (!in_array($o['status'], ['new', 'pending_payment'], true)) return '';
    if (!empty($o['receipt_file'])) {
        [$t, $c] = ['Resit diterima · perlu semak', 'bg-rose-600 text-white'];
    } elseif ($o['payment_method'] === 'transfer') {
        [$t, $c] = ['Belum upload resit', 'bg-slate-100 text-slate-600'];
    } elseif ($o['payment_method'] === 'whatsapp') {
        [$t, $c] = ['Urus bayaran di WhatsApp', 'bg-slate-100 text-slate-600'];
    } else {
        [$t, $c] = ['Menunggu FPX', 'bg-slate-100 text-slate-600'];
    }
    return '<span class="inline-block text-xs font-semibold rounded-full px-2.5 py-0.5 mt-1 ' . $c . '">' . e($t) . '</span>';
}
