<?php
$field = static function (string $key, string $label, string $type, array $more = []) use ($errors, $old): void {
    $value = (string) ($old[$key] ?? ($more['value'] ?? ''));
    $error = $errors[$key] ?? null;
    unset($more['value']);
    extract($more, EXTR_SKIP);
    require ROOT . '/app/Views/partials/field.php';
};
?>
<div class="page-head"><h1>Threads demo</h1><p>Akun dan utas tiruan untuk menguji alur freelancer tanpa Threads asli.</p></div>
<?php if (!$enabled): ?>
<section class="empty"><?= icon('lock') ?><h2>Hanya untuk server uji</h2><p>Aktif otomatis bila APP_URL bukan https, atau isi DEMO_THREADS=1 di .env server uji. Jangan nyalakan di situs publik, karena views tiruan bisa dicairkan.</p></section>
<?php else: ?>
<div class="notice warn"><?= icon('alert') ?><span>Mode uji. Views dan klik di sini palsu, jadi pakai akun tester saja, jangan akun freelancer sungguhan.</span></div>
<div class="work">
  <div class="stack">
    <?php if ($real): require ROOT . '/app/Views/admin/demo_real.php'; else: ?>
    <?php if (!$current): ?><section class="empty"><?= icon('threads') ?><h2>Belum ada akun demo</h2><p>Buat akun demo di samping, lalu pakai username-nya di halaman Akun Threads milik tester.</p></section>
    <?php else: $linkedUser = $current['user_id']; ?>
    <section class="panel">
      <div>
        <p class="eyebrow">Akun demo</p>
        <h2 class="mt-2 text-2xl!">@<?= e($current['username']) ?></h2>
        <p class="mt-1 text-soft"><?= $linkedUser ? 'Dipakai ' . e($current['name']) . ' (' . e($current['email']) . ')' : 'Belum dipakai. Masuk sebagai tester, buka Akun Threads, dan isi username ini.' ?></p>
        <div class="actions mt-4">
          <form class="bare" method="post" action="/admin/threads-demo/<?= (int) $current['id'] ?>"><?= csrf_field() ?><input type="hidden" name="tindakan" value="link"><button class="btn outline small" type="submit"><?= icon('link') ?><?= $current['link_on'] ? 'Lepas link dari bio' : 'Pasang link di bio' ?></button></form>
          <form class="bare" method="post" action="/admin/threads-demo/<?= (int) $current['id'] ?>" data-confirm="Hapus akun demo dan semua utasnya?"><?= csrf_field() ?><input type="hidden" name="tindakan" value="hapus"><button class="btn danger small" type="submit"><?= icon('trash') ?>Hapus</button></form>
        </div>
      </div>
      <ol class="step-list">
        <li class="ok"><div><span class="num"><?= icon('check') ?></span><span class="txt"><strong>Bio otomatis</strong><span>Kode verifikasi yang diminta tester langsung muncul di bio demo</span></span></div></li>
        <li class="<?= $current['link_on'] ? 'ok' : '' ?>"><div><span class="num"><?= $current['link_on'] ? icon('check') : '2' ?></span><span class="txt"><strong>Link di bio <?= $current['link_on'] ? 'terpasang' : 'dilepas' ?></strong><span>Untuk menguji pengecekan link</span></span></div></li>
        <li class="<?= $campaign ? 'ok' : 'now' ?>"><div><span class="num"><?= $campaign ? icon('check') : '3' ?></span><span class="txt"><strong><?= $campaign ? e($campaign['title']) : 'Belum ikut campaign' ?></strong><span>Klik demo masuk ke campaign ini</span></span></div></li>
      </ol>
    </section>
    <?php if (!empty($errors['akun'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['akun']) ?></span></div><?php endif ?>
    <section class="card flush">
      <div class="card-head"><div class="head"><span class="tile blue"><?= icon('file') ?></span><div><h2>Utas demo</h2><p>Views naik sendiri sesuai pertumbuhan per jam</p></div></div></div>
      <?php if (!$posts): ?><p class="hint p-5">Belum ada utas. Buat lewat form di bawah.</p><?php endif ?>
      <?php $owner = $current['username']; $linkAt = $current['link_at']; require ROOT . '/app/Views/admin/demo_posts.php' ?>
    </section>
    <div class="two">
      <form class="card" method="post" action="/admin/threads-demo/<?= (int) $current['id'] ?>" data-once="Membuat...">
        <?= csrf_field() ?><input type="hidden" name="tindakan" value="utas">
        <div class="head mb-1"><span class="tile amber"><?= icon('plus') ?></span><div><h2>Utas baru</h2><p class="hint">Isi sesuai syarat campaign supaya lolos</p></div></div>
        <?php
        $field('text', 'Teks utas', 'textarea', ['attrs' => 'rows="3" maxlength="500"', 'value' => "Baru sadar pengeluaran kecil tiap hari ternyata paling bocor. Sekarang dicatat semua, jadi lebih tenang. #trycuan"]);
        ?>
        <div class="pair"><?php
        $field('views', 'Views awal', 'text', ['money' => false, 'attrs' => 'data-money data-plain inputmode="numeric"', 'value' => '0']);
        $field('growth', 'Views per jam', 'text', ['attrs' => 'data-money data-plain inputmode="numeric"', 'value' => '500']);
        $field('like_pct', 'Suka (%)', 'text', ['attrs' => 'inputmode="decimal" maxlength="5"', 'value' => '3']);
        $field('menit_lalu', 'Diposting berapa menit lalu', 'text', ['attrs' => 'inputmode="numeric" maxlength="3"', 'value' => '0', 'hint' => 'Isi 0 untuk sekarang. Utas yang diposting sebelum link terpasang ditolak.']);
        ?></div>
        <button class="btn primary" type="submit">Buat utas</button>
      </form>
      <form class="card" method="post" action="/admin/threads-demo/<?= (int) $current['id'] ?>" data-once="Mengirim...">
        <?= csrf_field() ?><input type="hidden" name="tindakan" value="klik">
        <div class="head mb-1"><span class="tile violet"><?= icon('click') ?></span><div><h2>Kirim klik</h2><p class="hint">Masuk ke link bio, terlihat di Insight</p></div></div>
        <?php
        $field('jumlah', 'Jumlah klik', 'text', ['attrs' => 'data-money data-plain inputmode="numeric"', 'value' => '50']);
        $field('valid', 'Lolos filter (%)', 'text', ['attrs' => 'inputmode="numeric" maxlength="3"', 'value' => '85']);
        $field('jam', 'Disebar dalam (jam)', 'text', ['attrs' => 'inputmode="numeric" maxlength="3"', 'value' => '6']);
        ?>
        <button class="btn primary" type="submit"<?= $campaign ? '' : ' disabled' ?>>Kirim klik</button>
        <?php if (!$campaign): ?><p class="hint">Aktif setelah akun demo dipakai tester dan ikut campaign.</p><?php endif ?>
      </form>
    </div>
    <?php endif ?>
    <?php endif ?>
  </div>
  <div class="stack">
    <form class="card" method="post" action="/admin/threads-demo" data-once="Membuat...">
      <?= csrf_field() ?>
      <h2>Akun demo baru</h2>
      <?php $field('username', 'Username', 'text', ['attrs' => 'maxlength="30" placeholder="demo.tester1" autocapitalize="none"', 'hint' => 'Diawali demo. Dipakai tester di halaman Akun Threads.']) ?>
      <button class="btn primary" type="submit">Buat akun demo</button>
    </form>
    <section class="card flush">
      <div class="card-head"><div class="head"><span class="tile teal"><?= icon('users') ?></span><div><h2>Akun demo</h2><p><?= count($accounts) ?> akun</p></div></div></div>
      <?php if (!$accounts): ?><p class="hint p-5">Belum ada.</p><?php endif ?>
      <ul class="rows"><?php foreach ($accounts as $a): ?><li><a href="/admin/threads-demo?akun=<?= (int) $a['id'] ?>"<?= $current && (int) $a['id'] === (int) $current['id'] ? ' aria-current="true"' : '' ?>><span class="ico"><?= icon('threads') ?></span><span class="txt"><strong>@<?= e($a['username']) ?></strong><span><?= $a['user_id'] ? e($a['name']) : 'Belum dipakai' ?> · <?= (int) $a['posts'] ?> utas</span></span><?= icon('chevron') ?></a></li><?php endforeach ?></ul>
    </section>
    <section class="card flush" id="asli">
      <div class="card-head"><div class="head"><span class="tile amber"><?= icon('threads') ?></span><div><h2>Akun Threads asli</h2><p>Beri utas tiruan tanpa akun demo</p></div></div></div>
      <form class="bare px-4 pb-2" method="get" action="/admin/threads-demo#asli"><div class="search"><?= icon('search') ?><input type="search" name="cari" value="<?= e($search) ?>" placeholder="Username, nama, atau email" aria-label="Cari akun Threads asli"></div></form>
      <?php if (!$realList): ?><p class="hint p-5">Belum ada akun Threads yang terhubung<?= $search !== '' ? ' dengan kata itu' : '' ?>.</p><?php endif ?>
      <ul class="rows"><?php foreach ($realList as $r): $pic = App\Services\SiteImage::url((string) $r['avatar']); ?><li><a href="/admin/threads-demo?asli=<?= (int) $r['id'] ?>"<?= $real && (int) $r['id'] === (int) $real['id'] ? ' aria-current="true"' : '' ?>><span class="ico"><?php if ($pic): ?><img class="demo-pic" src="<?= e($pic) ?>" alt=""><?php else: ?><?= icon('threads') ?><?php endif ?></span><span class="txt"><strong>@<?= e($r['username']) ?></strong><span><?= e($r['name']) ?> · <?= (int) $r['posts'] ?> utas tiruan</span></span><?= icon('chevron') ?></a></li><?php endforeach ?></ul>
    </section>
    <section class="card"><h2>Cara menguji</h2><ol class="num-list text-soft">
      <li>Buat akun demo di atas.</li>
      <li>Masuk sebagai tester, buka Akun Threads, isi username demo, lalu tekan Periksa. Bio demo otomatis memuat kodenya.</li>
      <li>Tester ikut campaign, lalu cek link di Akun Threads.</li>
      <li>Buat utas demo, salin link-nya, dan kirim di halaman campaign tester.</li>
      <li>Atur views atau kirim klik di sini, lalu buka Beranda atau Insight tester.</li>
    </ol></section>
  </div>
</div>
<?php endif ?>
