<?php
/** Variabel: $enabled, $blocked, $modes, $session, $messages, $offline */
$data = ['session' => $session ? (int) $session['id'] : null, 'mode' => $session['mode'] ?? ($modes[0] ?? 'ai'), 'messages' => $messages, 'modes' => $modes];
?>
<?php if ($blocked): ?>
<section class="chat-off"><?php $mascotId = 'chatoff'; require ROOT . '/app/Views/partials/mascot.php' ?><h1>Live chat dibatasi</h1><p>Akses live chat untuk akunmu sedang dibatasi admin. Kamu masih bisa membaca <a href="/panduan">panduan</a>.</p></section>
<?php elseif (!$enabled): ?>
<section class="chat-off"><?php $mascotId = 'chatoff'; require ROOT . '/app/Views/partials/mascot.php' ?><h1>Live chat sedang tutup</h1><p><?= nl2br(e($offline)) ?></p><a class="btn outline" href="/panduan"><?= icon('book') ?>Baca panduan</a></section>
<?php else: ?>
<section class="chat" data-chat="user" data-base="/chat" data-csrf="<?= e(App\Core\Csrf::token()) ?>" data-attach="<?= App\Services\LiveChat::attachments() ? '1' : '0' ?>">
  <script type="application/json" data-chat-data><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <header class="chat-head">
    <a class="icon-btn chat-back" href="/dashboard" data-chat-back aria-label="Kembali tanpa mengakhiri chat" title="Kembali"><?= icon('back') ?></a>
    <span class="chat-ava" aria-hidden="true"><?= icon('chat') ?><i></i></span>
    <div class="min-w-0"><strong>Live chat</strong><span data-chat-sub>Bantuan <?= e(setting('site_name')) ?></span></div>
    <div class="chat-tools">
      <button class="icon-btn chat-sound" type="button" data-sound-toggle="user" aria-pressed="true" aria-label="Suara notifikasi"><?= icon('volume') ?></button>
      <button class="chat-end" type="button" data-chat-end aria-label="Akhiri chat" title="Akhiri chat"<?= $session ? '' : ' hidden' ?>><?= icon('close') ?><span>Akhiri</span></button>
    </div>
    <?php if (count($modes) > 1): ?>
    <div class="chat-modes" role="group" aria-label="Mode chat" data-chat-modes hidden>
      <button type="button" data-chat-mode="ai"><?= icon('spark') ?>AI</button>
      <button type="button" data-chat-mode="admin"><?= icon('user') ?>Admin</button>
    </div>
    <?php endif ?>
  </header>

  <div class="chat-start" data-chat-start<?= $session ? ' hidden' : '' ?>>
    <?php $mascotId = 'chat'; require ROOT . '/app/Views/partials/mascot.php' ?>
    <h1>Butuh bantuan?</h1>
    <p>Pilih mau mengobrol dengan siapa.</p>
    <div class="chat-pick">
      <?php if (in_array('ai', $modes, true)): ?><label><input type="radio" name="chat-mode" value="ai" checked><span><?= icon('spark') ?><b>Asisten AI</b><small>Langsung dijawab</small></span></label><?php endif ?>
      <?php if (in_array('admin', $modes, true)): ?><label><input type="radio" name="chat-mode" value="admin"<?= in_array('ai', $modes, true) ? '' : ' checked' ?>><span><?= icon('user') ?><b>Admin</b><small>Dibalas tim</small></span></label><?php endif ?>
    </div>
    <button class="btn primary block" type="button" data-chat-begin><?= icon('send') ?>Mulai chat</button>
  </div>

  <div class="chat-start" data-chat-queue hidden>
    <span class="chat-queue-n"><small>Nomor antrean</small><b data-chat-pos>1</b></span>
    <h1>Antrean penuh</h1>
    <p><span data-chat-ahead>0</span> orang di depanmu. Kamu tersambung otomatis saat giliranmu tiba.</p>
    <button class="btn outline block" type="button" data-chat-unqueue>Batal antre</button>
  </div>

  <div class="chat-log" data-chat-log aria-live="polite"<?= $session ? '' : ' hidden' ?>></div>
  <div class="chat-typing" data-chat-typing hidden><i></i><i></i><i></i></div>

  <form class="bare chat-compose" data-chat-compose<?= $session ? '' : ' hidden' ?>>
    <?php if (App\Services\LiveChat::attachments()): ?>
    <label class="chat-attach" aria-label="Lampirkan berkas"><?= icon('upload') ?><input type="file" name="lampiran" accept="image/jpeg,image/png,image/gif,image/webp,application/pdf,.zip,.rar" hidden data-chat-file></label>
    <?php endif ?>
    <div class="chat-field"><span class="chat-chip" data-chat-chip hidden><span></span><button type="button" aria-label="Batalkan lampiran" data-chat-unfile><?= icon('close') ?></button></span><textarea name="pesan" rows="1" maxlength="2000" placeholder="Tulis pesan..." aria-label="Pesan" data-chat-input></textarea></div>
    <button class="chat-send" type="submit" aria-label="Kirim"><?= icon('send') ?></button>
  </form>
  <div class="chat-closed" data-chat-closed hidden><?= icon('lock') ?><span>Sesi chat sudah ditutup.</span><button class="btn primary small" type="button" data-chat-new>Chat baru</button></div>
</section>
<?php endif ?>
