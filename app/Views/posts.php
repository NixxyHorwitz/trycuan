<?php
use App\Services\ViewReports;
$link = static fn (array $over): string => '/utas' . (($q = http_build_query(array_filter($over + ['status' => $status, 'campaign' => $campaign ?: '', 'cari' => $text]))) ? "?$q" : '');
$tabs = ['' => ['Semua', $stats['total']], 'pending' => ['Menunggu', $stats['pending']], 'approved' => ['Disetujui', $stats['approved']], 'rejected' => ['Ditolak', $stats['rejected']], 'kosong' => ['Belum ada views', $stats['blank']]];
?>
<div class="page-head"><h1>Utas</h1></div>
<?php if (!$account): ?><section class="empty"><?= icon('threads') ?><h2>Hubungkan akun Threads dulu</h2><p>Utas yang kamu kirim akan terkumpul di sini.</p><a class="btn primary" href="/akun-threads">Verifikasi akun</a></section>
<?php else: ?>
<div class="kpis">
  <div class="kpi"><span><?= icon('file') ?>Terkirim</span><strong><?= angka($stats['total']) ?></strong><small><?= angka($stats['pending']) ?> menunggu review</small></div>
  <div class="kpi"><span><?= icon('check') ?>Disetujui</span><strong><?= angka($stats['approved']) ?></strong><small><?= angka($stats['rejected']) ?> ditolak</small></div>
  <div class="kpi"><span><?= icon('eye') ?>Views dihitung</span><strong><?= angka($stats['views']) ?></strong><small>dari utas disetujui</small></div>
  <a class="kpi<?= $stats['blank'] ? ' todo' : '' ?>" href="/views"><span><?= icon('upload') ?>Belum ada views</span><strong><?= angka($stats['blank']) ?></strong><small>update lewat screenshot</small></a>
</div>
<div class="posts-layout gap">
  <aside class="posts-side">
    <section class="card submit-mini" id="kirim">
      <div class="submit-mini-head"><span class="tile"><?= icon('send') ?></span><div class="min-w-0"><strong>Kirim utas</strong><small><?= $current ? e($current['title']) : 'Belum ikut campaign' ?></small></div></div>
      <?php if (!$current): ?><a class="btn primary small" href="/campaign">Lihat campaign</a>
      <?php elseif (!$open): ?><p class="hint">Campaign ini sedang tidak menerima utas.</p>
      <?php elseif (!$linked): ?><p class="hint">Pasang link di bio Threads dulu.</p><a class="btn primary small" href="/akun-threads#link">Pasang link</a>
      <?php else: ?>
        <?php if ($form): ?><p class="error" role="alert"><?= e($form['error']) ?></p><?php endif ?>
        <form class="bare submit-row" method="post" action="/campaign/<?= (int) $current['id'] ?>/utas" data-once="Memeriksa...">
          <?= csrf_field() ?><input type="hidden" name="kembali" value="utas">
          <input name="url" value="<?= e($form['url'] ?? '') ?>" aria-label="Link utas" required <?= App\Services\Threads\PostLink::FIELD ?>>
          <button class="btn primary" type="submit" aria-label="Kirim utas"><?= icon('send') ?></button>
        </form>
      <?php endif ?>
    </section>
    <a class="doc-banner" href="/views"><span class="tile amber"><?= icon('upload') ?></span><span><strong>Update views</strong><small><?= $stats['blank'] ? angka($stats['blank']) . ' utas belum ada views. Kirim screenshot insight.' : 'Kirim screenshot insight terbaru' ?></small></span><?= icon('chevron') ?></a>
  </aside>
  <section class="posts-main">
    <form class="toolbar bare" method="get" action="/utas" data-turbo-action="replace">
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <div class="search"><?= icon('search') ?><input type="search" name="cari" value="<?= e($text) ?>" placeholder="Cari isi utas" aria-label="Cari isi utas" maxlength="60"></div>
      <?php if (count($campaigns) > 1): ?><select name="campaign" data-submit aria-label="Campaign"><option value="0">Semua campaign</option><?php foreach ($campaigns as $c): ?><option value="<?= (int) $c['campaign_id'] ?>"<?= $campaign === (int) $c['campaign_id'] ? ' selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach ?></select><?php endif ?>
    </form>
    <div class="chips"><?php foreach ($tabs as $key => [$label, $n]): ?><a class="chip" href="<?= e($link(['status' => $key])) ?>" data-turbo-action="replace"<?= $status === $key ? ' aria-current="true"' : '' ?>><?= $label ?> <b><?= angka($n) ?></b></a><?php endforeach ?></div>
    <?php if (!$stats['total']): ?><section class="empty"><?= icon('file') ?><h2>Belum ada utas</h2><p>Utas yang kamu kirim akan muncul di sini, lengkap dengan statusnya.</p></section>
    <?php elseif (!$posts): ?><section class="empty"><?= icon('search') ?><p>Tidak ada utas yang cocok.</p></section><?php endif ?>
    <div class="post-list" data-post-list data-csrf="<?= e(App\Core\Csrf::token()) ?>">
    <?php foreach ($posts as $p):
        $st = $p['status'];
        $views = $p['views'] === null ? null : (int) $p['views'];
        $counted = $st === 'approved' && $p['missing_at'] === null && $views !== null;
        // Urutan: terkirim, ditinjau admin, views terbaca, dihitung ke fee.
        $steps = [
            ['Terkirim', 'done'],
            [$st === 'pending' ? 'Ditinjau admin' : ($st === 'rejected' ? 'Ditolak' : 'Disetujui'), $st === 'pending' ? 'now' : ($st === 'rejected' ? 'fail' : 'done')],
            ['Views terbaca', $st !== 'approved' ? '' : ($views !== null ? 'done' : 'now')],
            ['Dihitung ke fee', $counted ? 'done' : ''],
        ];
        $day = $views !== null && $p['views_day'] !== null ? max(0, $views - (int) $p['views_day']) : null;
        $fee = $views !== null ? (int) floor($views / 1000 * (int) $p['rate_snapshot']) : 0;
        $rate = $views && $p['likes'] !== null ? $p['likes'] / $views * 100 : null;
        $refreshable = $st !== 'rejected' && App\Services\ViewRefresher::allowed(['status' => $p['campaign_status'], 'ends_at' => $p['ends_at']]);
        $report = ViewReports::open(['status' => $p['campaign_status'], 'starts_at' => $p['starts_at'], 'ends_at' => $p['ends_at']]) && $st !== 'rejected';
        $ago = $p['last_checked_at'] ? max(0, time() - strtotime($p['last_checked_at'])) : null;
    ?>
    <article class="card post p2">
      <header class="p2-head">
        <a class="p2-camp" href="/campaign/<?= (int) $p['campaign_id'] ?>"><?= e($p['title']) ?></a>
        <span class="tag<?= ['approved' => ' good', 'rejected' => ' fail'][$st] ?? ' wait' ?>"><?= ['pending' => 'Menunggu review', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$st] ?></span>
      </header>
      <p class="post-text"><?= e($p['excerpt'] !== '' ? $p['excerpt'] : 'Utas tanpa teks') ?></p>
      <dl class="p2-stats">
        <div class="main"><dt><?= icon('eye') ?>Views</dt><dd><?= $views === null ? '-' : angka($views) ?><?php if ($day): ?><small class="up">+<?= angka($day) ?> 24 jam</small><?php endif ?></dd></div>
        <div><dt><?= icon('star') ?>Suka</dt><dd><?= $p['likes'] === null ? '-' : angka((int) $p['likes']) ?><?php if ($rate !== null): ?><small><?= number_format($rate, 1, ',', '.') ?>%</small><?php endif ?></dd></div>
        <div><dt><?= icon('coins') ?>Estimasi fee</dt><dd><?= $st === 'rejected' ? '-' : e(rupiah($fee)) ?></dd></div>
        <div><dt><?= icon('clock') ?>Dicek</dt><dd class="sm"><?= $ago === null ? 'Belum' : ($ago < 60 ? 'Baru saja' : ($ago < 3600 ? intdiv($ago, 60) . ' mnt lalu' : ($ago < 86400 ? intdiv($ago, 3600) . ' jam lalu' : e(date('d/m H:i', strtotime($p['last_checked_at'])))))) ?><?php if ($p['view_source'] === 'insight' && $views !== null): ?><small>Insight</small><?php endif ?></dd></div>
      </dl>
      <ol class="p2-steps"><?php foreach ($steps as $i => [$name, $state]): ?><li class="<?= $state ?>"><i><?= $state === 'fail' ? icon('close') : ($state === 'done' ? icon('check') : $i + 1) ?></i><span><?= e($name) ?></span></li><?php endforeach ?></ol>
      <?php if ($p['reject_reason']): ?><p class="error">Alasan: <?= e($p['reject_reason']) ?></p><?php endif ?>
      <?php if ($p['missing_at']): ?><p class="error">Utas tidak ditemukan di Threads, jadi tidak dihitung.</p><?php elseif ($p['last_error'] && $st !== 'rejected'): ?><p class="hint">Terakhir gagal dibaca: <?= e($p['last_error']) ?></p><?php endif ?>
      <footer class="p2-foot">
        <span class="hint">Diposting <?= e(date('d/m/Y H:i', strtotime($p['posted_at']))) ?></span>
        <div class="actions">
          <?php if ($refreshable): ?><button class="btn outline small" type="button" data-post-refresh="<?= (int) $p['id'] ?>"><?= icon('refresh') ?><span>Perbarui</span></button><?php endif ?>
          <?php if ($p['reported']): ?><span class="tag wait">Setoran ditinjau</span><?php elseif ($report && $views === null): ?><a class="btn outline small" href="/views#utas-<?= (int) $p['id'] ?>"><?= icon('upload') ?>Setor views</a><?php endif ?>
          <a class="btn ghost small" href="https://www.threads.com/@<?= e($account['username']) ?>/post/<?= e($p['post_code']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external') ?>Buka</a>
        </div>
      </footer>
    </article>
    <?php endforeach ?>
    </div>
    <?php if ($pages > 1): ?><nav class="pager" aria-label="Halaman"><?php if ($page > 1): ?><a class="btn outline" href="<?= e($link(['halaman' => $page - 1])) ?>">Sebelumnya</a><?php else: ?><span></span><?php endif ?><span class="hint"><?= $page ?> dari <?= $pages ?></span><?php if ($page < $pages): ?><a class="btn outline" href="<?= e($link(['halaman' => $page + 1])) ?>">Berikutnya</a><?php else: ?><span></span><?php endif ?></nav><?php endif ?>
  </section>
</div>
<?php endif ?>
