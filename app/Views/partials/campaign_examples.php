<?php
/**
 * Galeri contoh kerja campaign. Variabel: $examples (CampaignExample::forCampaign), $campaign.
 * Tampilan (rasio, kolom, fokus) diatur admin per campaign. Ketuk gambar untuk memperbesar.
 */
if (!$examples) return;
$layout = App\Models\CampaignExample::layout($campaign, $examples);
?>
<section class="card ex-card" id="contoh-kerja">
  <div class="card-head"><div class="head"><span class="tile green"><?= icon('star') ?></span><div><h2>Contoh kerja</h2><p>Acuan hasil yang diharapkan. Tetap tulis dengan gayamu sendiri.</p></div></div></div>
  <ul class="ex-grid <?= e($layout['class']) ?>" data-ex-group>
    <?php foreach ($examples as $x): $src = App\Services\SiteImage::url($x['image']); ?>
    <li><button type="button" data-ex="<?= e($src) ?>" data-ex-caption="<?= e((string) $x['caption']) ?>" aria-label="Perbesar contoh kerja<?= $x['caption'] ? ': ' . e($x['caption']) : '' ?>"><img src="<?= e($src) ?>" alt="" loading="lazy"<?= $x['width'] ? ' width="' . (int) $x['width'] . '" height="' . (int) $x['height'] . '"' : '' ?>></button><?php if ($x['caption']): ?><p><?= e($x['caption']) ?></p><?php endif ?></li>
    <?php endforeach ?>
  </ul>
</section>
<?php require ROOT . '/app/Views/partials/image_viewer.php' ?>
