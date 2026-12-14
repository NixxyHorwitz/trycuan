<?php
/**
 * Menu HP: lembar dari bawah, menggantikan sidebar di layar kecil.
 * Variabel: $user, $sheetMenu (grup => [[kunci, href, ikon, label]]), $sheetBadges (kunci => angka), $active,
 * $sheetSub (teks di bawah nama), $sheetLogout (action form keluar).
 */
$short = ['Profil dan keamanan' => 'Profil', 'Akun Threads' => 'Threads', 'Metode pencairan' => 'Metode', 'Pencairan fee' => 'Fee', 'Setoran views' => 'Setoran', 'Review utas' => 'Review', 'Threads demo' => 'Demo', 'Sesi login' => 'Sesi', 'Tim admin' => 'Tim'];
// Satu kisi rata tanpa judul grup: lebih ringkas di layar kecil.
$grouped = false;
?>
<dialog class="sheet-menu" id="drawer" aria-label="Menu">
  <button class="sheet-grab" type="button" data-close aria-label="Tutup menu"></button>
  <div class="sheet-head">
    <?= avatar($user) ?>
    <div class="min-w-0"><strong><?= e($user['name']) ?></strong><small><?= e($sheetSub) ?></small></div>
    <form class="bare" method="post" action="<?= e($sheetLogout) ?>" data-turbo="false"><?= csrf_field() ?><button class="btn outline small" type="submit">Keluar</button></form>
    <button class="icon-btn" type="button" data-close aria-label="Tutup menu"><?= icon('close') ?></button>
  </div>
  <nav class="sheet-body" aria-label="Semua menu">
    <?php if (!$grouped): ?><div class="sheet-grid"><?php endif ?>
    <?php foreach ($sheetMenu as $group => $items): ?>
      <?php if ($grouped): ?><?php if ($group !== ''): ?><p class="sheet-label"><?= e($group) ?></p><?php endif ?><div class="sheet-grid"><?php endif ?>
      <?php foreach ($items as [$key, $href, $ic, $label]): ?>
      <a class="sheet-tile" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($short[$label] ?? $label) ?></span><?php if (!empty($sheetBadges[$key])): ?><b><?= min(99, (int) $sheetBadges[$key]) ?></b><?php endif ?></a>
      <?php endforeach ?>
      <?php if ($grouped): ?></div><?php endif ?>
    <?php endforeach ?>
    <?php if (!$grouped): ?></div><?php endif ?>
  </nav>
  <div class="sheet-rows">
    <button class="sheet-row" type="button" data-theme-toggle><?= icon('moon') ?><span>Tema gelap</span><i class="switch" aria-hidden="true"></i></button>
    <?php if (setting('contact_url') !== ''): ?><a class="sheet-row" href="<?= e(setting('contact_url')) ?>" target="_blank" rel="noopener noreferrer"><?= icon('send') ?><span>Hubungi bantuan</span><?= icon('external') ?></a><?php endif ?>
  </div>
</dialog>
