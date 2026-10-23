<?php
declare(strict_types=1);

/*
 * Backup database: dump SQL (.sql.gz) dijana terus melalui PDO, jadi tidak
 * bergantung kepada mysqldump (lazimnya tiada di shared hosting).
 *
 * Fail disimpan dalam aurasaraf_app/storage/backups/ — DI LUAR web root — dan
 * hanya boleh dimuat turun melalui admin/backup.php oleh superadmin.
 * Fail lama dipangkas supaya tinggal backup_keep() terbaharu.
 *
 * Backup berjadual (harian/mingguan) ditetapkan dalam settings (backup_schedule,
 * backup_hour, backup_weekday) dan dicetuskan oleh DUA jalan — mana yang dahulu:
 *   1. cron-backup.php yang dijalankan cron setiap jam (paling tepat), atau
 *   2. backup_after_response() di hujung setiap halaman admin, untuk hosting
 *      tanpa cron — backup berlaku bila admin pertama membuka panel selepas
 *      masanya tiba.
 * Kedua-duanya melalui backup_run_scheduled(), yang memegang kunci MySQL
 * GET_LOCK supaya dua pencetus serentak tidak menghasilkan dua backup.
 */

const BACKUP_KEEP = 30;          // lalai bilangan fail disimpan
const BACKUP_RETRY_SEC = 3600;   // selepas gagal, cuba semula paling awal sejam kemudian

function backup_dir(): string { return APP_PATH . '/storage/backups'; }

/** Nama fail backup yang sah sahaja — menghalang path traversal semasa muat turun/padam. */
function backup_name_ok(string $name): bool
{
    return (bool)preg_match('/^aurasaraf-(auto-)?\d{8}-\d{6}-[a-f0-9]{6}\.sql\.gz$/', $name);
}

function backup_is_auto(string $name): bool { return str_starts_with($name, 'aurasaraf-auto-'); }

/** Bilangan backup disimpan (tetapan backup_keep, 3–365). */
function backup_keep(): int
{
    $k = (int)setting('backup_keep', BACKUP_KEEP);
    return max(3, min(365, $k ?: BACKUP_KEEP));
}

function backup_schedules(): array { return ['' => 'Mati', 'daily' => 'Harian', 'weekly' => 'Mingguan']; }
function backup_weekdays(): array { return [1 => 'Isnin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Khamis', 5 => 'Jumaat', 6 => 'Sabtu', 7 => 'Ahad']; }

/**
 * Masa jadual terkini yang sudah lepas (timestamp), atau null jika jadual mati.
 * Harian: hari ini jam H (atau semalam jika belum sampai). Mingguan: hari W
 * terkini jam H. Backup "perlu" bila backup automatik terakhir lebih awal daripada ini.
 */
function backup_slot(?int $now = null): ?int
{
    $now ??= time();
    $mode = (string)setting('backup_schedule');
    if ($mode !== 'daily' && $mode !== 'weekly') return null;
    $slot = (new DateTime('@' . $now))->setTimezone(new DateTimeZone(date_default_timezone_get()))
        ->setTime(max(0, min(23, (int)setting('backup_hour', 3))), 0);
    if ($mode === 'weekly') {
        $w = max(1, min(7, (int)setting('backup_weekday', 7)));
        $slot->modify('-' . (((int)$slot->format('N') - $w + 7) % 7) . ' days');
    }
    if ($slot->getTimestamp() > $now) $slot->modify($mode === 'daily' ? '-1 day' : '-7 days');
    return $slot->getTimestamp();
}

/** Masa backup automatik seterusnya, atau null jika jadual mati. */
function backup_next(): ?int
{
    $slot = backup_slot();
    if ($slot === null) return null;
    $next = (new DateTime('@' . $slot))->setTimezone(new DateTimeZone(date_default_timezone_get()))
        ->modify(setting('backup_schedule') === 'daily' ? '+1 day' : '+7 days')->getTimestamp();
    // Jika slot terkini belum dibackup (cth. tiada cron dan admin belum buka panel), itulah yang seterusnya.
    return (int)setting('backup_last_auto', 0) < $slot ? $slot : $next;
}

/** Backup berjadual sudah tiba masanya dan tidak dalam tempoh tunggu selepas gagal? */
function backup_due(): bool
{
    $slot = backup_slot();
    return $slot !== null
        && (int)setting('backup_last_auto', 0) < $slot
        && time() >= (int)setting('backup_retry_at', 0);
}

/**
 * Jalankan backup berjadual jika sudah tiba masanya. Pulangkan nama fail, atau
 * null jika belum perlu / proses lain sedang membuatnya. Exception jika gagal.
 * $source = siapa yang mencetus ('cron' / 'panel admin'), untuk log trail.
 */
function backup_run_scheduled(string $source): ?string
{
    if (!backup_due()) return null;
    $pdo = db();
    if ((int)$pdo->query("SELECT GET_LOCK('aurasaraf_backup', 0)")->fetchColumn() !== 1) return null;
    try {
        settings_all(true);              // proses lain mungkin baru selesai sebelum kita dapat kunci
        if (!backup_due()) return null;
        $slot = (int)backup_slot();
        $mode = backup_schedules()[(string)setting('backup_schedule')];
        $sistem = ['id' => null, 'username' => 'sistem'];
        try {
            $name = backup_create('auto');
        } catch (Throwable $ex) {
            setting_set('backup_retry_at', (string)(time() + BACKUP_RETRY_SEC));
            setting_set('backup_last_error', date('d/m/Y H:i') . ' — ' . mb_substr($ex->getMessage(), 0, 200));
            // E-mel dan log sekali sahaja bagi setiap slot, walaupun dicuba semula setiap jam.
            if ((int)setting('backup_fail_slot', 0) !== $slot) {
                setting_set('backup_fail_slot', (string)$slot);
                audit_log('backup.failed', 'Backup automatik ' . strtolower($mode) . ' GAGAL (' . $source . '): ' . mb_substr($ex->getMessage(), 0, 200), 'backup', '', $sistem);
                notify_owner('Backup database GAGAL', 'Backup automatik ' . strtolower($mode) . ' gagal pada ' . date('d/m/Y H:i') . ":\n\n"
                    . $ex->getMessage() . "\n\nSistem akan cuba semula setiap jam. Semak di Admin → Backup database.");
            }
            settings_all(true);
            throw $ex;
        }
        setting_set('backup_last_auto', (string)time());
        setting_set('backup_last_error', '');
        setting_set('backup_retry_at', '0');
        settings_all(true);
        audit_log('backup.create', 'Backup automatik ' . strtolower($mode) . ' dicipta (' . $source . '): ' . $name . '.', 'backup', $name, $sistem);
        return $name;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('aurasaraf_backup')");
    }
}

/**
 * Pencetus tanpa cron: dipanggil di hujung halaman admin (admin_footer). Halaman
 * dihantar ke pelayar dahulu dan kunci sesi dilepaskan, supaya admin tidak
 * menunggu dan klik seterusnya tidak tersekat.
 */
function backup_after_response(): void
{
    if (!backup_due()) return;
    ignore_user_abort(true);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) ob_end_flush();
        flush();
    }
    try {
        backup_run_scheduled('panel admin');
    } catch (Throwable $ex) {
        error_log('backup berjadual: ' . $ex->getMessage());
    }
}

/** Senarai backup, terbaharu dahulu: [[name, bytes, mtime], ...]. */
function backup_list(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/aurasaraf-*.sql.gz') ?: [] as $f) {
        if (backup_name_ok(basename($f))) $out[] = [basename($f), (int)filesize($f), (int)filemtime($f)];
    }
    usort($out, fn($a, $b) => $b[2] <=> $a[2] ?: strcmp($b[0], $a[0]));
    return $out;
}

/**
 * Cipta backup penuh (struktur + data semua jadual). Pulangkan nama fail.
 * Ditulis ke fail .part dahulu dan ditukar nama selepas siap, supaya backup
 * yang separuh jalan tidak pernah kelihatan sah.
 */
function backup_create(string $kind = 'manual'): string
{
    $dir = backup_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) throw new RuntimeException('Folder backup tidak boleh dicipta.');
    @set_time_limit(300);

    $name = 'aurasaraf-' . ($kind === 'auto' ? 'auto-' : '') . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sql.gz';
    $part = $dir . '/' . $name . '.part';
    $gz = gzopen($part, 'wb6');
    if (!$gz) throw new RuntimeException('Fail backup tidak boleh ditulis. Semak permission folder storage.');

    try {
        $pdo = db();
        $dbname = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        gzwrite($gz, "-- Backup Kedai Minyak Aura Saraf\n-- Database: {$dbname}\n-- Tarikh: " . date('Y-m-d H:i:s') . "\n\n"
            . "SET NAMES utf8mb4;\nSET time_zone = '+08:00';\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n\n");

        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as [$t]) {
            $q = '`' . str_replace('`', '``', $t) . '`';
            $create = $pdo->query("SHOW CREATE TABLE $q")->fetch(PDO::FETCH_NUM)[1];
            gzwrite($gz, "-- ----------------------------\n-- Jadual $t\n-- ----------------------------\nDROP TABLE IF EXISTS $q;\n$create;\n\n");

            // Baris dibaca tanpa buffer supaya jadual log yang besar tidak memenuhkan memori.
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            try {
                $st = $pdo->query("SELECT * FROM $q");
                $batch = [];
                $cols = null;
                while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                    $cols ??= '(' . implode(', ', array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row))) . ')';
                    $batch[] = '(' . implode(', ', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row)) . ')';
                    if (count($batch) >= 200) { gzwrite($gz, "INSERT INTO $q $cols VALUES\n" . implode(",\n", $batch) . ";\n"); $batch = []; }
                }
                if ($batch) gzwrite($gz, "INSERT INTO $q $cols VALUES\n" . implode(",\n", $batch) . ";\n");
                $st->closeCursor();
            } finally {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }
            gzwrite($gz, "\n");
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n-- Tamat\n");
        gzclose($gz);
    } catch (Throwable $ex) {
        @gzclose($gz);
        @unlink($part);
        throw $ex;
    }
    if (!rename($part, $dir . '/' . $name)) { @unlink($part); throw new RuntimeException('Backup gagal disimpan.'); }

    backup_prune();
    return $name;
}

/** Simpan hanya backup_keep() backup terbaharu. Pulangkan bilangan yang dipadam. */
function backup_prune(?int $keep = null): int
{
    $keep ??= backup_keep();
    $n = 0;
    foreach (array_slice(backup_list(), $keep) as [$name]) {
        if (@unlink(backup_dir() . '/' . $name)) $n++;
    }
    return $n;
}

function backup_size(int $bytes): string
{
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : number_format(max(1, $bytes / 1024), 0) . ' KB';
}
