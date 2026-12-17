<?php
/** Detail satu penarikan. Variabel: $w (Withdrawal::detail), $errors */
use App\Core\Crypto;
use App\Models\PayoutMethod;
use App\Models\PayoutProvider;
use App\Models\Withdrawal;

$id = (int) $w['id'];
$s = $w['status'];
$back = 'detail';
$full = Crypto::decrypt($w['account_enc']);
$actions = ['withdrawal.paid' => 'Ditandai dibayar', 'withdrawal.rejected' => 'Ditolak', 'withdrawal.edited' => 'Data diubah', 'withdrawal.reopened' => 'Dibuka lagi'];
?>
<div class="page-head">
  <a class="back" href="/admin/penarikan"><?= icon('back') ?>Semua penarikan</a>
  <div class="row"><div class="flex flex-wrap items-center gap-2"><h1><?= e(rupiah((int) $w['amount'])) ?></h1><span class="tag<?= ['paid' => ' good', 'rejected' => ' fail'][$s] ?? ' wait' ?>"><?= Withdrawal::STATUS[$s] ?></span>
    <?php if ($w['source'] !== 'request'): ?><span class="tag<?= $w['source'] === 'test' ? ' wait' : '' ?>"><?= e(Withdrawal::SOURCES[$w['source']]) ?></span><?php endif ?></div>
    <span class="tag mono"><output id="trx"><?= e((string) $w['trx_id']) ?></output></span></div>
  <p>Diajukan <?= e(date('d/m/Y H:i', strtotime($w['created_at']))) ?> WIB<?= $w['processed_at'] ? ' · diproses ' . e(date('d/m/Y H:i', strtotime($w['processed_at']))) . ' WIB' . ($w['admin_name'] ? ' oleh ' . e($w['admin_name']) : '') : '' ?></p>
</div>
<?php if (!empty($errors[$id])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors[$id]) ?></span></div><?php endif ?>
<?php if ($w['shared_users']): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><strong>Nomor tujuan ini juga dipakai akun lain:</strong> <?= implode(', ', array_map(static fn (array $u): string => '<a href="/admin/user/' . (int) $u['id'] . '">' . e($u['name']) . '</a>', $w['shared_users'])) ?>. Periksa sebelum mentransfer.</span></div><?php endif ?>
<?php if ($w['user_status'] === 'blocked'): ?><div class="notice warn" role="alert"><?= icon('lock') ?><span>Akun freelancer ini sedang diblokir.</span></div><?php endif ?>

<div class="work gap">
  <div class="stack">
    <section class="card">
      <div class="card-head"><h2>Tujuan transfer</h2></div>
      <div class="wd-dest-big"><?php $provider = $w['provider']; require ROOT . '/app/Views/partials/wallet_logo.php' ?><div class="min-w-0"><strong><?= e(PayoutProvider::name($w['provider'])) ?></strong><span><?= e($w['account_name']) ?></span></div></div>
      <dl class="facts gap">
        <div><dt>Nomor</dt><dd><output id="rek"><?= e($s === 'pending' ? $full : PayoutMethod::masked($w)) ?></output><?php if ($s === 'pending'): ?> <button class="hint underline" type="button" data-copy="rek">Salin</button><?php endif ?></dd></div>
        <div><dt>Nama pemilik</dt><dd><?= e($w['account_name']) ?></dd></div>
        <div><dt>Nominal</dt><dd><output id="amt"><?= (int) $w['amount'] ?></output> <button class="hint underline" type="button" data-copy="amt">Salin</button></dd></div>
      </dl>
      <?php if ($s === 'pending'): require ROOT . '/app/Views/admin/withdrawal_actions.php'; ?>
      <?php else: ?>
      <div class="gap">
        <?php if ($w['proof_file']): ?><a class="btn outline small" href="/admin/penarikan/<?= $id ?>/bukti" target="_blank" rel="noopener"><?= icon('file') ?>Lihat bukti transfer</a><?php else: ?><p class="hint">Tanpa bukti transfer.</p><?php endif ?>
        <?php if ($w['reason']): ?><p class="hs-note bad mt-2"><?= icon('alert') ?><span>Alasan penolakan: <?= e($w['reason']) ?></span></p><?php endif ?>
        <?php if ($w['note']): ?><p class="hint mt-2">Catatan: <?= e($w['note']) ?></p><?php endif ?>
      </div>
      <?php endif ?>
    </section>

    <section class="card wd-manage" id="kelola">
      <div class="card-head"><h2>Kelola</h2><span class="hint">Semua perubahan dicatat di jejak</span></div>
      <details class="wd-edit"<?= !empty($errors[$id]) && post('keputusan') === 'ubah' ? ' open' : '' ?>>
        <summary class="btn outline small"><?= icon('edit') ?>Ubah data</summary>
        <form method="post" action="/admin/penarikan/<?= $id ?>" enctype="multipart/form-data" data-once="Menyimpan...">
          <?= csrf_field() ?><input type="hidden" name="keputusan" value="ubah"><input type="hidden" name="kembali" value="detail">
          <div class="wd-edit-grid">
            <label class="field"><span>Nominal</span><input name="nominal" inputmode="numeric" data-money data-plain required value="<?= (int) $w['amount'] ?>"></label>
            <label class="field"><span>Tujuan</span><select name="tujuan"><?php foreach (PayoutProvider::all() as $pv): ?><option value="<?= e($pv['code']) ?>"<?= $pv['code'] === $w['provider'] ? ' selected' : '' ?>><?= e($pv['name']) ?></option><?php endforeach ?></select></label>
            <label class="field"><span>Nama pemilik</span><input name="pemilik" maxlength="80" required value="<?= e($w['account_name']) ?>"></label>
            <label class="field"><span>Nomor (kosongkan bila tetap)</span><input name="nomor" inputmode="numeric" maxlength="26" placeholder="<?= e(PayoutMethod::masked($w)) ?>"></label>
            <?php if ($s !== 'pending'): ?><label class="field"><span>Waktu diproses</span><input name="diproses" type="datetime-local" value="<?= $w['processed_at'] ? e(date('Y-m-d\TH:i', strtotime($w['processed_at']))) : '' ?>"></label><?php endif ?>
            <?php if ($s === 'rejected'): ?><label class="field"><span>Alasan penolakan</span><input name="alasan" maxlength="300" required value="<?= e((string) $w['reason']) ?>"></label><?php endif ?>
            <label class="field wide"><span>Catatan</span><input name="catatan" maxlength="200" value="<?= e((string) $w['note']) ?>"></label>
            <div class="field wide"><span>Bukti transfer<?= $w['proof_file'] ? ' (unggah untuk mengganti)' : ' (opsional)' ?></span><div class="file"><input name="bukti" type="file" data-max="2097152" accept="image/jpeg,image/png,image/webp,application/pdf"><?= icon('upload') ?><span><strong data-file="Pilih berkas">Pilih berkas</strong><span class="hint">JPG, PNG, WebP, atau PDF, maksimal 2 MB.</span></span></div></div>
            <?php if ($w['proof_file']): ?><label class="check wide text-xs"><input type="checkbox" name="hapus_bukti" value="1">Hapus bukti transfer yang ada</label><?php endif ?>
          </div>
          <p class="hint"><?= $w['source'] === 'test' ? 'Data uji: nominal tidak memengaruhi saldo.' : ($s === 'rejected' ? 'Penarikan ditolak: nominal yang diubah tetap netral bagi saldo.' : 'Nominal yang berubah langsung menyesuaikan saldo freelancer.') ?></p>
          <button class="btn primary small" type="submit"><?= icon('check') ?>Simpan perubahan</button>
        </form>
      </details>
      <?php if ($s !== 'pending'): ?>
      <form class="bare" method="post" action="/admin/penarikan/<?= $id ?>" data-confirm="Buka lagi penarikan ini menjadi Menunggu?<?= $s === 'rejected' && $w['source'] !== 'test' ? ' Saldo ' . e(rupiah((int) $w['amount'])) . ' ditahan lagi.' : '' ?>"><?= csrf_field() ?><input type="hidden" name="keputusan" value="buka"><input type="hidden" name="kembali" value="detail"><button class="btn outline small" type="submit"><?= icon('refresh') ?>Buka lagi (Menunggu)</button></form>
      <?php endif ?>
      <details class="wd-delete">
        <summary class="btn ghost small danger-text"><?= icon('trash') ?>Hapus penarikan</summary>
        <form method="post" action="/admin/penarikan/<?= $id ?>" data-once="Menghapus..." data-confirm="Hapus penarikan <?= e((string) $w['trx_id']) ?>? Tidak bisa dibatalkan.">
          <?= csrf_field() ?><input type="hidden" name="keputusan" value="hapus"><input type="hidden" name="kembali" value="detail">
          <label class="field"><span>Alasan menghapus</span><input name="alasan" minlength="3" maxlength="300" required placeholder="Misalnya: data dobel"></label>
          <?php if ($s === 'pending'): ?><p class="hint">Masih menunggu: nominal otomatis kembali ke saldo freelancer.</p>
          <?php elseif ($w['source'] !== 'test' && $s === 'paid'): ?><label class="check text-xs"><input type="checkbox" name="kembalikan" value="1">Kembalikan <?= e(rupiah((int) $w['amount'])) ?> ke saldo freelancer (centang bila transfernya tidak pernah terjadi)</label>
          <?php else: ?><p class="hint">Saldo freelancer tidak berubah.</p><?php endif ?>
          <button class="btn danger small" type="submit"><?= icon('trash') ?>Hapus permanen</button>
        </form>
      </details>
    </section>

    <section class="card flush">
      <div class="card-head"><div class="head"><span class="tile violet"><?= icon('history') ?></span><div><h2>Penarikan lain user ini</h2><p><?= $w['user_stats']['n'] ?> kali · dibayar <?= e(rupiah($w['user_stats']['paid'])) ?> · ditolak <?= $w['user_stats']['rejected'] ?></p></div></div><a class="more" href="/admin/penarikan?status=semua&amp;cari=<?= e(rawurlencode($w['email'])) ?>">Semua<?= icon('chevron') ?></a></div>
      <ul class="rows">
        <?php foreach ($w['history'] as $h): $hs = $h['status']; ?>
        <li><a href="/admin/penarikan/<?= (int) $h['id'] ?>"<?= (int) $h['id'] === $id ? ' aria-current="true"' : '' ?>><span class="ico <?= $hs === 'paid' ? 'in' : 'out' ?>"><?= icon($hs === 'paid' ? 'check' : ($hs === 'rejected' ? 'close' : 'clock')) ?></span><span class="txt"><strong><?= e(rupiah((int) $h['amount'])) ?></strong><span><?= e(date('d/m/Y H:i', strtotime($h['created_at']))) ?> · <?= e((string) $h['trx_id']) ?></span></span><span class="pill <?= ['paid' => 'good', 'pending' => 'warn', 'rejected' => 'bad'][$hs] ?>"><?= Withdrawal::STATUS[$hs] ?></span></a></li>
        <?php endforeach ?>
      </ul>
    </section>
  </div>

  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2>Freelancer</h2><a class="more" href="/admin/user/<?= (int) $w['user_id'] ?>">Profil<?= icon('chevron') ?></a></div>
      <div class="entry"><?= avatar_of((int) $w['user_id'], $w['name']) ?><div class="min-w-0"><strong><?= e($w['name']) ?></strong><p class="hint truncate"><?= e($w['email']) ?></p></div></div>
      <dl class="facts gap">
        <div><dt>Threads</dt><dd><?= $w['username'] ? '<a href="https://www.threads.com/@' . e(rawurlencode($w['username'])) . '" target="_blank" rel="noopener noreferrer">@' . e($w['username']) . '</a>' : '-' ?></dd></div>
        <div><dt>Saldo sekarang</dt><dd class="<?= $w['user_balance'] < 0 ? 'text-bad' : '' ?>"><?= e(rupiah($w['user_balance'])) ?></dd></div>
        <div><dt>Bergabung</dt><dd><?= e(date('d/m/Y', strtotime($w['user_since']))) ?></dd></div>
      </dl>
    </section>
    <section class="card">
      <h2>Jejak</h2>
      <ol class="wd-log">
        <li><b><?= e(date('d/m H:i', strtotime($w['created_at']))) ?></b><span><?= $w['source'] === 'request' ? 'Diajukan freelancer' : 'Dicatat admin' ?></span></li>
        <?php foreach (array_reverse($w['audit']) as $log): ?><li><b><?= e(date('d/m H:i', strtotime($log['created_at']))) ?></b><span><?= e($actions[$log['action']] ?? $log['action']) ?><?= $log['name'] ? ' oleh ' . e($log['name']) : '' ?></span></li><?php endforeach ?>
      </ol>
    </section>
  </aside>
</div>
