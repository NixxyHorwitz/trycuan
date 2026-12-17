<?php
use App\Models\Campaign;
$id = (int) $campaign['id'];
$rate = (int) ($part['rate_snapshot'] ?? $campaign['rate_per_1k']);
$cap = (int) ($part['cap_snapshot'] ?? $campaign['cap_per_account']);
?>
<div class="page-head">
  <?php if (!Campaign::focus()): ?><a class="back" href="/campaign"><?= icon('back') ?>Semua campaign</a><?php endif ?>
  <div class="row"><h1 class="cc-title"><?php if ($ic = App\Services\SiteImage::url((string) $campaign['icon'])): ?><img class="cc-icon" src="<?= e($ic) ?>" alt=""><?php endif ?><?= e($campaign['title']) ?></h1><span class="tag<?= $state === 'open' ? ' good' : '' ?>"><?= e(Campaign::label($state)) ?></span></div>
</div>
<?php if (!empty($errors['form'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>
<div class="campaign-layout">
<aside class="campaign-side">
  <?php if ($part): require ROOT . '/app/Views/partials/campaign_money.php'; endif ?>
  <section class="card join-card">
  <?php if (!$account): ?>
    <h2>Verifikasi akun dulu</h2>
    <p class="hint">Campaign hanya bisa diikuti dengan akun Threads terverifikasi.</p>
    <a class="btn primary gap" href="/akun-threads">Verifikasi akun</a>
  <?php elseif (!$part): ?>
    <h2>Ikut campaign</h2>
    <?php if ($busy): ?>
    <p class="hint">@<?= e($account['username']) ?> masih mengikuti <a href="/campaign/<?= (int) $busy['id'] ?>"><?= e($busy['title']) ?></a>.</p>
    <?php elseif ($state !== 'open'): ?>
    <p class="hint">Campaign dibuka <?= e(date('d/m/Y H:i', strtotime($campaign['starts_at']))) ?> WIB.</p>
    <?php else: ?>
    <p class="hint">@<?= e($account['username']) ?> terikat ke campaign ini sampai selesai. Kamu masih bisa keluar selama belum mengirim utas.</p>
    <form class="gap" method="post" action="/campaign/<?= $id ?>/ikut" data-once="Mendaftar..." data-confirm="Akun kamu terikat ke campaign ini sampai selesai."><?= csrf_field() ?><button class="btn primary block" type="submit">Ikut campaign</button></form>
    <?php endif ?>
  <?php else: ?>
    <h2>Kirim utas</h2>
    <?php $waiting = count(array_filter($posts, static fn (array $p): bool => $p['status'] === 'pending')); if ($waiting): ?>
    <a class="notice wait-note" href="#utas" data-turbo="false"><?= icon('clock') ?><span><strong><?= $waiting ?> utas terkirim, menunggu persetujuan admin.</strong> Kamu akan melihat statusnya berubah di Utas kamu.</span></a>
    <?php endif ?>
    <?php $okCount = count(array_filter($posts, static fn (array $p): bool => $p['status'] === 'approved')); if ($okCount): ?>
    <a class="notice ok" href="/views"><?= icon('check') ?><span><strong><?= $okCount ?> utas disetujui.</strong> Biarkan tetap tayang. Fee dari views-nya diproses lalu masuk saldo.</span></a>
    <?php endif ?>
    <?php if ($state === 'open' && !$linked): ?>
    <?php if (!empty($errors['url'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['url']) ?></span></div><?php endif ?>
    <p class="hint">Pasang link pribadimu di profil Threads dulu. Utas yang diposting sebelum link terdeteksi akan ditolak.</p>
    <a class="btn primary gap" href="/akun-threads?campaign=<?= $id ?>#link">Pasang link</a>
    <?php elseif ($state === 'open'): ?>
    <?php if (!empty($errors['url'])): ?><p class="error" role="alert"><?= e($errors['url']) ?></p><?php endif ?>
    <form class="bare submit-row" method="post" action="/campaign/<?= $id ?>/utas" data-once="Memeriksa...">
      <?= csrf_field() ?>
      <input name="url" value="<?= e($old['url'] ?? '') ?>" aria-label="Link utas" required <?= App\Services\Threads\PostLink::FIELD ?>>
      <button class="btn primary" type="submit" aria-label="Kirim utas"><?= icon('send') ?></button>
    </form>
    <p class="hint">Salin link dari titik tiga atau tombol bagikan di Threads.</p>
    <?php else: ?><p class="hint">Campaign sedang tidak menerima utas.</p><?php endif ?>
    <?php if (!$posts): ?>
    <form class="gap" method="post" action="/campaign/<?= $id ?>/batal" data-confirm="Keluar dari campaign ini?"><?= csrf_field() ?><button class="btn outline small" type="submit">Keluar dari campaign</button></form>
    <?php endif ?>
  <?php endif ?>
  </section>
  <?php require ROOT . '/app/Views/partials/fee_card.php' ?>
  <?php if ($docs): ?><a class="doc-banner" href="/campaign/<?= $id ?>/panduan"><span class="bubble out"><?= icon('book') ?></span><span><strong>Kit posting</strong><small><?= $part ? (int) $docs . ' bahan: tutorial, contoh utas, dan aset' : 'Terbuka setelah kamu ikut campaign' ?></small></span><?= icon('chevron') ?></a><?php endif ?>
</aside>
<div class="campaign-main">
  <?php if (!$images && ($cover = App\Services\SiteImage::url((string) $campaign['cover']))): ?><img class="cc-hero" src="<?= e($cover) ?>" alt=""><?php endif ?>
  <?php $slides = $images; $label = 'Gambar campaign'; require ROOT . '/app/Views/partials/slider.php' ?>
  <?php require ROOT . '/app/Views/partials/campaign_examples.php' ?>
  <?php if ($part): ?>
  <section class="card" id="utas" data-filter-group>
    <div class="card-head"><div class="head"><span class="tile blue"><?= icon('file') ?></span><div><h2>Utas kamu</h2><p><?= count($posts) ?> utas di campaign ini</p></div></div><?php if ($posts && $reportable): ?><a class="btn outline small" href="/views"><?= icon('upload') ?>Update views</a><?php endif ?></div>
    <?php if ($posts): ?><div class="chips mx-0! px-0!"><?php foreach (['' => 'Semua', 'pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'] as $key => $label): ?><button class="chip" type="button" data-filter="<?= $key ?>" aria-pressed="<?= $key === '' ? 'true' : 'false' ?>"><?= $label ?></button><?php endforeach ?></div><p class="hint" data-none hidden>Tidak ada utas dengan status ini.</p><?php endif ?>
    <?php if (!$posts): ?><p class="hint">Belum ada utas. Posting sesuai brief, lalu kirim link-nya. Views boleh menyusul.</p><?php endif ?>
    <ul class="list">
      <?php $username = $account['username']; $reportTo = $reportable ? $id : null; foreach ($posts as $p) require ROOT . '/app/Views/partials/post_row.php' ?>
    </ul>
  </section>
  <?php endif ?>
  <?php // Sudah ikut: brief dilipat supaya halaman ringkas; belum ikut: langsung terbuka. ?>
  <details class="card brief-fold"<?= $part ? '' : ' open' ?>>
    <summary><h2>Brief dan syarat utas</h2><?= icon('down') ?></summary>
    <p class="prose mt-2"><?= nl2br(e($campaign['brief'])) ?></p>
    <h2 class="sub">Syarat utas</h2>
    <ul class="rules">
      <li>Link pribadimu terpasang di profil sebelum posting dan selama campaign.</li>
      <li>Post utama dari akun terverifikasi, bukan balasan, dan diposting dalam periode campaign.</li>
      <?php if ($rules['min_length']): ?><li>Teks minimal <?= (int) $rules['min_length'] ?> karakter.</li><?php endif ?>
      <?php if ($rules['required']): ?><li>Wajib memuat: <?php foreach ($rules['required'] as $term): ?><code><?= e($term) ?></code> <?php endforeach ?></li><?php endif ?>
      <?php if ($rules['banned']): ?><li>Dilarang memuat: <?php foreach ($rules['banned'] as $term): ?><code><?= e($term) ?></code> <?php endforeach ?></li><?php endif ?>
    </ul>
  </details>
</div>
</div>
