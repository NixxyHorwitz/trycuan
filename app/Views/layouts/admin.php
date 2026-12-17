<?php
require ROOT . '/app/Views/partials/head.php';
// Lencana menu tidak boleh menjatuhkan seluruh panel, misalnya saat migrasi belum dijalankan.
$count = static function (callable $read): int {
    try {
        return (int) $read();
    } catch (\PDOException $error) {
        error_log('Lencana menu admin gagal: ' . $error->getMessage());
        return 0;
    }
};
try {
    $chatCounts = App\Controllers\Admin\ChatController::counts();
} catch (\PDOException $error) {
    error_log('Lencana live chat gagal: ' . $error->getMessage());
    $chatCounts = [];
}
$todo = ['insight' => $count([App\Models\ViewReport::class, 'pendingCount']), 'reviews' => $count([App\Models\Submission::class, 'pendingCount']), 'withdrawals' => $count([App\Models\Withdrawal::class, 'pendingCount']), 'fees' => $count([App\Services\EarlyClaim::class, 'pendingCount']), 'changes' => $count([App\Models\PayoutChange::class, 'pendingCount']), 'chat' => ($chatCounts['menunggu'] ?? 0) + ($chatCounts['antrean'] ?? 0)];
$pendingMigrations = App\Core\Migrations::pending();
$menu = [
    '' => [['overview', '/admin', 'grid', 'Ringkasan']],
    'Operasional' => [['reviews', '/admin/utas', 'file', 'Review utas'], ['insight', '/admin/insight', 'eye', 'Setoran views'], ['fees', '/admin/fee', 'coins', 'Pencairan fee'], ['withdrawals', '/admin/penarikan', 'bank', 'Penarikan'], ['changes', '/admin/rekening', 'wallet', 'Ganti rekening'], ['providers', '/admin/pencairan', 'wallet', 'Metode pencairan'], ['chat', '/admin/chat', 'chat', 'Live chat']],
    'Kelola' => [['campaign', '/admin/campaign', 'campaign', 'Campaign'], ['users', '/admin/user', 'users', 'Freelancer'], ['banner', '/admin/banner', 'layers', 'Banner'], ['announce', '/admin/pengumuman', 'bell', 'Pengumuman']],
    'Pertumbuhan' => [['seo', '/admin/seo', 'search', 'SEO'], ['traffic', '/admin/trafik', 'chart', 'Trafik']],
    'Pengawasan' => [['clicks', '/admin/klik', 'click', 'Log klik'], ['scraper', '/admin/scraper', 'activity', 'Scraper'], ['audit', '/admin/audit', 'history', 'Audit']],
    // Disambung dengan array_merge: kunci angka tidak boleh menimpa menu lain.
    'Sistem' => array_merge([['team', '/admin/tim', 'shield', 'Tim admin'], ['sessions', '/admin/sesi', 'lock', 'Sesi login'], ['data', '/admin/data', 'archive', 'Data manager'], ['settings', '/admin/pengaturan', 'settings', 'Pengaturan']], App\Services\DemoThreads::enabled() ? [['demo', '/admin/threads-demo', 'threads', 'Threads demo']] : []),
];
$side = static function () use ($menu, $active, $todo): void {
    foreach ($menu as $group => $items) {
        if ($group !== '') echo '<p>' . e($group) . '</p>';
        foreach ($items as [$key, $href, $ic, $label]) {
            echo '<a href="' . $href . '"' . ($active === $key ? ' aria-current="page"' : '') . '>' . icon($ic) . '<span>' . e($label) . '</span>' . (!empty($todo[$key]) ? '<b class="hot">' . (int) $todo[$key] . '</b>' : '') . '</a>';
        }
    }
};
?>
<body>
  <div class="shell" data-notify="/admin/chat/notif" data-notify-role="admin" data-notify-base="/admin/chat">
    <aside class="sidebar">
      <a class="brand" href="/admin"><?= brand('Admin') ?></a>
      <nav class="side-nav" aria-label="Menu admin"><?php $side() ?></nav>
      <div class="side-user">
        <a href="/admin/akun-saya"><?= avatar($user) ?><span class="min-w-0"><strong><?= e($user['name']) ?></strong><small>Admin</small></span></a>
        <form class="bare" method="post" action="/admin/keluar" data-turbo="false"><?= csrf_field() ?><button class="icon-btn" type="submit" aria-label="Keluar" title="Keluar"><?= icon('logout') ?></button></form>
      </div>
    </aside>
    <div>
      <header class="appbar">
        <a class="brand" href="/admin"><?= brand('Admin') ?></a>
        <button class="search-btn" type="button" data-open="palette"><?= icon('search') ?>Cari halaman, freelancer, campaign<kbd>Ctrl K</kbd></button>
        <span class="spacer hidden lg:block"></span>
        <button class="icon-btn sm:hidden!" type="button" data-open="palette" aria-label="Cari"><?= icon('search') ?></button>
        <?php require ROOT . '/app/Views/partials/theme.php' ?>
        <?php require ROOT . '/app/Views/partials/user_menu.php' ?>
      </header>
      <main class="content full" data-kicker="Admin">
        <?php if ($pendingMigrations): ?><div class="notice warn" role="alert"><?= icon('alert') ?><span><strong><?= count($pendingMigrations) ?> migrasi database belum dijalankan</strong> (<?= e(implode(', ', $pendingMigrations)) ?>). Beberapa fitur bisa error sampai kamu menjalankan <code>php database/migrate.php</code> di server.</span></div><?php endif ?>
        <?php require ROOT . '/app/Views/partials/flash.php' ?>
        <?= $content ?>
      </main>
    </div>
    <nav class="dock" aria-label="Menu bawah">
      <?php foreach ([['overview', '/admin', 'grid', 'Ringkasan'], ['reviews', '/admin/utas', 'file', 'Utas'], ['fees', '/admin/fee', 'coins', 'Fee'], ['withdrawals', '/admin/penarikan', 'bank', 'Penarikan']] as [$key, $href, $ic, $label]): ?>
      <a href="<?= $href ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= $label ?></span><?php if (!empty($todo[$key])): ?><b><?= (int) $todo[$key] ?></b><?php endif ?></a>
      <?php endforeach ?>
      <button type="button" data-open="drawer"><?= icon('menu') ?><span>Menu</span></button>
    </nav>
  </div>
  <?php $sheetMenu = $menu; $sheetBadges = $todo; $sheetSub = 'Admin'; $sheetLogout = '/admin/keluar'; require ROOT . '/app/Views/partials/menu_sheet.php' ?>
  <dialog class="modal palette" id="palette" aria-label="Pencarian cepat">
    <input id="palette-input" type="search" placeholder="Cari halaman, freelancer, campaign" autocomplete="off" aria-label="Kata kunci" maxlength="60">
    <ul id="palette-list"></ul>
    <p id="palette-none" hidden>Tidak ada yang cocok.</p>
  </dialog>
</body>
</html>
