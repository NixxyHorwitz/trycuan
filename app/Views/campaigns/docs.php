<?php
use App\Models\Campaign;
use App\Models\ShortLink;
$id = (int) $campaign['id'];
$guides = array_values(array_filter($docs, static fn (array $d): bool => $d['kind'] === 'panduan'));
$samples = array_values(array_filter($docs, static fn (array $d): bool => $d['kind'] === 'materi'));
$images = array_values(array_filter($files, static fn (array $f): bool => !str_ends_with($f['file'], '.pdf')));
$pdfs = array_values(array_filter($files, static fn (array $f): bool => str_ends_with($f['file'], '.pdf')));
?>
<div class="page-head"><?php if (!Campaign::focus()): ?><a class="back" href="/campaign/<?= $id ?>"><?= icon('back') ?><?= e($campaign['title']) ?></a><?php endif ?><h1>Kit posting</h1></div>
<?php if (!$joined): ?>
<section class="panel">
  <div><p class="eyebrow">Khusus peserta</p><h2 class="mt-2 text-xl!">Ikut campaign untuk membuka kit posting</h2><p class="mt-2 text-soft">Isinya tutorial langkah demi langkah, contoh utas siap salin, dan aset gambar untuk postinganmu.</p><div class="actions mt-5"><a class="btn light" href="/campaign/<?= $id ?>">Buka campaign<?= icon('arrow') ?></a></div></div>
  <ul class="step-list"><li><div><span class="num"><?= icon('book') ?></span><span class="txt"><strong><?= count($guides) ?> tutorial</strong><span>Cara mengerjakan dari awal sampai kirim link</span></span></div></li><li><div><span class="num"><?= icon('copy') ?></span><span class="txt"><strong><?= count($samples) ?> contoh utas</strong><span>Tinggal salin lalu sesuaikan gayamu</span></span></div></li><li><div><span class="num"><?= icon('layers') ?></span><span class="txt"><strong><?= count($files) ?> aset</strong><span>Gambar dan berkas pendukung</span></span></div></li></ul>
</section>
<?php else: ?>
<section class="panel">
  <div>
    <p class="eyebrow"><?= e($campaign['title']) ?></p>
    <h2 class="mt-2 text-xl!">Semua bahan untuk mulai posting</h2>
    <p class="mt-2 text-soft">Pelajari tutorial, ambil contoh utas, unduh aset, lalu posting dari akun Threads milikmu.</p>
    <div class="news mt-5 mb-0!"><span class="pill"><?= icon('link') ?></span><strong id="kit-link"><?= e(ShortLink::url($link)) ?></strong><button class="more ml-auto" type="button" data-copy="kit-link"><?= icon('copy') ?>Salin link bio</button></div>
  </div>
  <div>
    <div class="eyebrow-row"><p class="eyebrow">Alur kerja</p></div>
    <ol class="step-list fold">
      <li class="<?= $linked ? 'ok' : 'now' ?>"><a href="/akun-threads#link"><span class="num"><?= $linked ? icon('check') : 1 ?></span><span class="txt"><strong>Pasang link di bio</strong><span><?= $linked ? 'Terdeteksi di profil' : 'Wajib sebelum posting' ?></span></span><?= icon('chevron') ?></a></li>
      <li class="<?= $linked ? 'now' : '' ?>"><a href="#tutorial"><span class="num">2</span><span class="txt"><strong>Baca tutorial dan ambil bahan</strong><span>Contoh utas dan aset ada di bawah</span></span><?= icon('chevron') ?></a></li>
      <li><a href="/campaign/<?= $id ?>"><span class="num">3</span><span class="txt"><strong>Posting, lalu kirim link utas</strong><span>Di halaman campaign</span></span><?= icon('chevron') ?></a></li>
      <li><a href="/insight"><span class="num">4</span><span class="txt"><strong>Pantau klik dan views</strong><span>Insight diperbarui otomatis</span></span><?= icon('chevron') ?></a></li>
    </ol>
  </div>
</section>
<?php if (!$docs && !$files): ?><section class="empty gap"><?= icon('book') ?><h2>Bahan sedang disiapkan</h2><p>Ikuti brief di halaman campaign dulu. Tutorial dan aset akan muncul di sini.</p></section><?php endif ?>
<div class="chips gap" role="navigation" aria-label="Bagian kit"><?php foreach (['tutorial' => ['Tutorial', count($guides)], 'contoh' => ['Contoh utas', count($samples)], 'aset' => ['Aset', count($files)]] as $key => [$label, $n]): if (!$n) continue; ?><a class="chip" href="#<?= $key ?>"><?= $label ?> <b><?= $n ?></b></a><?php endforeach ?></div>
<?php if ($guides): ?>
<section id="tutorial" class="kit-section">
  <h2 class="kit-title"><span class="tile blue"><?= icon('book') ?></span>Tutorial</h2>
  <div class="docs-body"><?php foreach ($guides as $d): ?><article class="sheet-doc" id="dok-<?= (int) $d['id'] ?>"><header><h2><?= e($d['title']) ?></h2><p class="hint">Diperbarui <?= e(date('d/m/Y', strtotime($d['updated_at']))) ?></p></header><div class="markdown"><?= $d['html'] ?></div></article><?php endforeach ?></div>
</section>
<?php endif ?>
<?php if ($samples): ?>
<section id="contoh" class="kit-section">
  <h2 class="kit-title"><span class="tile amber"><?= icon('copy') ?></span>Contoh utas</h2>
  <p class="hint mb-3">Salin, lalu tulis ulang dengan gayamu. Utas yang sama persis dengan freelancer lain lebih mudah ditolak.</p>
  <div class="sample-grid"><?php foreach ($samples as $d): ?><article class="card"><h3 class="mb-3"><?= e($d['title']) ?></h3><div class="markdown"><?= $d['html'] ?></div></article><?php endforeach ?></div>
</section>
<?php endif ?>
<?php if ($files): ?>
<section id="aset" class="kit-section">
  <h2 class="kit-title"><span class="tile pink"><?= icon('layers') ?></span>Aset</h2>
  <?php if ($images): ?><div class="asset-grid" data-ex-group><?php foreach ($images as $f): $src = '/materi/' . (int) $f['id']; ?><figure class="asset"><button type="button" data-ex="<?= e($src) ?>" data-ex-caption="<?= e($f['name']) ?>" aria-label="Perbesar <?= e($f['name']) ?>"><img src="<?= e($src) ?>" alt="<?= e($f['name']) ?>" loading="lazy"></button><figcaption><span><?= e($f['name']) ?></span><a class="icon-btn" href="<?= e($src) ?>" download="<?= e($f['name']) ?>" data-turbo="false" aria-label="Unduh <?= e($f['name']) ?>"><?= icon('download') ?></a></figcaption></figure><?php endforeach ?></div><?php require ROOT . '/app/Views/partials/image_viewer.php' ?><?php endif ?>
  <?php if ($pdfs): ?><ul class="list card mt-3"><?php foreach ($pdfs as $f): ?><li><div class="entry"><span class="bubble"><?= icon('file') ?></span><div><strong class="font-medium"><?= e($f['name']) ?></strong><p class="hint"><?= angka((int) ceil($f['size'] / 1024)) ?> KB</p></div></div><a class="btn outline small" href="/materi/<?= (int) $f['id'] ?>" download="<?= e($f['name']) ?>" data-turbo="false"><?= icon('download') ?>Unduh</a></li><?php endforeach ?></ul><?php endif ?>
</section>
<?php endif ?>
<?php endif ?>
