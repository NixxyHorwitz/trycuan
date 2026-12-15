<?php
use App\Models\Campaign;
use App\Models\Setting;
$part = $card['part'] ?? null;
$ready = $card['credit']['ready'] ?? 0;
$minimum = Setting::int('min_withdrawal');
$focus = Campaign::focus();
$fill = $minimum ? min(100, $balance / $minimum * 100) : 100;
$steps = [
    ['Verifikasi akun Threads', $account ? '@' . $account['username'] : 'Tempel kode di bio untuk membuktikan kepemilikan.', (bool) $account, '/akun-threads', 'Verifikasi'],
    [$focus ? 'Ikut campaign' : 'Pilih campaign', $campaign ? $campaign['title'] : ($focus ? ($open[0]['title'] ?? 'Campaign utama') : 'Baca brief dan syaratnya, lalu ikut.'), (bool) $campaign, '/campaign', $focus ? 'Buka campaign' : 'Lihat campaign'],
    ['Pasang link di bio', $linked ? 'Terpasang dan terdeteksi' : 'Harus terdeteksi sebelum kamu posting.', $linked, '/akun-threads#link', 'Pasang link'],
    ['Kirim utas pertama', $posts ? "$posts utas terkirim" : 'Posting sesuai brief, lalu kirim link-nya.', (bool) $posts, $campaign ? '/campaign/' . (int) $campaign['id'] : '/campaign', 'Kirim utas'],
];
$done = count(array_filter(array_column($steps, 2)));
$now = array_search(false, array_column($steps, 2), true);
?>
<div class="page-head"><h1>Halo, <?= e(explode(' ', $user['name'])[0]) ?></h1></div>
<?php $place = 'dashboard'; require ROOT . '/app/Views/partials/banners.php' ?>
<?php if ($notice): ?><a class="news" href="/pengumuman"><span class="pill <?= $notice['level'] === 'penting' ? 'warn' : 'good' ?>">Kabar</span><strong><?= e($notice['title']) ?></strong><span class="hint hidden sm:inline"><?= e(date('d/m H:i', strtotime($notice['created_at']))) ?></span><span class="more ml-auto">Baca<?= icon('chevron') ?></span></a><?php endif ?>
<section class="panel">
  <div>
    <p class="eyebrow">Saldo</p>
    <p class="money"><small>Rp</small><?= angka($balance) ?></p>
    <div class="meter" aria-hidden="true"><i data-width="<?= round($fill, 1) ?>"></i></div>
    <div class="meter-note"><span>Bisa ditarik mulai <strong><?= e(rupiah($minimum)) ?></strong></span><span><?= $balance >= $minimum ? '<strong>Siap ditarik</strong>' : '<strong>' . e(rupiah($minimum - $balance)) . '</strong> lagi' ?></span></div>
    <div class="actions mt-6">
      <a class="btn light" href="<?= $balance >= $minimum ? '/saldo#tarik' : '/campaign' ?>" data-turbo="false"><?= $balance >= $minimum ? 'Tarik saldo' : 'Cari campaign' ?><?= icon('arrow') ?></a>
      <a class="btn outline" href="/panduan">Cara kerja</a>
    </div>
    <dl class="hero-facts">
      <div><dt>Estimasi fee</dt><dd><?= e(rupiah((int) ($part['fee_total'] ?? 0))) ?></dd></div>
      <div><dt>Diperiksa admin</dt><dd><?= e(rupiah($ready)) ?></dd></div>
      <div><dt>Total views</dt><dd><?= angka($part['total_views'] ?? 0) ?></dd></div>
    </dl>
  </div>
  <div>
    <?php if ($done === count($steps)): ?>
    <div class="eyebrow-row"><p class="eyebrow">Langkah awal</p><b>Selesai</b></div>
    <ol class="step-list"><li class="now"><a href="<?= $campaign ? '/campaign/' . (int) $campaign['id'] : '/campaign' ?>"><span class="num"><?= icon('check') ?></span><span class="txt"><strong>Akun siap. Lanjut posting utas</strong><span>Semakin banyak views, semakin besar fee</span></span><?= icon('chevron') ?></a></li></ol>
    <?php else: ?>
    <div class="eyebrow-row"><p class="eyebrow">Mulai dari sini</p><b><?= $done ?> dari <?= count($steps) ?></b></div>
    <div class="steps-bar"><i data-width="<?= round($done / count($steps) * 100) ?>"></i></div>
    <ol class="step-list fold">
      <?php foreach ($steps as $i => [$title, $text, $ok, $href, $cta]): $state = $ok ? 'ok' : ($i === $now ? 'now' : ''); ?>
      <li class="<?= $state ?>"><?php if ($state === 'now'): ?><div><span class="num"><?= $i + 1 ?></span><span class="txt"><strong><?= e($title) ?></strong><span><?= e($text) ?></span><a class="btn light small" href="<?= $href ?>"><?= e($cta) ?></a></span></div>
      <?php else: ?><a href="<?= $href ?>"><span class="num"><?= $ok ? icon('check') : $i + 1 ?></span><span class="txt"><strong><?= e($title) ?></strong><span><?= e($text) ?></span></span><?= icon('chevron') ?></a><?php endif ?></li>
      <?php endforeach ?>
    </ol>
    <?php if ($done): ?><button class="steps-more" type="button" data-steps-more aria-expanded="false"><span data-closed>Lihat <?= $done ?> langkah selesai</span><span data-opened hidden>Sembunyikan langkah selesai</span><?= icon('down') ?></button><?php endif ?>
    <?php endif ?>
  </div>
</section>
<?php require ROOT . '/app/Views/partials/claim_cta.php' ?>
<?php if ($flow['estimate'] > 0): ?><div class="gap"><?php $compact = true; require ROOT . '/app/Views/partials/fee_flow.php' ?></div><?php endif ?>
<?php if (count($running) > 1): ?><div class="chips gap mb-0!"><?php foreach ($running as $c): ?><a class="chip" href="/dashboard?campaign=<?= (int) $c['id'] ?>" data-turbo-action="replace"<?= $campaign && (int) $c['id'] === (int) $campaign['id'] ? ' aria-current="true"' : '' ?>><?= e($c['title']) ?></a><?php endforeach ?></div><?php endif ?>
<div class="work gap">
  <div class="stack">
    <?php if ($card): require ROOT . '/app/Views/partials/account_card.php'; endif ?>
    <?php if ($focus && $campaign): ?>
    <a class="doc-banner mb-0!" href="/campaign/<?= (int) $campaign['id'] ?>/panduan"><span class="tile pink"><?= icon('layers') ?></span><span><strong>Kit posting</strong><small>Tutorial, contoh utas, dan aset untuk <?= e($campaign['title']) ?></small></span><?= icon('chevron') ?></a>
    <a class="doc-banner mb-0!" href="/insight"><span class="tile violet"><?= icon('activity') ?></span><span><strong>Insight langsung</strong><small>Klik link bio, kualitas klik, dan potensi fee</small></span><?= icon('chevron') ?></a>
    <?php elseif ($focus): ?>
    <?php foreach (array_slice($open, 0, 1) as $c): ?><section class="card flush"><div class="card-head"><div class="head"><span class="tile teal"><?= icon('campaign') ?></span><div><h2><?= e($c['title']) ?></h2><p>Campaign yang sedang berjalan</p></div></div></div><div class="p-4 sm:p-5"><p class="line-clamp-3 text-soft"><?= e($c['brief']) ?></p><div class="campaign-rate"><div><strong><?= e(rupiah((int) $c['rate_per_1k'])) ?></strong><span>per 1.000 views</span></div><div class="text-right"><b class="block font-semibold tabular-nums"><?= e(rupiah((int) $c['cap_per_account'])) ?></b><span>maksimum</span></div></div><a class="btn light mt-4" href="/campaign/<?= (int) $c['id'] ?>">Lihat dan ikut<?= icon('arrow') ?></a></div></section><?php endforeach ?>
    <?php else: ?>
    <section class="card flush">
      <div class="card-head"><div class="head"><span class="tile teal"><?= icon('campaign') ?></span><div><h2>Campaign terbuka</h2><p><?= count($open) ?> campaign bisa diikuti</p></div></div><a class="more" href="/campaign">Semua<?= icon('chevron') ?></a></div>
      <div class="p-4 sm:p-5">
        <?php if (!$open): ?><p class="hint">Belum ada campaign yang dibuka. Kami kabari lewat pengumuman.</p><?php endif ?>
        <div class="tiles"><?php foreach (array_slice($open, 0, 6) as $c): ?><a href="/campaign/<?= (int) $c['id'] ?>"><span class="tile <?= ['teal', 'blue', 'violet', 'amber', 'pink', 'green'][$c['id'] % 6] ?>"><?= icon('campaign') ?></span><strong><?= e($c['title']) ?></strong><span><?= e(rupiah((int) $c['rate_per_1k'])) ?> / 1.000 views</span></a><?php endforeach ?></div>
      </div>
    </section>
    <?php endif ?>
  </div>
  <div class="stack<?= $posts ? ' sm-hide' : '' ?>">
    <section class="card flush">
      <div class="card-head"><div class="head"><span class="tile blue"><?= icon('book') ?></span><div><h2>Cara kerja</h2><p>Tiga langkah</p></div></div></div>
      <ol class="how">
        <li><span class="ico"><?= icon('send') ?></span><div><strong>Posting dan kirim link</strong><p>Ikuti brief campaign, posting di Threads, lalu kirim link utasnya.</p></div></li>
        <li><span class="ico"><?= icon('eye') ?></span><div><strong>Views dihitung</strong><p>Dibaca otomatis, atau setor screenshot insight bila belum muncul.</p></div></li>
        <li><span class="ico"><?= icon('wallet') ?></span><div><strong>Fee masuk saldo</strong><p>Setiap 1.000 views dibayar setelah pemeriksaan, lalu bisa ditarik.</p></div></li>
      </ol>
      <div class="card-foot flex gap-4"><a class="more" href="/tutorial">Tutorial bergambar<?= icon('chevron') ?></a><a class="more" href="/panduan">Panduan<?= icon('chevron') ?></a></div>
    </section>
  </div>
</div>
