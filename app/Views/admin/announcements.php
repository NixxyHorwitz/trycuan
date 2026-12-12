<?php $members = max(1, $members); ?>
<div class="page-head"><h1>Pengumuman</h1><p>Tampil di halaman Pengumuman, lonceng, dan beranda freelancer.</p></div>
<div class="work">
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile blue"><?= icon('bell') ?></span><div><h2>Semua pengumuman</h2><p>Pembaca dihitung satu kali per freelancer</p></div></div></div>
    <?php if (!$rows): ?><p class="hint p-5">Belum ada pengumuman.</p><?php endif ?>
    <ul class="notice-admin"><?php foreach ($rows as $r): $live = $r['status'] === 'published'; $pct = min(100, round((int) $r['readers'] / $members * 100)); ?>
      <li>
        <div class="txt">
          <div class="tags"><span class="pill<?= $live ? ' good' : '' ?>"><?= $live ? 'Terbit' : 'Arsip' ?></span><?php if ($r['level'] === 'penting'): ?><span class="pill warn">Penting</span><?php endif ?><span class="hint"><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?>, <?= e($r['name'] ?? 'Admin') ?></span></div>
          <strong><?= e($r['title']) ?></strong>
          <div class="reach"><div class="meter"><i data-width="<?= $pct ?>"></i></div><span><strong><?= angka($r['readers']) ?></strong> dibaca · <?= $pct ?>% freelancer aktif</span></div>
        </div>
        <form class="bare" method="post" action="/admin/pengumuman/<?= (int) $r['id'] ?>"><?= csrf_field() ?><input type="hidden" name="tindakan" value="<?= $live ? 'arsipkan' : 'terbitkan' ?>"><button class="btn outline small" type="submit"><?= $live ? 'Arsipkan' : 'Terbitkan lagi' ?></button></form>
      </li>
    <?php endforeach ?></ul>
  </section>
  <form class="card" method="post" action="/admin/pengumuman" data-once="Menerbitkan...">
    <h2>Tulis pengumuman</h2>
    <?= csrf_field() ?>
    <?php foreach ([['title', 'Judul', 'text', 'maxlength="120"', null], ['body', 'Isi', 'textarea', 'rows="10" maxlength="10000"', 'Mendukung ## judul, **tebal**, daftar, dan link.'], ['level', 'Jenis', 'select', '', null]] as [$k, $l, $t, $at, $h])
        (function () use ($errors, $old, $k, $l, $t, $at, $h) { $key = $k; $label = $l; $type = $t; $attrs = $at; if ($h) $hint = $h; $options = ['info' => 'Info', 'penting' => 'Penting']; $value = $old[$k] ?? ($k === 'level' ? 'info' : ''); $error = $errors[$k] ?? null; require ROOT . '/app/Views/partials/field.php'; })(); ?>
    <button class="btn primary" type="submit"><?= icon('send') ?>Terbitkan</button>
  </form>
</div>
