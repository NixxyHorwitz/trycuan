<?php use App\Core\Crypto; use App\Models\PayoutMethod; ?>
<div class="page-head row"><div><h1>Penarikan</h1><p>Transfer manual dulu, lalu tandai dibayar. Bukti transfer opsional.</p></div><a class="btn outline" href="/admin/penarikan/ekspor" data-turbo="false"><?= icon('download') ?>Ekspor CSV</a></div>
<?php if ($changes = App\Models\PayoutChange::pendingCount()): ?><a class="doc-banner mb-3" href="/admin/rekening"><span class="bubble out"><?= icon('wallet') ?></span><span><strong><?= $changes ?> permintaan ganti rekening</strong><small>Setujui atau tolak sebelum freelancer menarik ke tujuan baru</small></span><?= icon('chevron') ?></a><?php endif ?>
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
<div class="chips"><?php foreach (['pending' => 'Menunggu', 'paid' => 'Dibayar', 'rejected' => 'Ditolak'] as $key => $label): ?><a class="chip" href="/admin/penarikan<?= $key === 'pending' ? '' : "?status=$key" ?>"<?= $tab === $key ? ' aria-current="true"' : '' ?>><?= $label ?> <b><?= (int) $counts[$key] ?></b></a><?php endforeach ?></div>
<?php if (!$rows): ?><section class="empty"><?= icon('bank') ?><h2>Tidak ada penarikan</h2><p>Permintaan dari freelancer akan muncul di sini.</p></section><?php endif ?>
<div class="cards wide">
<?php foreach ($rows as $w): $id = (int) $w['id']; ?>
<section class="card">
  <div class="tags">
    <span class="tag<?= ['paid' => ' good', 'rejected' => ' fail'][$w['status']] ?? ' wait' ?>"><?= ['pending' => 'Menunggu', 'paid' => 'Dibayar', 'rejected' => 'Ditolak'][$w['status']] ?></span>
    <?php if ($w['source'] === 'manual'): ?><span class="tag">Dicatat admin</span><?php elseif ($w['source'] === 'test'): ?><span class="tag wait">Data uji</span><?php endif ?>
    <span class="tag mono"><?= e((string) $w['trx_id']) ?></span>
    <?php if ($w['shared']): ?><span class="tag fail">Rekening dipakai user lain</span><?php endif ?>
    <?php if ($w['user_status'] === 'blocked'): ?><span class="tag fail">User diblokir</span><?php endif ?>
  </div>
  <p class="amount"><?= e(rupiah((int) $w['amount'])) ?></p>
  <p><strong><?= e($w['name']) ?></strong><?= $w['username'] ? ' @' . e($w['username']) : '' ?></p>
  <p class="hint">Diajukan <?= e(date('d/m/Y H:i', strtotime($w['created_at']))) ?> WIB</p>
  <dl class="facts gap">
    <div><dt>Tujuan</dt><dd class="flex items-center gap-2"><?php $provider = $w['provider']; $size = 'sm'; require ROOT . '/app/Views/partials/wallet_logo.php'; unset($size) ?><?= e(App\Models\PayoutProvider::name($w['provider'])) ?></dd></div>
    <div><dt>Nomor</dt><dd><output id="rek-<?= $id ?>"><?= e($w['status'] === 'pending' ? Crypto::decrypt($w['account_enc']) : PayoutMethod::masked($w)) ?></output><?php if ($w['status'] === 'pending'): ?> <button class="hint underline" type="button" data-copy="rek-<?= $id ?>">Salin</button><?php endif ?></dd></div>
    <div><dt>Nama</dt><dd><?= e($w['account_name']) ?></dd></div>
  </dl>
  <?php if (isset($errors[$id])): ?><p class="error gap" role="alert"><?= e($errors[$id]) ?></p><?php endif ?>
  <?php if ($w['status'] === 'pending'): ?>
  <form class="mt-4 border-t border-line pt-4" method="post" action="/admin/penarikan/<?= $id ?>" enctype="multipart/form-data" data-once="Menyimpan..." data-confirm="Tandai <?= e(rupiah((int) $w['amount'])) ?> sudah ditransfer? Ini tidak bisa dibatalkan.">
    <?= csrf_field() ?>
    <div class="field"><label for="bukti-<?= $id ?>">Bukti transfer <span class="hint">(opsional)</span></label><div class="file"><input id="bukti-<?= $id ?>" name="bukti" type="file" data-max="2097152" accept="image/jpeg,image/png,image/webp,application/pdf"><?= icon('upload') ?><span><strong data-file="Pilih atau seret berkas">Pilih atau seret berkas</strong><span class="hint">JPG, PNG, WebP, atau PDF, maksimal 2 MB.</span></span></div></div>
    <input type="hidden" name="keputusan" value="bayar">
    <button class="btn primary" type="submit">Tandai dibayar</button>
  </form>
  <details class="mt-2"><summary>Tolak penarikan<?= icon('down') ?></summary><form method="post" action="/admin/penarikan/<?= $id ?>" data-confirm="Tolak penarikan ini dan kembalikan saldonya?">
    <?= csrf_field() ?>
    <input type="hidden" name="keputusan" value="tolak">
    <div class="field"><label for="tolak-<?= $id ?>">Alasan penolakan</label><input id="tolak-<?= $id ?>" name="alasan" type="text" minlength="3" maxlength="300" autocomplete="off" required></div>
    <button class="btn danger" type="submit">Tolak dan kembalikan saldo</button>
  </form></details>
  <?php elseif ($w['proof_file']): ?><p class="gap"><a href="/admin/penarikan/<?= $id ?>/bukti" target="_blank" rel="noopener">Lihat bukti</a><?= $w['note'] ? ' · ' . e($w['note']) : '' ?></p>
  <?php elseif ($w['note']): ?><p class="hint gap"><?= e($w['note']) ?></p>
  <?php elseif ($w['reason']): ?><p class="hint gap">Alasan: <?= e($w['reason']) ?></p><?php endif ?>
</section>
<?php endforeach ?>
</div>
