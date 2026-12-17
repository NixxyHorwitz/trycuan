<?php
use App\Models\Campaign;

$tabs = ['' => 'Semua', 'open' => 'Berjalan', 'upcoming' => 'Segera mulai', 'paused' => 'Dijeda', 'draft' => 'Draf', 'ended' => 'Selesai', 'archived' => 'Arsip'];
$count = array_fill_keys(array_keys($tabs), 0);
foreach ($campaigns as $c) {
    $key = $c['archived_at'] ? 'archived' : Campaign::state($c);
    $count[$key]++;
    if (!$c['archived_at']) $count['']++;
}
$tone = ['open' => ' good', 'paused' => ' wait', 'upcoming' => ' on'];
?>
<div class="page-head row"><div><h1>Campaign</h1><p><?= $count[''] ?> aktif di daftar<?= $count['archived'] ? ' · ' . $count['archived'] . ' diarsipkan' : '' ?></p></div><a class="btn primary" href="/admin/campaign/baru"><?= icon('plus') ?>Campaign baru</a></div>
<?php if (!$campaigns): ?>
<section class="empty"><?= icon('campaign') ?><h2>Belum ada campaign</h2><p>Buat campaign pertama supaya freelancer bisa ikut.</p><a class="btn primary" href="/admin/campaign/baru">Buat campaign</a></section>
<?php else: ?>
<div data-filter-group>
  <div class="toolbar"><div class="search"><?= icon('search') ?><input type="search" data-filter-text placeholder="Cari judul campaign" aria-label="Cari campaign"></div></div>
  <div class="chips"><?php foreach ($tabs as $key => $label): ?><button class="chip" type="button" data-filter="<?= $key ?>" aria-pressed="<?= $key === '' ? 'true' : 'false' ?>"><?= $label ?> <b><?= $count[$key] ?></b></button><?php endforeach ?></div>
  <div class="cards">
    <?php foreach ($campaigns as $c): $id = (int) $c['id']; $state = Campaign::state($c); $archived = (bool) $c['archived_at'];
      $budget = max(1, (int) $c['budget']); $used = min(100, round((int) $c['fee'] / $budget * 100)); ?>
    <article class="card cm-card cc-card<?= $archived ? ' archived' : '' ?>" data-item="<?= $archived ? 'archived' : e($state) ?>"<?= $archived ? ' hidden data-only="archived"' : '' ?>>
      <?php if ($cv = App\Services\SiteImage::url((string) ($c['cover'] ?? ''))): ?><img class="cc-cover" src="<?= e($cv) ?>" alt="" loading="lazy"><?php endif ?>
      <div class="tags">
        <span class="tag<?= $tone[$state] ?? '' ?>"><?= e(Campaign::label($state)) ?></span>
        <?php if ($archived): ?><span class="tag">Arsip</span><?php endif ?>
        <?php if ((int) $c['pending']): ?><a class="tag wait" href="/admin/utas"><?= (int) $c['pending'] ?> utas menunggu</a><?php endif ?>
      </div>
      <a class="cm-title" href="/admin/campaign/<?= $id ?>/ringkasan"><h2 class="cc-title"><?php if ($ic = App\Services\SiteImage::url((string) ($c['icon'] ?? ''))): ?><img class="cc-icon sm" src="<?= e($ic) ?>" alt="" loading="lazy"><?php endif ?><?= e($c['title']) ?></h2></a>
      <p class="hint"><?= e(date('d/m/Y', strtotime($c['starts_at']))) ?> sampai <?= e(date('d/m/Y', strtotime($c['ends_at']))) ?> · <?= e(rupiah((int) $c['rate_per_1k'])) ?>/1.000 views</p>
      <div class="cm-budget"><div class="row"><span>Anggaran terpakai</span><b><?= $used ?>%</b></div><div class="meter"><i data-width="<?= $used ?>"></i></div><small><?= e(rupiah((int) $c['fee'])) ?> dari <?= e(rupiah((int) $c['budget'])) ?></small></div>
      <dl class="facts">
        <div><dt>Akun</dt><dd><?= (int) $c['accounts'] ?></dd></div>
        <div><dt>Utas</dt><dd><?= (int) $c['posts'] ?></dd></div>
        <div><dt>Views</dt><dd><?= angka((int) $c['views']) ?></dd></div>
      </dl>
      <div class="cm-actions">
        <a class="btn primary small" href="/admin/campaign/<?= $id ?>/ringkasan"><?= icon('chart') ?>Ringkasan</a>
        <?php if ($state !== 'ended'): ?><a class="btn outline small" href="/admin/campaign/<?= $id ?>"><?= icon('edit') ?>Ubah</a><?php endif ?>
        <a class="btn ghost small" href="/admin/campaign/<?= $id ?>/duplikat" title="Duplikat"><?= icon('copy') ?>Duplikat</a>
      </div>
    </article>
    <?php endforeach ?>
  </div>
  <p class="empty" data-none hidden>Tidak ada campaign yang cocok.</p>
</div>
<?php endif ?>
