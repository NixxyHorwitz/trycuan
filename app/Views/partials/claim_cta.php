<?php
/**
 * Pintasan klaim awal ke halaman Saldo. Variabel opsional: $claims (EarlyClaim::forUser), $claimCampaign (id campaign untuk disaring).
 */
$claimRows = $claims ?? App\Services\EarlyClaim::forUser((int) App\Core\Auth::user()['id']);
if (isset($claimCampaign)) $claimRows = array_filter($claimRows, static fn (array $c): bool => (int) $c['campaign_id'] === (int) $claimCampaign);
$claimNow = array_sum(array_map(static fn (array $c): int => $c['claim']['amount'], $claimRows));
$claimWhy = $claimRows ? reset($claimRows)['claim']['reason'] : null;
?>
<?php if ($claimRows): ?>
<a class="claim-cta<?= $claimNow ? ' ready' : '' ?>" href="/saldo#klaim">
  <span class="tile amber"><?= icon('coins') ?></span>
  <span class="txt"><strong><?= $claimNow ? e(rupiah($claimNow)) . ' bisa diklaim sekarang' : 'Klaim awal aktif' ?></strong><small><?= $claimNow ? 'Cairkan fee ke saldo tanpa menunggu masa tahan' : e($claimWhy ?? 'Fee bisa dicairkan tanpa menunggu masa tahan') ?></small></span>
  <span class="btn small <?= $claimNow ? 'primary' : 'outline' ?>"><?= $claimNow ? 'Klaim' : 'Buka' ?><?= icon('chevron') ?></span>
</a>
<?php endif ?>
