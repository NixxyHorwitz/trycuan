<?php
require ROOT . '/app/Views/partials/head.php';
$unread = $active === 'notice' ? 0 : App\Models\Announcement::unread($user);
// Mode satu campaign: menu Campaign langsung ke detailnya.
$campaignHref = ($focus = App\Models\Campaign::focus()) ? "/campaign/$focus" : '/campaign';
$menu = [
    'Kerja' => [['dashboard', '/dashboard', 'grid', 'Beranda'], ['campaign', $campaignHref, 'campaign', 'Campaign'], ['posts', '/utas', 'file', 'Utas'], ['views', '/views', 'upload', 'Update views'], ['insight', '/insight', 'activity', 'Insight']],
    'Akun' => [['account', '/akun-threads', 'threads', 'Akun Threads'], ['balance', '/saldo', 'wallet', 'Saldo'], ['history', '/riwayat', 'history', 'Riwayat'], ['profile', '/profil', 'user', 'Profil dan keamanan']],
    'Bantuan' => [['chat', '/chat', 'chat', 'Live chat'], ['tutorial', '/tutorial', 'layers', 'Tutorial'], ['guide', '/panduan', 'book', 'Panduan'], ['notice', '/pengumuman', 'bell', 'Pengumuman']],
];
$dock = [['dashboard', '/dashboard', 'grid', 'Beranda'], ['campaign', $campaignHref, 'campaign', 'Campaign'], ['posts', '/utas', 'file', 'Utas'], ['balance', '/saldo', 'wallet', 'Saldo']];
$side = static function () use ($menu, $active, $unread): void {
    foreach ($menu as $group => $items) {
        echo '<p>' . e($group) . '</p>';
        foreach ($items as [$key, $href, $ic, $label]) {
            echo '<a href="' . $href . '"' . ($active === $key ? ' aria-current="page"' : '') . '>' . icon($ic) . '<span>' . e($label) . '</span>' . ($key === 'notice' && $unread ? '<b class="hot">' . min(99, $unread) . '</b>' : '') . '</a>';
        }
    }
};
?>
<body>
  <?php $chatOn = App\Services\LiveChat::enabled(); ?>
  <div class="shell"<?= $chatOn ? ' data-notify="/chat/notif" data-notify-role="user"' : '' ?>>
    <aside class="sidebar">
      <a class="brand" href="/dashboard"><?= brand() ?></a>
      <nav class="side-nav" aria-label="Menu utama"><?php $side() ?></nav>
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
        <?php if ($user && $user['role'] !== 'admin') require ROOT . '/app/Views/partials/post_news.php' ?>
        <?= $content ?>
      </main>
    </div>
    <?php if ($chatOn && $active !== 'chat'): ?><a class="chat-fab" href="/chat" aria-label="Buka live chat"><?= icon('chat') ?><span>Chat</span><b data-fab-count hidden>0</b></a><?php endif ?>
    <nav class="dock" aria-label="Menu bawah">
      <?php foreach ($dock as [$key, $href, $ic, $label]): ?>
      <a href="<?= $href ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= $label ?></span></a>
      <?php endforeach ?>
      <button type="button" data-open="drawer"<?= in_array($active, array_column($dock, 0), true) ? '' : ' aria-current="page"' ?>><?= icon('menu') ?><span>Menu</span><?php if ($unread): ?><b><?= min(99, $unread) ?></b><?php endif ?></button>
    </nav>
  </div>
  <?php $sheetMenu = $menu; $sheetBadges = ['notice' => $unread]; $sheetSub = $user['email']; $sheetLogout = '/keluar'; require ROOT . '/app/Views/partials/menu_sheet.php' ?>
</body>
</html>
