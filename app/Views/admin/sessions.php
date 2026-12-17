<?php
use App\Models\LoginSession;
$mine = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['user_id'] === (int) $user['id']));
$others = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['user_id'] !== (int) $user['id']));
$ago = static function (string $at): string {
    $s = max(0, time() - strtotime($at));
    if ($s < 60) return 'baru saja';
    if ($s < 3600) return intdiv($s, 60) . ' menit lalu';
    if ($s < 86400) return intdiv($s, 3600) . ' jam lalu';
    return intdiv($s, 86400) . ' hari lalu';
};
$list = static function (array $items, bool $showName) use ($current, $ago): void {
    if (!$items) { echo '<p class="hint p-5">Tidak ada sesi.</p>'; return; }
    echo '<ul class="session-list">';
    foreach ($items as $r) {
        $d = LoginSession::device($r['user_agent']);
        $here = $r['id'] === $current; ?>
    <li<?= $here ? ' class="here"' : '' ?>>
      <span class="session-ico"><?= icon($d['mobile'] ? 'phone' : 'monitor') ?></span>
      <div class="txt">
        <strong><?= e($d['browser'] . ' di ' . $d['os']) ?><?php if ($here): ?> <span class="pill good">Sesi ini</span><?php endif ?></strong>
        <?php if ($showName): ?><span><?= e($r['name']) ?> · <?= e($r['email']) ?></span><?php endif ?>
        <span>IP <?= e($r['ip'] ?: 'tidak tercatat') ?> · aktif <?= e($ago($r['last_seen_at'])) ?></span>
        <span>Masuk <?= $r['login_at'] ? e(date('d/m/Y H:i', strtotime($r['login_at']))) . ' WIB' : '-' ?> · berakhir <?= e(date('d/m H:i', (int) $r['expires_at'])) ?> WIB bila tidak dipakai</span>
        <details class="ua"><summary>Detail perangkat</summary><code><?= e($r['user_agent'] ?: 'Tidak ada') ?></code></details>
      </div>
      <form class="bare" method="post" action="/admin/sesi" data-confirm="<?= $here ? 'Akhiri sesi ini? Kamu akan keluar.' : 'Akhiri sesi di ' . e($d['browser'] . ' ' . $d['os']) . '?' ?>"><?= csrf_field() ?><input type="hidden" name="tindakan" value="akhiri"><input type="hidden" name="sesi" value="<?= e($r['id']) ?>"><button class="btn outline small" type="submit"><?= icon('logout') ?><?= $here ? 'Keluar' : 'Akhiri' ?></button></form>
    </li>
<?php }
    echo '</ul>';
};
?>
<div class="page-head row"><div><h1>Sesi login</h1><p>Perangkat tempat admin sedang masuk. Akhiri sesi yang tidak kamu kenali.</p></div>
  <?php if (count($mine) > 1): ?><form class="bare" method="post" action="/admin/sesi" data-confirm="Akhiri semua sesimu selain perangkat ini?"><?= csrf_field() ?><input type="hidden" name="tindakan" value="akhiri-lain"><button class="btn outline" type="submit"><?= icon('logout') ?>Akhiri sesi lain</button></form><?php endif ?>
</div>
<div class="stack">
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile blue"><?= icon('shield') ?></span><div><h2>Sesi kamu</h2><p><?= count($mine) ?> perangkat aktif</p></div></div></div>
    <?php $list($mine, false) ?>
  </section>
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile violet"><?= icon('users') ?></span><div><h2>Admin lain</h2><p><?= count($others) ?> sesi aktif</p></div></div></div>
    <?php $list($others, true) ?>
  </section>
  <p class="hint">Lama sesi diatur di <a href="/admin/pengaturan?grup=sesi">Pengaturan · Sesi dan password</a>.</p>
</div>
