<?php
/** Variabel: $flow dari FeeFlow::forUser, opsional $compact (beranda). Alur sederhana: dihitung, diproses, masuk saldo. */
$processing = $flow['holding'] + $flow['review'];
$stages = [
    ['eye', 'Dihitung dari views', $flow['estimate'], 'Setiap 1.000 views utas yang disetujui menambah fee.'],
    ['clock', 'Sedang diproses', $processing, 'Fee diperiksa dulu supaya adil, lalu otomatis masuk saldo.'],
    ['wallet', 'Masuk saldo', $flow['credited'], 'Sudah aman dan bisa ditarik ke e-wallet atau bank.'],
];
$current = $processing ? 1 : ($flow['credited'] ? 2 : 0);
?>
<section class="card flush fee-flow<?= !empty($compact) ? ' compact' : '' ?>">
  <div class="card-head"><div class="head"><span class="tile amber"><?= icon('coins') ?></span><div><h2>Alur fee</h2><p>Kirim utas, disetujui, views naik, lalu fee masuk saldo</p></div></div></div>
  <ol class="flow">
    <?php foreach ($stages as $i => [$ic, $title, $amount, $text]): ?>
    <li class="<?= $i < $current ? 'past' : ($i === $current ? 'here' : '') ?>">
      <span class="dot"><?= icon($ic) ?></span>
      <div><strong><?= e($title) ?></strong><b><?= e(rupiah($amount)) ?></b><?php if (empty($compact)): ?><p><?= e($text) ?></p><?php endif ?></div>
    </li>
    <?php endforeach ?>
  </ol>
  <?php if ($processing): ?>
  <div class="flow-note">
    <?= icon('clock') ?>
    <p><strong><?= e(rupiah($processing)) ?> sedang diproses.</strong> Fee ini sudah tercatat dan tidak hilang, tinggal menunggu pemeriksaan sebelum masuk saldo.</p>
  </div>
  <?php endif ?>
</section>
