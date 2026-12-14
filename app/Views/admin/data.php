<?php
/** Variabel: $counts, $storage, $errors, $open */
use App\Controllers\Admin\DataController;
use App\Services\DataManager;

$tiers = ['aman' => ['Aman', 'good'], 'sedang' => ['Ubah tampilan', 'wait'], 'bahaya' => ['Data penting', 'fail']];
$num = static fn (int $n): string => number_format($n, 0, ',', '.');
$size = static fn (int $b): string => $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : number_format($b / 1024, 0, ',', '.') . ' KB';
$all = array_sum($counts);
$form = static function (string $key, bool $password, string $word, string $button, bool $disabled = false) use ($errors): void { ?>
  <form class="dm-form" method="post" action="/admin/data" data-once="Menghapus...">
    <?= csrf_field() ?><input type="hidden" name="kelompok" value="<?= e($key) ?>">
    <?php if (!empty($errors[$key])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors[$key]) ?></span></div><?php endif ?>
    <label class="dm-label" for="k-<?= e($key) ?>">Ketik <b><?= e($word) ?></b> untuk konfirmasi</label>
    <input id="k-<?= e($key) ?>" name="konfirmasi" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="<?= e($word) ?>" required maxlength="20" data-dm-word="<?= e($word) ?>">
    <?php if ($password): ?><input type="password" name="password" autocomplete="current-password" placeholder="Password admin kamu" required aria-label="Password admin kamu"><?php endif ?>
    <button class="btn danger block" type="submit" data-dm-go<?= $disabled ? ' disabled' : '' ?>><?= icon('trash') ?><?= e($button) ?></button>
  </form>
<?php };
?>
<div class="page-head row"><div><h1>Data manager</h1><p>Bersihkan log, trafik, dan data contoh. Penghapusan permanen.</p></div>
  <div class="actions"><a class="btn outline" href="/admin/data/cadangan" data-turbo="false"><?= icon('download') ?>Unduh cadangan</a></div></div>

<div class="notice warn" role="note"><?= icon('alert') ?><span><strong>Unduh cadangan dulu sebelum menghapus.</strong> File .sql.gz berisi seluruh database dan bisa dipulihkan lewat phpMyAdmin. Akun admin, pengaturan, banner, pengumuman, dan metode pencairan tidak pernah ikut terhapus.</span></div>

<section class="dm-stats">
  <div><small>Bisa dibersihkan</small><b><?= $num($all) ?></b><span>baris data</span></div>
  <div><small>Bukti dan berkas</small><b><?= $num($storage['proofs']['files']) ?></b><span><?= $size($storage['proofs']['bytes']) ?></span></div>
  <div><small>Lampiran chat</small><b><?= $num($storage['chat']['files']) ?></b><span><?= $size($storage['chat']['bytes']) ?></span></div>
</section>

<div class="dm-grid">
  <?php foreach (DataManager::GROUPS as $key => [$title, $ic, $about, $tier, $password]): $n = $counts[$key]; $block = DataManager::blocker($key); ?>
  <details class="dm-card <?= $tier ?>"<?= $open === $key ? ' open' : '' ?>>
    <summary>
      <span class="dm-ic"><?= icon($ic) ?></span>
      <span class="dm-txt"><strong><?= e($title) ?></strong><small><?= $n ? $num($n) . ' data' : 'Sudah bersih' ?></small></span>
      <span class="tag <?= $tiers[$tier][1] ?>"><?= $tiers[$tier][0] ?></span>
      <?= icon('down') ?>
    </summary>
    <div class="dm-body">
      <p><?= e($about) ?></p>
      <?php if ($block): ?><div class="notice warn"><?= icon('lock') ?><span><?= e($block) ?></span></div>
      <?php elseif (!$n): ?><p class="dm-clean"><?= icon('check') ?>Tidak ada yang perlu dibersihkan.</p>
      <?php else: $form($key, $password, DataController::WORD, 'Bersihkan ' . $num($n) . ' data'); endif ?>
    </div>
  </details>
  <?php endforeach ?>
</div>

<section class="dm-reset<?= $open === 'total' ? ' open' : '' ?>">
  <div class="dm-reset-head">
    <span class="dm-ic"><?= icon('alert') ?></span>
    <div><h2>Reset total</h2><p>Mengembalikan situs seperti baru dipasang: semua kelompok di atas dihapus sekaligus, nomor urut kembali dari 1.</p></div>
  </div>
  <div class="dm-cols">
    <div><strong>Dihapus</strong><ul><li>Freelancer dan semua datanya</li><li>Campaign, dokumen, gambar</li><li>Trafik, klik, scraper, audit</li><li>Live chat, Threads demo, sampah sistem</li></ul></div>
    <div><strong>Tetap ada</strong><ul class="keep"><li>Akun admin</li><li>Pengaturan dan SEO</li><li>Banner dan pengumuman</li><li>Metode pencairan</li></ul></div>
  </div>
  <?php $form('total', true, DataController::WORD_TOTAL, 'Reset total sekarang', $all === 0) ?>
</section>
