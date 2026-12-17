<?php
/** Variabel: $rows, $total, $sum, $page, $pages, $f, $counts, $summary, $errors */
use App\Core\Crypto;
use App\Models\PayoutMethod;
use App\Models\PayoutProvider;
use App\Models\Withdrawal;

$link = static fn (array $over): string => '/admin/penarikan?' . http_build_query(array_filter($over + ['status' => $f['status'], 'cari' => $f['q'], 'tujuan' => $f['provider'], 'sumber' => $f['source'], 'dari' => $f['from'], 'sampai' => $f['to'], 'urut' => $f['sort']], static fn ($v): bool => $v !== '' && $v !== null && $v !== 'baru'));
$filtered = $f['q'] !== '' || $f['provider'] !== '' || $f['source'] !== '' || $f['from'] !== '' || $f['to'] !== '';
$back = $link(['halaman' => $page > 1 ? $page : null]);
$wait = $summary['oldest_pending'] ? max(0, time() - strtotime((string) $summary['oldest_pending'])) : 0;
?>
<div class="page-head row"><div><h1>Penarikan</h1><p>Transfer dulu, lalu tandai dibayar. Bukti transfer opsional.</p></div><a class="btn outline" href="<?= e(str_replace('/admin/penarikan?', '/admin/penarikan/ekspor?', $link([]))) ?>" data-turbo="false"><?= icon('download') ?>Ekspor CSV</a></div>
<?php if ($changes = App\Models\PayoutChange::pendingCount()): ?><a class="doc-banner mb-3" href="/admin/rekening"><span class="bubble out"><?= icon('wallet') ?></span><span><strong><?= $changes ?> permintaan ganti rekening</strong><small>Setujui atau tolak sebelum freelancer menarik ke tujuan baru</small></span><?= icon('chevron') ?></a><?php endif ?>

<div class="kpis wd-kpis">
  <a class="kpi<?= $summary['pending_n'] ? ' todo' : '' ?>" href="/admin/penarikan"><span><?= icon('clock') ?>Menunggu</span><strong><?= e(rupiah($summary['pending_sum'])) ?></strong><small><?= (int) $summary['pending_n'] ?> penarikan<?= $wait ? ' · terlama ' . ($wait < 60 ? 'baru saja' : ($wait < 3600 ? intdiv($wait, 60) . ' mnt' : ($wait < 86400 ? intdiv($wait, 3600) . ' jam' : intdiv($wait, 86400) . ' hari'))) : '' ?></small></a>
  <div class="kpi"><span><?= icon('check') ?>Dibayar hari ini</span><strong><?= e(rupiah($summary['today_sum'])) ?></strong><small><?= (int) $summary['today_n'] ?> transfer</small></div>
  <div class="kpi"><span><?= icon('calendar') ?>Bulan ini</span><strong><?= e(rupiah($summary['month_sum'])) ?></strong><small>Total dibayar <?= e(rupiah($summary['paid_sum'])) ?></small></div>
  <a class="kpi" href="/admin/penarikan?status=rejected"><span><?= icon('close') ?>Ditolak</span><strong><?= (int) $summary['rejected_n'] ?></strong><small>saldo dikembalikan</small></a>
</div>

<?php $demo = App\Services\DemoThreads::enabled(); ?>
<details class="card wd-record"<?= !empty($errors['catat']) ? ' open' : '' ?>>
  <summary><span class="tile violet"><?= icon('plus') ?></span><span><strong>Catat transfer</strong><small>Transfer yang dibayar di luar pengajuan<?= $demo ? ', atau data uji' : '' ?></small></span><?= icon('down') ?></summary>
  <?php if (!empty($errors['catat'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['catat']) ?></span></div><?php endif ?>
  <form method="post" action="/admin/penarikan/catat" enctype="multipart/form-data" data-once="Menyimpan...">
    <?= csrf_field() ?>
    <div class="wd-record-grid">
      <label class="field"><span>Email freelancer</span><input name="email" type="email" required maxlength="190" autocomplete="off" value="<?= e(post('email')) ?>"></label>
      <label class="field"><span>Nominal</span><input name="nominal" inputmode="numeric" data-money data-plain required value="<?= e(post('nominal')) ?>"></label>
      <label class="field"><span>Waktu transfer</span><input name="waktu" type="datetime-local" value="<?= e(post('waktu') ?: date('Y-m-d\TH:i')) ?>"></label>
      <label class="field"><span>Jenis</span><select name="jenis"><option value="manual">Transfer manual (saldo dipotong)</option><?php if ($demo): ?><option value="test"<?= post('jenis') === 'test' ? ' selected' : '' ?>>Data uji (tanpa uang, ditandai)</option><?php endif ?></select></label>
      <label class="field wide"><span>Catatan (opsional)</span><input name="catatan" maxlength="200" value="<?= e(post('catatan')) ?>" placeholder="Misalnya: transfer via BCA, ref 123"></label>
      <div class="field wide"><span>Bukti transfer (opsional)</span><div class="file"><input name="bukti" type="file" data-max="2097152" accept="image/jpeg,image/png,image/webp,application/pdf"><?= icon('upload') ?><span><strong data-file="Pilih berkas">Pilih berkas</strong><span class="hint">JPG, PNG, WebP, atau PDF, maksimal 2 MB.</span></span></div></div>
    </div>
    <p class="hint">Tujuan memakai rekening yang tersimpan di akun freelancer. Transfer manual memotong saldo seperti penarikan biasa. Data uji hanya untuk akun tester (akun Threads demo) di server uji, tanpa memotong saldo, dan tidak ikut total.</p>
    <button class="btn primary" type="submit"><?= icon('check') ?>Simpan catatan</button>
  </form>
</details>

<form class="card wd-filter bare" method="get" action="/admin/penarikan" data-turbo-action="replace">
  <input type="hidden" name="status" value="<?= e($f['status']) ?>">
  <div class="search"><?= icon('search') ?><input type="search" name="cari" value="<?= e($f['q']) ?>" placeholder="Nama, email, @threads, ID transaksi, pemilik rekening" aria-label="Cari penarikan" maxlength="60"></div>
  <select name="tujuan" aria-label="Tujuan"><option value="">Semua tujuan</option><?php foreach (PayoutProvider::all() as $pv): ?><option value="<?= e($pv['code']) ?>"<?= $f['provider'] === $pv['code'] ? ' selected' : '' ?>><?= e($pv['name']) ?></option><?php endforeach ?></select>
  <select name="sumber" aria-label="Sumber"><option value="">Semua sumber</option><?php foreach (Withdrawal::SOURCES as $k => $label): ?><option value="<?= $k ?>"<?= $f['source'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
  <label class="wd-date"><span>Dari</span><input type="date" name="dari" value="<?= e($f['from']) ?>"></label>
  <label class="wd-date"><span>Sampai</span><input type="date" name="sampai" value="<?= e($f['to']) ?>"></label>
  <select name="urut" aria-label="Urutan"><?php foreach (Withdrawal::SORTS as $k => $label): ?><option value="<?= $k ?>"<?= $f['sort'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
  <div class="wd-filter-act"><button class="btn primary small" type="submit"><?= icon('filter') ?>Terapkan</button><?php if ($filtered): ?><a class="btn ghost small" href="/admin/penarikan?status=<?= e($f['status']) ?>">Hapus saringan</a><?php endif ?></div>
</form>

<nav class="chips"><?php foreach (Withdrawal::STATUS + ['semua' => 'Semua'] as $key => $label): ?><a class="chip" href="<?= e($link(['status' => $key, 'halaman' => null])) ?>"<?= $f['status'] === $key ? ' aria-current="true"' : '' ?>><?= $label ?> <b><?= $key === 'semua' ? array_sum($counts) : (int) ($counts[$key] ?? 0) ?></b></a><?php endforeach ?></nav>
<div class="wd-found-row"><?php if ($rows): ?><label class="check"><input type="checkbox" data-pick-all aria-label="Pilih semua di halaman ini">Pilih semua</label><?php endif ?><p class="hint wd-found"><?= number_format($total, 0, ',', '.') ?> penarikan<?= $filtered ? ' cocok' : '' ?> · total <?= e(rupiah($sum)) ?></p></div>
<form class="bare" method="post" action="/admin/penarikan/massal" id="wd-bulk"><?= csrf_field() ?><input type="hidden" name="ke" value="<?= e($back) ?>"></form>

<?php if (!$rows): ?><section class="empty"><?= icon('bank') ?><h2>Tidak ada penarikan</h2><p><?= $filtered ? 'Coba ubah atau hapus saringan.' : 'Permintaan dari freelancer akan muncul di sini.' ?></p></section><?php endif ?>
<div class="cards wide">
<?php foreach ($rows as $w): $id = (int) $w['id']; ?>
<section class="card wd-card">
  <div class="tags">
    <input class="wd-pick" type="checkbox" name="ids[]" value="<?= $id ?>" form="wd-bulk" data-pick aria-label="Pilih <?= e((string) $w['trx_id']) ?>">
    <span class="tag<?= ['paid' => ' good', 'rejected' => ' fail'][$w['status']] ?? ' wait' ?>"><?= Withdrawal::STATUS[$w['status']] ?></span>
    <?php if ($w['source'] === 'manual'): ?><span class="tag">Dicatat admin</span><?php elseif ($w['source'] === 'test'): ?><span class="tag wait">Data uji</span><?php endif ?>
    <?php if ($w['shared']): ?><span class="tag fail">Rekening dipakai user lain</span><?php endif ?>
    <?php if ($w['user_status'] === 'blocked'): ?><span class="tag fail">User diblokir</span><?php endif ?>
  </div>
  <div class="wd-card-head"><p class="amount"><?= e(rupiah((int) $w['amount'])) ?></p><a class="tag mono" href="/admin/penarikan/<?= $id ?>" title="Buka detail"><?= e((string) $w['trx_id']) ?></a></div>
  <p><a class="font-semibold" href="/admin/user/<?= (int) $w['user_id'] ?>"><?= e($w['name']) ?></a><?= $w['username'] ? ' <span class="hint">@' . e($w['username']) . '</span>' : '' ?></p>
  <p class="hint"><?= e($w['email']) ?></p>
  <dl class="facts gap">
    <div><dt>Tujuan</dt><dd class="flex items-center gap-2"><?php $provider = $w['provider']; $size = 'sm'; require ROOT . '/app/Views/partials/wallet_logo.php'; unset($size) ?><?= e(PayoutProvider::name($w['provider'])) ?></dd></div>
    <div><dt>Nomor</dt><dd><output id="rek-<?= $id ?>"><?= e($w['status'] === 'pending' ? Crypto::decrypt($w['account_enc']) : PayoutMethod::masked($w)) ?></output><?php if ($w['status'] === 'pending'): ?> <button class="hint underline" type="button" data-copy="rek-<?= $id ?>">Salin</button><?php endif ?></dd></div>
    <div><dt>Nama</dt><dd><?= e($w['account_name']) ?></dd></div>
  </dl>
  <p class="hint">Diajukan <?= e(date('d/m/Y H:i', strtotime($w['created_at']))) ?><?php if ($w['processed_at']): ?> · diproses <?= e(date('d/m/Y H:i', strtotime($w['processed_at']))) ?><?= $w['admin_name'] ? ' oleh ' . e($w['admin_name']) : '' ?><?php endif ?></p>
  <?php if (isset($errors[$id])): ?><p class="error gap" role="alert"><?= e($errors[$id]) ?></p><?php endif ?>
  <?php if ($w['note']): ?><p class="hint gap"><?= e($w['note']) ?></p><?php endif ?>
  <?php if ($w['reason']): ?><p class="hint gap">Alasan: <?= e($w['reason']) ?></p><?php endif ?>
  <?php require ROOT . '/app/Views/admin/withdrawal_quick.php'; ?>
</section>
<?php endforeach ?>
</div>
<?php if ($rows): ?>
<div class="bulk" data-bulk>
  <strong data-picked>0 dipilih</strong>
  <input name="alasan" form="wd-bulk" maxlength="300" autocomplete="off" placeholder="Alasan (wajib untuk tolak dan hapus)" aria-label="Alasan">
  <button class="btn primary small" form="wd-bulk" name="tindakan" value="bayar" data-confirm="Tandai semua penarikan menunggu yang dipilih sudah ditransfer?"><?= icon('check') ?>Bayar</button>
  <button class="btn outline small" form="wd-bulk" name="tindakan" value="tolak" data-confirm="Tolak penarikan menunggu yang dipilih dan kembalikan saldonya?"><?= icon('close') ?>Tolak</button>
  <button class="btn outline small" form="wd-bulk" name="tindakan" value="buka" data-confirm="Buka lagi penarikan dibayar atau ditolak yang dipilih?"><?= icon('refresh') ?>Buka lagi</button>
  <button class="btn danger small" form="wd-bulk" name="tindakan" value="hapus" data-confirm="Hapus penarikan yang dipilih? Yang menunggu kembali ke saldo, yang sudah dibayar tidak. Tidak bisa dibatalkan."><?= icon('trash') ?>Hapus</button>
</div>
<?php endif ?>
<?php if ($pages > 1): ?><nav class="pager" aria-label="Halaman"><?php if ($page > 1): ?><a class="btn outline" href="<?= e($link(['halaman' => $page - 1])) ?>">Sebelumnya</a><?php else: ?><span></span><?php endif ?><span class="hint"><?= $page ?> dari <?= $pages ?></span><?php if ($page < $pages): ?><a class="btn outline" href="<?= e($link(['halaman' => $page + 1])) ?>">Berikutnya</a><?php else: ?><span></span><?php endif ?></nav><?php endif ?>
