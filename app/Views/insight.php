<?php use App\Models\ShortLink; ?>
<div class="page-head row"><div><h1>Insight</h1></div><?php if ($insight): ?><span class="live-dot" data-live-status>Langsung</span><?php endif ?></div>
<?php if (!$account): ?><section class="empty"><?= icon('threads') ?><h2>Hubungkan akun Threads dulu</h2><p>Klik link pribadimu dan views utas akan terlihat di sini.</p><a class="btn primary" href="/akun-threads">Verifikasi akun</a></section>
<?php elseif (!$insight): ?><section class="empty"><?= icon('activity') ?><h2>Belum ada data</h2><p>Insight muncul setelah kamu ikut campaign dan link di bio mulai diklik.</p><a class="btn primary" href="/campaign">Lihat campaign</a></section>
<?php else: ?>
<?php if (count($parts) > 1): ?><div class="chips"><?php foreach ($parts as $p): ?><a class="chip" href="/insight?campaign=<?= (int) $p['campaign_id'] ?>" data-turbo-action="replace"<?= (int) $p['campaign_id'] === (int) $campaign['id'] ? ' aria-current="true"' : '' ?>><?= e($p['title']) ?></a><?php endforeach ?></div><?php endif ?>
<div class="news"><span class="pill"><?= icon('link') ?></span><strong id="my-link"><?= e(ShortLink::url($link)) ?></strong><span class="hint hidden sm:inline"><?= e($campaign['title']) ?></span><button class="more ml-auto" type="button" data-copy="my-link"><?= icon('copy') ?>Salin</button></div>
<section id="insight-live" data-live="/insight/langsung?campaign=<?= (int) $campaign['id'] ?>" aria-live="polite">
  <?php require ROOT . '/app/Views/partials/insight_live.php' ?>
</section>
<?php endif ?>
