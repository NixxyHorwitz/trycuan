<?php use App\Services\AccountTrustEvaluator as Trust; ?>
<?php
$groups = ['siap' => [], 'tahan' => [], 'ditolak' => []];
foreach ($rows as $r) $groups[$r['trust_status'] === 'rejected' ? 'ditolak' : ($r['ready'] || $r['secure'] ? 'siap' : 'tahan')][] = $r;
$tab = isset($groups[$tab]) ? $tab : '';
$ready = array_sum(array_column($groups['siap'], 'ready'));
$num = static fn (int $n): string => number_format($n, 0, ',', '.');
?>
<div class="page-head row"><div><h1>Pencairan fee</h1><p>Bandingkan views dan klik sebelum mengkreditkan.</p></div><div class="text-right"><p class="hint">Total siap</p><p class="big text-ink!"><?= e(rupiah($ready)) ?></p></div></div>
<div class="chips"><?php foreach (['' => 'Semua', 'siap' => 'Siap ditinjau', 'tahan' => 'Masa tahan', 'ditolak' => 'Ditolak'] as $key => $label): ?><a class="chip" href="/admin/fee<?= $key === '' ? '' : "?status=$key" ?>"<?= $tab === $key ? ' aria-current="true"' : '' ?>><?= $label ?> <b><?= $key === '' ? count($rows) : count($groups[$key]) ?></b></a><?php endforeach ?></div>
<?php $rows = $tab === '' ? $rows : $groups[$tab]; ?>
<?php if (!$rows): ?><section class="empty"><?= icon('coins') ?><h2>Belum ada fee di sini</h2><p>Fee muncul setelah akun melewati 1.000 views.</p></section><?php endif ?>
<div class="fee-grid">
<?php foreach ($rows as $r): $id = (int) $r['id']; $rejected = $r['trust_status'] === 'rejected'; $trust = $r['trust']; $open = max(0, (int) $r['fee_credited'] - (int) $r['fee_secured']); ?>
<section class="card fee-row">
  <header>
    <div class="min-w-0"><a class="title" href="/admin/akun/<?= $id ?>">@<?= e($r['username']) ?></a><p><?= e($r['title']) ?></p></div>
    <div class="tags">
      <span class="tag<?= $rejected ? ' fail' : ($r['ready'] || $r['secure'] ? ' on' : '') ?>"><?= $rejected ? 'Ditolak' : ($r['ready'] || $r['secure'] ? 'Siap' : 'Masa tahan') ?></span>
      <?php if (!$rejected): ?><span class="tag<?= ['wajar' => ' good', 'review' => ' fail'][$trust['status']] ?? '' ?>"><?= e(Trust::LABELS[$trust['status']]) ?></span><?php endif ?>
    </div>
  </header>
  <dl class="fee-stats">
    <div><dt>Views</dt><dd><?= $num((int) $r['total_views']) ?></dd></div>
    <div><dt>Klik</dt><dd title="Valid / ditahan / tidak valid"><?= $trust['valid'] ?><small> / <?= $trust['held'] ?> / <?= $trust['invalid'] ?></small></dd></div>
    <div><dt>CTR</dt><dd><?= $trust['ctr'] === null ? '-' : number_format($trust['ctr'], 2, ',', '.') . '%' ?></dd></div>
    <div><dt>Estimasi</dt><dd class="accent"><?= e(rupiah((int) $r['fee_total'])) ?></dd></div>
  </dl>
  <p class="fee-money">
    <span>Cair <b><?= e(rupiah((int) $r['fee_credited'])) ?></b></span>
    <?php if ($open): ?><span>Belum dikunci <b><?= e(rupiah($open)) ?></b></span><?php endif ?>
    <span>Siap <b><?= e(rupiah($r['ready'])) ?></b></span>
  </p>
  <?php if ($trust['reasons'] || ($r['next'] && !$rejected)): ?>
  <p class="fee-why"><?php if ($trust['reasons']): ?><?= e(implode(' · ', array_map(static fn (string $x): string => Trust::REASONS[$x], $trust['reasons']))) ?><?php endif ?><?php if ($r['next'] && !$rejected): ?><span><?= $r['next'] > time() ? 'Tahan sampai ' . e(date('d/m H:i', $r['next'])) : 'Menunggu views dibaca ulang' ?></span><?php endif ?></p>
  <?php endif ?>
  <form class="fee-act bare" method="post" action="/admin/fee/<?= $id ?>">
    <?= csrf_field() ?>
    <?php if (isset($errors[$id])): ?><p class="error" role="alert"><?= e($errors[$id]) ?></p><?php endif ?>
    <?php if ($rejected): ?>
    <button class="btn small outline" name="keputusan" value="pulihkan">Pulihkan</button>
    <?php else: ?>
    <input type="hidden" name="nominal" value="<?= (int) $r['ready'] ?>">
    <input type="hidden" name="paksa_nominal" value="<?= (int) $r['force'] ?>">
    <input name="alasan" type="text" maxlength="300" autocomplete="off" placeholder="Alasan (wajib untuk tolak)" aria-label="Alasan untuk @<?= e($r['username']) ?>">
    <div class="actions">
      <button class="btn small danger" name="keputusan" value="tolak" data-confirm="Batalkan fee yang belum cair untuk @<?= e($r['username']) ?>?">Tolak</button>
      <?php if ($r['ready']): ?><button class="btn small primary" name="keputusan" value="kreditkan" data-confirm="Masukkan <?= e(rupiah($r['ready'])) ?> ke saldo @<?= e($r['username']) ?>?">Kreditkan <?= e(rupiah($r['ready'])) ?></button>
      <?php elseif ($r['secure']): ?><button class="btn small primary" name="keputusan" value="kreditkan" data-confirm="Kunci klaim awal @<?= e($r['username']) ?> sampai <?= e(rupiah($r['secure'])) ?>? Setelah dikunci, fee ini tidak ditarik kembali walau utasnya hilang.">Kunci klaim awal</button><?php endif ?>
      <?php if ($r['force'] > 0 && $r['force'] !== $r['ready']): ?><button class="btn small outline" name="keputusan" value="paksa" data-confirm="Acc paksa @<?= e($r['username']) ?>: <?= e(rupiah($r['force'])) ?> langsung masuk saldo tanpa menunggu masa tahan dan penilaian akun. Fee ini tidak ditarik kembali walau utasnya hilang. Lanjutkan?">Acc paksa <?= e(rupiah($r['force'])) ?></button>
      <?php elseif ($r['force'] === 0 && $open > 0 && !$r['secure']): ?><button class="btn small outline" name="keputusan" value="paksa" data-confirm="Kunci <?= e(rupiah($open)) ?> klaim awal @<?= e($r['username']) ?> sekarang tanpa menunggu masa tahan? Setelah dikunci, fee ini tidak ditarik kembali.">Acc paksa kunci</button><?php endif ?>
    </div>
    <?php endif ?>
  </form>
</section>
<?php endforeach ?>
</div>
