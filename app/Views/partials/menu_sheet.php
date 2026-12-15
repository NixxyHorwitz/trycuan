<?php
/**
 * Menu HP: lembar dari bawah, menggantikan sidebar di layar kecil.
 * Variabel: $user, $sheetMenu (grup => [[kunci, href, ikon, label]]), $sheetBadges (kunci => angka), $active,
 * $sheetSub (teks di bawah nama), $sheetLogout (action form keluar).
 */
$short = ['Profil dan keamanan' => 'Profil', 'Akun Threads' => 'Threads', 'Metode pencairan' => 'Metode', 'Pencairan fee' => 'Fee', 'Setoran views' => 'Setoran', 'Review utas' => 'Review', 'Threads demo' => 'Demo', 'Sesi login' => 'Sesi', 'Tim admin' => 'Tim', 'Data manager' => 'Data', 'Ganti rekening' => 'Rekening'];
// Satu kisi rata tanpa judul grup: lebih ringkas di layar kecil.
$grouped = false;
// Warna ikon per menu supaya kisi tidak monoton; menu lain bergiliran memakai palet.
$hues = ['dashboard' => 'orange', 'overview' => 'orange', 'campaign' => 'violet', 'posts' => 'blue', 'reviews' => 'blue', 'views' => 'teal', 'insight' => 'pink', 'account' => 'ink', 'demo' => 'ink', 'balance' => 'green', 'fees' => 'green', 'withdrawals' => 'amber', 'providers' => 'teal', 'profile' => 'violet', 'tutorial' => 'amber', 'guide' => 'blue', 'notice' => 'pink', 'history' => 'teal', 'users' => 'violet', 'banner' => 'pink', 'announce' => 'amber', 'seo' => 'teal', 'traffic' => 'blue', 'settings' => 'ink', 'data' => 'pink', 'changes' => 'blue', 'sessions' => 'teal', 'team' => 'violet', 'audit' => 'amber', 'clicks' => 'orange', 'scraper' => 'green'];
$palette = ['orange', 'violet', 'blue', 'teal', 'pink', 'green', 'amber'];
// Live chat ditarik keluar dari kisi dan dipajang sebagai kartu utama.
$feature = null;
foreach ($sheetMenu as $group => $items) {
    foreach ($items as $i => $item) {
        if ($item[0] === 'chat') {
            $feature = $item;
            unset($sheetMenu[$group][$i]);
        }
    }
}
$n = 0;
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
    <?php if ($feature): [$key, $href, , $label] = $feature; $badge = (int) ($sheetBadges[$key] ?? 0); ?>
    <a class="sheet-feature" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
      <span class="sheet-feature-ic"><?= icon('chat') ?><i aria-hidden="true"></i></span>
      <span class="min-w-0"><strong>Live chat</strong><small><?= $badge ? $badge . ' menunggu balasan' : 'Tanya Asisten AI atau admin' ?></small></span>
      <?php if ($badge): ?><b><?= min(99, $badge) ?></b><?php else: ?><?= icon('chevron') ?><?php endif ?>
    </a>
    <?php endif ?>
    <?php if (!$grouped): ?><div class="sheet-grid"><?php endif ?>
    <?php foreach ($sheetMenu as $group => $items): ?>
      <?php if ($grouped): ?><?php if ($group !== ''): ?><p class="sheet-label"><?= e($group) ?></p><?php endif ?><div class="sheet-grid"><?php endif ?>
      <?php foreach ($items as [$key, $href, $ic, $label]): ?>
      <a class="sheet-tile" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><i class="hue-<?= $hues[$key] ?? $palette[$n % count($palette)] ?>"><?= icon($ic) ?></i><?php $n++ ?><span><?= e($short[$label] ?? $label) ?></span><?php if (!empty($sheetBadges[$key])): ?><b><?= min(99, (int) $sheetBadges[$key]) ?></b><?php endif ?></a>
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
