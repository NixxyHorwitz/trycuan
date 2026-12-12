<?php
use App\Models\Banner;
use App\Services\SiteImage;
$current = $editing ? Banner::find($editing) : null;
$value = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $current[$key] ?? $default);
$fileField = static function (string $key, string $label, string $size, ?string $hint, bool $required) use ($errors): void { ?>
<div class="field"><label for="<?= $key ?>"><?= $label ?></label><div class="file"><input id="<?= $key ?>" name="<?= $key ?>" type="file" data-max="3145728" accept="image/jpeg,image/png,image/webp"<?= $required ? ' required' : '' ?>><?= icon('upload') ?><span><strong data-file="Pilih gambar <?= $size ?>">Pilih gambar <?= $size ?></strong><span class="hint"><?= e($hint) ?></span></span></div><?php if (!empty($errors[$key])): ?><p class="error"><?= e($errors[$key]) ?></p><?php endif ?></div>
<?php };
?>
<div class="page-head"><h1>Banner</h1><p>Slider di beranda freelancer dan halaman depan. Gambar dipotong otomatis ke ukuran tetap.</p></div>
<div class="work">
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile pink"><?= icon('layers') ?></span><div><h2>Semua banner</h2><p><?= count($rows) ?> banner, tampil sesuai urutan</p></div></div></div>
    <?php if (!$rows): ?><p class="hint p-5">Belum ada banner. Tambahkan lewat form di samping.</p><?php endif ?>
    <ul class="banner-admin"><?php foreach ($rows as $i => $b): $id = (int) $b['id']; ?>
      <li>
        <picture class="banner-thumb"><source media="(max-width: 639px)" srcset="<?= e(SiteImage::url($b['image_mobile'] ?: $b['image_desktop'])) ?>"><img src="<?= e(SiteImage::url($b['image_desktop'])) ?>" alt="" loading="lazy"></picture>
        <div class="txt"><strong><?= e($b['title']) ?></strong><span><?= e(Banner::PLACES[$b['place']]) ?> · <?= angka($b['clicks']) ?> klik<?= $b['image_mobile'] ? '' : ' · tanpa gambar HP' ?></span></div>
        <span class="pill<?= $b['status'] === 'active' ? ' good' : '' ?>"><?= $b['status'] === 'active' ? 'Tampil' : 'Disembunyikan' ?></span>
        <form class="bare flex" method="post" action="/admin/banner/<?= $id ?>"><?= csrf_field() ?>
          <button class="icon-btn" name="tindakan" value="naik" aria-label="Naikkan"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button><button class="icon-btn" name="tindakan" value="turun" aria-label="Turunkan"<?= $i === count($rows) - 1 ? ' disabled' : '' ?>><?= icon('down') ?></button>
          <button class="icon-btn" name="tindakan" value="<?= $b['status'] === 'active' ? 'sembunyikan' : 'tampilkan' ?>" aria-label="<?= $b['status'] === 'active' ? 'Sembunyikan' : 'Tampilkan' ?>"><?= icon($b['status'] === 'active' ? 'eyeoff' : 'eye') ?></button>
          <a class="icon-btn" href="/admin/banner?ubah=<?= $id ?>" aria-label="Ubah"><?= icon('edit') ?></a>
          <button class="icon-btn" name="tindakan" value="hapus" aria-label="Hapus" data-confirm="Hapus banner <?= e($b['title']) ?>?"><?= icon('trash') ?></button></form>
      </li>
    <?php endforeach ?></ul>
  </section>
  <form class="card" method="post" action="<?= $current ? '/admin/banner/' . (int) $current['id'] : '/admin/banner' ?>" enctype="multipart/form-data" data-once="Menyimpan...">
    <?= csrf_field() ?>
    <input type="hidden" name="tindakan" value="simpan">
    <div class="row"><h2><?= $current ? 'Ubah banner' : 'Tambah banner' ?></h2><?php if ($current): ?><a class="more" href="/admin/banner">Batal</a><?php endif ?></div>
    <?php
    (function () use ($errors, $value) { $key = 'title'; $label = 'Judul'; $type = 'text'; $value = $value('title'); $error = $errors['title'] ?? null; $hint = 'Untuk teks alternatif gambar dan pencatatan.'; $attrs = 'maxlength="120"'; require ROOT . '/app/Views/partials/field.php'; })();
    $fileField('image_desktop', 'Gambar desktop', '1500 x 500', 'Rasio 3:1. Bagian tengah dipakai bila ukurannya berbeda.', !$current);
    $fileField('image_mobile', 'Gambar HP', '1080 x 608', 'Rasio 16:9, opsional. Kosong: gambar desktop dipotong di tengah.', false);
    if ($current && $current['image_mobile']) echo '<label class="check items-center"><input type="checkbox" name="hapus_mobile" value="1">Hapus gambar HP</label>';
    (function () use ($errors, $value) { $key = 'link_url'; $label = 'Tautan'; $type = 'text'; $value = $value('link_url'); $error = $errors['link_url'] ?? null; $hint = 'Opsional. https://... atau halaman situs seperti /campaign.'; $optional = true; $attrs = 'maxlength="300" inputmode="url"'; require ROOT . '/app/Views/partials/field.php'; })();
    ?>
    <div class="pair"><?php
    (function () use ($errors, $value) { $key = 'place'; $label = 'Tampil di'; $type = 'select'; $options = Banner::PLACES; $value = $value('place', 'dashboard'); $error = $errors['place'] ?? null; require ROOT . '/app/Views/partials/field.php'; })();
    (function () use ($errors, $value) { $key = 'status'; $label = 'Status'; $type = 'select'; $options = ['active' => 'Tampil', 'hidden' => 'Disembunyikan']; $value = $value('status', 'active'); $error = null; require ROOT . '/app/Views/partials/field.php'; })();
    ?></div>
    <button class="btn primary" type="submit"><?= $current ? 'Simpan perubahan' : 'Tambah banner' ?></button>
  </form>
</div>
