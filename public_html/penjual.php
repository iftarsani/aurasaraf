<?php
/**
 * Page leader/agent: link jualan, jualan dan komisen sendiri. Log masuk dengan
 * no. telefon + PIN yang diberi HQ (admin/sellers.php). Baca sahaja.
 */
require __DIR__ . '/../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_partials.php';

if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'logout') { seller_logout(); redirect('penjual.php'); }
    $tel = is_string($_POST['phone'] ?? null) ? mb_substr($_POST['phone'], 0, 20) : '';
    $pin = is_string($_POST['pin'] ?? null) ? mb_substr(trim($_POST['pin']), 0, 20) : '';
    $err = seller_login($tel, $pin);
    if ($err !== '') { flash('error', $err); $_SESSION['penjual_tel'] = $tel; }
    redirect('penjual.php');
}

header('Cache-Control: no-store');
$s   = seller_current();
$tel = (string)($_SESSION['penjual_tel'] ?? ''); unset($_SESSION['penjual_tel']);
page_head('Leader & Agent — ' . setting('shop_name', 'Minyak Aura Saraf'));
page_top();
?>
<main class="wrap narrow">
  <?php foreach (flashes() as [$t, $m]): ?><div class="<?= $t === 'error' ? 'alert' : 'notice' ?>"><p><?= e($m) ?></p></div><?php endforeach; ?>
  <div class="status-card">
<?php if (!$s): ?>
    <p class="eyebrow">Leader &amp; Agent</p>
    <h2>Log masuk penjual</h2>
    <p class="lead">Isi nombor telefon yang didaftarkan dengan HQ dan PIN anda.</p>
    <form method="post" action="<?= e(url('penjual.php')) ?>">
      <?= csrf_field() ?>
      <div class="fgrid">
        <label>No. telefon<input name="phone" required maxlength="20" inputmode="tel" value="<?= e($tel) ?>" autocomplete="tel"></label>
        <label>PIN (6 nombor)<input name="pin" type="password" required maxlength="6" inputmode="numeric" autocomplete="current-password"></label>
      </div>
      <p><button type="submit" class="btn btn-lg btn-block">Log masuk</button></p>
    </form>
    <p class="muted">Lupa PIN? Minta HQ berikan PIN baharu.</p>
<?php else:
    $tot = seller_total((int)$s['id']); $sales = seller_sales((int)$s['id']); $pays = seller_payouts((int)$s['id']);
    $prod = db()->query('SELECT * FROM products WHERE active = 1 ORDER BY sort, id')->fetchAll();
    $link = seller_link($s); ?>
    <p class="eyebrow"><?= e(seller_type_label($s['type'])) ?></p>
    <h2><?= e($s['name']) ?></h2>
    <p>Link jualan anda:</p>
    <p class="jual-link mono" id="jualLink"><?= e($link) ?></p>
    <p class="jual-btn"><button type="button" class="btn btn-sm" id="salin">Salin link</button>
      <a class="btn btn-sm btn-wa" target="_blank" rel="noopener" href="https://wa.me/?text=<?= e(rawurlencode((string)setting('shop_name', 'Minyak Aura Saraf') . '. Pesan di sini: ' . $link)) ?>">Kongsi di WhatsApp</a></p>
    <?php foreach ($prod as $p): $k = seller_unit_commission($p, $s['type']); if ($k > 0): ?>
      <p class="muted"><?= e($p['name'] . ' ' . $p['size']) ?>: customer bayar <?= e(money($p['price'])) ?>, komisen anda <b><?= e(money($k)) ?></b> sebotol.</p>
    <?php endif; endforeach; ?>
    <dl class="jual-tot">
      <div><dt>Botol terjual</dt><dd><?= (int)$tot['units'] ?></dd></div>
      <div><dt>Menunggu parcel sampai</dt><dd><?= e(money($tot['menunggu'])) ?></dd></div>
      <div><dt>Boleh dibayar</dt><dd><?= e(money($tot['boleh'])) ?></dd></div>
      <div><dt>Sudah dibayar</dt><dd><?= e(money($tot['dibayar'])) ?></dd></div>
    </dl>
    <h3>Jualan</h3>
    <?php if (!$sales): ?><p class="muted">Belum ada jualan melalui link anda.</p><?php else: ?>
    <div class="jual-scroll"><table class="jual-tbl"><thead><tr><th>Tarikh</th><th>Customer</th><th class="n">Botol</th><th class="n">Komisen</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($sales as $r): ?><tr><td><?= e(date('d/m/y', strtotime($r['order_at']))) ?></td><td><?= e(seller_short_name($r['customer_name'])) ?></td>
        <td class="n"><?= (int)$r['units'] ?></td><td class="n"><?= e(money($r['amount'])) ?></td><td><?= e(seller_sale_state($r)) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
    <?php if ($pays): ?><h3>Bayaran diterima</h3>
    <div class="jual-scroll"><table class="jual-tbl"><thead><tr><th>Tarikh</th><th class="n">Jumlah</th><th>Rujukan</th></tr></thead><tbody>
      <?php foreach ($pays as $b): ?><tr><td><?= e(date('d/m/Y', strtotime($b['created_at']))) ?></td><td class="n"><?= e(money($b['amount'])) ?></td><td><?= e($b['reference']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
    <form method="post" action="<?= e(url('penjual.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><p><button class="btn btn-sm">Log keluar</button></p></form>
    <script>
    document.getElementById('salin').addEventListener('click', function () {
      var b = this, el = document.getElementById('jualLink');
      function pilih() { var r = document.createRange(); r.selectNodeContents(el); var g = getSelection(); g.removeAllRanges(); g.addRange(r); }
      if (!navigator.clipboard) { pilih(); return; }
      navigator.clipboard.writeText(el.textContent).then(function () { b.textContent = 'Disalin'; setTimeout(function () { b.textContent = 'Salin link'; }, 2000); }, pilih);
    });
    </script>
<?php endif; ?>
  </div>
</main>
<?php page_foot();
