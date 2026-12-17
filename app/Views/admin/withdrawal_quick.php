<?php
/** Aksi cepat di kartu daftar penarikan, tanpa membuka detail. Variabel: $w, $id, $back (URL daftar saat ini). */
$st = $w['status'];
?>
<div class="wd-quick">
  <?php if ($st === 'pending'): ?>
  <form method="post" action="/admin/penarikan/<?= $id ?>" data-once="Memproses..." data-confirm="Tandai <?= e(rupiah((int) $w['amount'])) ?> ke <?= e($w['account_name']) ?> sudah ditransfer?">
    <?= csrf_field() ?><input type="hidden" name="keputusan" value="bayar"><input type="hidden" name="ke" value="<?= e($back) ?>">
    <button class="btn primary small" type="submit"><?= icon('check') ?>Bayar</button>
  </form>
  <details class="wd-pop"><summary class="btn outline small"><?= icon('close') ?>Tolak</summary>
    <form method="post" action="/admin/penarikan/<?= $id ?>" data-once="Memproses..." data-confirm="Tolak penarikan ini dan kembalikan saldonya?">
      <?= csrf_field() ?><input type="hidden" name="keputusan" value="tolak"><input type="hidden" name="ke" value="<?= e($back) ?>">
      <input name="alasan" minlength="3" maxlength="300" required autocomplete="off" placeholder="Alasan penolakan" aria-label="Alasan penolakan">
      <button class="btn danger small" type="submit">Tolak</button>
    </form>
  </details>
  <?php else: ?>
  <form method="post" action="/admin/penarikan/<?= $id ?>" data-once="Memproses..." data-confirm="Buka lagi penarikan ini jadi Menunggu?<?= $st === 'rejected' ? ' Saldo freelancer ditahan lagi.' : '' ?>">
    <?= csrf_field() ?><input type="hidden" name="keputusan" value="buka"><input type="hidden" name="ke" value="<?= e($back) ?>">
    <button class="btn outline small" type="submit"><?= icon('refresh') ?>Buka lagi</button>
  </form>
  <?php if ($w['proof_file']): ?><a class="btn ghost small" href="/admin/penarikan/<?= $id ?>/bukti" target="_blank" rel="noopener"><?= icon('eye') ?>Bukti</a><?php endif ?>
  <?php endif ?>
  <a class="btn ghost small" href="/admin/penarikan/<?= $id ?>#ubah"><?= icon('edit') ?>Ubah</a>
  <details class="wd-pop"><summary class="btn ghost small danger-text"><?= icon('trash') ?>Hapus</summary>
    <form method="post" action="/admin/penarikan/<?= $id ?>" data-once="Memproses..." data-confirm="Hapus penarikan <?= e((string) $w['trx_id']) ?>? Tidak bisa dibatalkan.">
      <?= csrf_field() ?><input type="hidden" name="keputusan" value="hapus"><input type="hidden" name="ke" value="<?= e($back) ?>">
      <input name="alasan" minlength="3" maxlength="300" required autocomplete="off" placeholder="Alasan menghapus" aria-label="Alasan menghapus">
      <?php if ($st === 'paid' && $w['source'] !== 'test'): ?><label class="check"><input type="checkbox" name="kembalikan" value="1">Kembalikan nominal ke saldo</label>
      <?php elseif ($st === 'pending'): ?><span class="hint">Nominal kembali ke saldo.</span><?php endif ?>
      <button class="btn danger small" type="submit">Hapus</button>
    </form>
  </details>
  <a class="more ml-auto" href="/admin/penarikan/<?= $id ?>">Detail<?= icon('chevron') ?></a>
</div>
