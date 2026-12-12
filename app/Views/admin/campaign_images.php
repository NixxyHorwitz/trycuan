<?php
use App\Services\SiteImage;
$id = (int) $campaign['id'];
$fileField = static function (string $key, string $label, string $size, string $hint, bool $required) use ($errors): void { ?>
<div class="field"><label for="<?= $key ?>"><?= $label ?></label><div class="file"><input id="<?= $key ?>" name="<?= $key ?>" type="file" data-max="3145728" accept="image/jpeg,image/png,image/webp"<?= $required ? ' required' : '' ?>><?= icon('upload') ?><span><strong data-file="Pilih gambar <?= $size ?>">Pilih gambar <?= $size ?></strong><span class="hint"><?= e($hint) ?></span></span></div><?php if (!empty($errors[$key])): ?><p class="error"><?= e($errors[$key]) ?></p><?php endif ?></div>
<?php };
?>
<div class="page-head"><a class="back" href="/admin/campaign/<?= $id ?>/ringkasan"><?= icon('back') ?><?= e($campaign['title']) ?></a><h1>Gambar campaign</h1><p>Tampil sebagai slider di bagian atas halaman detail campaign, untuk freelancer dan pengunjung.</p></div>
<div class="work">
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile pink"><?= icon('layers') ?></span><div><h2>Gambar terpasang</h2><p><?= count($rows) ?> gambar, tampil sesuai urutan</p></div></div><a class="more" href="/campaign/<?= $id ?>" target="_blank" rel="noopener">Lihat detail<?= icon('external') ?></a></div>
    <?php if (!$rows): ?><p class="hint p-5">Belum ada gambar. Gambar pertama menjadi sampul campaign.</p><?php endif ?>
    <ul class="banner-admin"><?php foreach ($rows as $i => $r): ?>
      <li>
        <picture class="banner-thumb"><img src="<?= e(SiteImage::url($r['image_desktop'])) ?>" alt="" loading="lazy"></picture>
        <div class="txt"><strong><?= e($r['title']) ?></strong><span><?= $i === 0 ? 'Sampul' : 'Gambar ' . ($i + 1) ?><?= $r['image_mobile'] ? '' : ' · tanpa gambar HP' ?></span></div>
        <span></span>
        <form class="bare flex" method="post" action="/admin/gambar/<?= (int) $r['id'] ?>"><?= csrf_field() ?>
          <button class="icon-btn" name="tindakan" value="naik" aria-label="Naikkan"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button><button class="icon-btn" name="tindakan" value="turun" aria-label="Turunkan"<?= $i === count($rows) - 1 ? ' disabled' : '' ?>><?= icon('down') ?></button>
          <button class="icon-btn" name="tindakan" value="hapus" aria-label="Hapus" data-confirm="Hapus gambar ini?"><?= icon('trash') ?></button></form>
      </li>
    <?php endforeach ?></ul>
  </section>
  <form class="card" method="post" action="/admin/campaign/<?= $id ?>/gambar" enctype="multipart/form-data" data-once="Mengunggah...">
    <?= csrf_field() ?>
    <h2>Tambah gambar</h2>
    <?php (function () use ($old) { $key = 'title'; $label = 'Keterangan'; $type = 'text'; $value = $old['title'] ?? ''; $error = null; $hint = 'Teks alternatif gambar. Kosong: judul campaign.'; $optional = true; $attrs = 'maxlength="120"'; require ROOT . '/app/Views/partials/field.php'; })() ?>
    <?php $fileField('image_desktop', 'Gambar desktop', '1500 x 500', 'Rasio 3:1. Bagian tengah dipakai bila ukurannya berbeda.', true); $fileField('image_mobile', 'Gambar HP', '1080 x 608', 'Rasio 16:9, opsional. Kosong: gambar desktop dipotong di tengah.', false); ?>
    <button class="btn primary" type="submit">Tambah gambar</button>
  </form>
</div>
