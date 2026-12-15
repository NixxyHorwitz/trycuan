<?php
/** Panel akun Threads asli di halaman Threads demo. Variabel: $real, $realPosts, $realCampaign, $errors, $field. */
$pic = App\Services\SiteImage::url((string) $real['avatar']);
$rid = (int) $real['id'];
?>
<div class="notice bad" role="alert"><?= icon('alert') ?><span><strong>Akun freelancer sungguhan.</strong> Views utas tiruan dihitung seperti utas asli dan bisa jadi fee yang dicairkan. Pakai hanya untuk demo atau akun milik tim sendiri.</span></div>
<section class="panel">
  <div>
    <p class="eyebrow">Akun Threads asli</p>
    <div class="demo-real-head mt-2">
      <?php if ($pic): ?><img class="demo-pic lg" src="<?= e($pic) ?>" alt=""><?php endif ?>
      <div><h2 class="text-2xl!">@<?= e($real['username']) ?></h2><p class="text-soft"><?= e($real['full_name'] ?: $real['name']) ?> · <?= e($real['email']) ?></p></div>
    </div>
    <div class="actions mt-4"><a class="btn outline small" href="/admin/user/<?= (int) $real['user_id'] ?>"><?= icon('user') ?>Detail freelancer</a><a class="btn ghost small" href="https://www.threads.com/@<?= e(rawurlencode($real['username'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external') ?>Profil Threads</a></div>
  </div>
  <ol class="step-list">
    <li class="ok"><div><span class="num"><?= icon('check') ?></span><span class="txt"><strong>Profil dan link tetap asli</strong><span>Verifikasi dan cek link membaca Threads sungguhan</span></span></div></li>
    <li class="<?= $real['link_at'] ? 'ok' : 'now' ?>"><div><span class="num"><?= $real['link_at'] ? icon('check') : '2' ?></span><span class="txt"><strong><?= $real['link_at'] ? 'Link terdeteksi ' . e(date('d/m H:i', strtotime($real['link_at']))) : 'Link belum terdeteksi' ?></strong><span>Utas tiruan harus diposting setelah waktu ini</span></span></div></li>
    <li class="<?= $realCampaign ? 'ok' : 'now' ?>"><div><span class="num"><?= $realCampaign ? icon('check') : '3' ?></span><span class="txt"><strong><?= $realCampaign ? e($realCampaign['title']) : 'Belum ikut campaign' ?></strong><span>Kirim link utas dari halaman campaign freelancer ini</span></span></div></li>
  </ol>
</section>
<?php if (!empty($errors['asli'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['asli']) ?></span></div><?php endif ?>
<section class="card flush">
  <div class="card-head"><div class="head"><span class="tile blue"><?= icon('file') ?></span><div><h2>Utas tiruan</h2><p>Hanya terbaca oleh TryCuan, tidak muncul di Threads</p></div></div></div>
  <?php if (!$realPosts): ?><p class="hint p-5">Belum ada utas tiruan untuk akun ini.</p><?php endif ?>
  <?php $posts = $realPosts; $owner = $real['username']; $linkAt = $real['link_at']; require ROOT . '/app/Views/admin/demo_posts.php' ?>
</section>
<div class="two">
<form class="card" method="post" action="/admin/threads-demo/asli/<?= $rid ?>" data-once="Membuat...">
  <?= csrf_field() ?><input type="hidden" name="tindakan" value="utas">
  <div class="head mb-1"><span class="tile amber"><?= icon('plus') ?></span><div><h2>Utas tiruan baru</h2><p class="hint">Link-nya dikirim dari akun freelancer ini seperti utas biasa</p></div></div>
  <?php $field('text', 'Teks utas', 'textarea', ['attrs' => 'rows="3" maxlength="500"', 'value' => "Baru sadar pengeluaran kecil tiap hari ternyata paling bocor. Sekarang dicatat semua, jadi lebih tenang. #trycuan"]); ?>
  <div class="pair"><?php
  $field('views', 'Views awal', 'text', ['attrs' => 'data-money data-plain inputmode="numeric"', 'value' => '0']);
  $field('growth', 'Views per jam', 'text', ['attrs' => 'data-money data-plain inputmode="numeric"', 'value' => '500']);
  $field('like_pct', 'Suka (%)', 'text', ['attrs' => 'inputmode="decimal" maxlength="5"', 'value' => '3']);
  $field('menit_lalu', 'Diposting berapa menit lalu', 'text', ['attrs' => 'inputmode="numeric" maxlength="3"', 'value' => '0', 'hint' => 'Isi 0 untuk sekarang. Harus setelah link terdeteksi.']);
  ?></div>
  <button class="btn primary" type="submit">Buat utas tiruan</button>
</form>
<form class="card" method="post" action="/admin/threads-demo/asli/<?= $rid ?>" data-once="Mengirim...">
  <?= csrf_field() ?><input type="hidden" name="tindakan" value="klik">
  <div class="head mb-1"><span class="tile violet"><?= icon('click') ?></span><div><h2>Kirim klik tiruan</h2><p class="hint">Masuk ke link bio akun ini, terlihat di Insight</p></div></div>
  <?php
  $field('jumlah', 'Jumlah klik', 'text', ['attrs' => 'data-money data-plain inputmode="numeric"', 'value' => '50']);
  $field('valid', 'Lolos filter (%)', 'text', ['attrs' => 'inputmode="numeric" maxlength="3"', 'value' => '85']);
  $field('jam', 'Disebar dalam (jam)', 'text', ['attrs' => 'inputmode="numeric" maxlength="3"', 'value' => '6']);
  ?>
  <button class="btn primary" type="submit"<?= $realCampaign ? '' : ' disabled' ?>>Kirim klik</button>
  <?php if (!$realCampaign): ?><p class="hint">Aktif setelah akun ini ikut campaign yang berjalan.</p><?php endif ?>
</form>
</div>
