<?php
/** Variabel: $steps (file, part, title, text), $parts */
$shown = array_values(array_filter($steps, static fn (array $s): bool => is_file(ROOT . "/public/assets/tutorial/{$s['file']}.webp")));
$total = count($shown);
// Indeks langkah pertama tiap bagian, untuk tombol lompat.
$starts = [];
foreach ($shown as $i => $s) {
    $key = array_search($s['part'], $parts, true);
    if ($key !== false && !isset($starts[$key])) $starts[$key] = $i;
}
?>
<section class="tut-head">
  <div>
    <p class="eyebrow">Tutorial</p>
    <h1>Mulai dapat fee dari <span class="accent">utas Threads</span></h1>
    <p class="lead"><?= $total ?> langkah singkat. Geser gambar atau tekan Lanjut.</p>
  </div>
  <?php if (!$user): ?><a class="btn primary" href="/daftar">Buat akun gratis<?= icon('arrow') ?></a><?php else: ?><a class="btn outline" href="/dashboard">Buka beranda<?= icon('arrow') ?></a><?php endif ?>
</section>
<?php if ($total): ?>
<div class="tut" data-tut>
  <nav class="chips tut-parts" aria-label="Bagian tutorial">
    <?php foreach ($starts as $key => $index): ?><button class="chip" type="button" data-tut-go="<?= (int) $index ?>" data-tut-part="<?= e($key) ?>" aria-pressed="<?= $index === 0 ? 'true' : 'false' ?>"><?= e($parts[$key]) ?></button><?php endforeach ?>
  </nav>
  <div class="tut-bar"><span data-tut-count aria-live="polite">1 / <?= $total ?></span><div class="tut-progress" aria-hidden="true"><i data-tut-fill></i></div></div>
  <ol class="tut-track" tabindex="0" aria-label="Langkah tutorial, geser ke samping">
    <?php foreach ($shown as $i => $s): $part = (string) array_search($s['part'], $parts, true); ?>
    <li class="tut-slide" data-tut-part="<?= e($part) ?>" aria-label="Langkah <?= $i + 1 ?> dari <?= $total ?>">
      <a class="tut-img" href="<?= e(asset("tutorial/{$s['file']}.webp")) ?>" target="_blank" rel="noopener" aria-label="Perbesar gambar langkah <?= $i + 1 ?>"><img src="<?= e(asset("tutorial/{$s['file']}.webp")) ?>" alt="<?= e($s['alt']) ?>" width="1080" height="1350" loading="<?= $i < 2 ? 'eager' : 'lazy' ?>"></a>
      <div class="tut-text">
        <p class="tut-meta"><span class="tut-n"><?= $i + 1 ?></span><?= e($s['part']) ?></p>
        <h2><?= e($s['title']) ?></h2>
        <p><?= e($s['text']) ?></p>
        <?php if (!empty($s['tip'])): ?><p class="tut-tip"><?= icon('alert') ?><?= e($s['tip']) ?></p><?php endif ?>
      </div>
    </li>
    <?php endforeach ?>
  </ol>
  <div class="tut-nav">
    <button class="btn outline" type="button" data-tut-prev disabled><?= icon('back') ?>Sebelumnya</button>
    <button class="btn primary" type="button" data-tut-next>Lanjut<?= icon('arrow') ?></button>
    <a class="btn primary" href="<?= $user ? '/dashboard' : '/daftar' ?>" data-tut-done hidden><?= $user ? 'Mulai sekarang' : 'Daftar sekarang' ?><?= icon('arrow') ?></a>
  </div>
</div>
<?php endif ?>
<p class="tut-more">Butuh penjelasan lebih detail? <a href="/panduan">Baca panduan</a></p>
