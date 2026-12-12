<?php
require ROOT . '/app/Views/partials/head.php';
$unread = $active === 'notice' ? 0 : App\Models\Announcement::unread($user);
// Mode satu campaign: menu Campaign langsung ke detailnya.
$campaignHref = ($focus = App\Models\Campaign::focus()) ? "/campaign/$focus" : '/campaign';
$menu = [
    'Kerja' => [['dashboard', '/dashboard', 'grid', 'Beranda'], ['campaign', $campaignHref, 'campaign', 'Campaign'], ['posts', '/utas', 'file', 'Utas'], ['insight', '/insight', 'activity', 'Insight']],
    'Akun' => [['account', '/akun-threads', 'threads', 'Akun Threads'], ['balance', '/saldo', 'wallet', 'Saldo'], ['profile', '/profil', 'user', 'Profil dan keamanan']],
    'Bantuan' => [['guide', '/panduan', 'book', 'Panduan'], ['notice', '/pengumuman', 'bell', 'Pengumuman']],
];
$dock = [['dashboard', '/dashboard', 'grid', 'Beranda'], ['campaign', $campaignHref, 'campaign', 'Campaign'], ['posts', '/utas', 'file', 'Utas'], ['insight', '/insight', 'activity', 'Insight'], ['balance', '/saldo', 'wallet', 'Saldo']];
?>
<body>
  <div class="shell">
    <aside class="sidebar">
      <a class="brand" href="/dashboard"><?= brand() ?></a>
      <nav class="side-nav" aria-label="Menu utama">
        <?php foreach ($menu as $group => $items): ?>
        <p><?= e($group) ?></p>
        <?php foreach ($items as [$key, $href, $ic, $label]): ?>
        <a href="<?= $href ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span><?php if ($key === 'notice' && $unread): ?><b class="hot"><?= min(99, $unread) ?></b><?php endif ?></a>
        <?php endforeach ?>
        <?php endforeach ?>
      </nav>
      <div class="side-tools"><?php if (setting('contact_url') !== ''): ?><a class="text-btn" href="<?= e(setting('contact_url')) ?>" target="_blank" rel="noopener noreferrer"><?= icon('send') ?>Bantuan</a><?php else: ?><span class="mr-auto"></span><?php endif ?><?php require ROOT . '/app/Views/partials/theme.php' ?></div>
      <div class="side-user">
        <a href="/profil"><?= avatar($user) ?><span class="min-w-0"><strong><?= e($user['name']) ?></strong><small><?= e($user['email']) ?></small></span></a>
        <form class="bare" method="post" action="/keluar" data-turbo="false"><?= csrf_field() ?><button class="icon-btn" type="submit" aria-label="Keluar" title="Keluar"><?= icon('logout') ?></button></form>
      </div>
    </aside>
    <div>
      <header class="appbar">
        <a class="brand" href="/dashboard"><?= brand() ?></a>
        <span class="spacer hidden lg:block"></span>
        <span class="lg:hidden"><?php require ROOT . '/app/Views/partials/theme.php' ?></span>
        <a class="icon-btn" href="/pengumuman" aria-label="Pengumuman<?= $unread ? ", $unread belum dibaca" : '' ?>"><?= icon('bell') ?><?php if ($unread): ?><span class="count"><?= min(99, $unread) ?></span><?php endif ?></a>
        <?php require ROOT . '/app/Views/partials/user_menu.php' ?>
      </header>
      <main class="content" data-kicker="Freelancer">
        <?php require ROOT . '/app/Views/partials/flash.php' ?>
        <?= $content ?>
      </main>
    </div>
    <nav class="dock" aria-label="Menu bawah">
      <?php foreach ($dock as [$key, $href, $ic, $label]): ?>
      <a href="<?= $href ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= $label ?></span></a>
      <?php endforeach ?>
    </nav>
  </div>
</body>
</html>
