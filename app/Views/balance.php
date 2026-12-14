<?php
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
$chosen = $old['provider'] ?? ($method['provider'] ?? (array_key_first($wallets) ?? array_key_first($banks)));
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
$info = array_values(array_filter(array_map('trim', explode("\n", Setting::str('withdraw_info')))));
?>
<div class="page-head"><h1>Saldo</h1></div>
<?php $claimNow = array_sum(array_map(static fn (array $c): int => $c['claim']['amount'], $claims)); ?>
<section class="panel">
  <div>
    <p class="eyebrow">Bisa ditarik</p>
    <p class="money"><small>Rp</small><?= angka($balance) ?></p>
    <div class="meter" aria-hidden="true"><i data-width="<?= round($fill, 1) ?>"></i></div>
    <div class="meter-note"><span>Minimum <strong><?= e(rupiah($minimum)) ?></strong></span><span><?= $balance >= $minimum ? '<strong>Siap ditarik</strong>' : '<strong>' . e(rupiah($minimum - $balance)) . '</strong> lagi' ?></span></div>
    <div class="actions mt-5">
      <?php if ($claimNow): ?><a class="btn primary" href="#klaim" data-turbo="false"><?= icon('coins') ?>Klaim <?= e(rupiah($claimNow)) ?></a><?php endif ?>
      <?php if ($canWithdraw): ?><button class="btn light" type="button" data-open="withdraw"><?= icon('up') ?>Tarik saldo</button>
      <?php elseif (!$methodOk): ?><a class="btn light" href="#metode" data-turbo="false"><?= icon('wallet') ?><?= $method ? 'Ganti tujuan' : 'Pilih tujuan' ?></a>
      <?php else: ?><a class="btn light" href="/campaign">Cari campaign<?= icon('arrow') ?></a><?php endif ?>
      <a class="btn outline" href="/insight">Lihat potensi fee</a>
    </div>
    <dl class="hero-facts">
      <div><dt>Total fee masuk</dt><dd><?= e(rupiah($earned)) ?></dd></div>
      <div><dt>Sudah dicairkan</dt><dd><?= e(rupiah($paid)) ?></dd></div>
      <div><dt>Belum bisa ditarik</dt><dd><?= e(rupiah($flow['holding'] + $flow['review'])) ?></dd></div>
    </dl>
    <?php if ($balance < 0): ?><p class="notice bad mt-3" role="alert"><?= icon('alert') ?><span>Saldo minus karena fee klaim awal ditarik kembali: utas pendukungnya hilang atau ditolak sebelum masa tahan selesai. Saldo kembali normal saat fee baru masuk.</span></p><?php endif ?>
    <?php if (!$open): ?><p class="notice warn mt-3"><?= icon('alert') ?><span>Penarikan sedang ditutup sementara oleh admin.</span></p><?php endif ?>
    <?php if ($method && !$methodOk): ?><p class="notice warn mt-3"><?= icon('alert') ?><span><?= e($providerName($method['provider'])) ?> sedang tidak tersedia. <a href="#metode" data-turbo="false">Ganti tujuan pencairan</a> untuk menarik saldo.</span></p><?php endif ?>
    <?php if ($needsRefresh && $canWithdraw && Setting::int('withdraw_need_refresh')): ?><p class="hint mt-3">Views belum terbaru. <a href="/dashboard">Refresh di beranda</a> dulu sebelum menarik.</p><?php endif ?>
  </div>
  <div>
    <?php if ($pending): $at = strtotime($pending['created_at']); $late = time() > $at + 24 * 3600; ?>
    <div class="eyebrow-row"><p class="eyebrow">Penarikan berjalan</p><span class="pill warn">Diproses</span></div>
    <div class="wd-current"><?php $provider = $pending['provider']; require ROOT . '/app/Views/partials/wallet_logo.php' ?><div><strong><?= e(rupiah((int) $pending['amount'])) ?></strong><span>ke <?= e($providerName($pending['provider'])) ?> · <?= e($pending['account_name']) ?></span></div></div>
    <ol class="step-list mt-3">
      <li class="ok"><div><span class="num"><?= icon('check') ?></span><span class="txt"><strong>Diajukan</strong><span><?= e(date('d/m H:i', $at)) ?> WIB. Saldo sudah ditahan</span></span></div></li>
      <li class="now"><div><span class="num">2</span><span class="txt"><strong>Ditransfer admin</strong><span><?= $late ? 'Lebih lama dari biasanya. Hubungi bantuan bila belum masuk' : 'Perkiraan selesai ' . e($eta) ?></span></span></div></li>
      <li><div><span class="num">3</span><span class="txt"><strong>Dana masuk</strong><span>Bukti transfer muncul di riwayat</span></span></div></li>
    </ol>
    <?php else: ?>
    <div class="eyebrow-row"><p class="eyebrow">Cara menarik</p><span class="pill"><?= icon('clock') ?><?= e($eta) ?></span></div>
    <ol class="step-list">
      <li class="<?= $method ? 'ok' : 'now' ?>"><a href="#metode" data-turbo="false"><span class="num"><?= $method ? icon('check') : 1 ?></span><span class="txt"><strong><?= $method ? 'Tujuan: ' . e($providerName($method['provider'])) : ($wallets && $banks ? 'Pilih e-wallet atau bank' : ($banks ? 'Pilih rekening bank' : 'Pilih e-wallet')) ?></strong><span><?= $method ? e($method['account_name']) . ' ' . e(PayoutMethod::masked($method)) : e(implode(', ', array_slice(array_column($wallets + $banks, 'name'), 0, 3)) . (count($wallets + $banks) > 3 ? ', dan lainnya' : '')) ?></span></span><?= icon('chevron') ?></a></li>
      <li class="<?= $method && $canWithdraw ? 'now' : '' ?>"><div><span class="num">2</span><span class="txt"><strong>Ajukan nominal</strong><span>Minimal <?= e(rupiah($minimum)) ?><?= $maximum ? ', maksimal ' . e(rupiah($maximum)) : '' ?>, saldo langsung ditahan</span></span></div></li>
      <li><div><span class="num">3</span><span class="txt"><strong>Admin mentransfer</strong><span>Biasanya selesai <?= e($eta) ?></span></span></div></li>
      <li><div><span class="num">4</span><span class="txt"><strong>Dana masuk dan ada bukti</strong><span>Bukti transfer bisa dibuka di riwayat</span></span></div></li>
    </ol>
    <?php endif ?>
  </div>
</section>
<?php if (!empty($errors['amount'])): ?><div class="notice bad gap" role="alert"><?= icon('alert') ?><span><?= e($errors['amount']) ?></span></div><?php endif ?>
<div class="work gap">
  <div class="stack">
  <?php if ($claims) require ROOT . '/app/Views/partials/early_claim.php' ?>
  <?php $compact = true; require ROOT . '/app/Views/partials/fee_flow.php' ?>
  <section class="card flush" data-filter-group>
    <div class="card-head"><div class="head"><span class="tile violet"><?= icon('history') ?></span><div><h2>Riwayat</h2><p>Fee masuk dan penarikan</p></div></div></div>
    <?php if (!$entries): ?><div class="p-5"><p class="hint">Belum ada mutasi. Fee masuk ke sini setelah masa tahan dan pemeriksaan admin.</p></div><?php else: ?>
    <div class="chips px-4! pt-3 sm:px-5!"><?php foreach (['' => 'Semua', 'fee' => 'Fee', 'claim' => 'Klaim awal', 'withdrawal' => 'Penarikan', 'refund' => 'Dikembalikan', 'adjust' => 'Penyesuaian'] as $key => $label): ?><button class="chip" type="button" data-filter="<?= $key ?>" aria-pressed="<?= $key === '' ? 'true' : 'false' ?>"><?= $label ?></button><?php endforeach ?></div>
    <p class="hint px-5" data-none hidden>Tidak ada mutasi jenis ini.</p>
    <ul class="rows">
      <?php foreach ($entries as $row): $wd = $row['withdrawal_status']; $in = $row['amount'] > 0; ?>
      <li data-item="<?= e($row['type'] === 'clawback' ? 'clawback claim' : $row['type']) ?>"><div>
        <span class="ico <?= $in ? 'in' : 'out' ?>"><?= icon($in ? 'in' : 'up') ?></span>
        <span class="txt"><strong><?= e(App\Models\Ledger::TYPES[$row['type']] ?? $row['type']) ?></strong><span><?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?><?= $row['title'] ? ' · ' . e($row['title']) : '' ?><?= $row['type'] === 'refund' && $row['reason'] ? ' · ' . e($row['reason']) : '' ?><?= $row['note'] ? ' · ' . e($row['note']) : '' ?></span></span>
        <span class="ledger-end">
          <strong class="<?= $in ? 'ok' : '' ?>"><?= $in ? '+' : '-' ?><?= e(rupiah(abs((int) $row['amount']))) ?></strong>
          <?php if ($row['type'] === 'withdrawal'): ?><span class="pill<?= ['paid' => ' good', 'rejected' => ''][$wd] ?? ' warn' ?>"><?= ['pending' => 'Diproses', 'paid' => 'Dibayar', 'rejected' => 'Ditolak'][$wd] ?></span><?php endif ?>
          <?php if ($row['type'] === 'withdrawal' && $row['proof_file']): ?><a class="more" href="/penarikan/<?= (int) $row['withdrawal_id'] ?>/bukti" target="_blank" rel="noopener">Bukti</a><?php endif ?>
        </span>
      </div></li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
  </section>
  </div>
  <section class="card flush wd-side" id="metode">
    <div class="card-head"><div class="head"><span class="tile blue"><?= icon('wallet') ?></span><div><h2>Tujuan pencairan</h2><p><?= $method ? ($change ? 'Ada permintaan ganti' : 'Tersimpan · ganti perlu persetujuan admin') : 'Belum diatur' ?></p></div></div></div>
    <div class="p-4 sm:p-5">
      <?php if ($method): ?><div class="wd-current mb-3"><?php $provider = $method['provider']; require ROOT . '/app/Views/partials/wallet_logo.php' ?><div><strong><?= e($providerName($method['provider'])) ?></strong><span><?= e($method['account_name']) ?> · <?= e(PayoutMethod::masked($method)) ?></span></div></div><?php endif ?>
      <?php if ($change): ?>
      <div class="wd-change">
        <div class="wd-change-head"><span class="tag wait"><?= icon('clock') ?>Menunggu admin</span><small>Diajukan <?= e(date('d/m H:i', strtotime($change['created_at']))) ?></small></div>
        <div class="wd-current"><?php $provider = $change['provider']; require ROOT . '/app/Views/partials/wallet_logo.php' ?><div><strong><?= e($providerName($change['provider'])) ?></strong><span><?= e($change['account_name']) ?> · <?= e(PayoutMethod::masked($change)) ?></span></div></div>
        <p class="hint">Penarikan tetap dikirim ke tujuan lama sampai permintaan ini disetujui.</p>
        <form class="bare" method="post" action="/saldo/rekening/batal" data-once><?= csrf_field() ?><button class="btn ghost small" type="submit"><?= icon('close') ?>Batalkan permintaan</button></form>
      </div>
      <?php elseif ($lastChange && $lastChange['status'] === 'rejected'): ?>
      <div class="notice bad mb-3" role="status"><?= icon('alert') ?><span><strong>Permintaan ganti tujuan ditolak.</strong> <?= e((string) $lastChange['reason']) ?></span></div>
      <?php elseif ($lastChange && $lastChange['status'] === 'approved' && strtotime((string) $lastChange['reviewed_at']) > time() - 3 * 86400): ?>
      <div class="notice ok mb-3" role="status"><?= icon('check') ?><span>Tujuan baru sudah disetujui admin dan dipakai untuk penarikan berikutnya.</span></div>
      <?php endif ?>
      <details<?= !$method || $methodErrors ? ' open' : '' ?>>
        <summary><?= $method ? ($change ? 'Ubah permintaan' : 'Ajukan ganti tujuan') : 'Atur tujuan pencairan' ?><?= icon('down') ?></summary>
        <?php if ($method): ?><p class="hint mt-2"><?= icon('shield') ?> Demi keamanan saldo, tujuan baru aktif setelah dicek admin.</p><?php endif ?>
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
          <button class="btn primary block" type="submit"><?= $method ? 'Kirim ke admin' : 'Simpan tujuan' ?></button>
        </form>
      </details>
    </div>
  </section>
</div>
<?php if ($canWithdraw || ($method && !$pending && !empty($errors['amount']))): $top = $maximum ? min($maximum, max(0, $balance)) : max(0, $balance); ?>
<dialog class="modal" id="withdraw" aria-label="Tarik saldo">
  <h2>Tarik saldo</h2>
  <div class="wd-current my-3"><?php $provider = $method['provider']; require ROOT . '/app/Views/partials/wallet_logo.php' ?><div><strong><?= e($providerName($method['provider'])) ?></strong><span><?= e($method['account_name']) ?> · <?= e(PayoutMethod::masked($method)) ?></span></div></div>
  <form method="post" action="/saldo/tarik" data-once="Mengajukan...">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <?php $field('amount', 'Nominal', 'text', ['money' => true, 'hint' => 'Saldo ' . rupiah($balance) . '. Minimum ' . rupiah($minimum) . ($maximum ? ', maksimum ' . rupiah($maximum) : '') . '.', 'attrs' => 'data-minimum="' . $minimum . '" data-maximum="' . $top . '" inputmode="numeric"']) ?>
    <div class="quick-amounts"><?php foreach (array_unique([$minimum, (int) (floor($top / 2 / 1000) * 1000), $top]) as $amount): if ($amount < $minimum || $amount > $top) continue; ?><button class="chip" type="button" data-amount="<?= $amount ?>"><?= $amount === $balance ? 'Semua' : e(rupiah($amount)) ?></button><?php endforeach ?></div>
    <p class="hint"><?= icon('clock') ?> Diproses admin, biasanya <?= e($eta) ?>.</p>
    <?php if ($info): ?><ul class="wd-info"><?php foreach ($info as $line): ?><li><?= e($line) ?></li><?php endforeach ?></ul><?php endif ?>
    <div class="actions"><button class="btn outline" type="button" data-close>Batal</button><button class="btn primary" type="submit">Ajukan penarikan</button></div>
  </form>
</dialog>
<?php endif ?>
