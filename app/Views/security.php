<?php
use App\Services\GoogleLogin;
$has = (int) $user['has_password'] === 1;
$google = GoogleLogin::enabled() || $user['google_sub'];
?>
<div class="page-head"><a class="back" href="/profil"><?= icon('back') ?>Profil</a><h1>Keamanan</h1></div>
<?php if (!empty($errors['form'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>
<div class="work">
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile"><?= icon('lock') ?></span><div><h2><?= $has ? 'Ganti password' : 'Buat password' ?></h2><p><?= $has ? 'Perangkat lain otomatis keluar setelah diganti' : 'Cara masuk cadangan selain Google' ?></p></div></div></div>
    <form class="p-4 sm:p-5" method="post" action="/profil/password" data-once="Menyimpan..." data-personal="<?= e(json_encode([$user['name'], $user['email']])) ?>">
      <?= csrf_field() ?>
      <?php
      if ($has) (function () use ($errors) { $key = 'current_password'; $label = 'Password saat ini'; $type = 'password'; $auto = 'current-password'; $error = $errors['current_password'] ?? null; require ROOT . '/app/Views/partials/field.php'; })();
      ?>
      <div class="pair">
      <?php
      (function () use ($errors) { $key = 'new_password'; $label = 'Password baru'; $type = 'password'; $auto = 'new-password'; $error = $errors['new_password'] ?? null; $strong = App\Core\PasswordPolicy::min(); $again = 'new_password_again'; $attrs = 'maxlength="72"'; require ROOT . '/app/Views/partials/field.php'; })();
      (function () use ($errors) { $key = 'new_password_again'; $label = 'Ulangi password baru'; $type = 'password'; $auto = 'new-password'; $error = $errors['new_password_again'] ?? null; $match = 'new_password'; $attrs = 'maxlength="72"'; require ROOT . '/app/Views/partials/field.php'; })();
      ?>
      </div>
      <ul class="tips"><li><?= icon('shield') ?>Jangan pakai password yang sama di situs lain.</li><li><?= icon('key') ?>Tekan Buatkan, lalu simpan di pengelola password.</li></ul>
      <div class="save-bar"><button class="btn primary" type="submit"><?= $has ? 'Ganti password' : 'Buat password' ?></button></div>
    </form>
  </section>
  <div class="stack">
    <section class="card flush">
      <div class="card-head"><div class="head"><span class="tile green"><?= icon('shield') ?></span><div><h2>Masuk dan perangkat</h2><p>Akun dipakai di <?= max(1, $devices) ?> perangkat</p></div></div></div>
      <ul class="rows">
        <li><div><span class="ico"><?= icon('mail') ?></span><span class="txt"><strong>Email</strong><span><?= e($user['email']) ?></span></span><span class="pill">Tetap</span></div></li>
        <li><div><span class="ico"><?= icon('clock') ?></span><span class="txt"><strong>Masuk terakhir</strong><span><?= $user['last_login_at'] ? e(date('d/m/Y H:i', strtotime($user['last_login_at']))) . ' WIB' : 'Belum tercatat' ?></span></span></div></li>
        <li><form class="bare" method="post" action="/profil/sesi" data-confirm="Keluarkan semua perangkat selain yang ini?"><?= csrf_field() ?><button type="submit"><span class="ico"><?= icon('logout') ?></span><span class="txt"><strong>Keluarkan perangkat lain</strong><span>Sesi di perangkat ini tetap aktif</span></span><?= icon('chevron') ?></button></form></li>
      </ul>
    </section>
    <?php if ($google): ?>
    <section class="card flush">
      <div class="card-head"><div class="head"><span class="tile blue"><?= icon('key') ?></span><div><h2>Login Google</h2><p>Masuk tanpa mengetik password</p></div></div><span class="pill<?= $user['google_sub'] ? ' good' : '' ?>"><?= $user['google_sub'] ? 'Terhubung' : 'Belum' ?></span></div>
      <div class="p-4 sm:p-5">
        <?php if (!empty($errors['google'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['google']) ?></span></div><?php endif ?>
        <?php if (!$user['google_sub']): ?><a class="btn outline google w-full" href="/masuk/google" data-turbo="false"><?php require ROOT . '/app/Views/partials/google_mark.php' ?>Hubungkan Google</a>
        <?php elseif ($has): ?><details><summary>Lepas akun Google<?= icon('down') ?></summary><form method="post" action="/profil/google"><?= csrf_field() ?><?php (function () { $key = 'konfirmasi'; $label = 'Password kamu'; $type = 'password'; $auto = 'current-password'; $error = null; require ROOT . '/app/Views/partials/field.php'; })() ?><button class="btn danger" type="submit">Lepas</button></form></details>
        <?php else: ?><p class="hint">Buat password dulu bila ingin melepas Google.</p><?php endif ?>
      </div>
    </section>
    <?php endif ?>
  </div>
</div>
