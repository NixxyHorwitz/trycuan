<?php
/** Variabel: $insight, $campaign, $link */
use App\Services\AccountTrustEvaluator as Trust;
$i = $insight;
$valid = $i['count']['valid'];
$rest = $i['views'] % 1000;
$capped = $i['fee'] >= $i['cap'];
$ago = static function (?string $time): string {
    if (!$time) return 'belum ada';
    $s = max(0, time() - strtotime($time));
    return $s < 60 ? 'baru saja' : ($s < 3600 ? intdiv($s, 60) . ' menit lalu' : ($s < 86400 ? intdiv($s, 3600) . ' jam lalu' : intdiv($s, 86400) . ' hari lalu'));
};
$devices = ['mobile' => 'HP', 'tablet' => 'Tablet', 'desktop' => 'Komputer'];
$hourLabels = array_map(static fn (string $h): string => substr($h, 11, 2), array_keys($i['hours']));
$dayLabels = array_map(static fn (string $d): string => date('d/m', strtotime($d)), array_keys($i['days']));
$health = ['wajar' => ['good', 'Wajar'], 'review' => ['warn', 'Sedang ditinjau'], 'kurang' => ['', 'Data belum cukup'], 'ditolak' => ['warn', 'Ditolak']][$i['trust']['status']];
?>
<section class="panel">
  <div>
    <div class="eyebrow-row"><p class="eyebrow">Klik valid</p><span class="hint">Terakhir <?= e($ago($i['last'])) ?></span></div>
    <p class="money"><?= angka($valid) ?><small>klik</small></p>
    <dl class="hero-facts">
      <div><dt>Hari ini</dt><dd><?= angka($i['today']) ?></dd></div>
      <div><dt>1 jam terakhir</dt><dd><?= angka($i['hour']) ?></dd></div>
      <div><dt>Perangkat unik</dt><dd><?= angka($i['unique']) ?></dd></div>
    </dl>
    <div class="meter mt-6" aria-hidden="true"><i data-width="<?= (int) ($i['quality'] ?? 0) ?>"></i></div>
    <div class="meter-note"><span>Kualitas klik <strong><?= $i['quality'] === null ? '-' : $i['quality'] . '%' ?></strong> lolos filter</span><span><?= angka($i['count']['held']) ?> ditahan, <?= angka($i['count']['invalid']) ?> dibuang</span></div>
  </div>
  <div>
    <div class="eyebrow-row"><p class="eyebrow">Potensi fee</p><span class="pill <?= $health[0] ?>"><?= e($health[1]) ?></span></div>
    <ul class="step-list">
      <li class="ok"><div><span class="num"><?= icon('eye') ?></span><span class="txt"><strong><?= angka($i['views']) ?> views dihitung</strong><span><?= $capped ? 'Batas fee per akun sudah tercapai' : angka(1000 - $rest) . ' views lagi untuk +' . e(rupiah($i['rate'])) ?></span></span></div></li>
      <li class="ok"><div><span class="num"><?= icon('coins') ?></span><span class="txt"><strong><?= e(rupiah($i['fee'])) ?> estimasi fee</strong><span><?= e(rupiah($i['credited'])) ?> sudah masuk saldo, batas <?= e(rupiah($i['cap'])) ?></span></span></div></li>
      <li class="now"><div><span class="num"><?= icon('trend') ?></span><span class="txt"><strong>Perkiraan akhir campaign <?= e(rupiah($i['projectedFee'])) ?></strong><span><?= $i['dailyViews'] ? 'Dengan laju ' . angka($i['dailyViews']) . ' views per hari, sisa ' . $i['daysLeft'] . ' hari' : 'Belum ada kenaikan views 7 hari terakhir' ?></span></span></div></li>
      <li><div><span class="num"><?= icon('click') ?></span><span class="txt"><strong>CTR <?= $i['ctr'] === null ? '-' : number_format($i['ctr'], 2, ',', '.') . '%' ?></strong><span><?= $i['median'] === null ? 'Pembanding dari akun lain belum cukup' : 'Rata-rata akun lain ' . number_format($i['median'], 2, ',', '.') . '%' ?></span></span></div></li>
    </ul>
  </div>
</section>
<div class="two gap">
  <section class="card"><div class="card-head"><div class="head"><span class="tile violet"><?= icon('click') ?></span><div><h2>Klik 24 jam</h2><p>Per jam, WIB</p></div></div></div>
    <div class="chart"><canvas role="img" aria-label="Klik valid per jam: <?= e(implode(', ', array_column($i['hours'], 'valid'))) ?>" <?= chart_attr(['labels' => $hourLabels, 'type' => 'bar', 'sets' => [['label' => 'Valid', 'data' => array_column($i['hours'], 'valid'), 'color' => 'accent'], ['label' => 'Ditahan dan dibuang', 'data' => array_column($i['hours'], 'other'), 'color' => 'field']]]) ?>></canvas></div></section>
  <section class="card"><div class="card-head"><div class="head"><span class="tile amber"><?= icon('eye') ?></span><div><h2>Views dan klik</h2><p>14 hari terakhir</p></div></div></div>
    <div class="chart"><canvas role="img" aria-label="Klik valid per hari: <?= e(implode(', ', array_column($i['days'], 'valid'))) ?>" <?= chart_attr(['labels' => $dayLabels, 'type' => 'line', 'sets' => [['label' => 'Klik valid', 'data' => array_column($i['days'], 'valid'), 'color' => 'accent'], ['label' => 'Ditahan dan dibuang', 'data' => array_column($i['days'], 'other'), 'color' => 'field']]]) ?>></canvas></div></section>
</div>
<div class="work gap">
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile teal"><?= icon('activity') ?></span><div><h2>Klik terbaru</h2><p><?= angka($i['live']) ?> klik dalam 15 menit terakhir</p></div></div></div>
    <?php if (!$i['feed']): ?><p class="hint p-5">Belum ada klik. Pastikan link pribadimu terpasang di bio Threads.</p><?php endif ?>
    <ul class="rows"><?php foreach ($i['feed'] as $f): $reason = json_decode($f['reasons_json'], true)[0] ?? null; ?>
      <li><div><span class="ico"><?= icon($f['device_type'] === 'desktop' ? 'grid' : 'threads') ?></span><span class="txt"><strong><?= e($devices[$f['device_type']] ?? ucfirst($f['device_type'])) ?><?= $f['country'] ? ' · ' . e($f['country']) : '' ?></strong><span><?= e(date('d/m H:i:s', strtotime($f['created_at']))) ?><?= $reason && $f['status'] !== 'valid' ? ' · ' . e(App\Services\ClickInsight::REASONS[$reason] ?? $reason) : '' ?></span></span>
        <span class="pill<?= ['valid' => ' good', 'held' => ' warn'][$f['status']] ?? '' ?>"><?= ['valid' => 'Valid', 'held' => 'Ditahan', 'invalid' => 'Dibuang'][$f['status']] ?></span></div></li>
    <?php endforeach ?></ul>
  </section>
  <div class="stack">
    <section class="card"><div class="card-head"><h2>Perangkat dan negara</h2></div>
      <?php $all = max(1, $valid); foreach (['Perangkat' => $i['devices'], 'Negara' => $i['countries']] as $name => $rows): ?>
      <p class="eyebrow mb-2 mt-1"><?= $name ?></p>
      <?php if (!$rows): ?><p class="hint mb-3">Belum ada klik valid.</p><?php endif ?>
      <ul class="bars-list mb-4"><?php foreach ($rows as $label => $n): ?><li><div class="row"><span><?= e($devices[$label] ?? $label) ?></span><strong><?= angka($n) ?></strong></div><progress max="<?= $all ?>" value="<?= (int) $n ?>" aria-hidden="true"></progress></li><?php endforeach ?></ul>
      <?php endforeach ?>
    </section>
    <section class="card"><div class="card-head"><h2>Kenapa ditahan</h2></div>
      <?php if (!$i['reasons']): ?><p class="hint">Tidak ada klik yang ditahan atau dibuang.</p><?php else: ?>
      <ul class="pairs"><?php foreach ($i['reasons'] as $label => $n): ?><li><span class="text-soft"><?= e($label) ?></span><strong><?= angka($n) ?></strong></li><?php endforeach ?></ul>
      <p class="hint mt-3">Klik ditahan diperiksa admin dan bisa diterima. Klik dari perangkatmu sendiri tidak dihitung.</p><?php endif ?>
      <?php if ($i['trust']['reasons']): ?><p class="hint mt-3"><?= e(implode('. ', array_map(static fn (string $r): string => Trust::REASONS[$r], $i['trust']['reasons']))) ?>.</p><?php endif ?>
    </section>
  </div>
</div>
<p class="hint gap" data-updated>Diperbarui <?= e(date('H:i:s')) ?> WIB. Halaman ini memperbarui diri setiap 15 detik.</p>
