<?php
/** Halaman depan bergaya halaman masuk: form login di layar pertama, informasi TryCuan beranimasi di bawahnya. */
use App\Models\PayoutProvider;
use App\Models\Setting;

$rate = max(100, Setting::int('home_rate'));
$open = Setting::int('register_open') === 1;
$minimum = Setting::int('min_withdrawal');
$wallets = PayoutProvider::showcase(12);
$words = ['views', 'utas', 'cerita', 'konten'];
?>
<section class="lp-hero">
  <div class="lp-intro">
    <span class="lp-badge" data-anim><i></i><?= e(setting('home_title')) ?></span>
    <h1 data-anim>Ubah <span class="lp-rotate" aria-label="views, utas, cerita, konten"><?php foreach ($words as $w): ?><b aria-hidden="true"><?= e($w) ?></b><?php endforeach ?></span><br>jadi cuan.</h1>
    <p class="lp-lead" data-anim><?= e(setting('home_lead')) ?></p>
    <ul class="lp-ticks" data-anim>
      <li><?= icon('check') ?>Gratis, tanpa modal</li>
      <li><?= icon('check') ?>Dibayar per 1.000 views</li>
      <li><?= icon('check') ?>Cair ke e-wallet atau bank</li>
    </ul>
    <div class="lp-floats" aria-hidden="true">
      <div class="lp-float a"><small>Fee masuk saldo</small><strong>+<?= e(rupiah(5 * $rate)) ?></strong><span class="up"><?= icon('trend') ?>5.000 views</span></div>
      <div class="lp-float b"><small>Views 7 hari</small><strong>48,2rb</strong><i class="bars"><b></b><b></b><b></b><b></b><b></b><b></b></i></div>
      <div class="lp-float c"><span class="dot"></span>Penarikan berhasil<b><?= e(rupiah(10 * $rate)) ?></b></div>
    </div>
  </div>

  <div class="lp-login" id="masuk">
    <?php if ($user): ?>
    <div class="lp-card lp-welcome">
      <?= avatar($user) ?>
      <h2>Halo, <?= e(explode(' ', $user['name'])[0]) ?></h2>
      <p>Kamu sudah masuk. Lanjut pantau views dan saldo.</p>
      <a class="btn primary large block" href="<?= App\Core\Area::home() ?>">Buka beranda<?= icon('arrow') ?></a>
    </div>
    <?php else: ?>
    <div class="lp-card">
      <h2>Masuk ke TryCuan</h2>
      <p class="lp-sub">Pantau views, klaim fee, dan tarik saldo.</p>
      <?php $googleText = 'Masuk dengan Google'; require ROOT . '/app/Views/partials/google_button.php' ?>
      <form method="post" action="/masuk" data-once="Memeriksa...">
        <?= csrf_field() ?>
        <?php
        (function () { $key = 'email'; $label = 'Email'; $type = 'email'; $auto = 'username'; $value = ''; $error = null; $attrs = 'placeholder="nama@gmail.com" inputmode="email" autocapitalize="none" spellcheck="false" maxlength="190"'; require ROOT . '/app/Views/partials/field.php'; })();
        (function () { $key = 'password'; $label = 'Password'; $type = 'password'; $auto = 'current-password'; $error = null; $attrs = 'placeholder="Password kamu"'; require ROOT . '/app/Views/partials/field.php'; })();
        ?>
        <div class="row text-[13px]"><label class="check items-center"><input type="checkbox" name="remember" value="1" checked>Tetap masuk <?= (int) setting('session_remember_days') ?> hari</label><a href="/lupa-password">Lupa password?</a></div>
        <button class="btn primary large block" type="submit"><span>Masuk</span></button>
      </form>
      <?php if ($open): ?><p class="lp-switch">Belum punya akun? <a href="/daftar"><?= e(setting('home_cta')) ?></a></p><?php endif ?>
    </div>
    <?php endif ?>
    <?php if ($wallets): ?>
    <div class="lp-marquee" aria-label="Tarik saldo ke e-wallet dan bank"><div class="lp-track">
      <?php for ($i = 0; $i < 2; $i++): foreach ($wallets as ['code' => $provider, 'name' => $name]): ?><span class="lp-chip"<?= $i ? ' aria-hidden="true"' : '' ?>><?php $size = 'sm'; require ROOT . '/app/Views/partials/wallet_logo.php'; unset($size) ?><?= e($name) ?></span><?php endforeach; endfor ?>
    </div></div>
    <?php endif ?>
  </div>
  <a class="lp-scroll" href="#kenali" aria-label="Kenali TryCuan"><span></span></a>
</section>

<section class="lp-stats" id="kenali">
  <div data-anim><strong data-count="<?= $rate ?>" data-prefix="Rp">Rp<?= number_format($rate, 0, ',', '.') ?></strong><span>per 1.000 views</span></div>
  <div data-anim><strong data-count="0" data-prefix="Rp">Rp0</strong><span>biaya daftar</span></div>
  <div data-anim><strong data-count="<?= max(1, count($wallets)) ?>" data-suffix="+"><?= max(1, count($wallets)) ?>+</strong><span>e-wallet dan bank</span></div>
  <div data-anim><strong data-count="<?= $minimum ?>" data-prefix="Rp">Rp<?= number_format($minimum, 0, ',', '.') ?></strong><span>minimal tarik saldo</span></div>
</section>

<section class="lp-section">
  <header class="lp-head" data-anim><span class="lp-kicker">Apa itu TryCuan</span><h2>Konten kamu, dibayar dari views</h2><p>TryCuan menghubungkan brand dengan kreator Threads. Kamu posting utas sesuai brief di akunmu sendiri, dan setiap 1.000 views yang disetujui menjadi fee.</p></header>
  <div class="lp-features">
    <article data-anim><span class="lp-ic orange"><?= icon('threads') ?></span><h3>Pakai akun sendiri</h3><p>Tidak perlu followers banyak. Hubungkan akun Threads publik milikmu.</p></article>
    <article data-anim><span class="lp-ic violet"><?= icon('eye') ?></span><h3>Views terbaca otomatis</h3><p>Views utas dibaca langsung dari Threads, dan bisa kamu perbarui kapan saja.</p></article>
    <article data-anim><span class="lp-ic green"><?= icon('coins') ?></span><h3>Klaim fee sendiri</h3><p>Fee terkumpul dari semua utas. Klaim kapan siap, lalu masuk saldo setelah di-acc.</p></article>
    <article data-anim><span class="lp-ic blue"><?= icon('wallet') ?></span><h3>Tarik ke e-wallet</h3><p>Saldo ditarik ke DANA, GoPay, ShopeePay, atau bank. Ada bukti transfer di riwayat.</p></article>
    <article data-anim><span class="lp-ic pink"><?= icon('chat') ?></span><h3>Bantuan langsung</h3><p>Live chat dengan Asisten AI atau tim admin kalau ada yang bingung.</p></article>
    <article data-anim><span class="lp-ic teal"><?= icon('shield') ?></span><h3>Aman dan adil</h3><p>Rekening terenkripsi, klik diperiksa dari kecurangan, semua tindakan tercatat.</p></article>
  </div>
</section>

<section class="lp-section lp-flow">
  <header class="lp-head" data-anim><span class="lp-kicker">Alur cuan</span><h2>Dari utas sampai saldo</h2></header>
  <ol class="lp-steps">
    <?php foreach ([['send', 'Kirim utas', 'Posting sesuai brief di Threads, lalu kirim link-nya.'], ['check', 'Utas disetujui', 'Admin memeriksa utas sesuai syarat campaign.'], ['trend', 'Views naik', 'Setiap 1.000 views menambah fee yang diproses.'], ['coins', 'Klaim fee', 'Ajukan klaim, admin menyetujui setelah diperiksa.'], ['wallet', 'Saldo bertambah', 'Tarik ke e-wallet atau bank kapan saja.']] as $i => [$ic, $title, $text]): ?>
    <li data-anim><span class="lp-num"><?= icon($ic) ?><b><?= $i + 1 ?></b></span><div><h3><?= e($title) ?></h3><p><?= e($text) ?></p></div></li>
    <?php endforeach ?>
  </ol>
</section>

<section class="lp-section lp-calc-wrap">
  <div class="lp-calc-copy" data-anim>
    <span class="lp-kicker">Hitung sendiri</span>
    <h2>Berapa cuan dari views kamu?</h2>
    <p>Geser untuk melihat perkiraan fee. Fee dihitung dari total views semua utas yang disetujui di akunmu.</p>
  </div>
  <div class="hero-card lp-calc" data-rate="<?= $rate ?>" data-anim>
    <div class="field"><label for="views">Total views akun</label>
      <input id="views" type="number" inputmode="numeric" min="0" max="10000000" step="100" value="12480">
      <input id="views-range" type="range" min="0" max="100000" step="100" value="12480" aria-label="Geser total views"></div>
    <div><p class="hint">Estimasi fee</p><output class="amount block" id="fee" for="views"><?= e(rupiah(12 * $rate)) ?></output></div>
    <div class="stack gap-2!"><progress id="meter" max="1000" value="480" aria-label="Progres ke kelipatan berikutnya"></progress><p class="hint" id="next">520 views lagi untuk +<?= e(rupiah($rate)) ?></p></div>
    <p class="hint">Contoh <?= e(rupiah($rate)) ?> per 1.000 views. Tarif dan batas mengikuti tiap campaign.</p>
  </div>
</section>

<?php if ($faq): ?>
<section class="lp-section">
  <header class="lp-head" data-anim><span class="lp-kicker">Tanya jawab</span><h2>Yang sering ditanyakan</h2></header>
  <div class="faq lp-faq"><?php foreach ($faq as [$question, $answer]): ?><details class="card" name="faq" data-anim><summary><?= e($question) ?><?= icon('down') ?></summary><p class="text-soft"><?= e($answer) ?></p></details><?php endforeach ?></div>
</section>
<?php endif ?>

<?php if (!$user): ?>
<section class="lp-cta" data-anim>
  <h2>Siap mulai cari cuan?</h2>
  <p>Buat akun gratis dalam satu menit, hubungkan Threads, dan mulai posting.</p>
  <div class="actions"><?php if ($open): ?><a class="btn light large" href="/daftar"><?= e(setting('home_cta')) ?><?= icon('arrow') ?></a><?php endif ?><a class="btn outline large" href="#masuk">Sudah punya akun? Masuk</a></div>
</section>
<?php endif ?>
