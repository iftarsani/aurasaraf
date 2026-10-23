<?php
/**
 * Backup database automatik — untuk Cron Jobs di cPanel. CLI sahaja.
 *
 * Jalankan SETIAP JAM; skrip ini sendiri yang menyemak jadual (harian/mingguan,
 * jam dan hari) yang ditetapkan di Admin → Backup database, dan hanya membuat
 * backup bila masanya tiba. Jadi jadual boleh ditukar dari panel tanpa
 * menyentuh cron:
 *   0 * * * * /usr/local/bin/php /home/USER/aurasaraf_app/cron-backup.php >/dev/null 2>&1
 *
 * --force  buat backup sekarang tanpa mengira jadual.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// bootstrap.php berada dalam folder yang sama dengan skrip ini.
require __DIR__ . '/bootstrap.php';

try {
    if (in_array('--force', $argv, true)) {
        $name = backup_create('auto');
        audit_log('backup.create', 'Backup dicipta melalui cron (--force): ' . $name . '.', 'backup', $name, ['id' => null, 'username' => 'cron']);
        echo "OK $name\n";
    } elseif (backup_slot() === null) {
        echo "Jadual backup automatik dimatikan (Admin → Backup database).\n";
    } elseif ($name = backup_run_scheduled('cron')) {
        echo "OK $name\n";
    } elseif (($retry = (int)setting('backup_retry_at', 0)) > time()) {
        echo 'Backup lepas gagal; cuba semula selepas ' . date('H:i', $retry) . ". Ralat: " . setting('backup_last_error') . "\n";
    } else {
        echo 'Belum masanya. Backup seterusnya: ' . date('d/m/Y H:i', (int)backup_next()) . "\n";
    }
} catch (Throwable $ex) {
    // backup_run_scheduled() sudah merekod ralat dan menghantar e-mel kepada pemilik.
    error_log('cron backup: ' . $ex->getMessage());
    fwrite(STDERR, 'GAGAL: ' . $ex->getMessage() . "\n");
    exit(1);
}
