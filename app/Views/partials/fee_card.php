<?php
/** Variabel: $campaign, $rate, $cap, $state */
$ends = strtotime($campaign['ends_at']);
$starts = strtotime($campaign['starts_at']);
$daysLeft = max(0, (int) ceil(($ends - time()) / 86400));
$length = max(1, $ends - $starts);
$elapsed = min(100, max(0, (time() - $starts) / $length * 100));
?>
<section class="fee-card">
  <div class="fee-main">
    <p class="eyebrow">Fee per 1.000 views</p>
    <p class="fee-amount"><small>Rp</small><?= angka($rate) ?></p>
    <p class="fee-note">Dihitung dari total views semua utas yang disetujui di akunmu</p>
  </div>
  <dl class="fee-facts">
    <div><dt><?= icon('coins') ?>Maksimum per akun</dt><dd><?= e(rupiah($cap)) ?></dd></div>
    <div><dt><?= icon('target') ?>Contoh 10.000 views</dt><dd class="accent"><?= e(rupiah(App\Services\AccountFeeCalculator::total(10000, $rate, $cap))) ?></dd></div>
    <div><dt><?= icon('calendar') ?>Periode</dt><dd><?= e(date('d/m', $starts)) ?> sampai <?= e(date('d/m/Y', $ends)) ?></dd></div>
    <div><dt><?= icon('clock') ?><?= $state === 'upcoming' ? 'Mulai dalam' : 'Sisa waktu' ?></dt><dd><?= $state === 'ended' ? 'Selesai' : ($state === 'upcoming' ? max(1, (int) ceil(($starts - time()) / 86400)) . ' hari' : ($daysLeft ? $daysLeft . ' hari' : 'Hari terakhir')) ?></dd></div>
  </dl>
  <?php if (!empty($campaign['early_claim'])): ?>
  <p class="fee-claim"><?= icon('wallet') ?><span><strong>Klaim fee kapan saja,</strong> masuk saldo setelah di-acc admin.</span></p>
  <?php endif ?>
  <div class="fee-time" aria-hidden="true"><div class="meter"><i data-width="<?= round($elapsed, 1) ?>"></i></div></div>
</section>
