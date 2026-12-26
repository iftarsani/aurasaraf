<?php
declare(strict_types=1);

/**
 * Poster doa (doa.php), diurus di admin/posters.php.
 *
 * Page dan pautan footer hanya wujud kepada pelawat bila suis doa_show = '1'
 * DAN ada poster aktif. Suis lalai MATI: teks pada poster boleh jadi dakwaan
 * ubat (rujuk testimonials_enabled()), jadi pemilik yang memutuskannya.
 */
const POSTER_DIR = '/uploads/doa';
const POSTER_MAX = 5 * 1048576;

/** Cipta jadual jika belum ada (DB live tidak menerima schema.sql). Halaman admin sahaja; jangan panggil dalam transaction. */
function poster_schema(): void
{
    if (setting('poster_schema') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS posters (
        id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        image      VARCHAR(255) NOT NULL,
        title      VARCHAR(150) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        is_active  TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    setting_set('poster_schema', '1');
    settings_all(true);
}

/** Susunan kecil dahulu, kemudian yang terbaru. */
function posters_list(bool $activeOnly = true): array
{
    if (setting('poster_schema') !== '1') return [];
    return db()->query('SELECT * FROM posters' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, id DESC')->fetchAll();
}

function posters_enabled(): bool { return (string)setting('doa_show') === '1' && posters_list() !== []; }

/** Poster untuk popup halaman utama: poster aktif paling atas. Suisnya sendiri (doa_popup), lalai MATI. */
function poster_popup(): ?array { return (string)setting('doa_popup') === '1' ? (posters_list()[0] ?? null) : null; }

function poster_url(array $p): string { return url('uploads/doa/' . rawurlencode($p['image'])); }

function poster_unlink(string $image): void
{
    if ($image !== '') @unlink(PUBLIC_PATH . POSTER_DIR . '/' . basename($image));
}
