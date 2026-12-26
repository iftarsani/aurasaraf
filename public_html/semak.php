<?php
/**
 * Semak pesanan. No. telefon sahaja: parcel dari Excel SPX (parcel_lookup()).
 * Dengan no. pesanan sekali: pesanan website; jika padan, dia dihantar ke halaman status (order.php) pesanannya.
 * Padanan dan had kadar ada dalam order_lookup() (orders.php).
 */
require __DIR__ . '/../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_partials.php';

if (is_post()) {
    csrf_check();
    // Honeypot: bot isi medan tersembunyi
    if (trim((string)($_POST['website'] ?? '')) !== '') redirect('semak.php');

    $ambil = function (string $k): string {
        $v = $_POST[$k] ?? '';
        return is_string($v) ? mb_substr(trim($v), 0, 30) : '';
    };
    $no  = $ambil('order_no');
    $tel = $ambil('phone');

    if ($no === '' && function_exists('parcel_lookup')) {   // function_exists: parcels.php mungkin belum tiba di live
        [$jumpa, $err] = parcel_lookup($tel);
        if ($jumpa) $_SESSION['semak_parcel'] = array_column($jumpa, 'id');
    } else {
        [$o, $err] = order_lookup($no, $tel);
        if ($o) redirect(order_public_url($o));
    }

    $_SESSION['semak_err'] = $err;
    $_SESSION['semak_old'] = ['order_no' => $no, 'phone' => $tel];
    redirect('semak.php');
}

$err = (string)($_SESSION['semak_err'] ?? ''); unset($_SESSION['semak_err']);
$old = (array)($_SESSION['semak_old'] ?? []);  unset($_SESSION['semak_old']);
$ids = array_map('intval', (array)($_SESSION['semak_parcel'] ?? [])); unset($_SESSION['semak_parcel']);
$parcel = [];
if ($ids) {
    $parcel = db()->query('SELECT * FROM parcels WHERE id IN (' . implode(',', $ids) . ') ORDER BY spx_at DESC, id DESC')->fetchAll();
    header('Cache-Control: no-store');
}
$wa  = setting('whatsapp');

page_head('Semak pesanan — ' . setting('shop_name', 'Minyak Aura Saraf'), 'Semak status pesanan dan nombor tracking anda.');
page_top();
?>
<main class="wrap narrow">
  <div class="status-card">
    <p class="eyebrow">Semak pesanan</p>
    <h2>Semak status order anda</h2>
    <p class="lead">Masukkan no. telefon yang anda guna semasa membuat tempahan.</p>
    <?php if ($err !== ''): ?><div class="alert"><p><?= e($err) ?></p></div><?php endif; ?>

    <form method="post" action="<?= e(url('semak.php')) ?>">
      <?= csrf_field() ?>
      <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
      <div class="semak-baris">
        <label>No. telefon<input name="phone" required maxlength="20" inputmode="tel" placeholder="0123456789" value="<?= e($old['phone'] ?? '') ?>" autocomplete="tel"></label>
        <button type="submit" class="btn">Semak</button>
      </div>
      <details class="semak-web"<?= ($old['order_no'] ?? '') !== '' ? ' open' : '' ?>><summary>Pesan di website ini? Isi nombor pesanan juga</summary>
        <label>Nombor pesanan<input name="order_no" maxlength="20" placeholder="AS260925XXXX" value="<?= e($old['order_no'] ?? '') ?>" autocomplete="off" autocapitalize="characters" spellcheck="false"></label>
        <p class="muted">Bermula dengan “AS”, ada pada halaman status, invois dan mesej WhatsApp pesanan anda.</p>
      </details>
    </form>

    <?php if ($wa): ?><p class="muted">Tidak jumpa pesanan anda? <a href="<?= e(wa_link($wa, 'Salam, saya nak semak status pesanan saya.')) ?>" target="_blank" rel="noopener">WhatsApp kami</a> dan kami akan bantu.</p><?php endif; ?>
    <p><a href="<?= e(url()) ?>">← Kembali ke kedai</a></p>
  </div>
  <?php foreach ($parcel as $p): [$aras, $label, $c] = parcel_stage($p); ?>
  <section class="parcel" aria-label="Parcel <?= e($p['tracking_no']) ?>">
    <div class="parcel-atas"><h3><?= e(parcel_mask($p['name'])) ?></h3><span class="badge <?= $c ?>"><?= e($label) ?></span></div>
    <p class="muted"><?= e(implode(' · ', array_filter([parcel_day($p['spx_at']), (int)$p['qty'] ? (int)$p['qty'] . ' item' : '', $p['item']]))) ?></p>
    <?php if ($aras !== null): ?><ol class="garis" aria-label="Progress parcel">
      <?php foreach (['Bayaran diterima' => '', 'Dibungkus' => parcel_day($p['spx_at']), 'Dipos' => '', 'Diterima' => parcel_day($p['delivered_at'])] as $n => $tarikh): $i = ($i ?? -1) + 1; ?>
      <li class="<?= $i <= $aras ? 'siap' : '' ?>"<?= $i === $aras ? ' aria-current="step"' : '' ?>><b><?= $n ?></b><?php if ($tarikh !== '' && $i <= $aras): ?><small><?= e($tarikh) ?></small><?php endif; ?></li>
      <?php endforeach; unset($i); ?>
    </ol><?php endif; ?>
    <div class="parcel-no"><span>SPX Express</span><b class="mono"><?= e($p['tracking_no']) ?></b>
      <p><button type="button" class="btn btn-sm" data-salin="<?= e($p['tracking_no']) ?>">Salin</button> <a class="btn btn-sm" target="_blank" rel="noopener" href="<?= e(tracking_url('spx', $p['tracking_no'])) ?>">Jejak di SPX Express</a></p></div>
  </section>
  <?php endforeach; ?>
  <?php if ($parcel): ?><p class="muted center">Status di sini dikemas kini secara berkala. Untuk lokasi terkini, tekan “Jejak di SPX Express”.</p>
  <script>
  document.querySelectorAll('[data-salin]').forEach(function (b) {
    if (!navigator.clipboard) { b.remove(); return; }
    b.addEventListener('click', function () { navigator.clipboard.writeText(b.dataset.salin).then(function () { b.textContent = 'Disalin'; setTimeout(function () { b.textContent = 'Salin'; }, 1800); }); });
  });
  </script><?php endif; ?>
</main>
<?php page_foot();
