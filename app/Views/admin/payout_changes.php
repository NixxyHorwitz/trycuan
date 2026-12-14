<?php
/** Variabel: $tab, $rows, $counts, $errors */
use App\Models\PayoutChange;
use App\Models\PayoutProvider;

$name = static fn (?string $code): string => $code ? PayoutProvider::name($code) : '-';
?>
<div class="page-head"><h1>Ganti rekening</h1><p>Freelancer yang ingin mengganti tujuan pencairan. Penarikan tetap ke tujuan lama sampai kamu setujui.</p></div>
<nav class="chips" aria-label="Status"><?php foreach (PayoutChange::STATUS as $key => $label): ?><a class="chip" href="/admin/rekening<?= $key === 'pending' ? '' : "?status=$key" ?>"<?= $tab === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> <b><?= (int) $counts[$key] ?></b></a><?php endforeach ?></nav>

<?php if (!$rows): ?><section class="empty"><?= icon('wallet') ?><h2><?= $tab === 'pending' ? 'Tidak ada permintaan' : 'Belum ada data' ?></h2><p>Permintaan ganti tujuan pencairan akan muncul di sini.</p></section><?php endif ?>

<div class="pc-list">
<?php foreach ($rows as $r): $id = (int) $r['id']; $pending = $r['status'] === 'pending'; ?>
  <section class="card pc-card">
    <header class="pc-head">
      <?= avatar_of((int) $r['user_id'], $r['name']) ?>
      <div class="min-w-0"><a href="/admin/user/<?= (int) $r['user_id'] ?>"><strong><?= e($r['name']) ?></strong></a><small><?= e($r['email']) ?></small></div>
      <div class="tags">
        <?php if ((int) $r['shared'] > 0): ?><span class="tag fail">Nomor dipakai <?= (int) $r['shared'] ?> akun lain</span><?php endif ?>
        <?php if ($r['user_status'] === 'blocked'): ?><span class="tag fail">User diblokir</span><?php endif ?>
        <span class="tag<?= ['approved' => ' good', 'rejected' => ' fail', 'cancelled' => ''][$r['status']] ?? ' wait' ?>"><?= e(PayoutChange::STATUS[$r['status']]) ?></span>
      </div>
    </header>
    <?php if (!empty($errors[$id])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors[$id]) ?></span></div><?php endif ?>
    <div class="pc-swap">
      <div class="pc-side old"><small>Tujuan lama</small>
        <?php if ($r['old_provider']): ?><strong><?= e($name($r['old_provider'])) ?></strong><span><?= e($r['old_name']) ?></span><code><?= e($pending ? PayoutChange::number($r, 'old_enc') : '•••• ' . substr(PayoutChange::number($r, 'old_enc'), -4)) ?></code>
        <?php else: ?><span class="hint">Belum ada</span><?php endif ?>
      </div>
      <span class="pc-arrow" aria-hidden="true"><?= icon('arrow') ?></span>
      <div class="pc-side new"><small>Tujuan baru</small>
        <strong><?= e($name($r['provider'])) ?></strong><span><?= e($r['account_name']) ?></span>
        <code><output id="pc-<?= $id ?>"><?= e($pending ? PayoutChange::number($r) : '•••• ' . substr(PayoutChange::number($r), -4)) ?></output></code>
        <?php if ($pending): ?><button class="hint underline justify-self-start" type="button" data-copy="pc-<?= $id ?>">Salin nomor</button><?php endif ?>
      </div>
    </div>
    <p class="hint">Diajukan <?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?> WIB<?= $r['reviewed_at'] && !$pending ? ' · diputuskan ' . e(date('d/m/Y H:i', strtotime($r['reviewed_at']))) . ' WIB' : '' ?></p>
    <?php if ($r['status'] === 'rejected' && $r['reason']): ?><p class="hint">Alasan: <?= e($r['reason']) ?></p><?php endif ?>
    <?php if ($pending): ?>
    <div class="pc-actions">
      <form class="bare" method="post" action="/admin/rekening/<?= $id ?>" data-once><?= csrf_field() ?><button class="btn primary" name="keputusan" value="setujui" type="submit"><?= icon('check') ?>Setujui</button></form>
      <details class="pc-reject"><summary class="btn outline"><?= icon('close') ?>Tolak</summary>
        <form method="post" action="/admin/rekening/<?= $id ?>" data-once><?= csrf_field() ?>
          <input name="alasan" maxlength="300" minlength="3" required placeholder="Alasan, misalnya nama pemilik tidak sesuai" aria-label="Alasan penolakan">
          <button class="btn danger" name="keputusan" value="tolak" type="submit">Tolak permintaan</button>
        </form>
      </details>
    </div>
    <?php endif ?>
  </section>
<?php endforeach ?>
</div>
