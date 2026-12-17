<?php
/** Variabel: $rows (EarlyClaim::queue), $tab, $counts, $errors */
use App\Services\AccountTrustEvaluator as Trust;
use App\Services\EarlyClaim;

$num = static fn (int $n): string => number_format($n, 0, ',', '.');
$total = array_sum(array_map(static fn (array $r): int => (int) $r['payable'], $rows));
?>
<div class="page-head row"><div><h1>Pencairan fee</h1><p>Klaim fee dari freelancer. Bandingkan views dan klik sebelum menyetujui.</p></div>
  <?php if ($tab === 'pending'): ?><div class="text-right"><p class="hint">Total menunggu</p><p class="big text-ink!"><?= e(rupiah($total)) ?></p></div><?php endif ?></div>
<nav class="chips" aria-label="Status klaim"><?php foreach (EarlyClaim::STATUS as $key => $label): ?><a class="chip" href="/admin/fee<?= $key === 'pending' ? '' : "?status=$key" ?>"<?= $tab === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> <b><?= (int) $counts[$key] ?></b></a><?php endforeach ?></nav>

<?php if (!$rows): ?><section class="empty"><?= icon('coins') ?><h2><?= $tab === 'pending' ? 'Belum ada klaim' : 'Belum ada data' ?></h2><p>Klaim muncul di sini setelah freelancer menekan Klaim di halaman Saldo.</p></section><?php endif ?>
<div class="fee-grid">
<?php foreach ($rows as $r): $id = (int) $r['claim_id']; $trust = $r['trust']; $pending = $r['status'] === 'pending'; $short = $pending && (int) $r['payable'] < (int) $r['amount']; ?>
<section class="card fee-row">
  <header>
    <div class="min-w-0"><a class="title" href="/admin/akun/<?= (int) $r['part_id'] ?>">@<?= e($r['username']) ?></a><p><?= e($r['name']) ?> · <?= e($r['title']) ?></p></div>
    <div class="tags">
      <span class="tag<?= ['approved' => ' good', 'rejected' => ' fail'][$r['status']] ?? ' wait' ?>"><?= e(EarlyClaim::STATUS[$r['status']]) ?></span>
      <?php if ($pending): ?><span class="tag<?= ['wajar' => ' good', 'review' => ' fail'][$trust['status']] ?? '' ?>"><?= e(Trust::LABELS[$trust['status']]) ?></span><?php endif ?>
    </div>
  </header>
  <p class="claim-amount"><small>Klaim <code><?= e($r['trx_id']) ?></code></small><b><?= e(rupiah((int) ($r['status'] === 'approved' ? $r['credited'] : $r['amount']))) ?></b></p>
  <dl class="fee-stats">
    <div><dt>Views</dt><dd><?= $num((int) $r['total_views']) ?></dd></div>
    <div><dt>Klik</dt><dd title="Valid / ditahan / tidak valid"><?= $trust['valid'] ?><small> / <?= $trust['held'] ?> / <?= $trust['invalid'] ?></small></dd></div>
    <div><dt>CTR</dt><dd><?= $trust['ctr'] === null ? '-' : number_format($trust['ctr'], 2, ',', '.') . '%' ?></dd></div>
    <div><dt>Fee terhitung</dt><dd class="accent"><?= e(rupiah((int) $r['fee_total'])) ?></dd></div>
  </dl>
  <p class="fee-money"><span>Sudah masuk saldo <b><?= e(rupiah((int) $r['fee_credited'])) ?></b></span><span>Diajukan <b><?= e(date('d/m H:i', strtotime($r['created_at']))) ?></b></span><?php if (!$pending && $r['decided_at']): ?><span>Diputuskan <b><?= e(date('d/m H:i', strtotime($r['decided_at']))) ?></b></span><?php endif ?></p>
  <?php if ($pending && $trust['reasons']): ?><p class="fee-why"><?= e(implode(' · ', array_map(static fn (string $x): string => Trust::REASONS[$x], $trust['reasons']))) ?></p><?php endif ?>
  <?php if ($short): ?><p class="fee-why">Views turun sejak klaim diajukan: yang masuk saldo bila disetujui <?= e(rupiah((int) $r['payable'])) ?>.</p><?php endif ?>
  <?php if ($r['status'] === 'rejected' && $r['reason']): ?><p class="fee-why">Alasan: <?= e($r['reason']) ?></p><?php endif ?>
  <?php if ($pending): ?>
  <form class="fee-act bare" method="post" action="/admin/fee/<?= $id ?>">
    <?= csrf_field() ?>
    <?php if (isset($errors[$id])): ?><p class="error" role="alert"><?= e($errors[$id]) ?></p><?php endif ?>
    <input name="alasan" type="text" maxlength="300" autocomplete="off" placeholder="Alasan (wajib untuk tolak)" aria-label="Alasan untuk @<?= e($r['username']) ?>">
    <label class="check text-xs"><input type="checkbox" name="tolak_akun" value="1">Batalkan juga seluruh fee akun ini di campaign</label>
    <div class="actions">
      <button class="btn small danger" name="keputusan" value="tolak" data-confirm="Tolak klaim @<?= e($r['username']) ?>?">Tolak</button>
      <button class="btn small primary" name="keputusan" value="setujui"<?= (int) $r['payable'] <= 0 ? ' disabled' : '' ?> data-confirm="Masukkan <?= e(rupiah((int) $r['payable'])) ?> ke saldo @<?= e($r['username']) ?>?">Setujui <?= e(rupiah((int) $r['payable'])) ?></button>
    </div>
  </form>
  <?php endif ?>
</section>
<?php endforeach ?>
</div>
