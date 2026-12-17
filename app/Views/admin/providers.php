<?php
use App\Models\PayoutProvider;
use App\Models\Setting;
$current = $editing ? PayoutProvider::find($editing) : null;
$value = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $current[$key] ?? $default);
$hidden = static fn (string $code, string $action): string => csrf_field() . '<input type="hidden" name="kode" value="' . e($code) . '"><input type="hidden" name="tindakan" value="' . e($action) . '">';
$max = Setting::int('max_withdrawal');
$daily = Setting::int('withdraw_daily');
?>
<div class="page-head"><h1>Metode pencairan</h1><p>Bank dan e-wallet yang bisa dipilih freelancer. Nonaktifkan untuk menyembunyikan tanpa menghapus.</p></div>
<?php if (!empty($errors['form'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>
<div class="work">
  <div class="stack">
  <?php foreach (PayoutProvider::KINDS as $kind => $kindName):
      $list = array_filter($rows, static fn (array $r): bool => $r['kind'] === $kind);
      $list = array_values($list);
      $open = PayoutProvider::kindOpen($kind);
      $enabledCount = count(array_filter($list, static fn (array $r): bool => (int) $r['enabled'] === 1)); ?>
  <section class="card flush">
    <div class="card-head">
      <div class="head"><span class="tile <?= $kind === 'bank' ? 'blue' : 'green' ?>"><?= icon($kind === 'bank' ? 'bank' : 'wallet') ?></span><div><h2><?= e($kindName) ?></h2><p><?= $open ? $enabledCount . ' aktif dari ' . count($list) : 'Ditutup: tidak muncul di halaman Saldo' ?></p></div></div>
      <form class="bare flex items-center gap-2" method="post" action="/admin/pencairan"><?= csrf_field() ?><input type="hidden" name="tindakan" value="jenis"><input type="hidden" name="jenis" value="<?= $kind ?>"><input type="hidden" name="nilai" value="0">
        <label class="text-xs text-soft" for="jenis-<?= $kind ?>"><?= $open ? 'Dibuka' : 'Ditutup' ?></label><input class="toggle" id="jenis-<?= $kind ?>" type="checkbox" name="nilai" value="1"<?= $open ? ' checked' : '' ?> data-submit></form>
    </div>
    <?php if (!$list): ?><p class="hint p-5">Belum ada <?= e(strtolower($kindName)) ?>. Tambahkan lewat form di samping.</p><?php endif ?>
    <ul class="provider-list<?= $open ? '' : ' closed' ?>"><?php foreach ($list as $i => $p): $code = $p['code']; $on = (int) $p['enabled'] === 1; $users = PayoutProvider::users($code); $logo = PayoutProvider::logo($p); ?>
      <li class="<?= $on ? '' : 'off' ?><?= $editing === $code ? ' editing' : '' ?>">
        <?php $provider = $code; require ROOT . '/app/Views/partials/wallet_logo.php' ?>
        <div class="txt"><strong><?= e($p['name']) ?></strong><span><?= $users ? angka($users) . ' freelancer' : 'Belum dipakai' ?> · <?= $p['logo'] ? 'Logo unggahan' : ($logo ? 'Logo bawaan' : 'Tanpa logo') ?></span></div>
        <form class="bare flex items-center" method="post" action="/admin/pencairan"><?= $hidden($code, 'status') ?><input type="hidden" name="nilai" value="0"><input class="toggle" type="checkbox" name="nilai" value="1"<?= $on ? ' checked' : '' ?> data-submit aria-label="<?= e(($on ? 'Nonaktifkan ' : 'Aktifkan ') . $p['name']) ?>"></form>
        <form class="bare flex" method="post" action="/admin/pencairan"><?= csrf_field() ?><input type="hidden" name="kode" value="<?= e($code) ?>">
          <button class="icon-btn" name="tindakan" value="naik" aria-label="Naikkan"<?= $i === 0 ? ' disabled' : '' ?>><?= icon('chevron-up') ?></button><button class="icon-btn" name="tindakan" value="turun" aria-label="Turunkan"<?= $i === count($list) - 1 ? ' disabled' : '' ?>><?= icon('down') ?></button>
          <a class="icon-btn" href="/admin/pencairan?ubah=<?= e($code) ?>" aria-label="Ubah <?= e($p['name']) ?>"><?= icon('edit') ?></a>
          <?php if (!$users): ?><button class="icon-btn" name="tindakan" value="hapus" aria-label="Hapus <?= e($p['name']) ?>" data-confirm="Hapus <?= e($p['name']) ?>?"><?= icon('trash') ?></button><?php else: ?><button class="icon-btn" type="button" disabled aria-label="Masih dipakai, tidak bisa dihapus"><?= icon('trash') ?></button><?php endif ?></form>
      </li>
    <?php endforeach ?></ul>
  </section>
  <?php endforeach ?>
  </div>
  <div class="stack">
    <form class="card" id="form" method="post" action="/admin/pencairan" enctype="multipart/form-data" data-once="Menyimpan...">
      <?= $hidden($current['code'] ?? '', 'simpan') ?>
      <div class="row"><h2><?= $current ? 'Ubah ' . e($current['name']) : 'Tambah bank atau e-wallet' ?></h2><?php if ($current): ?><a class="more" href="/admin/pencairan">Batal</a><?php endif ?></div>
      <?php if ($current): ?><div class="provider-preview"><?php $provider = $current['code']; require ROOT . '/app/Views/partials/wallet_logo.php' ?><span>Kode <code><?= e($current['code']) ?></code></span></div><?php endif ?>
      <?php
      (function () use ($errors, $value) { $key = 'nama'; $label = 'Nama'; $type = 'text'; $value = $value('name'); $error = $errors['nama'] ?? null; $hint = 'Tampil di halaman Saldo, misalnya GoPay atau Bank Jago.'; $attrs = 'minlength="2" maxlength="40"'; require ROOT . '/app/Views/partials/field.php'; })();
      ?>
      <div class="pair"><?php
      (function () use ($errors, $value) { $key = 'kind'; $label = 'Jenis'; $type = 'select'; $options = PayoutProvider::KINDS; $value = $value('kind', 'ewallet'); $error = $errors['kind'] ?? null; $hint = 'E-wallet memakai nomor HP.'; require ROOT . '/app/Views/partials/field.php'; })();
      (function () use ($errors, $value) { $key = 'enabled'; $label = 'Status'; $type = 'select'; $options = ['1' => 'Aktif', '0' => 'Nonaktif']; $value = $value('enabled', '1'); $error = null; require ROOT . '/app/Views/partials/field.php'; })();
      ?></div>
      <div class="field"><label for="logo">Logo</label><div class="file"><input id="logo" name="logo" type="file" data-max="3145728" accept="image/jpeg,image/png,image/webp"><?= icon('upload') ?><span><strong data-file="Pilih logo">Pilih logo</strong><span class="hint">PNG transparan persegi paling bagus. Tepi kosong dipotong otomatis. Maksimal 3 MB.</span></span></div><?php if (!empty($errors['logo'])): ?><p class="error"><?= e($errors['logo']) ?></p><?php endif ?></div>
      <?php if ($current && $current['logo']): ?><label class="check items-center"><input type="checkbox" name="hapus_logo" value="1">Hapus logo unggahan</label><?php endif ?>
      <div class="field"><label for="color">Warna lencana</label><div class="color-row"><input id="color" name="color" type="color" value="<?= e(strtolower($value('color', '#3a3a43'))) ?>"><span class="hint">Dipakai bila belum ada logo.</span></div><?php if (!empty($errors['color'])): ?><p class="error"><?= e($errors['color']) ?></p><?php endif ?></div>
      <button class="btn primary" type="submit"><?= $current ? 'Simpan perubahan' : 'Tambah' ?></button>
    </form>
    <section class="card">
      <div class="row"><h2>Aturan penarikan</h2><a class="more" href="/admin/pengaturan?grup=penarikan">Ubah</a></div>
      <dl class="rule-facts">
        <div><dt>Penarikan</dt><dd><span class="pill<?= Setting::int('withdraw_open') ? ' good' : '' ?>"><?= Setting::int('withdraw_open') ? 'Dibuka' : 'Ditutup' ?></span></dd></div>
        <div><dt>Minimum</dt><dd><?= e(rupiah(Setting::int('min_withdrawal'))) ?></dd></div>
        <div><dt>Maksimum sekali tarik</dt><dd><?= $max ? e(rupiah($max)) : 'Tanpa batas' ?></dd></div>
        <div><dt>Per 24 jam</dt><dd><?= $daily ? $daily . ' kali' : 'Tanpa batas' ?></dd></div>
        <div><dt>Wajib views terbaru</dt><dd><?= Setting::int('withdraw_need_refresh') ? 'Ya' : 'Tidak' ?></dd></div>
        <div><dt>Perkiraan proses</dt><dd><?= e(Setting::str('withdraw_eta')) ?></dd></div>
      </dl>
    </section>
  </div>
</div>
