<?php
/**
 * Polisi Penghantaran (halaman awam). Kos pos, nombor WhatsApp dan e-mel
 * dibaca daripada Tetapan supaya teks ini sentiasa sama dengan checkout.
 * Tempoh (7 hari, 3 hari dll.) ialah keputusan pemilik kedai: ubah di sini
 * dan kemas kini POLISI_TARIKH sekali.
 */
require __DIR__ . '/../aurasaraf_app/bootstrap.php';
require __DIR__ . '/_partials.php';

const POLISI_TARIKH = '14 Disember 2026';

$kedai   = (string)setting('shop_name', 'Minyak Aura Saraf');
$wa      = (string)setting('whatsapp');
$wa2     = (string)setting('whatsapp2');
$emel    = trim((string)setting('shop_email'));
$freeMin = (float)setting('free_min', 0);
$rc      = rate_courier();

page_head('Polisi Penghantaran — ' . $kedai, 'Kawasan, kos, kurier dan tempoh penghantaran ' . $kedai . ', serta apa yang berlaku jika bungkusan rosak atau hilang.');
page_top('<a class="keep" href="' . e(url('semak.php')) . '">Semak pesanan</a><a href="' . e(url()) . '#pesan" class="btn btn-sm">Pesan</a>');
?>
<main class="wrap narrow">
  <article class="status-card polisi">
    <p class="eyebrow">Polisi</p>
    <h2>Polisi Penghantaran</h2>
    <p class="muted">Kemas kini terakhir: <?= e(POLISI_TARIKH) ?></p>
    <p class="lead">Setiap pesanan <?= e($kedai) ?> dibungkus kemas dan dipos terus ke alamat anda. Berikut cara penghantaran kami berfungsi.</p>

    <h3>1. Kawasan penghantaran</h3>
    <p>Kami menghantar ke seluruh Malaysia sahaja: Semenanjung Malaysia, Sabah, Sarawak dan Labuan. Tiada penghantaran ke luar negara.</p>

    <h3>2. Kos penghantaran</h3>
    <?php if ($rc !== ''): ?>
    <p>Kos pos dikira mengikut kadar <?= e(courier_label($rc)) ?> berdasarkan poskod dan berat pesanan anda.</p>
    <?php else: ?>
    <p>Kos pos ialah kadar tetap bagi setiap pesanan:</p>
    <ul>
      <li>Semenanjung Malaysia: <b><?= e(money(setting('ship_sm', 8))) ?></b></li>
      <li>Sabah, Sarawak dan Labuan: <b><?= e(money(setting('ship_ss', 12))) ?></b></li>
    </ul>
    <?php endif; ?>
    <?php if ($freeMin > 0): ?><p>Pos <b>percuma</b> untuk pembelian <?= e(money($freeMin)) ?> ke atas.</p><?php endif; ?>
    <p>Kos pos dipaparkan dalam <b>Ringkasan</b> sebelum anda menghantar pesanan, dan jumlah itu tidak berubah selepas pesanan dibuat.</p>

    <h3>3. Kurier</h3>
    <p>Pesanan dihantar melalui <?= e(courier_label('spx')) ?> atau <?= e(courier_label('jnt')) ?>. Kami memilih kurier mengikut kawasan dan keadaan semasa; anda tidak perlu memilih.</p>

    <h3>4. Bila pesanan dipos</h3>
    <ul>
      <li>Pesanan disediakan dan dipos dalam <b>1–2 hari bekerja</b> selepas bayaran disahkan.</li>
      <li>Bayaran FPX disahkan secara automatik sebaik bayaran berjaya. Bayaran melalui pindahan bank atau WhatsApp disahkan selepas kami menyemak bayaran anda.</li>
      <li>Pesanan yang dibayar pada hujung minggu atau cuti umum diproses pada hari bekerja berikutnya.</li>
      <li>Apabila bungkusan dipos, status pesanan bertukar kepada “Dihantar” dan nombor tracking dipaparkan di halaman status pesanan. Jika anda mengisi e-mel semasa memesan, nombor tracking juga dihantar melalui e-mel.</li>
      <li>Selepas dipos, masa bungkusan tiba bergantung kepada kurier dan lokasi anda. Kelewatan boleh berlaku pada musim perayaan, cuti umum, cuaca buruk atau gangguan kurier.</li>
    </ul>

    <h3>5. Jejak pesanan anda</h3>
    <ul>
      <li><b>Semak pesanan:</b> tekan <a href="<?= e(url('semak.php')) ?>">Semak pesanan</a> di bahagian atas atau bawah halaman kedai, kemudian isi nombor pesanan (bermula “AS”) dan nombor telefon yang anda guna semasa memesan.</li>
      <li><b>Jejak bungkusan:</b> halaman status pesanan menunjukkan kurier, nombor tracking dan butang “Jejak parcel” ke laman kurier. Anda juga boleh menyemak terus di laman web kurier dengan nombor tracking itu.</li>
    </ul>

    <h3>6. Alamat salah atau tidak lengkap</h3>
    <ul>
      <li>Pastikan nama, nombor telefon, alamat dan poskod betul sebelum menghantar pesanan. Kurier akan menghubungi nombor telefon yang diberi.</li>
      <li>Jika anda tersilap alamat, WhatsApp kami dengan nombor pesanan anda secepat mungkin, <b>sebelum bungkusan dipos</b>, dan kami akan membetulkannya.</li>
      <li>Selepas dipos, kami tidak dapat menjamin perubahan alamat. Kos penghantaran semula akibat alamat yang salah atau tidak lengkap ditanggung oleh pembeli.</li>
    </ul>

    <h3>7. Penghantaran gagal</h3>
    <ul>
      <li>Jika tiada orang untuk menerima, kurier akan cuba semula atau meninggalkan notis mengikut prosedurnya.</li>
      <li>Jika bungkusan dipulangkan kepada kami kerana alamat salah, penerima tidak dapat dihubungi atau bungkusan tidak dituntut, kami akan menghubungi anda. Anda boleh memilih sama ada bungkusan dihantar semula (kos penghantaran semula ditanggung oleh pembeli) atau bayaran balik harga barang ditolak kos penghantaran.</li>
    </ul>

    <h3>8. Bungkusan rosak, bocor, tidak lengkap atau hilang</h3>
    <ul>
      <li>Periksa bungkusan semasa menerimanya. Jika kotak luar rosak teruk, ambil gambar sebelum membukanya. Video semasa membuka bungkusan sangat membantu.</li>
      <li>Laporkan botol pecah, bocor, barang rosak atau tidak lengkap dalam <b>7 hari</b> dari tarikh diterima, bersama nombor pesanan dan gambar. Kami akan menghantar barang ganti atau memulangkan bayaran bagi barang yang terjejas.</li>
      <li>Jika status tracking tidak bergerak selama <b>7 hari bekerja</b>, atau kurier mengesahkan bungkusan hilang, maklumkan kami dengan nombor pesanan anda. Kami akan menyiasat bersama kurier dan menghantar barang ganti atau memulangkan bayaran penuh.</li>
      <li>Jika status menunjukkan bungkusan sudah diterima tetapi anda belum menerimanya, semak dengan jiran atau pengawal keselamatan dahulu, kemudian maklumkan kami dengan nombor pesanan anda dalam tempoh <b>3 hari</b>.</li>
      <li>Bayaran balik dibuat melalui pindahan bank ke akaun yang anda berikan.</li>
    </ul>

    <h3>9. Bantuan pesanan</h3>
    <p>Semak status pesanan dan nombor tracking anda bila-bila masa di <a href="<?= e(url('semak.php')) ?>">Semak pesanan</a>. Untuk sebarang pertanyaan, hubungi kami dan sertakan nombor pesanan anda (cth: AS261214ABCD):</p>
    <ul>
      <?php if ($wa !== ''): ?><li><a href="<?= e(wa_link($wa, 'Salam, saya nak tanya pasal penghantaran pesanan saya.')) ?>" target="_blank" rel="noopener">WhatsApp <?= e(tel_papar($wa)) ?></a></li><?php endif; ?>
      <?php if ($wa2 !== ''): ?><li><a href="<?= e(wa_link($wa2, 'Salam, saya nak tanya pasal penghantaran pesanan saya.')) ?>" target="_blank" rel="noopener">WhatsApp <?= e(tel_papar($wa2)) ?></a></li><?php endif; ?>
      <?php if ($emel !== ''): ?><li>E-mel: <a href="mailto:<?= e($emel) ?>"><?= e($emel) ?></a></li><?php endif; ?>
    </ul>

    <p><a href="<?= e(url()) ?>">← Kembali ke kedai</a></p>
  </article>
</main>
<?php page_foot();
