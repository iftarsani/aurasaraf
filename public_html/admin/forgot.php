<?php
/**
 * Lupa kata laluan admin: minta pautan reset melalui e-mel akaun.
 *
 * Mesej yang sama dipapar sama ada akaun wujud atau tidak, dan e-mel dihantar
 * selepas respons (mail_after_response), supaya username/e-mel admin tidak boleh
 * diteka. Akaun tanpa e-mel perlu di-reset oleh Pemilik di halaman Admin & staf.
 */
require __DIR__ . '/../../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_layout.php';
if (admin_current()) redirect('admin/index.php');

if (is_post()) {
    csrf_check();
    $jobs = [];
    try {
        $jobs = admin_reset_request((string)($_POST['ident'] ?? ''));
    } catch (Throwable $ex) {
        // Lazimnya jadual admin_password_resets belum wujud — import semula schema.sql.
        error_log('lupa kata laluan: ' . $ex->getMessage());
    }
    header('Location: ' . url('admin/forgot.php?hantar=1'));
    mail_after_response($jobs);
    exit;
}
$hantar = isset($_GET['hantar']);
?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Lupa kata laluan</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen grid place-items-center bg-[#173b2a] p-4">
<form method="post" class="bg-white rounded-2xl shadow-xl p-8 w-full max-w-sm space-y-4">
  <?= csrf_field() ?>
  <div class="text-center"><div class="text-4xl">🔑</div><h1 class="text-xl font-bold mt-2">Lupa kata laluan</h1></div>
  <?php if ($hantar): ?>
    <p class="bg-emerald-50 text-emerald-900 text-sm rounded-lg px-3 py-2">Jika akaun itu wujud dan mempunyai e-mel, pautan untuk menetapkan semula kata laluan telah dihantar.
      Pautan sah <?= RESET_TTL_MIN ?> minit. Semak juga folder <b>Spam</b>.</p>
  <?php else: ?>
    <p class="text-sm text-slate-600">Masukkan username atau e-mel akaun admin anda. Kami akan menghantar pautan untuk menetapkan kata laluan baharu.</p>
  <?php endif; ?>
  <label class="block text-sm font-semibold">Username atau e-mel<input name="ident" required autofocus maxlength="190" autocomplete="username" class="mt-1 w-full border rounded-lg px-3 py-2"></label>
  <button class="w-full bg-[#173b2a] text-white font-semibold rounded-lg py-2.5 hover:bg-[#2f7d4a]"><?= $hantar ? 'Hantar semula' : 'Hantar pautan' ?></button>
  <p class="text-xs text-slate-500">Akaun tiada e-mel? Minta Pemilik atau Superadmin reset kata laluan anda di halaman <b>Admin &amp; staf</b>.</p>
  <p class="text-center text-sm"><a class="text-[#2f7d4a] font-semibold hover:underline" href="<?= e(url('admin/login.php')) ?>">‹ Kembali ke log masuk</a></p>
</form>
</body></html>
