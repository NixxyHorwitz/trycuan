<?php
/** Galeri contoh kerja campaign. Variabel: $examples (CampaignExample::forCampaign). Ketuk gambar untuk memperbesar. */
if (!$examples) return;
?>
<section class="card ex-card" id="contoh-kerja">
  <div class="card-head"><div class="head"><span class="tile green"><?= icon('star') ?></span><div><h2>Contoh kerja</h2><p>Acuan hasil yang diharapkan. Tetap tulis dengan gayamu sendiri.</p></div></div></div>
  <ul class="ex-grid">
    <?php foreach ($examples as $x): $src = App\Services\SiteImage::url($x['image']); ?>
    <li><button type="button" data-ex="<?= e($src) ?>" data-ex-caption="<?= e((string) $x['caption']) ?>" aria-label="Perbesar contoh kerja<?= $x['caption'] ? ': ' . e($x['caption']) : '' ?>"><img src="<?= e($src) ?>" alt="" loading="lazy"></button><?php if ($x['caption']): ?><p><?= e($x['caption']) ?></p><?php endif ?></li>
    <?php endforeach ?>
  </ul>
</section>
<dialog class="ex-view" id="ex-view" aria-label="Contoh kerja"><button class="icon-btn" type="button" data-close aria-label="Tutup"><?= icon('close') ?></button><img alt=""><p></p></dialog>
