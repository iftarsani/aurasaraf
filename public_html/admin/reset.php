<?php
/**
 * Tetapkan kata laluan baharu daripada pautan e-mel lupa kata laluan.
 *
 * Token dari ?token= dipindah ke sesi dan URL dibersihkan serta-merta, supaya
 * token tidak tinggal dalam sejarah pelayar atau bocor melalui header Referer
 * (halaman memuatkan Tailwind dari CDN). Token sekali guna dan disemak semula
 * di bawah kunci baris dalam admin_reset_complete().
 */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
header('Referrer-Policy: no-referrer');

if (isset($_GET['token'])) {
    $_SESSION['reset_token'] = substr((string)$_GET['token'], 0, 64);
    redirect('admin/reset.php');
}
$token = (string)($_SESSION['reset_token'] ?? '');
$err = '';

if (is_post()) {
    csrf_check();
    $p1 = (string)($_POST['password'] ?? '');
    if (strlen($p1) < 10)                          $err = 'Kata laluan sekurang-kurangnya 10 aksara.';
    elseif ($p1 !== ($_POST['password2'] ?? ''))   $err = 'Kata laluan tidak sepadan.';
    elseif ($a = admin_reset_complete($token, $p1)) {
        unset($_SESSION['reset_token']);
        // Sesi lama (jika ada) dibuang; pemilik akaun log masuk semula dengan kata laluan baharu.
        unset($_SESSION['admin_id']);
        session_regenerate_id(true);
        flash('success', 'Kata laluan ditukar. Sila log masuk dengan kata laluan baharu.');
        $shop = (string)setting('shop_name', 'Minyak Aura Saraf');
        header('Location: ' . url('admin/login.php'));
        mail_after_response(filter_var($a['email'], FILTER_VALIDATE_EMAIL) ? [[$a['email'], 'Kata laluan admin ditukar — ' . $shop,
            'Salam ' . (trim((string)$a['name']) !== '' ? $a['name'] : $a['username']) . ",\n\n"
          . "Kata laluan akaun admin \"{$a['username']}\" di {$shop} baru sahaja ditukar melalui pautan lupa kata laluan"
          . ' (' . date('d/m/Y H:i') . ', IP ' . client_ip() . ").\n\n"
          . "Jika ini bukan anda, hubungi Pemilik/Superadmin kedai dengan segera.\n\n{$shop}\n"]] : []);
        exit;
    } else {
        $err = 'Pautan tidak sah, telah digunakan atau sudah tamat. Minta pautan baharu.';
    }
}
$akaun = admin_reset_lookup($token);
?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
<title>Tetapkan kata laluan</title><script src="https://cdn.tailwindcss.com"></script>
<style>.inp{width:100%;border:1px solid #d6d3c4;border-radius:.6rem;padding:.55rem .75rem;background:#fff}.inp:focus{outline:2px solid #2f7d4a55;border-color:#2f7d4a}</style></head>
<body class="min-h-screen grid place-items-center bg-[#173b2a] p-4">
<?php if (!$akaun): ?>
<div class="bg-white rounded-2xl shadow-xl p-8 w-full max-w-sm space-y-4 text-center">
  <div class="text-4xl">⌛</div><h1 class="text-xl font-bold">Pautan tidak sah</h1>
  <p class="text-sm text-slate-600">Pautan ini tidak sah, telah digunakan atau sudah tamat (<?= RESET_TTL_MIN ?> minit). Minta pautan baharu.</p>
  <a class="block w-full bg-[#173b2a] text-white font-semibold rounded-lg py-2.5 hover:bg-[#2f7d4a]" href="<?= e(url('admin/forgot.php')) ?>">Minta pautan baharu</a>
  <a class="block text-sm text-[#2f7d4a] font-semibold hover:underline" href="<?= e(url('admin/login.php')) ?>">‹ Kembali ke log masuk</a>
</div>
<?php else: ?>
<form method="post" class="bg-white rounded-2xl shadow-xl p-8 w-full max-w-sm space-y-4">
  <?= csrf_field() ?>
  <div class="text-center"><div class="text-4xl">🔑</div><h1 class="text-xl font-bold mt-2">Kata laluan baharu</h1>
    <p class="text-sm text-slate-500 mt-1">untuk <b><?= e($akaun['username']) ?></b></p></div>
  <?php if ($err): ?><p class="bg-rose-100 text-rose-800 text-sm rounded-lg px-3 py-2"><?= e($err) ?></p><?php endif; ?>
  <input type="text" name="username" value="<?= e($akaun['username']) ?>" autocomplete="username" class="hidden" aria-hidden="true" tabindex="-1">
  <div><span class="block text-sm font-semibold mb-1">Kata laluan baharu (min 10)</span><?= pw_input('password', '', 'new-password') ?></div>
  <div><span class="block text-sm font-semibold mb-1">Ulang kata laluan</span><?= pw_input('password2', '', 'new-password') ?></div>
  <button class="w-full bg-[#173b2a] text-white font-semibold rounded-lg py-2.5 hover:bg-[#2f7d4a]">Simpan kata laluan</button>
</form>
<?php endif; ?>
<?php admin_scripts(); ?>
</body></html>
