<?php
/** Variabel: $account, $pending, $expired, $bio, $errors, $old, $link, $campaign, $clicks, $week, $offers, $from */
$installed = $link && $link['link_verified_at'] !== null;
// Langkah: 1 username, 2 kode bio (bila wajib), 3 link bio.
$steps = $bio ? ['Username', 'Kode di bio', 'Pasang link'] : ['Username', 'Pasang link'];
$at = $account ? ($installed ? count($steps) + 1 : count($steps)) : ($pending ? 2 : 1);
?>
<div class="page-head"><h1>Akun Threads</h1><p>Hubungkan satu akun Threads milikmu untuk mulai ikut campaign.</p></div>

<ol class="tv-steps narrow" aria-label="Langkah menghubungkan akun">
  <?php foreach ($steps as $i => $name): $n = $i + 1; ?>
  <li class="<?= $n < $at ? 'done' : ($n === $at ? 'now' : '') ?>"<?= $n === $at ? ' aria-current="step"' : '' ?>><span><?= $n < $at ? icon('check') : $n ?></span><b><?= e($name) ?></b></li>
  <?php endforeach ?>
</ol>

<?php if (!empty($errors['form'])): ?><div class="notice bad narrow" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>

<?php if ($account): ?>
  <?php $pic = App\Services\SiteImage::url((string) ($account['avatar'] ?? '')); ?>
  <section class="tv-done narrow">
    <span class="tv-badge"><?php if ($pic): ?><img class="tv-pic" src="<?= e($pic) ?>" alt="" width="56" height="56"><?php else: ?><?= avatar($user) ?><?php endif ?><i><?= icon('check') ?></i></span>
    <div class="min-w-0">
      <small>Akun terhubung</small>
      <h2><?= e($account['full_name'] ?: '@' . $account['username']) ?><?php if (!empty($account['is_verified'])): ?> <span class="tv-blue" title="Centang biru Threads"><?= icon('check') ?></span><?php endif ?></h2>
      <p>@<?= e($account['username']) ?><?= $account['followers'] !== null ? ' · ' . e(App\Services\ThreadsProfile::followers((int) $account['followers'])) . ' pengikut' : '' ?></p>
    </div>
    <a class="btn small tv-open" href="https://www.threads.com/@<?= e(rawurlencode($account['username'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external') ?>Profil</a>
  </section>
  <?php if (!empty($errors['profile'])): ?><div class="notice bad narrow" role="alert"><?= icon('alert') ?><span><?= e($errors['profile']) ?></span></div><?php endif ?>
  <section class="card narrow tv-profile">
    <?php if (!empty($account['bio'])): ?><p class="tv-bio"><?= nl2br(e($account['bio'])) ?></p><?php else: ?><p class="hint"><?= $account['profile_at'] ? 'Bio kosong.' : 'Profil belum dibaca dari Threads.' ?></p><?php endif ?>
    <dl class="tv-stats">
      <div><dt>Pengikut</dt><dd><?= e(App\Services\ThreadsProfile::followers($account['followers'] !== null ? (int) $account['followers'] : null)) ?></dd></div>
      <div><dt>Terhubung</dt><dd><?= e(date('d/m/Y', strtotime($account['verified_at']))) ?></dd></div>
      <div><dt>Diperbarui</dt><dd><?= $account['profile_at'] ? e(date('d/m H:i', strtotime($account['profile_at']))) : '-' ?></dd></div>
    </dl>
    <form class="bare" method="post" action="/akun-threads/profil" data-once="Membaca profil..."><?= csrf_field() ?><button class="btn outline small" type="submit"><?= icon('refresh') ?>Perbarui profil</button></form>
  </section>
  <p class="hint narrow tv-note"><?= icon('shield') ?>Kepemilikan terikat ke ID akun, jadi tetap berlaku jika username diganti. Biarkan akun tetap publik.</p>
  <?php require ROOT . '/app/Views/partials/link_card.php' ?>

<?php elseif ($pending): ?>
  <section class="card narrow tv-card">
    <header class="tv-head">
      <span class="tv-ava"><?= e(mb_strtoupper(mb_substr($pending['username'], 0, 1))) ?></span>
      <div class="min-w-0"><strong>@<?= e($pending['username']) ?></strong><small>Menunggu kode di bio</small></div>
      <span class="tag wait"><?= icon('clock') ?>s.d. <?= e(date('H:i', (int) $pending['expires_at'])) ?></span>
    </header>

    <div class="tv-ticket">
      <small>Kode verifikasi</small>
      <output id="code"><?= e($pending['code']) ?></output>
      <button class="btn primary small" type="button" data-copy="code"><?= icon('copy') ?>Salin kode</button>
    </div>

    <figure class="tv-mock" aria-hidden="true">
      <div class="tv-mock-top"><i></i><span><b>@<?= e($pending['username']) ?></b><em>Edit profil</em></span></div>
      <p class="tv-mock-bio"><span>Bio kamu tetap seperti biasa ✨</span><mark><?= e($pending['code']) ?></mark></p>
      <figcaption>Tempel di bagian <b>Bio</b>, lalu simpan.</figcaption>
    </figure>

    <ol class="tv-list">
      <li><?= icon('copy') ?><span>Salin kode di atas.</span></li>
      <li><?= icon('threads') ?><span>Di Threads: <b>Edit profil → Bio</b>, tempel, simpan. Isi bio lain tidak perlu dihapus.</span></li>
      <li><?= icon('check') ?><span>Pastikan akun publik, lalu tekan Verifikasi.</span></li>
    </ol>

    <div class="tv-actions">
      <form class="bare" method="post" action="/akun-threads/verifikasi" data-once="Memeriksa bio...">
        <?= csrf_field() ?>
        <button class="btn primary block" type="submit"><?= icon('shield') ?>Verifikasi sekarang</button>
      </form>
      <form class="bare" method="post" action="/akun-threads/batal" data-once>
        <?= csrf_field() ?>
        <button class="btn ghost block" type="submit">Ganti username</button>
      </form>
    </div>
    <p class="hint tv-center">Kode boleh dihapus dari bio setelah akun terverifikasi.</p>
  </section>

<?php else: ?>
  <section class="card narrow tv-card">
    <div class="tv-hero">
      <span class="tv-logo"><?= icon('threads') ?></span>
      <h2>Hubungkan akun Threads</h2>
      <p><?= $bio ? 'Kami kirim kode singkat untuk ditempel di bio, supaya terbukti akun itu milikmu.' : 'Cukup isi username. Kami cek akunnya ada dan publik, lalu langsung terhubung.' ?></p>
    </div>
    <?php if ($expired): ?><div class="notice bad" role="status"><?= icon('alert') ?><span>Kode sebelumnya kedaluwarsa. Buat kode baru.</span></div><?php endif ?>
    <form method="post" action="/akun-threads" data-once="<?= $bio ? 'Membuat kode...' : 'Memeriksa akun...' ?>">
      <?= csrf_field() ?>
      <?php (function () use ($errors, $old) { $key = 'username'; $label = 'Username Threads'; $type = 'text'; $auto = 'off'; $leadIcon = 'threads'; $value = $old['username']; $error = $errors['username'] ?? null; $hint = 'Tanpa tautan, misalnya nama.kamu'; $attrs = 'maxlength="40" autocapitalize="none" spellcheck="false" placeholder="nama.kamu" data-pattern="^@?[A-Za-z0-9._]{1,30}$" data-pattern-text="Hanya huruf, angka, titik, dan garis bawah."'; require ROOT . '/app/Views/partials/field.php'; })() ?>
      <button class="btn primary block" type="submit"><?= $bio ? icon('key') . 'Buat kode verifikasi' : icon('link') . 'Hubungkan akun' ?></button>
    </form>
    <ul class="tv-req">
      <li><?= icon('eye') ?>Akun publik</li>
      <li><?= icon('user') ?>Milik sendiri</li>
      <li><?= icon('lock') ?>Satu akun per freelancer</li>
    </ul>
  </section>
<?php endif ?>
