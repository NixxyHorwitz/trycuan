<?php
/** Variabel: $flow dari FeeFlow::forUser, opsional $compact (beranda). */
$stages = [
    ['eye', 'Dihitung dari views', $flow['estimate'], 'Setiap 1.000 views utas yang disetujui menambah estimasi fee.'],
    ['clock', 'Masa tahan ' . $flow['days'] . ' hari', $flow['holding'], 'Views masih bisa naik atau turun, dan klik diperiksa dari kecurangan.'],
    ['shield', 'Diperiksa admin', $flow['review'], 'Lolos masa tahan, menunggu dicek admin sebelum masuk saldo.'],
    ['wallet', 'Masuk saldo', $flow['credited'], 'Sudah aman dan bisa ditarik ke e-wallet atau bank.'],
];
$current = $flow['review'] ? 2 : ($flow['holding'] ? 1 : ($flow['credited'] ? 3 : 0));
?>
<section class="card flush fee-flow<?= !empty($compact) ? ' compact' : '' ?>">
  <div class="card-head"><div class="head"><span class="tile amber"><?= icon('coins') ?></span><div><h2>Kenapa fee belum langsung masuk saldo?</h2><p>Fee melewati empat tahap supaya pembayaran adil dan aman</p></div></div></div>
  <ol class="flow">
    <?php foreach ($stages as $i => [$ic, $title, $amount, $text]): ?>
    <li class="<?= $i < $current ? 'past' : ($i === $current ? 'here' : '') ?>">
      <span class="dot"><?= icon($ic) ?></span>
      <div><strong><?= e($title) ?></strong><b><?= e(rupiah($amount)) ?></b><?php if (empty($compact)): ?><p><?= e($text) ?></p><?php endif ?></div>
    </li>
    <?php endforeach ?>
  </ol>
  <div class="flow-note">
    <?= icon('alert') ?>
    <p><?php if ($flow['running']): ?><strong>Campaign masih berjalan.</strong> Selama itu views terus dihitung, jadi angkanya masih estimasi. <?php endif ?>
    <?php if ($flow['next']): ?>Bagian fee berikutnya lewat masa tahan <strong><?= e(date('d/m/Y H:i', $flow['next'])) ?> WIB</strong>, lalu diperiksa admin. <?php endif ?>
    Sudah tembus 1.000 views tapi saldo belum bertambah itu normal: fee-nya sedang di tahap masa tahan atau pemeriksaan, tidak hilang.</p>
  </div>
</section>
