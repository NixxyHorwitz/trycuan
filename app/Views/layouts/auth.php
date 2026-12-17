<?php $noCache = true; require ROOT . '/app/Views/partials/head.php'; $isAdmin = App\Core\Area::isAdmin(); $exampleRate = max(100, App\Models\Setting::int('home_rate')); ?>
<body>
  <div class="auth-page">
    <aside class="auth-side">
      <a class="brand" href="<?= $isAdmin ? '/admin' : '/' ?>"><?= brand($isAdmin ? 'Admin' : '') ?></a>
      <div class="auth-art" aria-hidden="true">
        <span class="auth-orbit"></span>
        <?php $mascotId = 'side'; require ROOT . '/app/Views/partials/mascot.php' ?>
        <?php if ($isAdmin): ?>
        <div class="auth-float f1"><small>Utas menunggu</small><strong>12</strong><span class="up">Tinjau sekarang</span></div>
        <div class="auth-float f2"><small>Klik valid hari ini</small><strong>1.284</strong><i class="bars"><b></b><b></b><b></b><b></b><b></b></i></div>
        <div class="auth-float f3"><span class="dot"></span>Penarikan dibayar<b><?= e(rupiah(15 * $exampleRate)) ?></b></div>
        <?php else: ?>
        <div class="auth-float f1"><small>Estimasi fee</small><strong><?= e(rupiah(12 * $exampleRate)) ?></strong><span class="up">12.400 views</span></div>
        <div class="auth-float f2"><small>Views 7 hari</small><strong>48,2rb</strong><i class="bars"><b></b><b></b><b></b><b></b><b></b></i></div>
        <div class="auth-float f3"><span class="dot"></span>Fee masuk saldo<b>+<?= e(rupiah(5 * $exampleRate)) ?></b></div>
        <?php endif ?>
      </div>
      <div>
        <?php if ($isAdmin): ?>
        <h2>Panel pengelola campaign</h2><p>Tinjau utas, periksa kualitas klik, dan proses pencairan dari satu tempat.</p>
        <?php else: ?>
        <h2><?= e(setting('home_title')) ?></h2><p><?= e(setting('home_lead')) ?></p>
        <ul class="auth-points"><li><?= icon('campaign') ?>Banyak campaign</li><li><?= icon('shield') ?>Rekening terenkripsi</li><li><?= icon('wallet') ?>Cair ke e-wallet</li></ul>
        <?php endif ?>
      </div>
    </aside>
    <main class="auth-main">
      <div class="auth-top">
        <a class="brand lg:hidden!" href="<?= $isAdmin ? '/admin' : '/' ?>"><?= brand($isAdmin ? 'Admin' : '') ?></a>
        <?php require ROOT . '/app/Views/partials/theme.php' ?>
      </div>
      <?php if (!$isAdmin): ?>
      <div class="auth-mini lg:hidden!" aria-hidden="true">
        <?php $mascotId = 'mini'; require ROOT . '/app/Views/partials/mascot.php' ?>
        <p><strong><?= e(setting('home_title')) ?></strong><span>Gratis · ikut campaign · cair ke e-wallet</span></p>
      </div>
      <?php endif ?>
      <div class="auth-body"><?= $content ?></div>
      <?php if (!$isAdmin): ?>
      <?php $shown = App\Models\PayoutProvider::showcase(); if ($shown): ?><div class="auth-wallets"><span>Tarik saldo ke</span><?php $size = 'sm'; foreach ($shown as ['code' => $provider]) require ROOT . '/app/Views/partials/wallet_logo.php'; unset($size) ?><span>dan lainnya</span></div><?php endif ?>
      <?php endif ?>
    </main>
  </div>
</body>
</html>
