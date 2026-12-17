<?php
/** Variabel: $session, $messages, $history */
$id = (int) $session['id'];
$open = $session['status'] === 'open';
$data = ['session' => $id, 'mode' => $session['mode'], 'messages' => $messages, 'modes' => ['ai', 'admin'], 'closed' => !$open];
$form = static fn (string $do): string => csrf_field() . '<input type="hidden" name="tindakan" value="' . e($do) . '">';
?>
<div class="page-head"><a class="back" href="/admin/chat"><?= icon('back') ?>Live chat</a></div>
<div class="chat-admin">
  <section class="chat" data-chat="admin" data-base="/admin/chat/<?= $id ?>" data-csrf="<?= e(App\Core\Csrf::token()) ?>" data-attach="<?= App\Services\LiveChat::attachments() ? '1' : '0' ?>">
    <script type="application/json" data-chat-data><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <header class="chat-head">
      <?= avatar_of($session['user_id'], $session['name']) ?>
      <div class="min-w-0"><strong><?= e($session['name']) ?></strong><span data-chat-sub><?= $open ? ($session['mode'] === 'admin' ? 'Mode Admin' : 'Dijawab Asisten AI') : 'Sesi selesai' ?> · #<?= $id ?></span></div>
      <span class="tag<?= $open ? ' good' : '' ?>"><?= $open ? 'Aktif' : 'Selesai' ?></span>
    </header>
    <div class="chat-log" data-chat-log aria-live="polite"></div>
    <form class="bare chat-compose" data-chat-compose<?= $open ? '' : ' hidden' ?>>
      <?php if (App\Services\LiveChat::attachments()): ?>
      <label class="chat-attach" aria-label="Lampirkan berkas"><?= icon('upload') ?><input type="file" name="lampiran" accept="image/jpeg,image/png,image/gif,image/webp,application/pdf,.zip,.rar" hidden data-chat-file></label>
      <?php endif ?>
      <div class="chat-field"><span class="chat-chip" data-chat-chip hidden><span></span><button type="button" aria-label="Batalkan lampiran" data-chat-unfile><?= icon('close') ?></button></span><textarea name="pesan" rows="1" maxlength="2000" placeholder="Balas sebagai <?= e(setting('chat_admin_name')) ?>..." aria-label="Balasan" data-chat-input></textarea></div>
      <button class="chat-send" type="submit" aria-label="Kirim"><?= icon('send') ?></button>
    </form>
    <div class="chat-closed" data-chat-closed<?= $open ? ' hidden' : '' ?>><?= icon('lock') ?><span><?= $session['close_reason'] ? 'Ditutup: ' . e($session['close_reason']) : 'Sesi sudah ditutup.' ?></span></div>
  </section>

  <aside class="stack">
    <section class="card">
      <h2>Freelancer</h2>
      <a class="entry mt-2" href="/admin/user/<?= (int) $session['user_id'] ?>"><?= avatar_of($session['user_id'], $session['name']) ?><span class="min-w-0"><strong class="block truncate"><?= e($session['name']) ?></strong><span class="hint block truncate"><?= e($session['email']) ?></span></span></a>
      <dl class="rule-facts mt-3">
        <div><dt>Mulai</dt><dd><?= e(date('d/m H:i', strtotime($session['created_at']))) ?></dd></div>
        <div><dt>Aktif terakhir</dt><dd><?= e(date('d/m H:i', strtotime($session['last_message_at']))) ?></dd></div>
        <div><dt>Telegram</dt><dd><?= $session['tg_thread_id'] ? 'Topik #' . (int) $session['tg_thread_id'] : 'Tidak tersambung' ?></dd></div>
      </dl>
    </section>
    <?php if ($open): ?>
    <section class="card">
      <h2>Tindakan</h2>
      <div class="chat-acts">
        <form class="bare" method="post" action="/admin/chat/<?= $id ?>"><?= $form('mode') ?><input type="hidden" name="mode" value="<?= $session['mode'] === 'ai' ? 'admin' : 'ai' ?>"><button class="btn outline small block" type="submit"><?= icon($session['mode'] === 'ai' ? 'user' : 'spark') ?><?= $session['mode'] === 'ai' ? 'Ambil alih (Mode Admin)' : 'Alihkan ke Asisten AI' ?></button></form>
        <form class="bare" method="post" action="/admin/chat/<?= $id ?>"><?= $form('keep') ?><button class="btn outline small block" type="submit"><?= icon('lock') ?><?= (int) $session['is_kept'] ? 'Lepas keep' : 'Keep (jangan tutup otomatis)' ?></button></form>
      </div>
      <form class="mt-3" method="post" action="/admin/chat/<?= $id ?>" data-confirm="Tutup sesi chat ini?"><?= $form('tutup') ?>
        <div class="field"><label for="alasan">Tutup sesi</label><input id="alasan" name="alasan" type="text" maxlength="300" placeholder="Alasan (opsional, terlihat oleh freelancer)" autocomplete="off"></div>
        <button class="btn danger small" type="submit">Tutup sesi</button>
      </form>
    </section>
    <?php endif ?>
    <form class="card" method="post" action="/admin/chat/<?= $id ?>" data-confirm="Hapus sesi ini beserta semua pesan dan lampirannya? Tidak bisa dibatalkan."><?= $form('hapus') ?><h2>Hapus sesi</h2><p class="hint mb-3">Pesan dan lampiran ikut terhapus permanen.</p><button class="btn outline small" type="submit"><?= icon('trash') ?>Hapus sesi</button></form>
    <?php if ($history): ?>
    <section class="card"><h2>Sesi sebelumnya</h2><ul class="list mt-2"><?php foreach ($history as $h): ?><li><a class="more" href="/admin/chat/<?= (int) $h['id'] ?>">#<?= (int) $h['id'] ?> · <?= e(date('d/m/Y', strtotime($h['created_at']))) ?></a><span class="tag"><?= $h['status'] === 'open' ? 'Aktif' : 'Selesai' ?></span></li><?php endforeach ?></ul></section>
    <?php endif ?>
  </aside>
</div>
