<?php
/** Variabel: $tab, $withdrawals, $entries, $paid, $requested, $earned */
use App\Models\PayoutMethod;
use App\Models\PayoutProvider;

$label = ['pending' => 'Diproses', 'paid' => 'Berhasil', 'rejected' => 'Ditolak'];
$tone = ['pending' => 'warn', 'paid' => 'good', 'rejected' => 'bad'];
$counts = array_count_values(array_column($withdrawals, 'status'));
?>
<div class="page-head row"><div><h1>Riwayat</h1><p>Penarikan saldo dan semua mutasi.</p></div><a class="btn outline small" href="/saldo"><?= icon('wallet') ?>Saldo</a></div>

<dl class="hs-stats">
  <div><dt>Total fee masuk</dt><dd><?= e(rupiah($earned)) ?></dd></div>
  <div><dt>Sudah dicairkan</dt><dd class="good"><?= e(rupiah($paid)) ?></dd></div>
  <div><dt>Sedang diproses</dt><dd class="warn"><?= e(rupiah($requested)) ?></dd></div>
</dl>

<nav class="chips" aria-label="Jenis riwayat">
  <a class="chip" href="/riwayat"<?= $tab === 'penarikan' ? ' aria-current="true"' : '' ?>>Penarikan <b><?= count($withdrawals) ?></b></a>
  <a class="chip" href="/riwayat?tab=klaim"<?= $tab === 'klaim' ? ' aria-current="true"' : '' ?>>Klaim fee <b><?= count($claimsLog) ?></b></a>
  <a class="chip" href="/riwayat?tab=mutasi"<?= $tab === 'mutasi' ? ' aria-current="true"' : '' ?>>Mutasi saldo <b><?= count($entries) ?></b></a>
</nav>

<?php if ($tab === 'penarikan'): ?>
  <?php if (!$withdrawals): ?>
  <section class="empty"><?= icon('bank') ?><h2>Belum ada penarikan</h2><p>Setelah kamu menarik saldo, rinciannya muncul di sini lengkap dengan bukti transfer.</p><a class="btn primary" href="/saldo#tarik" data-turbo="false"><?= icon('up') ?>Tarik saldo</a></section>
  <?php else: ?>
  <div class="hs-filter" data-filter-group>
    <div class="chips"><?php foreach (['' => 'Semua', 'pending' => 'Diproses', 'paid' => 'Berhasil', 'rejected' => 'Ditolak'] as $k => $l): ?><button class="chip" type="button" data-filter="<?= $k ?>" aria-pressed="<?= $k === '' ? 'true' : 'false' ?>"><?= $l ?><?php if ($k !== ''): ?> <b><?= (int) ($counts[$k] ?? 0) ?></b><?php endif ?></button><?php endforeach ?></div>
    <ul class="hs-list">
      <?php foreach ($withdrawals as $w): $id = (int) $w['id']; $s = $w['status']; ?>
      <li class="hs-item" data-item="<?= e($s) ?>">
        <div class="hs-top">
          <?php $provider = $w['provider']; require ROOT . '/app/Views/partials/wallet_logo.php' ?>
          <div class="min-w-0"><strong><?= e(rupiah((int) $w['amount'])) ?></strong><small>ke <?= e(PayoutProvider::name($w['provider'])) ?> · <?= e($w['account_name']) ?> <?= e(PayoutMethod::masked($w)) ?></small></div>
          <span class="pill <?= $tone[$s] ?>"><?= $label[$s] ?></span>
        </div>
        <ol class="hs-steps">
          <li class="ok"><i><?= icon('check') ?></i><span>Diajukan<small><?= e(date('d/m/Y H:i', strtotime($w['created_at']))) ?></small></span></li>
          <li class="<?= $s === 'pending' ? 'now' : ($s === 'rejected' ? 'fail' : 'ok') ?>"><i><?= $s === 'rejected' ? icon('close') : ($s === 'paid' ? icon('check') : '2') ?></i><span><?= $s === 'rejected' ? 'Ditolak' : 'Ditransfer admin' ?><small><?= $w['processed_at'] ? e(date('d/m/Y H:i', strtotime($w['processed_at']))) : 'Menunggu' ?></small></span></li>
          <li class="<?= $s === 'paid' ? 'ok' : '' ?>"><i><?= $s === 'paid' ? icon('check') : '3' ?></i><span>Dana masuk<small><?= $s === 'paid' ? 'Selesai' : ($s === 'rejected' ? 'Saldo dikembalikan' : '-') ?></small></span></li>
        </ol>
        <?php if ($s === 'rejected' && $w['reason']): ?><p class="hs-note bad"><?= icon('alert') ?><span><?= e($w['reason']) ?>. Nominalnya sudah kembali ke saldo.</span></p><?php endif ?>
        <div class="hs-foot">
          <span class="hs-trx"><small>ID transaksi</small><code><?= e((string) $w['trx_id']) ?></code><?php if ($w['source'] === 'test'): ?> <?php endif ?></span>
          <?php if ($w['proof_file']): ?><a class="btn outline small" href="/penarikan/bukti?trx=<?= e(rawurlencode((string) $w['trx_id'])) ?>" target="_blank" rel="noopener"><?= icon('file') ?>Bukti transfer</a><?php endif ?>
        </div>
      </li>
      <?php endforeach ?>
    </ul>
    <p class="empty" data-none hidden>Tidak ada penarikan dengan status ini.</p>
  </div>
  <?php endif ?>
<?php elseif ($tab === 'klaim'): ?>
  <?php if (!$claimsLog): ?>
  <section class="empty"><?= icon('coins') ?><h2>Belum ada klaim</h2><p>Klaim fee dari halaman Saldo. Setelah di-acc admin, fee masuk saldo.</p><a class="btn primary" href="/saldo#klaim" data-turbo="false"><?= icon('coins') ?>Klaim fee</a></section>
  <?php else: ?>
  <ul class="hs-list">
    <?php foreach ($claimsLog as $c): $s = $c['status']; ?>
    <li class="hs-item">
      <div class="hs-top">
        <span class="tile amber"><?= icon('coins') ?></span>
        <div class="min-w-0"><strong><?= e(rupiah((int) ($s === 'approved' ? $c['credited'] : $c['amount']))) ?></strong><small><?= e($c['title']) ?></small></div>
        <span class="pill <?= ['pending' => 'warn', 'approved' => 'good', 'rejected' => 'bad'][$s] ?>"><?= ['pending' => 'Menunggu acc', 'approved' => 'Masuk saldo', 'rejected' => 'Ditolak'][$s] ?></span>
      </div>
      <ol class="hs-steps">
        <li class="ok"><i><?= icon('check') ?></i><span>Diklaim<small><?= e(date('d/m/Y H:i', strtotime($c['created_at']))) ?></small></span></li>
        <li class="<?= $s === 'pending' ? 'now' : ($s === 'rejected' ? 'fail' : 'ok') ?>"><i><?= $s === 'rejected' ? icon('close') : ($s === 'approved' ? icon('check') : '2') ?></i><span><?= $s === 'rejected' ? 'Ditolak' : 'Acc admin' ?><small><?= $c['decided_at'] ? e(date('d/m/Y H:i', strtotime($c['decided_at']))) : 'Menunggu' ?></small></span></li>
        <li class="<?= $s === 'approved' ? 'ok' : '' ?>"><i><?= $s === 'approved' ? icon('check') : '3' ?></i><span>Masuk saldo<small><?= $s === 'approved' ? 'Selesai' : '-' ?></small></span></li>
      </ol>
      <?php if ($s === 'rejected' && $c['reason']): ?><p class="hs-note bad"><?= icon('alert') ?><span><?= e($c['reason']) ?></span></p><?php endif ?>
      <?php if ($s === 'approved' && (int) $c['credited'] < (int) $c['amount']): ?><p class="hint">Diklaim <?= e(rupiah((int) $c['amount'])) ?>, yang masuk menyesuaikan views terakhir.</p><?php endif ?>
      <div class="hs-foot"><span class="hs-trx"><small>ID klaim</small><code><?= e($c['trx_id']) ?></code></span></div>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
<?php else: ?>
  <section class="card flush" data-filter-group>
    <?php if (!$entries): ?><div class="p-5"><p class="hint">Belum ada mutasi. Fee masuk ke sini setelah diperiksa admin, atau lewat klaim awal.</p></div><?php else: ?>
    <div class="chips px-4! pt-3 sm:px-5!"><?php foreach (['' => 'Semua', 'fee' => 'Fee', 'claim' => 'Klaim awal', 'withdrawal' => 'Penarikan', 'refund' => 'Dikembalikan', 'adjust' => 'Penyesuaian'] as $key => $name): ?><button class="chip" type="button" data-filter="<?= $key ?>" aria-pressed="<?= $key === '' ? 'true' : 'false' ?>"><?= $name ?></button><?php endforeach ?></div>
    <p class="hint px-5" data-none hidden>Tidak ada mutasi jenis ini.</p>
    <ul class="rows">
      <?php foreach ($entries as $row): $wd = $row['withdrawal_status']; $in = $row['amount'] > 0; ?>
      <li data-item="<?= e($row['type'] === 'clawback' ? 'clawback claim' : $row['type']) ?>"><div>
        <span class="ico <?= $in ? 'in' : 'out' ?>"><?= icon($in ? 'in' : 'up') ?></span>
        <span class="txt"><strong><?= e(App\Models\Ledger::TYPES[$row['type']] ?? $row['type']) ?></strong><span><?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?><?= $row['title'] ? ' · ' . e($row['title']) : '' ?><?= $row['type'] === 'refund' && $row['reason'] ? ' · ' . e($row['reason']) : '' ?><?= $row['note'] ? ' · ' . e($row['note']) : '' ?></span></span>
        <span class="ledger-end">
          <strong class="<?= $in ? 'ok' : '' ?>"><?= $in ? '+' : '-' ?><?= e(rupiah(abs((int) $row['amount']))) ?></strong>
          <?php if ($row['type'] === 'withdrawal' && $wd): ?><span class="pill <?= $tone[$wd] ?? '' ?>"><?= $label[$wd] ?? '' ?></span><?php endif ?>
        </span>
      </div></li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
  </section>
<?php endif ?>
