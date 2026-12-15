<?php /** Daftar utas tiruan. Variabel: $posts, $owner (username), $linkAt (waktu link terdeteksi atau null). */ ?>
      <ul class="demo-posts"><?php foreach ($posts as $p): $url = 'https://www.threads.com/@' . $owner . '/post/' . $p['code']; $pid = (int) $p['id']; ?>
        <li>
          <div class="row"><p class="line-clamp-2 font-medium"><?= e($p['text']) ?></p><span class="tags flex-none"><?php if ($linkAt && strtotime($p['posted_at']) < strtotime($linkAt)): ?><span class="pill warn" title="Diposting sebelum link terdeteksi">Akan ditolak</span><?php endif ?><span class="pill<?= $p['removed'] ? ' warn' : ' good' ?>"><?= $p['removed'] ? 'Dihapus' : 'Tayang' ?></span></span></div>
          <?php if ($linkAt && strtotime($p['posted_at']) < strtotime($linkAt)): ?><p class="hint">Diposting <?= e(date('d/m H:i', strtotime($p['posted_at']))) ?>, sebelum link terdeteksi <?= e(date('d/m H:i', strtotime($linkAt))) ?>. Buat utas baru supaya bisa dikirim.</p><?php endif ?>
          <div class="copy-box mt-2"><div class="row"><span>Link utas</span><button class="text-btn" type="button" data-copy="demo-<?= $pid ?>"><?= icon('copy') ?>Salin</button></div><pre id="demo-<?= $pid ?>"><?= e($url) ?></pre></div>
          <dl class="fee-facts mt-3">
            <div><dt><?= icon('eye') ?>Views sekarang</dt><dd><?= $p['hide_views'] ? 'Disembunyikan' : angka($p['views_now']) ?></dd></div>
            <div><dt><?= icon('trend') ?>Per jam</dt><dd>+<?= angka($p['growth_per_hour']) ?></dd></div>
            <div><dt><?= icon('star') ?>Suka</dt><dd><?= e(rtrim(rtrim(number_format((float) $p['like_pct'], 2, ',', '.'), '0'), ',')) ?>%</dd></div>
            <div><dt><?= icon('clock') ?>Diposting</dt><dd><?= e(date('d/m H:i', strtotime($p['posted_at']))) ?></dd></div>
          </dl>
          <div class="demo-actions">
            <form class="bare" method="post" action="/admin/threads-demo/utas/<?= $pid ?>"><?= csrf_field() ?><input type="hidden" name="tindakan" value="tambah"><div class="inline-field"><input name="tambah" type="text" inputmode="numeric" data-money data-plain value="1000" aria-label="Tambah views"><button class="btn outline small" type="submit">+ Views</button></div></form>
            <form class="bare" method="post" action="/admin/threads-demo/utas/<?= $pid ?>"><?= csrf_field() ?><input type="hidden" name="tindakan" value="atur"><div class="inline-field"><input name="growth" type="text" inputmode="numeric" data-money data-plain value="<?= (int) $p['growth_per_hour'] ?>" aria-label="Views per jam"><input name="like_pct" type="text" inputmode="decimal" value="<?= e((string) (float) $p['like_pct']) ?>" aria-label="Persen suka"><button class="btn outline small" type="submit">Atur</button></div></form>
            <form class="bare flex gap-2" method="post" action="/admin/threads-demo/utas/<?= $pid ?>"><?= csrf_field() ?><button class="btn ghost small" name="tindakan" value="sembunyikan"><?= icon($p['hide_views'] ? 'eye' : 'eyeoff') ?><?= $p['hide_views'] ? 'Tampilkan views' : 'Sembunyikan views' ?></button><button class="btn ghost small" name="tindakan" value="hapus"><?= icon('trash') ?><?= $p['removed'] ? 'Tayangkan lagi' : 'Hapus dari Threads' ?></button><button class="btn ghost small" name="tindakan" value="buang" data-confirm="Buang utas tiruan ini dari daftar?"><?= icon('close') ?>Buang</button></form>
          </div>
        </li>
      <?php endforeach ?></ul>
