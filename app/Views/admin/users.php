<?php
use App\Models\User;
$link = static function (array $set) use ($query, $status, $sort, $filter): string {
    $params = array_filter($set + ['cari' => $query, 'status' => $status, 'urut' => $sort, 'f' => $filter], static fn ($v): bool => $v !== '' && $v !== 1);
    return $params ? '?' . http_build_query($params) : '';
};
$ago = static function (?string $at): string {
    if (!$at) return 'Belum pernah';
    $s = max(0, time() - strtotime($at));
    return $s < 3600 ? 'Baru saja' : ($s < 86400 ? intdiv($s, 3600) . ' jam lalu' : ($s < 86400 * 30 ? intdiv($s, 86400) . ' hari lalu' : date('d/m/Y', strtotime($at))));
};
?>
<div class="page-head row"><div><h1>Freelancer</h1><p><?= angka($total) ?> dari <?= angka((int) $counts['total']) ?> user</p></div><a class="btn outline" href="/admin/user/ekspor<?= e($link([])) ?>" data-turbo="false"><?= icon('download') ?>Ekspor CSV</a></div>
<?php if (!empty($errors['form'])): ?><div class="notice bad" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif ?>
<dl class="user-kpis">
  <div><dt>Aktif</dt><dd><?= angka((int) $counts['active']) ?></dd></div>
  <div><dt>Diblokir</dt><dd><?= angka((int) $counts['blocked']) ?></dd></div>
  <div><dt>Belum verifikasi</dt><dd><a href="/admin/user?f=tanpa-threads"><?= angka(User::search('', '', '', 1, 1, 'tanpa-threads')[1]) ?></a></dd></div>
  <div><dt>Penarikan diproses</dt><dd><a href="/admin/user?f=penarikan"><?= angka(User::search('', '', '', 1, 1, 'penarikan')[1]) ?></a></dd></div>
</dl>
<form class="bare toolbar" method="get" action="/admin/user" role="search">
  <div class="search"><?= icon('search') ?><input name="cari" type="search" value="<?= e($query) ?>" placeholder="Nama, email, atau username" maxlength="80" aria-label="Cari freelancer"></div>
  <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif ?>
  <select name="f" data-submit aria-label="Saring" class="min-h-11! w-auto!"><option value="">Semua kondisi</option><?php foreach (User::FILTERS as $key => [$label]): ?><option value="<?= e($key) ?>"<?= $filter === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
  <select name="urut" data-submit aria-label="Urutkan" class="min-h-11! w-auto!"><?php foreach (['' => 'Terbaru daftar', 'masuk' => 'Terakhir masuk', 'lama' => 'Terlama daftar', 'saldo' => 'Saldo terbesar', 'views' => 'Views terbanyak'] as $key => $label): ?><option value="<?= $key ?>"<?= $sort === $key ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select>
  <button class="btn outline" type="submit">Cari</button>
  <?php if ($query !== '' || $filter !== '' || $sort !== ''): ?><a class="more" href="/admin/user<?= $status !== '' ? '?status=' . e($status) : '' ?>">Hapus saringan</a><?php endif ?>
</form>
<div class="chips"><?php foreach (['' => ['Semua', 'total'], 'active' => ['Aktif', 'active'], 'blocked' => ['Diblokir', 'blocked']] as $key => [$label, $count]): ?><a class="chip" href="/admin/user<?= e($link(['status' => $key])) ?>"<?= $status === $key ? ' aria-current="true"' : '' ?>><?= $label ?> <b><?= (int) $counts[$count] ?></b></a><?php endforeach ?></div>
<?php if (!$users): ?><section class="empty"><?= icon('users') ?><p>Tidak ada user yang cocok.</p></section><?php else: ?>
<label class="check items-center mb-2"><input type="checkbox" data-pick-all>Pilih semua di halaman ini</label>
<section class="card py-0!">
  <div class="table-wrap"><table class="fold user-table"><thead><tr><th>Freelancer</th><th>Threads</th><th class="right">Views</th><th class="right">Saldo</th><th>Campaign</th><th>Masuk terakhir</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($users as $u): $uid = (int) $u['id']; ?><tr>
      <td><span class="entry"><input type="checkbox" data-pick name="ids[]" value="<?= $uid ?>" form="bulk" aria-label="Pilih <?= e($u['name']) ?>"><a class="entry" href="/admin/user/<?= $uid ?>"><?= avatar_of($uid, $u['name']) ?><span class="min-w-0"><strong class="block truncate font-medium hover:text-accent"><?= e($u['name']) ?></strong><span class="hint block truncate"><?= e($u['email']) ?></span></span></a></span></td>
      <td data-label="Threads"><?= $u['username'] ? '@' . e($u['username']) : '<span class="hint">Belum ada</span>' ?></td>
      <td class="right" data-label="Views"><?= angka($u['views']) ?></td>
      <td class="right" data-label="Saldo"><?= e(rupiah((int) $u['balance'])) ?></td>
      <td data-label="Campaign"><?= (int) $u['campaigns'] ?></td>
      <td data-label="Masuk terakhir"><?= e($ago($u['last_login_at'])) ?></td>
      <td data-label="Status"><span class="tag<?= $u['status'] === 'blocked' ? ' fail' : ' good' ?>"><?= $u['status'] === 'blocked' ? 'Diblokir' : 'Aktif' ?></span></td>
    </tr><?php endforeach ?>
  </tbody></table></div>
</section>
<form class="bare bulk" id="bulk" method="post" action="/admin/user?kembali=<?= e(rawurlencode($link(['halaman' => $page]))) ?>">
  <?= csrf_field() ?>
  <strong data-picked>0 dipilih</strong>
  <input name="alasan" type="text" minlength="3" maxlength="300" autocomplete="off" placeholder="Alasan (wajib)" aria-label="Alasan" required>
  <button class="btn outline" name="tindakan" value="buka" data-confirm="Buka blokir semua user yang dipilih?">Buka blokir</button>
  <button class="btn danger" name="tindakan" value="blokir" data-confirm="Blokir semua user yang dipilih? Sesi mereka langsung berakhir dan link bio mati.">Blokir</button>
</form>
<?php endif ?>
<?php if ($pages > 1): ?><nav class="pager" aria-label="Halaman">
  <?php if ($page > 1): ?><a class="btn outline" href="/admin/user<?= e($link(['halaman' => $page - 1])) ?>">Sebelumnya</a><?php else: ?><span></span><?php endif ?>
  <span class="hint"><?= $page ?> dari <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn outline" href="/admin/user<?= e($link(['halaman' => $page + 1])) ?>">Berikutnya</a><?php else: ?><span></span><?php endif ?>
</nav><?php endif ?>
