<?php
/**
 * Semak pesanan: pembeli yang hilang pautan status mengisi no. pesanan + no.
 * telefon. Jika padan, dia dihantar ke halaman status (order.php) pesanannya.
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

    [$o, $err] = order_lookup($no, $tel);
    if ($o) redirect(order_public_url($o));

    $_SESSION['semak_err'] = $err;
    $_SESSION['semak_old'] = ['order_no' => $no, 'phone' => $tel];
    redirect('semak.php');
}

$err = (string)($_SESSION['semak_err'] ?? ''); unset($_SESSION['semak_err']);
$old = (array)($_SESSION['semak_old'] ?? []);  unset($_SESSION['semak_old']);
$wa  = setting('whatsapp');

page_head('Semak pesanan — ' . setting('shop_name', 'Minyak Aura Saraf'), 'Semak status pesanan dan nombor tracking anda.');
?>
<header class="top"><div class="wrap top-in"><a class="logo" href="<?= e(url()) ?>"><img src="<?= e(asset('assets/logo-header.png')) ?>" alt="<?= e(setting('shop_name', 'Minyak Aura Saraf')) ?>" width="429" height="120"></a></div></header>
<main class="wrap narrow">
  <div class="status-card">
    <p class="eyebrow">Semak pesanan</p>
    <h2>Di mana pesanan saya?</h2>
    <p class="lead">Isi nombor pesanan dan nombor telefon yang anda guna semasa memesan untuk lihat status dan nombor tracking.</p>
    <?php if ($err !== ''): ?><div class="alert"><p><?= e($err) ?></p></div><?php endif; ?>

    <form method="post" action="<?= e(url('semak.php')) ?>">
      <?= csrf_field() ?>
      <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
      <div class="fgrid">
        <label>Nombor pesanan<input name="order_no" required maxlength="20" placeholder="AS260925XXXX" value="<?= e($old['order_no'] ?? '') ?>" autocomplete="off" autocapitalize="characters" spellcheck="false"></label>
        <label>No. telefon<input name="phone" required maxlength="20" inputmode="tel" placeholder="0123456789" value="<?= e($old['phone'] ?? '') ?>" autocomplete="tel"></label>
      </div>
      <p><button type="submit" class="btn btn-lg btn-block">Semak pesanan</button></p>
    </form>

    <p class="muted">Nombor pesanan bermula dengan “AS” dan tertera pada halaman status, invois serta mesej WhatsApp pesanan anda.</p>
    <?php if ($wa): ?><p class="muted">Tidak jumpa nombor pesanan? <a href="<?= e(wa_link($wa, 'Salam, saya nak semak status pesanan saya.')) ?>" target="_blank" rel="noopener">WhatsApp kami</a> dan kami akan bantu.</p><?php endif; ?>
    <p><a href="<?= e(url()) ?>">← Kembali ke kedai</a></p>
  </div>
</main>
<?php page_foot();
