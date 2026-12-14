<?php
/** Variabel: $claims dari EarlyClaim::forUser, $errors['claim']. */
?>
<section class="card flush claim-card" id="klaim">
  <div class="card-head"><div class="head"><span class="tile"><?= icon('coins') ?></span><div><h2>Klaim awal</h2><p>Cairkan fee sekarang, tanpa menunggu masa tahan</p></div></div></div>
  <?php if (!empty($errors['claim'])): ?><div class="notice bad mx-4 sm:mx-5" role="alert" data-form-error><?= icon('alert') ?><span><?= e($errors['claim']) ?></span></div><?php endif ?>
  <ul class="claim-list">
    <?php foreach ($claims as $c): $r = $c['claim']; ?>
    <li>
      <div class="claim-top">
        <div><strong><?= e($c['title']) ?></strong><span>Semua fee terhitung bisa diklaim · minimal <?= e(rupiah($r['min'])) ?> · jeda <?= (int) $c['early_claim_gap'] ?> jam</span></div>
      </div>
      <dl class="claim-facts">
        <div><dt>Fee terhitung</dt><dd><?= e(rupiah((int) $c['fee_total'])) ?></dd></div>
        <div><dt>Sudah masuk saldo</dt><dd><?= e(rupiah((int) $c['fee_credited'])) ?></dd></div>
        <div class="hot"><dt>Bisa diklaim sekarang</dt><dd><?= e(rupiah($r['amount'])) ?></dd></div>
      </dl>
      <?php if ($r['amount'] > 0): ?>
      <form method="post" action="/saldo/klaim" data-once="Memproses..." data-confirm="Klaim <?= e(rupiah($r['amount'])) ?> ke saldo? Fee ini ditarik kembali bila utasnya dihapus atau ditolak sebelum diperiksa admin.">
        <?= csrf_field() ?>
        <input type="hidden" name="participation" value="<?= (int) $c['id'] ?>">
        <input type="hidden" name="amount" value="<?= (int) $r['amount'] ?>">
        <button class="btn primary" type="submit"><?= icon('in') ?>Klaim <?= e(rupiah($r['amount'])) ?></button>
      </form>
      <?php else: ?>
      <p class="claim-why"><?= icon('clock') ?><span><?= e($r['reason']) ?></span></p>
      <?php endif ?>
    </li>
    <?php endforeach ?>
  </ul>
  <div class="flow-note">
    <?= icon('shield') ?>
    <p>Klaim bisa diulang setiap views bertambah. <strong>Jangan hapus utas</strong>: fee klaim awal yang utasnya hilang atau ditolak sebelum diperiksa admin akan ditarik kembali dari saldo.</p>
  </div>
</section>
