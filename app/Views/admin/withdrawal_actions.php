<?php /** Tombol bayar dan tolak untuk satu penarikan menunggu. Variabel: $w, $id, opsional $back ('detail'). */ ?>
  <form class="mt-4 border-t border-line pt-4" method="post" action="/admin/penarikan/<?= $id ?>" enctype="multipart/form-data" data-once="Menyimpan..." data-confirm="Tandai <?= e(rupiah((int) $w['amount'])) ?> sudah ditransfer? Ini tidak bisa dibatalkan.">
    <?= csrf_field() ?>
    <div class="field"><label for="bukti-<?= $id ?>">Bukti transfer <span class="hint">(opsional)</span></label><div class="file"><input id="bukti-<?= $id ?>" name="bukti" type="file" data-max="2097152" accept="image/jpeg,image/png,image/webp,application/pdf"><?= icon('upload') ?><span><strong data-file="Pilih atau seret berkas">Pilih atau seret berkas</strong><span class="hint">JPG, PNG, WebP, atau PDF, maksimal 2 MB.</span></span></div></div>
    <input type="hidden" name="keputusan" value="bayar"><input type="hidden" name="kembali" value="<?= e($back ?? '') ?>">
    <button class="btn primary" type="submit">Tandai dibayar</button>
  </form>
  <details class="mt-2"><summary>Tolak penarikan<?= icon('down') ?></summary><form method="post" action="/admin/penarikan/<?= $id ?>" data-confirm="Tolak penarikan ini dan kembalikan saldonya?">
    <?= csrf_field() ?>
    <input type="hidden" name="keputusan" value="tolak"><input type="hidden" name="kembali" value="<?= e($back ?? '') ?>">
    <div class="field"><label for="tolak-<?= $id ?>">Alasan penolakan</label><input id="tolak-<?= $id ?>" name="alasan" type="text" minlength="3" maxlength="300" autocomplete="off" required></div>
    <button class="btn danger" type="submit">Tolak dan kembalikan saldo</button>
  </form></details>
