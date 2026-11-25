<?php
/**
 * Penghantaran e-mel melalui SMTP (tanpa composer/PHPMailer).
 *
 * Tetapan dalam config.php di bawah 'mail'. Jika 'host' kosong, mail() PHP
 * digunakan seperti dahulu. Sokong SSL terus (port 465), STARTTLS (port 587)
 * dan sambungan biasa (port 25), dengan AUTH LOGIN atau AUTH PLAIN.
 *
 * Kata laluan SMTP tidak pernah dimasukkan ke dalam mesej ralat atau error_log.
 * Badan e-mel dikod base64 supaya teks Melayu/UTF-8 dan baris panjang selamat.
 */

/** Tetapan e-mel dari config.php dengan nilai lalai. */
function mail_cfg(): array
{
    global $CONFIG;
    return (array)($CONFIG['mail'] ?? []) + [
        'host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => '',
        'from_email' => '', 'from_name' => '', 'timeout' => 15,
    ];
}

function smtp_enabled(): bool { return trim((string)mail_cfg()['host']) !== ''; }

/** Alamat pengirim: from_email, atau username SMTP jika ia e-mel, atau no-reply@domain kedai. */
function mail_from(): array
{
    $c = mail_cfg();
    $email = trim((string)$c['from_email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $email = trim((string)$c['user']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $email = 'no-reply@' . (parse_url(url(), PHP_URL_HOST) ?: 'localhost');
    $name = trim((string)$c['from_name']) ?: (string)setting('shop_name', 'Minyak Aura Saraf');
    return [$email, $name];
}

/** Kod header bukan-ASCII (RFC 2047). */
function mail_header_text(string $s): string
{
    return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
}

/**
 * Hantar e-mel teks biasa. Lontar RuntimeException jika gagal, dengan sebab
 * yang boleh dipapar kepada admin (untuk butang uji di Tetapan).
 */
function mail_deliver(string $to, string $subject, string $body, string $replyTo = ''): void
{
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Alamat penerima tidak sah.');
    [$fromEmail, $fromName] = mail_from();
    $host  = parse_url(url(), PHP_URL_HOST) ?: 'localhost';
    $body  = chunk_split(base64_encode(str_replace(["\r\n", "\r"], "\n", $body)));
    $subj  = mail_header_text($subject);

    $h = [
        'From: ' . mail_header_text($fromName) . ' <' . $fromEmail . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    $replyTo = trim($replyTo);
    if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $h[] = 'Reply-To: ' . $replyTo;

    if (!smtp_enabled()) {
        if (!@mail($to, $subj, $body, implode("\r\n", $h))) throw new RuntimeException('Fungsi mail() PHP gagal — tetapkan SMTP dalam config.php.');
        return;
    }

    $data = implode("\r\n", array_merge([
        'Date: ' . date('r'),
        'To: <' . $to . '>',
        'Subject: ' . $subj,
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
    ], $h)) . "\r\n\r\n" . $body;
    smtp_send($fromEmail, $to, $data);
}

/** Satu sesi SMTP: sambung, (STARTTLS), AUTH, MAIL FROM, RCPT TO, DATA, QUIT. */
function smtp_send(string $from, string $to, string $data): void
{
    $c       = mail_cfg();
    $server  = trim((string)$c['host']);
    $port    = (int)$c['port'];
    $secure  = strtolower(trim((string)$c['secure']));
    $timeout = max(5, (int)$c['timeout']);

    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $server]]);
    $fp  = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $server . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("SMTP: tidak dapat sambung ke {$server}:{$port} ({$errstr}). Semak host, port dan secure.");
    stream_set_timeout($fp, $timeout);

    // Baca balasan (boleh berbilang baris "250-...", berakhir dengan "250 ...").
    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $out;
    };
    // $label menggantikan arahan dalam mesej ralat supaya username/kata laluan tidak terdedah.
    $cmd = function (?string $line, array $ok, string $label) use ($fp, $read): string {
        if ($line !== null) fwrite($fp, $line . "\r\n");
        $r = $read();
        if (!in_array((int)substr($r, 0, 3), $ok, true)) {
            throw new RuntimeException('SMTP ' . $label . ' ditolak: ' . (trim($r) !== '' ? trim(preg_replace('/\s+/', ' ', $r)) : 'tiada balasan (tamat masa)'));
        }
        return $r;
    };

    try {
        $ehloName = parse_url(url(), PHP_URL_HOST) ?: 'localhost';
        $cmd(null, [220], 'sambungan');
        $ehlo = $cmd('EHLO ' . $ehloName, [250], 'EHLO');

        if ($secure === 'tls') {
            $cmd('STARTTLS', [220], 'STARTTLS');
            $kaedah = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0);
            if (!@stream_socket_enable_crypto($fp, true, $kaedah)) throw new RuntimeException('SMTP: STARTTLS gagal (sijil SSL server tidak sah?).');
            $ehlo = $cmd('EHLO ' . $ehloName, [250], 'EHLO');
        }

        $user = (string)$c['user'];
        if ($user !== '') {
            // Utamakan LOGIN; guna PLAIN jika hanya itu yang ditawarkan.
            if (preg_match('/AUTH[ =][^\r\n]*\bPLAIN\b/i', $ehlo) && !preg_match('/AUTH[ =][^\r\n]*\bLOGIN\b/i', $ehlo)) {
                $cmd('AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $c['pass']), [235], 'AUTH (username/kata laluan)');
            } else {
                $cmd('AUTH LOGIN', [334], 'AUTH LOGIN');
                $cmd(base64_encode($user), [334], 'AUTH (username)');
                $cmd(base64_encode((string)$c['pass']), [235], 'AUTH (username/kata laluan)');
            }
        }

        $cmd('MAIL FROM:<' . $from . '>', [250], 'MAIL FROM ' . $from);
        $cmd('RCPT TO:<' . $to . '>', [250, 251], 'RCPT TO ' . $to);
        $cmd('DATA', [354], 'DATA');
        // Baris yang bermula dengan titik digandakan (RFC 5321 4.5.2).
        $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $data));
        $cmd(str_replace("\n", "\r\n", $data) . "\r\n.", [250], 'penghantaran mesej');
        fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

/**
 * Hantar beberapa e-mel SELEPAS respons dihantar ke pelayar, supaya masa
 * respons tidak mendedahkan sama ada e-mel benar-benar dihantar (cth. lupa
 * kata laluan) dan pengguna tidak menunggu SMTP. $jobs = [[to, subject, body, replyTo?], ...].
 */
function mail_after_response(array $jobs): void
{
    if (!$jobs) return;
    ignore_user_abort(true);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } else {
        while (ob_get_level() > 0) ob_end_flush();
        flush();
    }
    foreach ($jobs as $j) send_mail((string)$j[0], $j[1], $j[2], $j[3] ?? '');
}
