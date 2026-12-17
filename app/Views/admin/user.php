<?php
use App\Models\Ledger;
use App\Models\PayoutMethod;
use App\Models\PayoutProvider;
use App\Models\LoginSession;
use App\Services\UserDossier;
$id = (int) $row['id'];
$blocked = $row['status'] === 'blocked';
$action = "/admin/user/$id";
$date = static fn (?string $at, string $f = 'd/m/Y H:i'): string => $at ? date($f, strtotime($at)) : '-';
$ago = static function (?string $at): string {
    if (!$at) return 'belum pernah';
    $s = max(0, time() - strtotime($at));
    return $s < 60 ? 'baru saja' : ($s < 3600 ? intdiv($s, 60) . ' menit lalu' : ($s < 86400 ? intdiv($s, 3600) . ' jam lalu' : intdiv($s, 86400) . ' hari lalu'));
};
$hidden = static fn (string $do): string => csrf_field() . '<input type="hidden" name="tindakan" value="' . e($do) . '"><input type="hidden" name="tab" value="' . e($tab) . '">';
$postTag = ['approved' => ['good', 'Disetujui'], 'pending' => ['wait', 'Menunggu'], 'rejected' => ['fail', 'Ditolak']];
?>
<div class="page-head"><a class="back" href="/admin/user"><?= icon('back') ?>Freelancer</a></div>
<?php if (!empty($errors['form'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>

<section class="card user-head">
  <div class="who">
    <?= avatar_of($id, $row['name']) ?>
    <div class="min-w-0">
      <h1><?= e($row['name']) ?></h1>
      <p><?= e($row['email']) ?></p>
      <div class="tags">
        <span class="tag<?= $blocked ? ' fail' : ' good' ?>"><?= $blocked ? 'Diblokir' : 'Aktif' ?></span>
        <?php if ($account): ?><span class="tag">@<?= e($account['username']) ?></span><?php else: ?><span class="tag wait">Belum verifikasi Threads</span><?php endif ?>
        <?php if ($link): ?><span class="tag<?= $link['link_verified_at'] ? ' good' : ' fail' ?>"><?= $link['link_verified_at'] ? 'Link terpasang' : 'Link tidak terpasang' ?></span><?php endif ?>
        <?php if ($row['google_sub']): ?><span class="tag">Google</span><?php endif ?>
        <?php if ($linked): ?><span class="tag fail"><?= count($linked) ?> akun terhubung</span><?php endif ?>
      </div>
    </div>
  </div>
  <div class="user-acts">
    <form class="bare" method="post" action="<?= $action ?>" data-confirm="Keluarkan user ini dari semua perangkat?"><?= $hidden('keluarkan') ?><button class="btn outline small" type="submit"><?= icon('logout') ?>Keluarkan</button></form>
    <?php if (!$blocked): ?><form class="bare" method="post" action="<?= $action ?>" data-confirm="Kirim link atur ulang password ke <?= e($row['email']) ?>?"><?= $hidden('reset') ?><button class="btn outline small" type="submit"><?= icon('key') ?>Kirim reset password</button></form><?php endif ?>
    <a class="btn <?= $blocked ? 'outline' : 'danger' ?> small" href="#status" data-turbo="false"><?= icon($blocked ? 'check' : 'shield') ?><?= $blocked ? 'Buka blokir' : 'Blokir' ?></a>
  </div>
  <dl class="user-stats">
    <div><dt>Saldo</dt><dd><?= e(rupiah($stats['balance'])) ?></dd></div>
    <div><dt>Total fee masuk</dt><dd><?= e(rupiah($stats['earned'])) ?></dd></div>
    <div><dt>Sudah ditarik</dt><dd><?= e(rupiah($stats['paid'])) ?></dd></div>
    <div><dt>Penarikan diproses</dt><dd><?= e(rupiah($stats['pending'])) ?></dd></div>
    <div><dt>Total views</dt><dd><?= angka($stats['views']) ?></dd></div>
    <div><dt>Utas</dt><dd><?= $stats['approved'] ?> <small>disetujui</small> · <?= $stats['pending_posts'] ?> <small>menunggu</small></dd></div>
  </dl>
</section>

<nav class="chips user-tabs" aria-label="Bagian data user">
  <?php foreach (UserDossier::TABS as $key => $label): ?>
  <a class="chip" href="<?= $action ?><?= $key === 'ringkasan' ? '' : "?tab=$key" ?>"<?= $tab === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?><?php if ($key === 'catatan' && $noteCount): ?> <b><?= $noteCount ?></b><?php elseif ($key === 'campaign' && $stats['campaigns']): ?> <b><?= $stats['campaigns'] ?></b><?php endif ?></a>
  <?php endforeach ?>
</nav>

<?php if ($tab === 'ringkasan'): ?>
<div class="split">
  <div class="stack">
    <form class="card" method="post" action="<?= $action ?>" data-once="Menyimpan...">
      <?= $hidden('profil') ?>
      <h2>Data diri</h2>
      <div class="field"><label for="name">Nama</label><input id="name" name="name" type="text" value="<?= e($row['name']) ?>" minlength="2" maxlength="80" required></div>
      <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" value="<?= e($row['email']) ?>" maxlength="190" required><p class="hint">Dipakai untuk masuk dan menerima link reset password.</p></div>
      <dl class="facts">
        <div><dt>Daftar</dt><dd><?= e($date($row['created_at'], 'd/m/Y')) ?></dd></div>
        <div><dt>Masuk terakhir</dt><dd><?= e($ago($row['last_login_at'])) ?></dd></div>
        <div><dt>Password</dt><dd><?= $row['has_password'] ? 'Sudah dibuat' : 'Hanya Google' ?></dd></div>
        <div><dt>Rekening</dt><dd><?= $method ? e(PayoutProvider::name($method['provider'])) . ' ' . e(PayoutMethod::masked($method)) : 'Belum diisi' ?></dd></div>
      </dl>
      <button class="btn outline" type="submit">Simpan data diri</button>
    </form>
    <?php if ($linked): ?>
    <section class="card user-warn">
      <h2><?= icon('alert') ?>Akun yang mungkin milik orang yang sama</h2>
      <p class="hint">Memakai perangkat atau rekening pencairan yang sama dengan user ini. Periksa sebelum menyetujui fee atau penarikan.</p>
      <ul class="list">
        <?php foreach ($linked as $l): ?><li><a class="entry" href="/admin/user/<?= (int) $l['id'] ?>"><?= avatar_of($l['id'], $l['name']) ?><span><strong class="block font-medium"><?= e($l['name']) ?></strong><span class="hint block"><?= e($l['email']) ?> · sama <?= e(implode(', ', array_unique($l['via_list']))) ?></span></span></a><span class="tag<?= $l['status'] === 'blocked' ? ' fail' : '' ?>"><?= $l['status'] === 'blocked' ? 'Diblokir' : 'Aktif' ?></span></li><?php endforeach ?>
      </ul>
    </section>
    <?php endif ?>
  </div>
  <div class="stack">
    <section class="card">
      <h2>Akun Threads</h2>
      <?php if (!$account): ?><p class="hint">User belum memverifikasi akun Threads.</p><?php else: ?>
      <dl class="facts">
        <div><dt>Username</dt><dd><a href="https://www.threads.com/@<?= e($account['username']) ?>" target="_blank" rel="noopener noreferrer">@<?= e($account['username']) ?></a></dd></div>
        <div><dt>Terverifikasi</dt><dd><?= e($date($account['verified_at'], 'd/m/Y')) ?></dd></div>
        <div><dt>Link bio</dt><dd><?= $link && $link['link_verified_at'] ? 'Terpasang sejak ' . e($date($link['link_verified_at'], 'd/m/Y')) : 'Tidak terpasang' ?></dd></div>
        <div><dt>Campaign</dt><dd><?= $stats['campaigns'] ?></dd></div>
      </dl>
      <form class="mt-3" method="post" action="<?= $action ?>" data-once="Memeriksa...">
        <?= $hidden('username') ?>
        <div class="field"><label for="username">Ganti username</label><input id="username" name="username" type="text" maxlength="31" autocapitalize="none" spellcheck="false" autocomplete="off" required><p class="hint">Hanya diterima bila ID akun Threads-nya sama.</p></div>
        <button class="btn outline small" type="submit">Perbarui username</button>
      </form>
      <?php if (!$stats['campaigns']): ?>
      <form class="mt-3" method="post" action="<?= $action ?>" data-confirm="Lepas akun Threads dari user ini?">
        <?= $hidden('lepas') ?>
        <div class="field"><label for="alasan-lepas">Lepas akun Threads</label><input id="alasan-lepas" name="alasan" type="text" minlength="3" maxlength="300" autocomplete="off" placeholder="Alasan" required></div>
        <button class="btn outline small" type="submit">Lepas akun</button>
      </form>
      <?php endif ?>
      <?php endif ?>
    </section>
    <form class="card" method="post" action="<?= $action ?>"><?= $hidden('chat') ?><input type="hidden" name="izin" value="<?= (int) $row['can_chat'] ? '0' : '1' ?>">
      <div class="row"><div><h2>Live chat</h2><p class="hint"><?= (int) $row['can_chat'] ? 'Boleh memulai chat.' : 'Dibatasi: tidak bisa memulai chat baru.' ?></p></div>
      <button class="btn outline small" type="submit"><?= (int) $row['can_chat'] ? 'Batasi' : 'Izinkan' ?></button></div></form>
    <form class="card" id="status" method="post" action="<?= $action ?>" data-confirm="<?= $blocked ? 'Buka blokir user ini?' : 'Blokir user ini? Semua sesinya berakhir dan link bio-nya mati.' ?>">
      <?= $hidden($blocked ? 'buka' : 'blokir') ?>
      <h2><?= $blocked ? 'Buka blokir' : 'Blokir user' ?></h2>
      <p class="hint"><?= $blocked ? 'User bisa masuk lagi dan link bio-nya aktif kembali.' : 'User langsung keluar dari semua perangkat dan link bio-nya mati. Saldo dan riwayat tidak dihapus.' ?></p>
      <div class="field"><label for="alasan-status">Alasan</label><input id="alasan-status" name="alasan" type="text" minlength="3" maxlength="300" autocomplete="off" required></div>
      <button class="btn <?= $blocked ? 'outline' : 'danger' ?>" type="submit"><?= $blocked ? 'Buka blokir' : 'Blokir user' ?></button>
    </form>
  </div>
</div>

<?php elseif ($tab === 'campaign'): ?>
<section class="card flush">
  <?php if (!$parts): ?><p class="hint p-5">Belum ikut campaign.</p><?php else: ?>
  <div class="table-wrap"><table class="fold"><thead><tr><th>Campaign</th><th class="right">Views</th><th class="right">Estimasi</th><th class="right">Masuk saldo</th><th class="right">Utas</th><th>Penilaian</th></tr></thead><tbody>
    <?php foreach ($parts as $p): ?><tr>
      <td><a class="font-medium hover:text-accent" href="/admin/akun/<?= (int) $p['id'] ?>"><?= e($p['title']) ?></a><span class="hint block">Ikut <?= e($date($p['joined_at'] ?? $p['created_at'] ?? null, 'd/m/Y')) ?></span></td>
      <td class="right" data-label="Views"><?= angka((int) $p['total_views']) ?></td>
      <td class="right" data-label="Estimasi"><?= e(rupiah((int) $p['fee_total'])) ?></td>
      <td class="right" data-label="Masuk saldo"><?= e(rupiah((int) $p['fee_credited'])) ?></td>
      <td class="right" data-label="Utas"><?= (int) $p['posts'] ?></td>
      <td data-label="Penilaian"><span class="tag<?= $p['trust_status'] === 'rejected' ? ' fail' : ' good' ?>"><?= $p['trust_status'] === 'rejected' ? 'Fee ditolak' : 'Normal' ?></span></td>
    </tr><?php endforeach ?>
  </tbody></table></div>
  <?php endif ?>
</section>

<?php elseif ($tab === 'utas'): ?>
<section class="card flush">
  <?php if (!$posts): ?><p class="hint p-5">Belum ada utas.</p><?php else: ?>
  <div class="table-wrap"><table class="fold"><thead><tr><th>Utas</th><th>Campaign</th><th class="right">Views</th><th>Diposting</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($posts as $s): [$cls, $label] = $postTag[$s['status']]; ?><tr>
      <td><a class="font-medium hover:text-accent" href="https://www.threads.com/@<?= e($s['username']) ?>/post/<?= e($s['post_code']) ?>" target="_blank" rel="noopener noreferrer"><?= e(mb_strimwidth($s['excerpt'] ?: $s['post_code'], 0, 60, '…')) ?></a><?php if ($s['reject_reason']): ?><span class="hint block">Alasan: <?= e($s['reject_reason']) ?></span><?php endif ?></td>
      <td data-label="Campaign"><?= e($s['title']) ?></td>
      <td class="right" data-label="Views"><?= $s['views'] === null ? '-' : angka((int) $s['views']) ?></td>
      <td data-label="Diposting"><?= e($date($s['posted_at'], 'd/m/Y')) ?></td>
      <td data-label="Status"><a class="tag <?= $cls ?>" href="/admin/utas/<?= (int) $s['id'] ?>"><?= $label ?></a></td>
    </tr><?php endforeach ?>
  </tbody></table></div>
  <?php endif ?>
</section>

<?php elseif ($tab === 'keuangan'): ?>
<div class="split">
  <form class="card" method="post" action="<?= $action ?>" data-once="Menyimpan..." data-confirm="Ubah saldo user ini? Mutasi tidak bisa dihapus, hanya bisa dikoreksi dengan penyesuaian baru.">
    <?= $hidden('saldo') ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <h2>Penyesuaian saldo</h2>
    <p class="hint">Untuk bonus, koreksi, atau kompensasi. Alasannya terlihat oleh user di riwayat saldo. Saldo sekarang <?= e(rupiah($stats['balance'])) ?>.</p>
    <div class="pair">
      <div class="field"><label for="arah">Jenis</label><select id="arah" name="arah"><option value="tambah">Tambah saldo</option><option value="kurang">Kurangi saldo</option></select></div>
      <div class="field"><label for="nominal">Nominal</label><div class="input-wrap money"><span class="unit">Rp</span><input id="nominal" name="nominal" type="text" data-money inputmode="numeric" data-minimum="1" data-maximum="<?= App\Services\UserAdmin::ADJUST_MAX ?>" required></div></div>
    </div>
    <div class="field"><label for="catatan_saldo">Alasan</label><input id="catatan_saldo" name="catatan_saldo" type="text" minlength="5" maxlength="300" autocomplete="off" placeholder="Misalnya bonus campaign Desember" required></div>
    <button class="btn primary" type="submit">Simpan penyesuaian</button>
  </form>
  <section class="card">
    <h2>Rekening pencairan</h2>
    <?php if (!$method): ?><p class="hint">Belum diisi.</p><?php else: ?>
    <div class="wd-current"><?php $provider = $method['provider']; require ROOT . '/app/Views/partials/wallet_logo.php' ?><div><strong><?= e(PayoutProvider::name($method['provider'])) ?></strong><span><?= e($method['account_name']) ?> · <?= e(PayoutMethod::masked($method)) ?></span></div></div>
    <?php endif ?>
    <h2 class="sub">Penarikan</h2>
    <?php if (!$withdrawals): ?><p class="hint">Belum pernah menarik saldo.</p><?php endif ?>
    <ul class="list"><?php foreach ($withdrawals as $w): ?><li><div><strong class="font-medium"><?= e(rupiah((int) $w['amount'])) ?></strong><p class="hint"><?= e($date($w['created_at'])) ?> · <?= e(PayoutProvider::name($w['provider'])) ?><?= $w['reason'] ? ' · ' . e($w['reason']) : '' ?></p></div><span class="tag<?= ['paid' => ' good', 'rejected' => ' fail'][$w['status']] ?? ' wait' ?>"><?= ['pending' => 'Diproses', 'paid' => 'Dibayar', 'rejected' => 'Ditolak'][$w['status']] ?></span></li><?php endforeach ?></ul>
  </section>
</div>
<section class="card gap">
  <h2>Mutasi saldo</h2>
  <?php if (!$entries): ?><p class="hint">Belum ada mutasi.</p><?php endif ?>
  <ul class="list"><?php foreach ($entries as $x): $in = $x['amount'] > 0; ?><li><div class="entry"><span class="bubble <?= $in ? 'in' : 'out' ?>"><?= icon($in ? 'in' : 'up') ?></span><div><strong class="font-medium"><?= e(Ledger::TYPES[$x['type']] ?? $x['type']) ?></strong><p class="hint"><?= e($date($x['created_at'])) ?><?= $x['title'] ? ' · ' . e($x['title']) : '' ?><?= $x['note'] ? ' · ' . e($x['note']) : '' ?></p></div></div><strong class="num <?= $in ? 'ok' : '' ?>"><?= $in ? '+' : '-' ?><?= e(rupiah(abs((int) $x['amount']))) ?></strong></li><?php endforeach ?></ul>
</section>

<?php elseif ($tab === 'keamanan'): ?>
<div class="split">
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile blue"><?= icon('lock') ?></span><div><h2>Sesi aktif</h2><p><?= count($sessions) ?> perangkat masih masuk</p></div></div>
      <?php if ($sessions): ?><form class="bare" method="post" action="<?= $action ?>" data-confirm="Keluarkan user dari semua perangkat?"><?= $hidden('keluarkan') ?><button class="btn outline small" type="submit">Keluarkan semua</button></form><?php endif ?></div>
    <?php if (!$sessions): ?><p class="hint p-5">Tidak ada sesi aktif.</p><?php endif ?>
    <ul class="session-list"><?php foreach ($sessions as $s): $d = LoginSession::device($s['user_agent']); ?>
      <li><span class="session-ico"><?= icon($d['mobile'] ? 'phone' : 'monitor') ?></span><div class="txt"><strong><?= e($d['browser'] . ' di ' . $d['os']) ?></strong><span>Masuk <?= e($date($s['login_at'])) ?> · aktif <?= e($ago($s['last_seen_at'])) ?></span><span>Berakhir <?= e(date('d/m/Y H:i', (int) $s['expires_at'])) ?> bila tidak dipakai</span></div></li>
    <?php endforeach ?></ul>
  </section>
  <section class="card flush">
    <div class="card-head"><div class="head"><span class="tile violet"><?= icon('monitor') ?></span><div><h2>Perangkat</h2><p>Pernah dipakai untuk masuk</p></div></div></div>
    <?php if (!$devices): ?><p class="hint p-5">Belum ada data perangkat.</p><?php endif ?>
    <ul class="session-list"><?php foreach ($devices as $d): ?>
      <li><span class="session-ico"><?= icon('monitor') ?></span><div class="txt"><strong>Perangkat #<?= (int) $d['id'] ?><?php if ($d['shared']): ?> <span class="tag fail">Dipakai <?= (int) $d['shared'] ?> user lain</span><?php endif ?></strong><span>Pertama terlihat <?= e($date($d['first_seen_at'], 'd/m/Y')) ?> · masuk terakhir <?= e($ago($d['last_login_at'])) ?></span></div></li>
    <?php endforeach ?></ul>
  </section>
</div>

<?php elseif ($tab === 'catatan'): ?>
<div class="split">
  <form class="card" method="post" action="<?= $action ?>" data-once="Menyimpan...">
    <?= $hidden('catatan') ?>
    <h2>Tambah catatan</h2>
    <p class="hint">Hanya terlihat oleh admin. Cocok untuk riwayat komunikasi, peringatan, atau hasil pemeriksaan.</p>
    <div class="field"><label for="catatan">Catatan</label><textarea id="catatan" name="catatan" rows="4" minlength="2" maxlength="1000" required></textarea></div>
    <button class="btn primary" type="submit">Simpan catatan</button>
  </form>
  <section class="card">
    <h2>Catatan admin</h2>
    <?php if (!$notes): ?><p class="hint">Belum ada catatan.</p><?php endif ?>
    <ul class="note-list"><?php foreach ($notes as $n): ?>
      <li><p><?= nl2br(e($n['body'])) ?></p><div class="row"><span class="hint"><?= e($n['admin_name'] ?? 'Admin dihapus') ?> · <?= e($date($n['created_at'])) ?></span>
        <form class="bare" method="post" action="<?= $action ?>" data-confirm="Hapus catatan ini?"><?= $hidden('hapus-catatan') ?><input type="hidden" name="catatan_id" value="<?= (int) $n['id'] ?>"><button class="icon-btn" type="submit" aria-label="Hapus catatan"><?= icon('trash') ?></button></form></div></li>
    <?php endforeach ?></ul>
  </section>
</div>

<?php elseif ($tab === 'riwayat'): ?>
<section class="card flush">
  <?php if (!$history): ?><p class="hint p-5">Belum ada catatan riwayat.</p><?php endif ?>
  <ul class="history-list"><?php foreach ($history as $h): $meta = json_decode((string) $h['meta_json'], true) ?: []; ?>
    <li><span class="dot<?= $h['actor_role'] === 'admin' ? ' admin' : '' ?>"></span><div><strong><?= e(UserDossier::ACTIONS[$h['action']] ?? $h['action']) ?></strong><span class="hint"><?= e($h['actor_name'] ?? 'Sistem') ?><?= $h['actor_role'] === 'admin' ? ' (admin)' : '' ?> · <?= e($date($h['created_at'])) ?><?= !empty($meta['reason']) ? ' · ' . e((string) $meta['reason']) : '' ?></span></div></li>
  <?php endforeach ?></ul>
</section>
<?php endif ?>
