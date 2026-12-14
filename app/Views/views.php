<?php
$waiting = count(array_filter($posts, static fn (array $p): bool => $p['report_status'] === 'pending'));
$empty = count(array_filter($posts, static fn (array $p): bool => $p['views'] === null));
?>
<div class="page-head"><h1>Update views</h1></div>
<?php if (!$account): ?><section class="empty"><?= icon('threads') ?><h2>Hubungkan akun Threads dulu</h2><p>Setelah utas terkirim, views-nya bisa diperbarui di sini.</p><a class="btn primary" href="/akun-threads">Verifikasi akun</a></section>
<?php else: ?>
<section class="panel">
  <div>
    <p class="eyebrow">Kenapa perlu update views</p>
    <h2 class="mt-2 text-xl!">Views utas baru sering belum tampil di Threads</h2>
    <p class="mt-2 text-soft">Itu normal, bukan kesalahan. Kirim screenshot insight terbaru, admin mencocokkan angkanya, lalu views utas bertambah dan fee dihitung ulang.</p>
  </div>
  <ol class="step-list">
    <li class="ok"><div><span class="num">1</span><span class="txt"><strong>Buka utas di aplikasi Threads</strong><span>Ketuk ikon insight atau grafik di bawah utas</span></span></div></li>
    <li class="ok"><div><span class="num">2</span><span class="txt"><strong>Screenshot angka views</strong><span>Utuh, tidak dipotong atau diedit</span></span></div></li>
    <li class="now"><div><span class="num">3</span><span class="txt"><strong>Pilih utas di bawah, isi views, kirim</strong><span><?= $waiting ? "$waiting setoran sedang ditinjau admin" : 'Admin meninjau, biasanya di hari yang sama' ?></span></span></div></li>
  </ol>
</section>
<?php if ($form && $form['error']): ?><div class="notice bad gap" role="alert" data-form-error><?= icon('alert') ?><span><?= e($form['error']) ?></span></div><?php endif ?>
<?php if (!$posts): ?><section class="empty gap"><?= icon('file') ?><h2>Belum ada utas</h2><p>Kirim utas dulu dari halaman Utas.</p><a class="btn primary" href="/utas">Kirim utas</a></section><?php endif ?>
<div class="views-list gap">
  <?php foreach ($posts as $p): $id = (int) $p['id']; $mine = $form && (int) $form['utas'] === $id; $pending = $p['report_status'] === 'pending'; ?>
  <article class="card views-item" id="utas-<?= $id ?>">
    <div class="row"><span class="hint"><?= e($p['title']) ?> · <?= e(date('d/m/Y H:i', strtotime($p['posted_at']))) ?></span><span class="pill<?= ['approved' => ' good', 'pending' => ' warn'][$p['status']] ?? '' ?>"><?= ['pending' => 'Utas menunggu review', 'approved' => 'Utas disetujui'][$p['status']] ?? '' ?></span></div>
    <p class="post-text mt-2"><?= e($p['excerpt'] !== '' ? $p['excerpt'] : 'Utas tanpa teks') ?></p>
    <div class="views-now">
      <div><span>Views tercatat</span><strong><?= $p['views'] === null ? 'Belum ada' : angka($p['views']) ?></strong><small><?= $p['views'] === null ? 'Threads belum menampilkan angkanya' : ($p['view_source'] === 'insight' ? 'Dari screenshot yang disetujui' : 'Dibaca dari Threads') ?></small></div>
      <?php if ($p['report_status']): ?><div><span>Setoran terakhir</span><strong><?= angka($p['report_views']) ?></strong><small class="<?= ['pending' => 'text-warn', 'approved' => 'text-good', 'rejected' => 'text-bad'][$p['report_status']] ?>"><?= ['pending' => 'Ditinjau admin', 'approved' => 'Disetujui', 'rejected' => 'Ditolak' . ($p['report_reason'] ? ': ' . e($p['report_reason']) : '')][$p['report_status']] ?></small></div><?php endif ?>
    </div>
    <?php if ($pending): ?><p class="hint mt-3">Tunggu tinjauan admin sebelum menyetor lagi untuk utas ini.</p>
    <?php elseif (!$p['open']): ?><p class="hint mt-3">Masa setor views campaign ini sudah berakhir.</p>
    <?php else: ?>
    <details class="mt-3"<?= $mine ? ' open' : '' ?>><summary><?= icon('upload') ?>Kirim screenshot terbaru<?= icon('down') ?></summary>
      <form method="post" action="/campaign/<?= (int) $p['campaign_id'] ?>/setor" enctype="multipart/form-data" data-once="Mengirim...">
        <?= csrf_field() ?><input type="hidden" name="utas" value="<?= $id ?>"><input type="hidden" name="kembali" value="views">
        <div class="pair">
          <div class="field"><label for="views-<?= $id ?>">Views di screenshot</label><input id="views-<?= $id ?>" name="views" type="text" inputmode="numeric" data-money data-plain data-minimum="<?= (int) $p['views'] + 1 ?>" data-maximum="100000000" required autocomplete="off" value="<?= $mine ? e($form['views']) : '' ?>"><p class="hint"><?= $p['views'] === null ? 'Isi angka lengkap sesuai screenshot.' : 'Harus lebih dari ' . angka($p['views']) . '.' ?></p></div>
          <div class="field"><label for="bukti-<?= $id ?>">Screenshot insight</label><div class="file"><input id="bukti-<?= $id ?>" name="bukti" type="file" data-max="<?= App\Services\ViewReports::MAX_FILE ?>" accept="image/jpeg,image/png,image/webp" required><?= icon('upload') ?><span><strong data-file="Pilih gambar">Pilih gambar</strong><span class="hint">JPG, PNG, WebP, maks 5 MB</span></span></div></div>
        </div>
        <button class="btn primary" type="submit"><?= icon('send') ?><span>Kirim untuk ditinjau</span></button>
      </form>
    </details>
    <?php endif ?>
  </article>
  <?php endforeach ?>
</div>
<?php if ($reports): ?>
<section class="card flush gap">
  <div class="card-head"><div class="head"><span class="tile amber"><?= icon('history') ?></span><div><h2>Riwayat setoran</h2><p><?= count($reports) ?> setoran terakhir</p></div></div></div>
  <ul class="rows"><?php foreach ($reports as $r): ?>
    <li><div><span class="ico"><?= icon('upload') ?></span><span class="txt"><strong><?= angka($r['approved_views'] ?? $r['claimed_views']) ?> views</strong><span><?= e(mb_substr($r['excerpt'] ?: 'Utas tanpa teks', 0, 60)) ?> · <?= e(date('d/m H:i', strtotime($r['created_at']))) ?></span></span>
      <a class="more" href="/insight/<?= (int) $r['id'] ?>/bukti" target="_blank" rel="noopener">Lihat</a><span class="pill<?= ['approved' => ' good', 'pending' => ' warn'][$r['status']] ?? '' ?>"><?= ['pending' => 'Ditinjau', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$r['status']] ?></span></div></li>
  <?php endforeach ?></ul>
</section>
<?php endif ?>
<?php endif ?>
