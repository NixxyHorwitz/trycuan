<?php
/**
 * Halaman Saldo bergaya dompet digital: satu kartu saldo dengan empat tombol pintas,
 * dan setiap tindakan (tarik, klaim, rekening) terbuka di lembar sendiri tanpa perlu mencari.
 */
use App\Models\PayoutMethod;
use App\Models\PayoutProvider;
use App\Models\Setting;
$old += ['amount' => (string) $balance];
$field = static function (string $key, string $label, string $type, array $more = []) use ($errors, $old): void {
    $value = $type === 'password' ? '' : ($old[$key] ?? '');
    $error = $errors[$key] ?? null;
    extract($more, EXTR_SKIP);
    require ROOT . '/app/Views/partials/field.php';
};
$minimum = Setting::int('min_withdrawal');
$methodErrors = array_intersect_key($errors, array_flip(['provider', 'account_name', 'account_no']));
$fill = $minimum ? min(100, max(0, $balance) / $minimum * 100) : 100;
$maximum = Setting::int('max_withdrawal');
$eta = Setting::str('withdraw_eta');
$open = Setting::int('withdraw_open') === 1;
$methodOk = $method && PayoutProvider::usable($method['provider']);
$canWithdraw = $open && !$pending && $methodOk && $balance >= $minimum;
$wallets = PayoutProvider::choices('ewallet');
$banks = PayoutProvider::choices('bank');
$chosen = $old['provider'] ?? ($change['provider'] ?? ($method['provider'] ?? (array_key_first($wallets) ?? array_key_first($banks))));
$providerName = static fn (string $key): string => PayoutProvider::name($key);
$pick = static function (array $rows) use ($chosen): void {
    echo '<div class="wallet-grid">';
    foreach ($rows as $key => $row) {
        echo '<label><input class="sr" type="radio" name="provider" value="' . e($key) . '"' . ($chosen === $key ? ' checked' : '') . '>';
        $provider = $key;
        require ROOT . '/app/Views/partials/wallet_logo.php';
        echo '<span>' . e($row['name']) . '</span></label>';
    }
    echo '</div>';
};
$dest = static function (array $row, string $extra = '') use ($providerName): void {
    $provider = $row['provider'];
    echo '<div class="wd-current' . $extra . '">';
    require ROOT . '/app/Views/partials/wallet_logo.php';
    echo '<div><strong>' . e($providerName($row['provider'])) . '</strong><span>' . e($row['account_name']) . ' · ' . e(PayoutMethod::masked($row)) . '</span></div></div>';
};
$info = array_values(array_filter(array_map('trim', explode("\n", Setting::str('withdraw_info')))));
$processing = (int) ($flow['holding'] + $flow['review']);
$claimNow = array_sum(array_map(static fn (array $c): int => $c['claim']['amount'], $claims));
$claimPending = array_sum(array_map(static fn (array $c): int => $c['claim']['pending'], $claims));
$claimable = array_values(array_filter($claims, static fn (array $c): bool => $c['claim']['amount'] > 0));
// Lembar yang dibuka otomatis setelah form gagal, supaya pesan errornya langsung terlihat.
$autoOpen = $methodErrors ? 'payout' : (!empty($errors['amount']) ? 'withdraw' : (!empty($errors['claim']) ? 'claim' : ''));
?>
<div class="page-head"><h1>Saldo</h1></div>

<section class="wallet" aria-label="Saldo">
  <div class="wallet-main">
    <div class="wallet-top">
      <small>Saldo bisa ditarik</small>
      <?php if ($method): ?><button class="wallet-dest" type="button" data-open="payout"><?= icon('wallet') ?><span><?= e($providerName($method['provider'])) ?> <?= e(PayoutMethod::masked($method)) ?></span></button><?php endif ?>
    </div>
    <p class="wallet-money"><small>Rp</small><?= angka($balance) ?></p>
    <?php if ($balance < $minimum): ?>
    <div class="wallet-meter" aria-hidden="true"><i data-width="<?= round($fill, 1) ?>"></i></div>
    <p class="wallet-note">Kurang <strong><?= e(rupiah($minimum - max(0, $balance))) ?></strong> lagi · minimal <?= e(rupiah($minimum)) ?></p>
    <?php else: ?>
    <p class="wallet-note ok"><?= icon('check') ?>Siap ditarik</p>
    <?php endif ?>
    <?php if ($processing > 0): ?>
    <button class="wallet-pending" type="button" data-open="processing"><span class="dot"></span><span><b><?= e(rupiah($processing)) ?></b> sedang diproses</span><small><?= $claimPending ? e(rupiah($claimPending)) . ' sudah diklaim, menunggu acc admin' : ($claimNow ? 'Klaim dulu supaya masuk saldo' : 'Masuk saldo setelah diklaim dan di-acc') ?></small></button>
    <?php endif ?>
  </div>
  <nav class="wallet-actions" aria-label="Aksi saldo">
    <button type="button" data-open="withdraw"<?= $canWithdraw ? ' class="wa-go"' : '' ?>><span><?= icon('up') ?></span>Tarik</button>
    <button type="button" data-open="claim"<?= $claimNow ? ' class="wa-go wa-claim"' : '' ?>><span><?= icon('coins') ?><?php if ($claimNow): ?><b><?= count($claimable) ?></b><?php endif ?></span>Klaim</button>
    <button type="button" data-open="payout"><span><?= icon('bank') ?><?php if (!$method): ?><b>!</b><?php endif ?></span>Rekening</button>
    <a href="/riwayat"><span><?= icon('history') ?></span>Riwayat</a>
  </nav>
  <dl class="wallet-facts">
    <div><dt>Total saldo</dt><dd><?= e(rupiah(max(0, $balance) + $processing)) ?></dd></div>
    <div><dt>Total fee</dt><dd><?= e(rupiah($earned)) ?></dd></div>
    <div><dt>Dicairkan</dt><dd><?= e(rupiah($paid)) ?></dd></div>
  </dl>
</section>

<?php // Satu pesan terpenting saja, supaya tidak menumpuk. ?>
<?php if ($pending): $at = strtotime($pending['created_at']); $late = time() > $at + 24 * 3600; ?>
<section class="wd-track" aria-label="Penarikan berjalan">
  <div class="wd-track-head"><strong>Penarikan <?= e(rupiah((int) $pending['amount'])) ?> sedang diproses</strong><span class="pill warn">Diproses</span></div>
  <ol>
    <li class="ok"><i><?= icon('check') ?></i><span>Diajukan<small><?= e(date('d/m H:i', $at)) ?></small></span></li>
    <li class="now"><i>2</i><span>Ditransfer admin<small><?= $late ? 'Lebih lama dari biasanya' : 'Perkiraan ' . e($eta) ?></small></span></li>
    <li><i>3</i><span>Dana masuk<small>Bukti di riwayat</small></span></li>
  </ol>
  <p class="hint">Ke <?= e($providerName($pending['provider'])) ?> · <?= e($pending['account_name']) ?><?= $late ? '. Belum masuk? Hubungi bantuan lewat Live chat.' : '' ?></p>
</section>
<?php elseif ($claimNow): ?>
<button class="wallet-alert claim" type="button" data-open="claim"><span class="tile amber"><?= icon('coins') ?></span><span class="txt"><strong><?= e(rupiah($claimNow)) ?> bisa diklaim sekarang</strong><small>Ajukan klaim, masuk saldo setelah di-acc admin</small></span><span class="btn small primary">Klaim</span></button>
<?php elseif (!$method): ?>
<button class="wallet-alert" type="button" data-open="payout"><span class="tile blue"><?= icon('bank') ?></span><span class="txt"><strong>Atur rekening pencairan</strong><small>Pilih e-wallet atau bank tujuan sekali saja</small></span><span class="btn small outline">Atur</span></button>
<?php endif ?>
<?php if ($balance < 0): ?><p class="notice bad" role="alert"><?= icon('alert') ?><span>Saldo minus karena fee klaim awal ditarik kembali: utas pendukungnya hilang atau ditolak sebelum masa tahan selesai. Saldo kembali normal saat fee baru masuk.</span></p><?php endif ?>
<?php if (!$open): ?><p class="notice warn"><?= icon('alert') ?><span>Penarikan sedang ditutup sementara oleh admin.</span></p><?php endif ?>
<?php if ($method && !$methodOk): ?><p class="notice warn"><?= icon('alert') ?><span><?= e($providerName($method['provider'])) ?> sedang tidak tersedia. <button class="link" type="button" data-open="payout">Ajukan rekening lain</button> untuk menarik saldo.</span></p><?php endif ?>


<div class="work gap">
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile violet"><?= icon('history') ?></span><div><h2>Penarikan terakhir</h2><p>Rincian lengkap dan bukti transfer ada di Riwayat</p></div></div><a class="more" href="/riwayat">Riwayat<?= icon('chevron') ?></a></div>
    <?php if (!$recent): ?><p class="hint px-5 pb-5">Belum ada penarikan.</p><?php else: ?>
    <ul class="rows">
      <?php foreach ($recent as $w): $s = $w['status']; ?>
      <li><a href="/riwayat"><span class="ico <?= $s === 'paid' ? 'in' : 'out' ?>"><?= icon($s === 'paid' ? 'check' : ($s === 'rejected' ? 'close' : 'clock')) ?></span><span class="txt"><strong><?= e(rupiah((int) $w['amount'])) ?></strong><span><?= e(date('d/m/Y H:i', strtotime($w['created_at']))) ?> · <?= e($providerName($w['provider'])) ?></span></span><span class="pill <?= ['paid' => 'good', 'pending' => 'warn', 'rejected' => 'bad'][$s] ?>"><?= ['paid' => 'Berhasil', 'pending' => 'Diproses', 'rejected' => 'Ditolak'][$s] ?></span></a></li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
  </section>
  <aside class="stack">
    <section class="card wd-help">
      <h2>Cara tarik saldo</h2>
      <ol>
        <li class="<?= $method ? 'ok' : '' ?>"><i><?= $method ? icon('check') : 1 ?></i><span><strong>Atur rekening</strong>E-wallet atau bank, cukup sekali.</span></li>
        <li class="<?= $balance >= $minimum ? 'ok' : '' ?>"><i><?= $balance >= $minimum ? icon('check') : 2 ?></i><span><strong>Saldo minimal <?= e(rupiah($minimum)) ?></strong>Klaim fee yang diproses, lalu tunggu acc admin.</span></li>
        <li><i>3</i><span><strong>Tekan Tarik</strong>Admin mentransfer, biasanya <?= e($eta) ?>.</span></li>
      </ol>
      <button class="btn primary block" type="button" data-open="<?= $method ? 'withdraw' : 'payout' ?>"><?= icon($method ? 'up' : 'bank') ?><?= $method ? 'Tarik saldo' : 'Atur rekening' ?></button>
    </section>
  </aside>
</div>

<?php /* ---------- Lembar: tarik saldo ---------- */ ?>
<dialog class="modal sheet" id="withdraw" aria-label="Tarik saldo"<?= $autoOpen === 'withdraw' ? ' data-autopen' : '' ?>>
  <div class="sheet-title"><h2>Tarik saldo</h2><button class="icon-btn" type="button" data-close aria-label="Tutup"><?= icon('close') ?></button></div>
  <?php if ($pending): ?>
    <div class="sheet-state"><?= icon('clock') ?><strong>Masih ada penarikan yang diproses</strong><p><?= e(rupiah((int) $pending['amount'])) ?> ke <?= e($providerName($pending['provider'])) ?>. Penarikan berikutnya bisa diajukan setelah yang ini selesai.</p></div>
  <?php elseif (!$open): ?>
    <div class="sheet-state"><?= icon('pause') ?><strong>Penarikan sedang ditutup</strong><p>Admin menutup penarikan sementara. Saldo kamu aman, coba lagi nanti.</p></div>
  <?php elseif (!$method): ?>
    <div class="sheet-state"><?= icon('bank') ?><strong>Atur rekening dulu</strong><p>Pilih e-wallet atau bank tujuan. Setelah tersimpan, kamu langsung kembali ke sini.</p><button class="btn primary" type="button" data-close data-open="payout"><?= icon('bank') ?>Atur rekening</button></div>
  <?php elseif (!$methodOk): ?>
    <div class="sheet-state"><?= icon('alert') ?><strong><?= e($providerName($method['provider'])) ?> sedang tidak tersedia</strong><p>Ajukan rekening lain. Setelah disetujui admin, kamu bisa menarik lagi.</p><button class="btn primary" type="button" data-close data-open="payout">Ajukan rekening lain</button></div>
  <?php elseif ($balance < $minimum): ?>
    <div class="sheet-state"><?= icon('coins') ?><strong>Saldo belum cukup</strong><p>Minimal penarikan <?= e(rupiah($minimum)) ?>. Kurang <?= e(rupiah($minimum - max(0, $balance))) ?> lagi.</p>
      <?php if ($claimNow): ?><button class="btn primary" type="button" data-close data-open="claim"><?= icon('coins') ?>Klaim <?= e(rupiah($claimNow)) ?> dulu</button><?php else: ?><a class="btn outline" href="/campaign">Cari campaign<?= icon('arrow') ?></a><?php endif ?></div>
  <?php else: $top = $maximum ? min($maximum, max(0, $balance)) : max(0, $balance); ?>
    <p class="sheet-label">Dikirim ke</p>
    <?php $dest($method) ?>
    <?php if ($change): ?><p class="hint mt-1">Ada permintaan ganti rekening yang menunggu admin. Penarikan ini tetap ke rekening di atas.</p><?php endif ?>
    <form method="post" action="/saldo/tarik" data-once="Mengajukan...">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <?php $field('amount', 'Nominal', 'text', ['money' => true, 'hint' => 'Saldo ' . rupiah($balance) . '. Minimal ' . rupiah($minimum) . ($maximum ? ', maksimal ' . rupiah($maximum) : '') . '.', 'attrs' => 'data-minimum="' . $minimum . '" data-maximum="' . $top . '" inputmode="numeric"']) ?>
      <div class="quick-amounts"><?php foreach (array_unique([$minimum, (int) (floor($top / 2 / 1000) * 1000), $top]) as $amount): if ($amount < $minimum || $amount > $top) continue; ?><button class="chip" type="button" data-amount="<?= $amount ?>"><?= $amount === $balance ? 'Semua' : e(rupiah($amount)) ?></button><?php endforeach ?></div>
      <?php if ($needsRefresh && Setting::int('withdraw_need_refresh')): ?><p class="notice warn"><?= icon('alert') ?><span>Views belum terbaru. <a href="/dashboard">Refresh di beranda</a> dulu sebelum menarik.</span></p><?php endif ?>
      <p class="hint"><?= icon('clock') ?> Diproses admin, biasanya <?= e($eta) ?>. Saldo langsung ditahan.</p>
      <?php if ($info): ?><ul class="wd-info"><?php foreach ($info as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul><?php endif ?>
      <button class="btn primary block large" type="submit"><?= icon('up') ?>Tarik sekarang</button>
    </form>
  <?php endif ?>
</dialog>

<?php /* ---------- Lembar: klaim fee ---------- */ ?>
<dialog class="modal sheet" id="claim" aria-label="Klaim fee"<?= $autoOpen === 'claim' ? ' data-autopen' : '' ?>>
  <div class="sheet-title"><h2>Klaim fee</h2><button class="icon-btn" type="button" data-close aria-label="Tutup"><?= icon('close') ?></button></div>
  <?php if (!empty($errors['claim'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['claim']) ?></span></div><?php endif ?>
  <?php if (!$claims): ?>
    <div class="sheet-state"><?= icon('coins') ?><strong>Belum ada fee yang bisa diklaim</strong><p>Fee bertambah setiap 1.000 views dari utas yang disetujui. Setelah ada, klaim di sini lalu tunggu acc admin.</p><a class="btn outline" href="/campaign">Lihat campaign<?= icon('arrow') ?></a></div>
  <?php else: ?>
    <ol class="claim-steps"><li class="on">Klaim</li><li>Acc admin</li><li>Masuk saldo</li></ol>
    <?php if (count($claimable) > 1): ?>
    <form class="claim-all" method="post" action="/saldo/klaim-semua" data-once="Mengajukan..." data-confirm="Ajukan klaim <?= e(rupiah($claimNow)) ?> dari <?= count($claimable) ?> campaign? Masuk saldo setelah di-acc admin.">
      <?= csrf_field() ?><input type="hidden" name="total" value="<?= $claimNow ?>">
      <button class="btn primary block large" type="submit"><?= icon('in') ?>Klaim semua <?= e(rupiah($claimNow)) ?></button>
    </form>
    <?php endif ?>
    <ul class="claim-sheet">
      <?php foreach ($claims as $c): $r = $c['claim']; ?>
      <li>
        <div class="claim-row"><div class="min-w-0"><strong><?= e($c['title']) ?></strong><small>Terhitung <?= e(rupiah((int) $c['fee_total'])) ?> · sudah masuk <?= e(rupiah((int) $c['fee_credited'])) ?></small></div><b><?= e(rupiah($r['amount'] ?: $r['pending'])) ?></b></div>
        <?php if ($r['amount'] > 0): ?>
        <form class="bare" method="post" action="/saldo/klaim" data-once="Mengajukan..." data-confirm="Ajukan klaim <?= e(rupiah($r['amount'])) ?>? Masuk saldo setelah di-acc admin.">
          <?= csrf_field() ?><input type="hidden" name="participation" value="<?= (int) $c['id'] ?>"><input type="hidden" name="amount" value="<?= (int) $r['amount'] ?>">
          <button class="btn <?= count($claimable) > 1 ? 'outline' : 'primary' ?> block" type="submit"><?= icon('in') ?>Klaim <?= e(rupiah($r['amount'])) ?></button>
        </form>
        <?php elseif ($r['pending']): ?><p class="claim-why wait"><?= icon('clock') ?><span>Menunggu acc admin. Masuk saldo setelah disetujui.</span></p>
        <?php else: ?><p class="claim-why"><?= icon('clock') ?><span><?= e($r['reason']) ?></span></p><?php endif ?>
      </li>
      <?php endforeach ?>
    </ul>
    <p class="flow-note"><?= icon('shield') ?><span>Admin memeriksa views dan klik sebelum menyetujui. Klaim bisa diajukan lagi setiap fee bertambah. <a href="/riwayat?tab=klaim">Riwayat klaim</a></span></p>
  <?php endif ?>
</dialog>

<?php /* ---------- Lembar: rekening ---------- */ ?>
<dialog class="modal sheet" id="payout" aria-label="Rekening pencairan"<?= $autoOpen === 'payout' ? ' data-autopen' : '' ?>>
  <div class="sheet-title"><h2>Rekening pencairan</h2><button class="icon-btn" type="button" data-close aria-label="Tutup"><?= icon('close') ?></button></div>
  <?php if ($method): ?><p class="sheet-label">Dipakai sekarang</p><?php $dest($method) ?><?php endif ?>
  <?php if ($change): ?>
  <div class="wd-change">
    <div class="wd-change-head"><span class="tag wait"><?= icon('clock') ?>Menunggu admin</span><small>Diajukan <?= e(date('d/m H:i', strtotime($change['created_at']))) ?></small></div>
    <?php $dest($change) ?>
    <p class="hint">Penarikan tetap ke rekening lama sampai permintaan ini disetujui.</p>
    <form class="bare" method="post" action="/saldo/rekening/batal" data-once><?= csrf_field() ?><button class="btn ghost small" type="submit"><?= icon('close') ?>Batalkan permintaan</button></form>
  </div>
  <?php elseif ($lastChange && $lastChange['status'] === 'rejected'): ?>
  <div class="notice bad" role="status"><?= icon('alert') ?><span><strong>Permintaan ganti rekening ditolak.</strong> <?= e((string) $lastChange['reason']) ?></span></div>
  <?php elseif ($lastChange && $lastChange['status'] === 'approved' && strtotime((string) $lastChange['reviewed_at']) > time() - 3 * 86400): ?>
  <div class="notice ok" role="status"><?= icon('check') ?><span>Rekening baru sudah disetujui admin.</span></div>
  <?php endif ?>
  <details class="payout-edit"<?= !$method || $methodErrors ? ' open' : '' ?>>
    <summary><?= $method ? ($change ? 'Ubah permintaan' : 'Ganti rekening') : 'Pilih e-wallet atau bank' ?><?= icon('down') ?></summary>
    <?php if ($method): ?><p class="hint"><?= icon('shield') ?> Demi keamanan saldo, rekening baru aktif setelah dicek admin.</p><?php endif ?>
    <form method="post" action="/saldo/rekening" data-once>
      <?= csrf_field() ?>
      <fieldset class="wallet-pick">
        <?php if (!$wallets && !$banks): ?><p class="hint">Belum ada bank atau e-wallet yang dibuka. Coba lagi nanti.</p><?php endif ?>
        <?php if ($wallets): ?><legend>E-wallet</legend><?php $pick($wallets) ?><?php endif ?>
        <?php if ($banks && $wallets): ?><details class="banks"<?= isset($banks[$chosen]) ? ' open' : '' ?>><summary>Transfer bank<?= icon('down') ?></summary><?php $pick($banks) ?></details>
        <?php elseif ($banks): ?><legend>Transfer bank</legend><?php $pick($banks) ?><?php endif ?>
        <?php if (!empty($errors['provider'])): ?><p class="error"><?= e($errors['provider']) ?></p><?php endif ?>
      </fieldset>
      <?php
      $field('account_name', 'Nama pemilik akun', 'text', ['attrs' => 'minlength="2" maxlength="80"', 'auto' => 'name', 'hint' => 'Sesuai nama di e-wallet atau rekening.']);
      $field('account_no', $wallets && $banks ? 'Nomor HP atau rekening' : ($banks ? 'Nomor rekening' : 'Nomor HP e-wallet'), 'text', ['attrs' => 'maxlength="26" inputmode="numeric" data-pattern="^[\d\s.\-]{6,26}$" data-pattern-text="Nomor hanya angka, minimal 6 digit."', 'hint' => ($wallets ? 'E-wallet: nomor HP yang terdaftar, misalnya 0812.... ' : '') . 'Disimpan terenkripsi.']);
      ?>
      <button class="btn primary block" type="submit"><?= $method ? 'Kirim ke admin' : 'Simpan rekening' ?></button>
    </form>
  </details>
</dialog>

<?php /* ---------- Lembar: saldo diproses ---------- */ ?>
<dialog class="modal sheet" id="processing" aria-label="Saldo diproses">
  <div class="sheet-title"><h2>Saldo diproses</h2><button class="icon-btn" type="button" data-close aria-label="Tutup"><?= icon('close') ?></button></div>
  <p class="proc-amount"><?= e(rupiah($processing)) ?></p>
  <ol class="proc-flow">
    <li class="ok"><i><?= icon('send') ?></i><span><strong>Utas dikirim dan disetujui</strong>Admin memeriksa utas sesuai brief.</span></li>
    <li class="ok"><i><?= icon('eye') ?></i><span><strong>Views naik, fee dihitung</strong>Setiap 1.000 views menambah fee.</span></li>
    <li class="<?= $claimPending ? 'ok' : 'now' ?>"><i><?= icon('coins') ?></i><span><strong>Klaim fee</strong><?= $claimPending ? 'Sudah diklaim ' . e(rupiah($claimPending)) . '.' : 'Tekan Klaim untuk mengajukan fee ke admin.' ?></span></li>
    <li class="<?= $claimPending ? 'now' : '' ?>"><i><?= icon('shield') ?></i><span><strong>Acc admin</strong>Admin memeriksa views dan klik.</span></li>
    <li><i><?= icon('wallet') ?></i><span><strong>Masuk saldo</strong>Setelah disetujui, langsung bisa ditarik.</span></li>
  </ol>
  <p class="hint">Fee yang diproses sudah tercatat dan tidak hilang. Fee baru masuk saldo setelah kamu klaim dan admin menyetujui.</p>
  <?php if ($claimNow): ?><button class="btn primary block mt-3" type="button" data-close data-open="claim"><?= icon('coins') ?>Klaim <?= e(rupiah($claimNow)) ?> sekarang</button><?php endif ?>
</dialog>
