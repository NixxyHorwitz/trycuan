<?php
/** Kabar keputusan admin atas utas, dengan langkah berikutnya. Tetap tampil sampai ditutup. */
$news = App\Services\PostNews::forUser((int) $user['id']);
if (!$news) return;
$approved = array_values(array_filter($news, static fn (array $n): bool => $n['status'] === 'approved'));
$rejected = array_values(array_filter($news, static fn (array $n): bool => $n['status'] === 'rejected'));
$hold = App\Models\Setting::int('hold_days');
$here = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/dashboard', PHP_URL_PATH);
$titles = static fn (array $rows): string => implode(', ', array_unique(array_column($rows, 'title')));
?>
<section class="post-news" aria-label="Kabar utas" data-news="<?= e(count($approved) ? count($approved) . ' utas kamu disetujui.' : count($rejected) . ' utas kamu ditolak.') ?>">
  <?php if ($approved): ?>
  <div class="news-block good">
    <div class="news-head"><span class="news-ico"><?= icon('check') ?></span><div><strong><?= count($approved) ?> utas disetujui</strong><span><?= e($titles($approved)) ?></span></div></div>
    <p class="news-lead">Selamat, utasmu sudah dihitung. Yang perlu kamu lakukan sekarang:</p>
    <ol class="news-steps">
      <li><b>Biarkan utas tetap tayang</b> dan link tetap di profil Threads sampai campaign selesai. Utas yang dihapus tidak dihitung.</li>
      <li><b>Pantau views</b> di menu Views. Kalau angkanya belum muncul, setor screenshot insight dari sana.</li>
      <li><b>Tunggu fee masuk.</b> Fee dihitung tiap kelipatan 1.000 views, ditahan <?= $hold ?> hari, diperiksa admin, lalu masuk Saldo.</li>
    </ol>
    <div class="news-acts">
      <a class="btn primary small" href="/views"><?= icon('eye') ?>Pantau views</a>
      <a class="btn outline small" href="/campaign/<?= (int) $approved[0]['campaign_id'] ?>#penghasilan">Lihat penghasilan</a>
    </div>
  </div>
  <?php endif ?>
  <?php if ($rejected): ?>
  <div class="news-block bad">
    <div class="news-head"><span class="news-ico"><?= icon('alert') ?></span><div><strong><?= count($rejected) ?> utas ditolak</strong><span><?= e($titles($rejected)) ?></span></div></div>
    <ul class="news-reasons"><?php foreach (array_slice($rejected, 0, 3) as $r): ?><li>Alasan: <?= e($r['reject_reason'] ?: 'tidak sesuai syarat campaign') ?></li><?php endforeach ?></ul>
    <p class="news-lead">Perbaiki sesuai alasan dan brief, posting utas baru, lalu kirim lagi link-nya di halaman campaign.</p>
    <div class="news-acts"><a class="btn outline small" href="/campaign/<?= (int) $rejected[0]['campaign_id'] ?>">Buka campaign</a></div>
  </div>
  <?php endif ?>
  <form class="news-close" method="post" action="/utas/kabar"><?= csrf_field() ?><input type="hidden" name="kembali" value="<?= e($here) ?>"><button class="text-btn" type="submit"><?= icon('check') ?>Oke, mengerti</button></form>
</section>
