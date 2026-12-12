<?php
use App\Models\PayoutMethod;
use App\Models\User;
use App\Services\GoogleLogin;
$style = isset(User::AVATARS[$user['avatar_style']]) ? $user['avatar_style'] : 'thumbs';
$secure = (int) $user['has_password'] === 1 && ($user['google_sub'] || !GoogleLogin::enabled());
$setup = [
    ['Verifikasi akun Threads', $account ? '@' . $account['username'] . ' terhubung' : 'Utas dikerjakan dari akunmu sendiri', (bool) $account, '/akun-threads'],
    ['Pasang link di bio', $linked ? 'Link terdeteksi di profil' : 'Wajib terpasang sebelum posting', $linked, '/akun-threads#link'],
    ['Isi rekening pencairan', $method ? (PayoutMethod::PROVIDERS[$method['provider']] ?? $method['provider']) . ' tersimpan' : 'Bank atau e-wallet untuk menarik saldo', (bool) $method, '/saldo'],
    ['Amankan akun', $secure ? 'Password aktif' : ((int) $user['has_password'] === 1 ? 'Hubungkan Google untuk masuk cepat' : 'Buat password cadangan'), $secure, '/profil/keamanan'],
];
$done = count(array_filter(array_column($setup, 2)));
$now = array_search(false, array_column($setup, 2), true);
?>
<div class="page-head row"><div><h1>Profil dan keamanan</h1></div></div>
<section class="panel">
  <div>
    <p class="eyebrow">Profil kamu</p>
    <div class="who-big mt-3"><?= avatar($user) ?><div><h1><?= e($user['name']) ?></h1><p>Bergabung sejak <?= e(date('d/m/Y', strtotime($user['created_at']))) ?></p></div></div>
    <div class="badge-progress">
      <span class="medal"><?= icon('star') ?></span>
      <div><div class="row"><span>Lencana berikutnya: <strong><?= $approved ? 'Kreator aktif' : 'Utas pertama' ?></strong></span><span><?= $approved ? min($approved, 10) . ' dari 10' : '0 dari 1' ?> utas disetujui</span></div>
      <div class="meter"><i data-width="<?= $approved ? min(100, $approved * 10) : 0 ?>"></i></div></div>
    </div>
    <div class="actions mt-5"><a class="btn light" href="<?= $setup[$now === false ? 3 : $now][3] ?>"><?= $now === false ? 'Lihat keamanan' : e($setup[$now][0]) ?><?= icon('arrow') ?></a></div>
  </div>
  <div>
    <div class="eyebrow-row"><p class="eyebrow">Siapkan akun</p><b><?= $done ?> dari <?= count($setup) ?></b></div>
    <div class="steps-bar"><i data-width="<?= round($done / count($setup) * 100) ?>"></i></div>
    <ol class="step-list fold">
      <?php foreach ($setup as $i => [$title, $text, $ok, $href]): ?>
      <li class="<?= $ok ? 'ok' : ($i === $now ? 'now' : '') ?>"><a href="<?= $href ?>"><span class="num"><?= $ok ? icon('check') : $i + 1 ?></span><span class="txt"><strong><?= e($title) ?></strong><span><?= e($text) ?></span></span><?= icon('chevron') ?></a></li>
      <?php endforeach ?>
    </ol>
    <?php if ($done && $done < count($setup)): ?><button class="steps-more" type="button" data-steps-more aria-expanded="false"><span data-closed>Lihat <?= $done ?> langkah selesai</span><span data-opened hidden>Sembunyikan langkah selesai</span><?= icon('down') ?></button><?php endif ?>
  </div>
</section>
<div class="work gap">
  <form class="card flush" method="post" action="/profil" data-once="Menyimpan...">
    <?= csrf_field() ?>
    <div class="card-head"><div class="head"><span class="tile pink"><?= icon('user') ?></span><div><h2>Data diri</h2><p>Nama dipakai untuk menyapa dan dilihat admin</p></div></div></div>
    <div class="stack p-4 sm:p-5">
      <div class="pair">
        <?php (function () use ($errors, $old, $user) { $key = 'name'; $label = 'Nama'; $type = 'text'; $auto = 'name'; $value = $old['name'] ?? $user['name']; $error = $errors['name'] ?? null; $attrs = 'minlength="2" maxlength="80"'; require ROOT . '/app/Views/partials/field.php'; })() ?>
        <div class="field"><label for="email-view">Email</label><input id="email-view" type="email" value="<?= e($user['email']) ?>" readonly></div>
      </div>
      <fieldset class="avatar-pick" data-avatars data-url="https://api.dicebear.com/10.x/">
        <div class="row"><legend>Avatar</legend><button class="text-btn" type="button" data-shuffle><?= icon('refresh') ?>Acak</button></div>
        <input type="hidden" name="avatar_seed" value="<?= e($user['avatar_seed']) ?>">
        <div class="avatar-grid"><?php foreach (User::AVATARS as $key => $label): ?><label><input class="sr" type="radio" name="avatar_style" value="<?= e($key) ?>"<?= $key === $style ? ' checked' : '' ?>><img src="<?= e(avatar_url($key, $user['avatar_seed'])) ?>" alt="" width="64" height="64" referrerpolicy="no-referrer"><span><?= e($label) ?></span></label><?php endforeach ?></div>
      </fieldset>
    </div>
    <div class="card-foot flex justify-end"><button class="btn primary" type="submit">Simpan perubahan</button></div>
  </form>
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile green"><?= icon('shield') ?></span><div><h2>Masuk dan keamanan</h2><p><?= (int) ((int) $user['has_password'] === 1) + (int) (bool) $user['google_sub'] ?> dari 2 aktif</p></div></div></div>
    <ul class="rows">
      <li><a href="/profil/keamanan"><span class="ico"><?= icon('mail') ?></span><span class="txt"><strong>Email</strong><span><?= e($user['email']) ?></span></span><?= icon('chevron') ?></a></li>
      <li><a href="/profil/keamanan"><span class="ico"><?= icon('lock') ?></span><span class="txt"><strong>Password</strong><span><?= (int) $user['has_password'] === 1 ? 'Ganti secara berkala' : 'Belum dibuat' ?></span></span><span class="pill<?= (int) $user['has_password'] === 1 ? ' good' : ' warn' ?>"><?= (int) $user['has_password'] === 1 ? 'Aktif' : 'Belum' ?></span><?= icon('chevron') ?></a></li>
      <?php if (GoogleLogin::enabled() || $user['google_sub']): ?><li><a href="/profil/keamanan"><span class="ico"><?php require ROOT . '/app/Views/partials/google_mark.php' ?></span><span class="txt"><strong>Google</strong><span>Masuk tanpa password</span></span><span class="pill<?= $user['google_sub'] ? ' good' : '' ?>"><?= $user['google_sub'] ? 'Terhubung' : 'Belum' ?></span><?= icon('chevron') ?></a></li><?php endif ?>
      <li><a href="/saldo"><span class="ico"><?= icon('wallet') ?></span><span class="txt"><strong>Saldo</strong><span><?= e(rupiah($balance)) ?></span></span><?= icon('chevron') ?></a></li>
      <li><form class="bare" method="post" action="/keluar" data-turbo="false"><?= csrf_field() ?><button type="submit"><span class="ico"><?= icon('logout') ?></span><span class="txt"><strong>Keluar</strong><span>Dari perangkat ini</span></span><?= icon('chevron') ?></button></form></li>
    </ul>
  </section>
</div>
