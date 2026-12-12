<div class="page-head"><h1>Pengumuman</h1></div>
<?php if (!$rows): ?><section class="empty"><?= icon('bell') ?><h2>Belum ada pengumuman</h2><p>Kabar campaign dan pembayaran akan muncul di sini.</p></section><?php endif ?>
<div class="notice-list">
  <?php foreach ($rows as $i => $r): $new = (int) $r['id'] > $seen; $opened = in_array((int) $r['id'], $read, true); $text = trim((string) preg_replace('/[#*>`\[\]_-]+/', ' ', $r['body'])); ?>
  <a class="card notice-card<?= $i === 0 ? ' lead' : '' ?><?= $opened ? '' : ' unread' ?>" href="/pengumuman/<?= (int) $r['id'] ?>">
    <span class="tile <?= $r['level'] === 'penting' ? 'amber' : 'blue' ?>"><?= icon($r['level'] === 'penting' ? 'alert' : 'bell') ?></span>
    <span class="txt">
      <span class="tags"><?php if ($r['level'] === 'penting'): ?><span class="pill warn">Penting</span><?php endif ?><?php if ($new): ?><span class="pill good">Baru</span><?php endif ?><span class="hint"><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?> WIB</span></span>
      <strong><?= e($r['title']) ?></strong>
      <span class="excerpt"><?= e(mb_substr($text, 0, 220)) ?></span>
    </span>
    <?= icon('chevron') ?>
  </a>
  <?php endforeach ?>
</div>
