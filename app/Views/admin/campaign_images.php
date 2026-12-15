<?php
use App\Services\SiteImage;
$id = (int) $campaign['id'];
$fileField = static function (string $key, string $label, string $size, string $hint, bool $required) use ($errors): void { ?>
<div class="field"><label for="<?= $key ?>"><?= $label ?></label><div class="file"><input id="<?= $key ?>" name="<?= $key ?>" type="file" data-max="3145728" accept="image/jpeg,image/png,image/webp"<?= $required ? ' required' : '' ?>><?= icon('upload') ?><span><strong data-file="Pilih gambar <?= $size ?>">Pilih gambar <?= $size ?></strong><span class="hint"><?= e($hint) ?></span></span></div><?php if (!empty($errors[$key])): ?><p class="error"><?= e($errors[$key]) ?></p><?php endif ?></div>
<?php };
?>
<div class="page-head"><a class="back" href="/admin/campaign/<?= $id ?>/ringkasan"><?= icon('back') ?><?= e($campaign['title']) ?></a><h1>Gambar dan contoh</h1><p>Cover dan ikon untuk kartu campaign, contoh kerja sebagai acuan freelancer, dan slider di halaman detail.</p></div>

<?php $coverUrl = SiteImage::url((string) $campaign['cover']); $iconUrl = SiteImage::url((string) $campaign['icon']); ?>
<section class="card gap cm-media">
  <div class="card-head"><div class="head"><span class="tile amber"><?= icon('campaign') ?></span><div><h2>Cover dan ikon</h2><p>Tampil di kartu daftar campaign dan judul halaman campaign</p></div></div></div>
  <div class="cm-media-grid">
    <div class="cm-preview">
      <div class="cm-preview-cover"><?php if ($coverUrl): ?><img src="<?= e($coverUrl) ?>" alt=""><?php else: ?><span><?= icon('layers') ?>Belum ada cover</span><?php endif ?></div>
      <div class="cm-preview-row"><span class="cm-preview-icon"><?php if ($iconUrl): ?><img src="<?= e($iconUrl) ?>" alt=""><?php else: ?><?= icon('campaign') ?><?php endif ?></span><strong><?= e($campaign['title']) ?></strong></div>
      <small class="hint">Pratinjau kartu</small>
    </div>
    <div class="grid gap-4">
      <form class="bare grid gap-2" method="post" action="/admin/campaign/<?= $id ?>/media" enctype="multipart/form-data" data-once="Mengunggah...">
        <?= csrf_field() ?>
        <?php $fileField('cover', 'Cover', '1200 x 675', 'Rasio 16:9, dipotong di tengah. PNG, JPG, atau WebP sampai 3 MB.', true) ?>
        <div class="flex flex-wrap gap-2"><button class="btn primary small" name="tindakan" value="cover" type="submit"><?= icon('upload') ?><?= $coverUrl ? 'Ganti cover' : 'Pasang cover' ?></button>
        <?php if ($coverUrl): ?><button class="btn ghost small" name="tindakan" value="hapus-cover" type="submit" formnovalidate data-confirm="Hapus cover?"><?= icon('trash') ?>Hapus</button><?php endif ?></div>
      </form>
      <form class="bare grid gap-2" method="post" action="/admin/campaign/<?= $id ?>/media" enctype="multipart/form-data" data-once="Mengunggah...">
        <?= csrf_field() ?>
        <?php $fileField('icon', 'Ikon', '512 x 512', 'Persegi, misalnya logo brand. Latar transparan dipertahankan.', true) ?>
        <div class="flex flex-wrap gap-2"><button class="btn primary small" name="tindakan" value="ikon" type="submit"><?= icon('upload') ?><?= $iconUrl ? 'Ganti ikon' : 'Pasang ikon' ?></button>
        <?php if ($iconUrl): ?><button class="btn ghost small" name="tindakan" value="hapus-ikon" type="submit" formnovalidate data-confirm="Hapus ikon?"><?= icon('trash') ?>Hapus</button><?php endif ?></div>
      </form>
    </div>
  </div>
</section>

<section class="card flush gap" id="contoh">
  <div class="card-head"><div class="head"><span class="tile green"><?= icon('star') ?></span><div><h2>Contoh kerja</h2><p><?= count($examples) ?> dari <?= App\Models\CampaignExample::MAX ?> gambar · tampil di halaman campaign sebagai acuan</p></div></div></div>
  <?php if (!$examples): ?><p class="hint px-5">Belum ada. Unggah screenshot utas yang bagus supaya freelancer tahu hasil yang diharapkan.</p><?php endif ?>
  <ul class="ex-admin"><?php foreach ($examples as $i => $x): ?>
    <li>
      <img src="<?= e(SiteImage::url($x['image'])) ?>" alt="" loading="lazy">
      <p><?= $x['caption'] ? e($x['caption']) : '<span class="hint">Tanpa keterangan</span>' ?></p>
      <form class="bare flex" method="post" action="/admin/contoh/<?= (int) $x['id'] ?>"><?= csrf_field() ?>
        <button class="icon-btn" name="tindakan" value="naik" aria-label="Geser ke depan"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('back') ?></button><button class="icon-btn" name="tindakan" value="turun" aria-label="Geser ke belakang"<?= $i === count($examples) - 1 ? ' disabled' : '' ?>><?= icon('arrow') ?></button>
        <button class="icon-btn" name="tindakan" value="hapus" aria-label="Hapus" data-confirm="Hapus contoh kerja ini?"><?= icon('trash') ?></button></form>
    </li>
  <?php endforeach ?></ul>
  <?php if ($examples): $layout = App\Models\CampaignExample::layout($campaign, $examples); $auto = App\Models\CampaignExample::averageRatio($examples); ?>
  <form class="ex-layout" method="post" action="/admin/campaign/<?= $id ?>/contoh/tampilan">
    <?= csrf_field() ?>
    <strong>Tampilan grid di halaman campaign</strong>
    <label><span>Bentuk grid</span><select name="rasio"><?php foreach (App\Models\CampaignExample::RATIOS as $k => $label): ?><option value="<?= e($k) ?>"<?= $layout['setting'] === $k ? ' selected' : '' ?>><?= e($k === 'auto' ? $label . ' · sekarang ' . str_replace('/', ':', $auto) : $label) ?></option><?php endforeach ?></select></label>
    <label><span>Kolom (layar lebar)</span><select name="kolom"><?php foreach (App\Models\CampaignExample::COLS as $n): ?><option value="<?= $n ?>"<?= $layout['cols'] === $n ? ' selected' : '' ?>><?= $n ?> kolom</option><?php endforeach ?></select></label>
    <label><span>Bagian yang diutamakan</span><select name="fokus"><?php foreach (App\Models\CampaignExample::FOCUS as $k => $label): ?><option value="<?= e($k) ?>"<?= $layout['focus'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></label>
    <button class="btn outline small" type="submit">Simpan tampilan</button>
    <p class="hint">Pinterest menampilkan tiap gambar utuh dengan tinggi aslinya. Kotak seragam memakai rasio standar terdekat dari rata-rata gambar. Di HP selalu 2 kolom. <a href="/campaign/<?= $id ?>#contoh-kerja" target="_blank" rel="noopener">Lihat hasilnya</a></p>
  </form>
  <?php endif ?>
  <?php if (count($examples) < App\Models\CampaignExample::MAX): ?>
  <form class="ex-add" method="post" action="/admin/campaign/<?= $id ?>/contoh" enctype="multipart/form-data" data-once="Mengunggah...">
    <?= csrf_field() ?>
    <?php $fileField('example', 'Gambar contoh', 'screenshot', 'Rasio bebas, misalnya screenshot utas. Sampai 3 MB.', true) ?>
    <?php (function () use ($old, $errors) { $key = 'caption'; $label = 'Keterangan'; $type = 'text'; $value = $old['caption'] ?? ''; $error = null; $hint = 'Opsional, misalnya: Hook kuat di kalimat pertama.'; $optional = true; $attrs = 'maxlength="200"'; require ROOT . '/app/Views/partials/field.php'; })() ?>
    <button class="btn primary" type="submit"><?= icon('plus') ?>Tambah contoh</button>
  </form>
  <?php endif ?>
</section>

<h2 class="mt-6 mb-2 text-lg font-semibold">Slider halaman detail</h2>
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
