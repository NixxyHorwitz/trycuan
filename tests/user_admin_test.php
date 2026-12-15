<?php
// Manajemen freelancer di panel admin: php tests/user_admin_test.php [base_url]
declare(strict_types=1);

use App\Core\Database;
use App\Core\RateLimiter;
use App\Models\Ledger;
use App\Models\User;

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/Client.php';

$base = local_base($argv[1] ?? 'http://trycuan.test');
$failed = 0;
$check = static function (string $label, bool $ok) use (&$failed): void {
    echo ($ok ? 'LULUS ' : 'GAGAL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
};
$run = bin2hex(random_bytes(5));
$db = Database::pdo();
$mail = static fn (string $k): string => "ua-$k-$run@example.test";
$clear = static function () use ($mail): void {
    foreach (['127.0.0.1', '::1'] as $ip) {
        RateLimiter::clear("login-ip:$ip");
        foreach (['adm', 'a', 'b', 'c'] as $k) RateLimiter::clear("login:$ip:" . $mail($k));
    }
};
$clear();
$password = 'Kelola-Uji-' . bin2hex(random_bytes(4)) . 'Z7';
$ids = [];
foreach (['adm', 'a', 'b', 'c'] as $k) $ids[$k] = User::create("Kelola $k $run", $mail($k), $password);
$db->exec("UPDATE users SET role = 'admin' WHERE id = {$ids['adm']}");
$a = $ids['a'];

try {
    $w = new Client($base);
    $w->post('/admin/masuk', ['email' => $mail('adm'), 'password' => $password], '/admin/masuk');
    $u = new Client($base);
    $u->post('/masuk', ['email' => $mail('a'), 'password' => $password, 'remember' => '1'], '/masuk');

    // Daftar
    $check('Daftar dengan filter dan urutan', $w->get('/admin/user?f=tanpa-threads&urut=masuk&cari=' . urlencode("Kelola a $run"))->status === 200 && str_contains($w->body, $mail('a')) && str_contains($w->body, 'data-pick'));
    $check('Filter asing diabaikan', $w->get('/admin/user?f=1%3Ddrop&urut=x')->status === 200);
    $check('Ekspor CSV ikut filter', $w->get('/admin/user/ekspor?f=tanpa-threads&cari=' . urlencode("Kelola b $run"))->status === 200 && str_contains($w->body, $mail('b')) && !str_contains($w->body, $mail('a')));
    foreach (array_keys(App\Services\UserDossier::TABS) as $tab) $check("Tab $tab", $w->get("/admin/user/$a?tab=$tab")->status === 200);
    $check('Tab asing jatuh ke ringkasan', $w->get("/admin/user/$a?tab=<x>")->status === 200 && str_contains($w->body, 'Data diri'));

    // Profil
    $profil = static fn (array $d): array => $d + ['tindakan' => 'profil', 'tab' => 'ringkasan'];
    $check('Email dipakai akun lain ditolak', $w->post("/admin/user/$a", $profil(['name' => 'Nama Baru', 'email' => $mail('b')]), "/admin/user/$a")->status === 422 && User::find($a)['email'] === $mail('a'));
    $check('Email rusak ditolak', $w->post("/admin/user/$a", $profil(['name' => 'Nama Baru', 'email' => 'bukan-email']), "/admin/user/$a")->status === 422);
    $check('Profil diperbarui dan tercatat', $w->post("/admin/user/$a", $profil(['name' => "Nama Baru $run", 'email' => $mail('a')]), "/admin/user/$a")->status === 303 && User::find($a)['name'] === "Nama Baru $run"
        && (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.updated' AND target = 'user:$a'")->fetchColumn() === 1);

    // Saldo
    $adjust = static fn (array $d): array => $d + ['tindakan' => 'saldo', 'tab' => 'keuangan', 'arah' => 'tambah', 'token' => bin2hex(random_bytes(16))];
    $check('Penyesuaian tanpa alasan ditolak', $w->post("/admin/user/$a", $adjust(['nominal' => '25.000', 'catatan_saldo' => 'ok']), "/admin/user/$a?tab=keuangan")->status === 422 && Ledger::balance($a) === 0);
    $check('Mengurangi sampai minus ditolak', $w->post("/admin/user/$a", $adjust(['nominal' => '5.000', 'arah' => 'kurang', 'catatan_saldo' => 'Koreksi uji coba']), "/admin/user/$a?tab=keuangan")->status === 422 && Ledger::balance($a) === 0);
    $check('Nol ditolak', $w->post("/admin/user/$a", $adjust(['nominal' => '0', 'catatan_saldo' => 'Bonus uji coba']), "/admin/user/$a?tab=keuangan")->status === 422);
    $check('Di atas batas ditolak', $w->post("/admin/user/$a", $adjust(['nominal' => '20.000.000', 'catatan_saldo' => 'Bonus uji coba']), "/admin/user/$a?tab=keuangan")->status === 422);
    $token = bin2hex(random_bytes(16));
    $first = $w->post("/admin/user/$a", $adjust(['nominal' => 'Rp25.000', 'catatan_saldo' => 'Bonus campaign uji', 'token' => $token]), "/admin/user/$a?tab=keuangan")->status;
    $again = $w->post("/admin/user/$a", $adjust(['nominal' => 'Rp25.000', 'catatan_saldo' => 'Bonus campaign uji', 'token' => $token]), "/admin/user/$a?tab=keuangan")->status;
    $check('Saldo ditambah sekali walau terkirim dua kali', $first === 303 && $again === 303 && Ledger::balance($a) === 25000);
    $check('Mengurangi saldo', $w->post("/admin/user/$a", $adjust(['nominal' => '5000', 'arah' => 'kurang', 'catatan_saldo' => 'Koreksi kelebihan bonus']), "/admin/user/$a?tab=keuangan")->status === 303 && Ledger::balance($a) === 20000);
    $check('User melihat penyesuaian beserta alasannya', str_contains($u->get('/riwayat?tab=mutasi')->body, 'Penyesuaian admin') && str_contains($u->body, 'Bonus campaign uji'));
    $check('Penyesuaian tercatat di audit', (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.balance_adjusted' AND target = 'user:$a'")->fetchColumn() === 2);

    // Catatan
    $check('Catatan kosong ditolak', $w->post("/admin/user/$a", ['tindakan' => 'catatan', 'tab' => 'catatan', 'catatan' => ' '], "/admin/user/$a?tab=catatan")->status === 422);
    $check('Catatan disimpan dan di-escape', $w->post("/admin/user/$a", ['tindakan' => 'catatan', 'tab' => 'catatan', 'catatan' => 'Sudah dihubungi <b>WA</b>'], "/admin/user/$a?tab=catatan")->status === 303
        && str_contains($w->get("/admin/user/$a?tab=catatan")->body, 'Sudah dihubungi &lt;b&gt;WA&lt;/b&gt;'));
    $note = (int) $db->query("SELECT id FROM user_notes WHERE user_id = $a")->fetchColumn();
    $check('Catatan user lain tidak bisa dihapus lewat user ini', $w->post("/admin/user/{$ids['b']}", ['tindakan' => 'hapus-catatan', 'tab' => 'catatan', 'catatan_id' => (string) $note], "/admin/user/{$ids['b']}?tab=catatan")->status === 422);
    $check('Catatan dihapus', $w->post("/admin/user/$a", ['tindakan' => 'hapus-catatan', 'tab' => 'catatan', 'catatan_id' => (string) $note], "/admin/user/$a?tab=catatan")->status === 303 && !$db->query("SELECT 1 FROM user_notes WHERE id = $note")->fetchColumn());
    $check('Freelancer tidak melihat catatan admin', !str_contains($u->get('/profil')->body, 'Sudah dihubungi'));

    // Sesi dan reset
    $check('Sesi aktif tampil', str_contains($w->get("/admin/user/$a?tab=keamanan")->body, 'perangkat masih masuk'));
    $check('Keluarkan dari semua perangkat', $w->post("/admin/user/$a", ['tindakan' => 'keluarkan', 'tab' => 'keamanan'], "/admin/user/$a?tab=keamanan")->status === 303 && $u->get('/dashboard')->status === 303
        && !$db->query("SELECT 1 FROM sessions WHERE user_id = $a")->fetchColumn());
    $check('Link reset dikirim', $w->post("/admin/user/$a", ['tindakan' => 'reset', 'tab' => 'ringkasan'], "/admin/user/$a")->status === 303
        && $db->query("SELECT 1 FROM password_resets WHERE user_id = $a")->fetchColumn() !== false);

    // Massal
    $bulk = static fn (array $d): array => $d + ['ids' => [(string) $ids['b'], (string) $ids['c'], (string) $ids['adm'], 'x']];
    $check('Massal tanpa alasan ditolak', $w->post('/admin/user', $bulk(['tindakan' => 'blokir', 'alasan' => '']), '/admin/user')->status === 422 && User::find($ids['b'])['status'] === 'active');
    $check('Blokir massal melewati admin', $w->post('/admin/user', $bulk(['tindakan' => 'blokir', 'alasan' => 'uji massal']), '/admin/user')->status === 303
        && User::find($ids['b'])['status'] === 'blocked' && User::find($ids['c'])['status'] === 'blocked' && User::find($ids['adm'])['status'] === 'active');
    $check('Buka blokir massal', $w->post('/admin/user', $bulk(['tindakan' => 'buka', 'alasan' => 'uji massal']), '/admin/user')->status === 303 && User::find($ids['b'])['status'] === 'active');
    $check('Reset ditolak untuk user diblokir', (function () use ($w, $ids): bool {
        $w->post('/admin/user', ['tindakan' => 'blokir', 'alasan' => 'uji', 'ids' => [(string) $ids['c']]], '/admin/user');
        return $w->post("/admin/user/{$ids['c']}", ['tindakan' => 'reset', 'tab' => 'ringkasan'], "/admin/user/{$ids['c']}")->status === 422;
    })());

    // Akses
    $f = new Client($base);
    $f->post('/masuk', ['email' => $mail('b'), 'password' => $password], '/masuk');
    $check('Freelancer ditolak', $f->get("/admin/user/$a")->status === 303 && $f->post('/admin/user', ['tindakan' => 'blokir', 'alasan' => 'abc', 'ids' => [(string) $a]], '/profil')->status === 403);
    $check('Tanpa CSRF ditolak', $w->post("/admin/user/$a", ['tindakan' => 'keluarkan'])->status === 403);
    $check('Riwayat memuat tindakan admin', str_contains($w->get("/admin/user/$a?tab=riwayat")->body, 'Saldo disesuaikan admin') && str_contains($w->body, 'Dikeluarkan dari semua perangkat'));
} finally {
    $in = implode(',', array_map('intval', $ids));
    $db->exec("DELETE FROM ledger WHERE user_id IN ($in)");
    foreach (['sessions', 'user_devices', 'password_resets', 'user_notes'] as $t) $db->exec("DELETE FROM $t WHERE user_id IN ($in)");
    $db->exec("DELETE FROM audit_logs WHERE actor_id IN ($in) OR target IN ('user:" . implode("','user:", array_values($ids)) . "')");
    $db->exec("DELETE FROM users WHERE id IN ($in)");
    $clear();
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
