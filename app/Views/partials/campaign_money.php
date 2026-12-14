<?php
/** Penghasilan satu campaign: rincian fee, klaim awal, dan tarik saldo. Variabel: $part, $campaign. */
use App\Models\Ledger;
use App\Models\Setting;
use App\Services\EarlyClaim;
use App\Services\FeeFlow;

$flow = FeeFlow::forPart($part);
$balance = Ledger::balance((int) App\Core\Auth::user()['id']);
$minimum = Setting::int('min_withdrawal');
$claim = !empty($campaign['early_claim']) ? EarlyClaim::check($part, $campaign) : null;
$stages = [
    ['Terhitung', $flow['estimate'], 'Dari views utas yang disetujui'],
    ['Masa tahan', $flow['holding'], $flow['days'] . ' hari, views dan klik diperiksa'],
    ['Diperiksa admin', $flow['review'], 'Lolos masa tahan'],
    ['Masuk saldo', $flow['credited'], 'Sudah aman'],
];
?>
<section class="card money-card" id="penghasilan">
  <div class="money-head">
    <div><h2>Penghasilan di campaign ini</h2><p class="hint"><?= angka($flow['views']) ?> views<?= $flow['next'] ? ' · bagian berikutnya lewat masa tahan ' . e(date('d/m H:i', $flow['next'])) . ' WIB' : '' ?></p></div>
    <a class="more" href="/saldo">Riwayat<?= icon('chevron') ?></a>
  </div>
  <ol class="money-steps">
    <?php foreach ($stages as $i => [$label, $amount, $text]): ?>
    <li class="<?= $i === 3 ? 'done' : '' ?>"><span><?= e($label) ?></span><b><?= e(rupiah($amount)) ?></b><small><?= e($text) ?></small></li>
    <?php endforeach ?>
  </ol>
  <div class="money-acts">
    <?php if ($claim): ?>
    <div class="money-act<?= $claim['amount'] ? ' hot' : '' ?>">
      <div><span>Klaim awal</span><b><?= e(rupiah($claim['amount'])) ?></b><small><?= $claim['amount'] ? 'Cair ke saldo tanpa menunggu masa tahan' : e($claim['reason']) ?></small></div>
      <?php if ($claim['amount']): ?>
      <form class="bare" method="post" action="/saldo/klaim" data-once="Memproses..." data-confirm="Klaim <?= e(rupiah($claim['amount'])) ?> ke saldo? Fee ini ditarik kembali bila utasnya dihapus atau ditolak sebelum diperiksa admin.">
        <?= csrf_field() ?>
        <input type="hidden" name="participation" value="<?= (int) $part['id'] ?>">
        <input type="hidden" name="amount" value="<?= (int) $claim['amount'] ?>">
        <input type="hidden" name="kembali" value="/campaign/<?= (int) $campaign['id'] ?>">
        <button class="btn small primary" type="submit">Klaim</button>
      </form>
      <?php endif ?>
    </div>
    <?php endif ?>
    <div class="money-act">
      <div><span>Saldo bisa ditarik</span><b><?= e(rupiah($balance)) ?></b><small><?= $balance >= $minimum ? 'Ke e-wallet atau bank, 1 sampai 3 jam' : 'Minimal ' . e(rupiah($minimum)) . ', kurang ' . e(rupiah($minimum - max(0, $balance))) ?></small></div>
      <a class="btn small <?= $balance >= $minimum && !($claim['amount'] ?? 0) ? 'primary' : 'outline' ?>" href="/saldo<?= $balance >= $minimum ? '#tarik' : '' ?>" data-turbo="false"><?= $balance >= $minimum ? 'Tarik' : 'Saldo' ?></a>
    </div>
  </div>
  <?php if ($claim): ?><p class="hint money-note"><?= icon('shield') ?><span>Jangan hapus utas: fee klaim awal yang utasnya hilang atau ditolak sebelum diperiksa admin ditarik kembali dari saldo.</span></p><?php endif ?>
</section>
