<?php
/** Halaman depan: masuk lebih dulu, lalu informasi TryCuan. Tanpa tautan campaign, tutorial, atau panduan. */
require ROOT . '/app/Views/partials/head.php';
?>
<body class="landing-body">
  <div class="lp-bg" aria-hidden="true"><i></i><i></i><i></i></div>
  <header class="lp-top">
    <a class="brand" href="/"><?= brand() ?></a>
    <nav aria-label="Akun">
      <?php require ROOT . '/app/Views/partials/theme.php' ?>
      <?php if ($user): ?><a class="btn primary small" href="<?= App\Core\Area::home() ?>">Buka beranda</a>
      <?php elseif (App\Models\Setting::int('register_open')): ?><a class="btn outline small" href="/daftar">Daftar</a><?php endif ?>
    </nav>
  </header>
  <main class="landing"><?= $content ?></main>
  <footer class="lp-foot">
    <div><strong><?= e(setting('site_name')) ?></strong><?php if (setting('footer_text') !== ''): ?><p><?= e(setting('footer_text')) ?></p><?php endif ?></div>
    <nav aria-label="Kaki halaman"><a href="/privasi">Privasi</a>
    <?php if (setting('contact_email') !== ''): ?><a href="mailto:<?= e(setting('contact_email')) ?>">Email</a><?php endif ?>
    <?php if (setting('contact_url') !== ''): ?><a href="<?= e(setting('contact_url')) ?>" target="_blank" rel="noopener noreferrer">Bantuan</a><?php endif ?>
    <?php foreach (App\Services\Seo::SOCIALS as $key => $label): if (setting("social_$key") === '') continue; ?><a href="<?= e(setting("social_$key")) ?>" target="_blank" rel="me noopener noreferrer"><?= e($label) ?></a><?php endforeach ?></nav>
  </footer>
</body>
</html>
