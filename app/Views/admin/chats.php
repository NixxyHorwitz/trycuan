<?php
/** Variabel: $tab, $rows, $counts */
use App\Controllers\Admin\ChatController;
$ago = static function (string $at): string {
    $s = max(0, time() - strtotime($at));
    return $s < 60 ? 'baru saja' : ($s < 3600 ? intdiv($s, 60) . ' mnt' : ($s < 86400 ? intdiv($s, 3600) . ' jam' : date('d/m', strtotime($at))));
};
?>
<div class="page-head row"><div><h1>Live chat</h1><p><?= App\Services\LiveChat::enabled() ? 'Buka' : 'Sedang ditutup' ?> · <?= $counts['aktif'] ?> sesi aktif</p></div>
  <div class="actions"><button class="btn outline" type="button" data-sound-toggle="admin" aria-pressed="true"><?= icon('volume') ?><span data-sound-label>Suara nyala</span></button><a class="btn outline" href="/admin/pengaturan?grup=livechat"><?= icon('settings') ?>Pengaturan</a></div></div>
<nav class="chips" aria-label="Kelompok chat"><?php foreach (ChatController::TABS as $key => $label): ?><a class="chip" href="/admin/chat?tab=<?= $key ?>"<?= $tab === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> <b><?= (int) $counts[$key] ?></b></a><?php endforeach ?></nav>

<?php if ($tab === 'antrean'): ?>
<section class="card flush">
  <?php if (!$rows): ?><p class="hint p-5">Tidak ada yang antre.</p><?php endif ?>
  <ul class="chat-inbox"><?php foreach ($rows as $i => $q): ?>
    <li><span class="chat-num">#<?= $i + 1 ?></span><?= avatar_of($q['user_id'], $q['name']) ?><div class="txt"><strong><?= e($q['name']) ?></strong><span><?= e($q['email']) ?> · mau <?= $q['mode'] === 'admin' ? 'Admin' : 'Asisten AI' ?> · <?= e($ago($q['created_at'])) ?></span></div>
      <form class="bare flex gap-2" method="post" action="/admin/chat"><?= csrf_field() ?><input type="hidden" name="antrean" value="<?= (int) $q['id'] ?>"><button class="btn outline small" name="tindakan" value="batal-antrean">Batalkan</button><button class="btn primary small" name="tindakan" value="masukkan">Masukkan</button></form></li>
  <?php endforeach ?></ul>
</section>
<?php else: ?>
<form class="bare" method="post" action="/admin/chat" id="chat-bulk"><?= csrf_field() ?></form>
<?php if ($tab === 'selesai' && $rows): ?><label class="check items-center mb-2"><input type="checkbox" data-pick-all>Pilih semua</label><?php endif ?>
<section class="card flush">
  <?php if (!$rows): ?><p class="hint p-5"><?= ['menunggu' => 'Tidak ada pesan yang menunggu balasan.', 'aktif' => 'Tidak ada sesi aktif.', 'selesai' => 'Belum ada sesi selesai.'][$tab] ?></p><?php endif ?>
  <ul class="chat-inbox"><?php foreach ($rows as $s): $unread = $s['last_sender'] === 'user' && (int) $s['last_id'] > (int) $s['admin_seen_id']; ?>
    <li class="<?= $unread ? 'unread' : '' ?>">
      <?php if ($tab === 'selesai'): ?><input type="checkbox" name="ids[]" value="<?= (int) $s['id'] ?>" form="chat-bulk" data-pick aria-label="Pilih sesi <?= (int) $s['id'] ?>"><?php endif ?>
      <a class="chat-row" href="/admin/chat/<?= (int) $s['id'] ?>"><?= avatar_of($s['user_id'], $s['name']) ?>
        <div class="txt"><strong><?= e($s['name']) ?><?php if ($unread): ?> <i class="dot" aria-label="Belum dibaca"></i><?php endif ?></strong>
          <span><?= $s['last_sender'] ? e(['user' => '', 'ai' => 'AI: ', 'admin' => 'Kamu: '][$s['last_sender']] ?? '') . e(mb_strimwidth((string) $s['last_message'], 0, 90, '…')) : 'Belum ada pesan' ?></span></div>
        <div class="meta"><span class="tag<?= $s['mode'] === 'admin' ? ' good' : '' ?>"><?= $s['mode'] === 'admin' ? 'Admin' : 'AI' ?></span><?php if ((int) $s['is_kept']): ?><span class="tag">Keep</span><?php endif ?><small><?= e($ago($s['last_message_at'])) ?></small></div></a>
    </li>
  <?php endforeach ?></ul>
</section>
<?php if ($tab === 'selesai' && $rows): ?>
<div class="bulk" data-bulk><strong data-picked>0 dipilih</strong><button class="btn danger" form="chat-bulk" name="tindakan" value="hapus" data-confirm="Hapus sesi yang dipilih beserta pesan dan lampirannya? Tidak bisa dibatalkan.">Hapus</button></div>
<?php endif ?>
<?php endif ?>
