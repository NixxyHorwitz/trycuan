<?php
// Sesi di database, halaman Sesi login admin, dan tingkat keamanan password: php tests/session_test.php [base_url]
declare(strict_types=1);

use App\Core\Database;
use App\Core\RateLimiter;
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
$clear = static function () use ($run): void {
    foreach (['127.0.0.1', '::1'] as $ip) {
        RateLimiter::clear("register:$ip");
        RateLimiter::clear("login-ip:$ip");
        foreach (['a', 'b', 'f', 'n'] as $k) RateLimiter::clear("login:$ip:ses-$k-$run@example.test");
    }
};
$clear();
$password = 'Sesi-Uji-' . bin2hex(random_bytes(4)) . 'X9';
$ids = [];
foreach (['a', 'b', 'f'] as $k) $ids[$k] = User::create("Sesi $k", "ses-$k-$run@example.test", $password);
$db->exec("UPDATE users SET role = 'admin' WHERE id IN ({$ids['a']}, {$ids['b']})");
$rows = static fn (int $id): array => $db->query("SELECT * FROM sessions WHERE user_id = $id AND expires_at > " . time())->fetchAll();

try {
    // Sesi tersimpan di database
    $f = new Client($base);
    $f->post('/masuk', ['email' => "ses-f-$run@example.test", 'password' => $password, 'remember' => '1'], '/masuk');
    $own = $rows($ids['f']);
    $check('Login freelancer tercatat di tabel sessions', count($own) === 1 && $own[0]['area'] === 'freelancer' && $own[0]['ip'] === '');
    $check('Tetap masuk memakai umur dari pengaturan', abs((int) $own[0]['expires_at'] - time() - 30 * 86400) < 120);
    $check('ID sesi disimpan sebagai hash', !in_array($f->cookie('trycuan_session'), array_column($own, 'id'), true) && $own[0]['id'] === hash('sha256', (string) $f->cookie('trycuan_session')));
    $check('Freelancer tetap masuk', $f->get('/dashboard')->status === 200);
    $db->exec("UPDATE sessions SET expires_at = " . (time() - 1) . " WHERE user_id = {$ids['f']}");
    $check('Sesi kedaluwarsa keluar', $f->get('/dashboard')->status === 303);

    // Admin
    $a1 = new Client($base);
    $a1->post('/admin/masuk', ['email' => "ses-a-$run@example.test", 'password' => $password], '/admin/masuk');
    $a2 = new Client($base);
    $a2->post('/admin/masuk', ['email' => "ses-a-$run@example.test", 'password' => $password], '/admin/masuk');
    $b = new Client($base);
    $b->post('/admin/masuk', ['email' => "ses-b-$run@example.test", 'password' => $password], '/admin/masuk');
    $mine = $rows($ids['a']);
    $check('Dua sesi admin tercatat dengan IP', count($mine) === 2 && $mine[0]['ip'] !== '' && $mine[0]['area'] === 'admin');
    $check('Cookie admin bertahan setelah browser ditutup', abs($a1->cookieExpires('trycuan_admin') - time() - 12 * 3600) < 120);
    $f3 = new Client($base);
    $f3->post('/masuk', ['email' => "ses-f-$run@example.test", 'password' => $password], '/masuk');
    $check('Tanpa Tetap masuk memakai cookie sesi browser', $f3->get('/dashboard')->status === 200 && $f3->cookieExpires('trycuan_session') === 0);
    $page = $a1->get('/admin/sesi');
    $check('Halaman sesi menampilkan sesi sendiri dan admin lain', $page->status === 200 && str_contains($page->body, 'Sesi ini') && str_contains($page->body, "ses-b-$run@example.test"));
    $other = $db->query("SELECT id FROM sessions WHERE user_id = {$ids['a']} AND id <> '" . hash('sha256', (string) $a1->cookie('trycuan_admin')) . "'")->fetchColumn();
    $check('Akhiri sesi lain', $a1->post('/admin/sesi', ['tindakan' => 'akhiri', 'sesi' => $other], '/admin/sesi')->status === 303 && $a2->get('/admin')->status === 303 && $a1->get('/admin')->status === 200);
    $check('Sesi tidak dikenal 404', $a1->post('/admin/sesi', ['tindakan' => 'akhiri', 'sesi' => str_repeat('a', 64)], '/admin/sesi')->status === 404);
    $fs = $db->query("SELECT id FROM sessions WHERE area = 'freelancer' LIMIT 1")->fetchColumn();
    if ($fs) $check('Sesi freelancer tidak bisa diakhiri dari sini', $a1->post('/admin/sesi', ['tindakan' => 'akhiri', 'sesi' => $fs], '/admin/sesi')->status === 404);
    $bs = $db->query("SELECT id FROM sessions WHERE user_id = {$ids['b']}")->fetchColumn();
    $check('Akhiri sesi admin lain', $a1->post('/admin/sesi', ['tindakan' => 'akhiri', 'sesi' => $bs], '/admin/sesi')->status === 303 && $b->get('/admin')->status === 303);
    $check('Akhiri sesi sendiri sama dengan keluar', $a1->post('/admin/sesi', ['tindakan' => 'akhiri', 'sesi' => hash('sha256', (string) $a1->cookie('trycuan_admin'))], '/admin/sesi')->status === 303 && $a1->get('/admin')->status === 303);
    $f2 = new Client($base);
    $f2->post('/masuk', ['email' => "ses-f-$run@example.test", 'password' => $password], '/masuk');
    $check('Freelancer tidak bisa membuka sesi admin', $f2->get('/admin/sesi')->status === 303);
    $before = count($rows($ids['f']));
    App\Core\Session::endUser($ids['f']);
    $check('Semua sesi user bisa diakhiri sekaligus', $before >= 1 && count($rows($ids['f'])) === 0 && $f2->get('/dashboard')->status === 303);

    // Tingkat keamanan password
    $form = static fn (string $pw): array => ['name' => 'Sesi N', 'email' => "ses-n-$run@example.test", 'password' => $pw, 'password_again' => $pw, 'terms' => '1'];
    $n = new Client($base);
    test_settings(['password_level' => 'ketat', 'password_min' => '10']);
    $check('Ketat menolak password satu jenis', $n->post('/daftar', $form('kucingterbang'), '/daftar')->status === 422);
    $check('Form daftar memuat aturan ketat', str_contains($n->get('/daftar')->body, 'data-rules="length,mix,pattern,personal,common"'));
    test_settings(['password_level' => 'longgar', 'password_min' => '8']);
    $check('Form daftar memuat aturan longgar', str_contains($n->get('/daftar')->body, 'data-rules="length"') && str_contains($n->body, 'data-min="8"') && !str_contains($n->body, 'data-rule="mix"'));
    $check('Longgar menolak yang terlalu pendek', $n->post('/daftar', $form('kucing7'), '/daftar')->status === 422);
    $clear();
    $check('Longgar menerima password panjang biasa', $n->post('/daftar', $form('kucingterbang'), '/daftar')->status === 303 && User::findByEmail("ses-n-$run@example.test") !== null);
    test_settings(['password_level' => 'sedang']);
    $check('Sedang menolak password umum', App\Core\PasswordPolicy::error('password123') !== null && App\Core\PasswordPolicy::error('kucingterbang') === null && App\Core\PasswordPolicy::error('abcdefghxy') !== null);
    test_settings(['password_level' => 'ketat', 'password_min' => '10']);
} finally {
    $all = implode(',', array_map('intval', array_merge(array_values($ids), [(int) (User::findByEmail("ses-n-$run@example.test")['id'] ?? 0)])));
    $db->exec("DELETE FROM sessions WHERE user_id IN ($all)");
    $db->exec("DELETE FROM user_devices WHERE user_id IN ($all)");
    $db->exec("DELETE FROM users WHERE id IN ($all)");
    $clear();
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
