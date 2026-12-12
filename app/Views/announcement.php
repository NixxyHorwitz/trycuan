<div class="page-head"><a class="back" href="/pengumuman"><?= icon('back') ?>Semua pengumuman</a></div>
<div class="work">
  <article class="sheet-doc">
    <header><div class="tags"><?php if ($note['level'] === 'penting'): ?><span class="pill warn">Penting</span><?php endif ?><span class="hint"><?= e(date('d/m/Y H:i', strtotime($note['created_at']))) ?> WIB</span></div><h1 class="mt-2"><?= e($note['title']) ?></h1></header>
    <div class="markdown"><?= $html ?></div>
  </article>
  <?php if ($others): ?>
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile blue"><?= icon('bell') ?></span><div><h2>Pengumuman lain</h2><p>Terbaru</p></div></div></div>
    <ul class="rows"><?php foreach (array_slice($others, 0, 5) as $r): ?><li><a href="/pengumuman/<?= (int) $r['id'] ?>"><span class="txt"><strong><?= e($r['title']) ?></strong><span><?= e(date('d/m/Y', strtotime($r['created_at']))) ?></span></span><?= icon('chevron') ?></a></li><?php endforeach ?></ul>
  </section>
  <?php endif ?>
</div>
