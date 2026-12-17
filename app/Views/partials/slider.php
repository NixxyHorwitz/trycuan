<?php
/** Variabel: $slides (title, image_desktop, image_mobile, href opsional), $label */
use App\Services\SiteImage;
if (!$slides) return;
?>
<section class="slider" data-slider aria-roledescription="carousel" aria-label="<?= e($label) ?>">
  <div class="slides" data-slides>
    <?php foreach ($slides as $i => $s): $href = $s['href'] ?? null; $tag = $href ? 'a' : 'div'; ?>
    <<?= $tag ?> class="slide"<?= $href ? ' href="' . e($href) . '"' . (str_starts_with($href, 'https:') ? ' target="_blank" rel="noopener"' : '') . ' data-turbo="false"' : '' ?> aria-roledescription="slide" aria-label="<?= $i + 1 ?> dari <?= count($slides) ?>">
      <picture><source media="(max-width: 639px)" srcset="<?= e(SiteImage::url($s['image_mobile'] ?: $s['image_desktop'])) ?>"><img src="<?= e(SiteImage::url($s['image_desktop'])) ?>" alt="<?= e($s['title']) ?>" width="1500" height="500"<?= $i ? ' loading="lazy" decoding="async"' : ' fetchpriority="high"' ?>></picture>
    </<?= $tag ?>>
    <?php endforeach ?>
  </div>
  <?php if (count($slides) > 1): ?>
  <div class="slider-dots" role="tablist"><?php foreach ($slides as $i => $s): ?><button type="button" role="tab" data-go="<?= $i ?>" aria-label="Gambar <?= $i + 1 ?>"<?= $i ? '' : ' aria-selected="true"' ?>></button><?php endforeach ?></div>
  <button class="slider-arrow prev" type="button" data-step="-1" aria-label="Sebelumnya"><?= icon('back') ?></button><button class="slider-arrow next" type="button" data-step="1" aria-label="Berikutnya"><?= icon('arrow') ?></button>
  <?php endif ?>
</section>
