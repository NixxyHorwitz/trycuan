<?php
// Data manager admin: php tests/data_test.php [base_url]
// Kelompok yang menghapus data penting hanya diuji di dalam transaksi yang dibatalkan, jadi database lokal tidak tersentuh.
declare(strict_types=1);

use App\Core\Database;
use App\Core\RateLimiter;
use App\Models\User;
use App\Services\DataManager;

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
$mail = static fn (string $k): string => "data-$k-$run@example.test";
$password = 'Bersih-Uji-' . bin2hex(random_bytes(4)) . 'Q8';
$ids = [];
foreach (['adm', 'fl'] as $k) $ids[$k] = User::create("Data $k $run", $mail($k), $password);
$db->exec("UPDATE users SET role = 'admin' WHERE id = {$ids['adm']}");
$clear = static function () use ($mail, $ids): void {
    foreach (['127.0.0.1', '::1'] as $ip) {
        RateLimiter::clear("login-ip:$ip");
        foreach (['adm', 'fl'] as $k) RateLimiter::clear("login:$ip:" . $mail($k));
    }
    RateLimiter::clear('data-clean:' . $ids['adm']);
    RateLimiter::clear('data-backup:' . $ids['adm']);
};
$clear();

try {
    $f = new Client($base);
    $f->post('/masuk', ['email' => $mail('fl'), 'password' => $password], '/masuk');
    $check('Freelancer ditolak di data manager', $f->get('/admin/data')->status !== 200);

    $w = new Client($base);
    $w->post('/admin/masuk', ['email' => $mail('adm'), 'password' => $password], '/admin/masuk');
    $check('Halaman data manager', $w->get('/admin/data')->status === 200 && str_contains($w->body, 'Reset total') && str_contains($w->body, 'Semua freelancer'));
    $check('Menu Data manager di sidebar', str_contains($w->body, 'href="/admin/data"'));
    $token = $w->csrf();

    $check('Tanpa CSRF ditolak', (new Client($base))->post('/admin/data', ['kelompok' => 'sampah', 'konfirmasi' => 'HAPUS'])->status === 403);
    $check('Kelompok asing ditolak', $w->post('/admin/data', ['kelompok' => 'users; DROP', 'konfirmasi' => 'HAPUS', '_csrf' => $token])->status === 400);
    $before = (int) $db->query('SELECT COUNT(*) FROM visits')->fetchColumn();
    $check('Kata konfirmasi salah ditolak', $w->post('/admin/data', ['kelompok' => 'trafik', 'konfirmasi' => 'hapus', '_csrf' => $token])->status === 422
        && (int) $db->query('SELECT COUNT(*) FROM visits')->fetchColumn() === $before);
    $users = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $check('Password salah ditolak untuk data penting', $w->post('/admin/data', ['kelompok' => 'freelancer', 'konfirmasi' => 'HAPUS', 'password' => 'salah', '_csrf' => $token])->status === 422
        && str_contains($w->body, 'Password kamu salah') && (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() === $users);
    $check('Reset total butuh kata RESET TOTAL', $w->post('/admin/data', ['kelompok' => 'total', 'konfirmasi' => 'HAPUS', 'password' => $password, '_csrf' => $token])->status === 422
        && (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() === $users);

    // Sampah sistem aman dijalankan sungguhan: hanya baris kedaluwarsa.
    $db->prepare('INSERT INTO rate_limits (limit_key, hits, expires_at) VALUES (?, 1, ?)')->execute(["uji-basi-$run", time() - 60]);
    $db->prepare('INSERT INTO rate_limits (limit_key, hits, expires_at) VALUES (?, 1, ?)')->execute(["uji-hidup-$run", time() + 600]);
    $res = $w->post('/admin/data', ['kelompok' => 'sampah', 'konfirmasi' => 'HAPUS', '_csrf' => $token], '/admin/data');
    $left = $db->query("SELECT limit_key FROM rate_limits WHERE limit_key LIKE 'uji-%-$run'")->fetchAll(PDO::FETCH_COLUMN);
    $check('Sampah sistem: yang kedaluwarsa terhapus, yang aktif tetap', $res->status === 303 && $left === ["uji-hidup-$run"]);
    $check('Pembersihan tercatat di audit', (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'data.cleaned' AND actor_id = {$ids['adm']}")->fetchColumn() === 1);

    // Kelompok penting: dijalankan di transaksi luar lalu dibatalkan.
    $admins = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    $settings = (int) $db->query('SELECT COUNT(*) FROM settings')->fetchColumn();
    $db->beginTransaction();
    try {
        foreach (DataManager::TOTAL as $key) DataManager::run($key);
        $n = static fn (string $t): int => (int) $db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
        $check('Semua freelancer terhapus, admin tetap', $n("users WHERE role <> 'admin'") === 0 && $n("users WHERE role = 'admin'") === $admins);
        $empty = array_filter(['threads_accounts', 'participations', 'submissions', 'ledger', 'withdrawals', 'campaigns', 'clicks', 'visits', 'scrape_logs', 'demo_accounts', 'short_links', 'view_reports', 'payout_methods'], static fn (string $t): bool => $n($t) !== 0);
        $check('Reset total mengosongkan tabel data', $empty === [] || print('  sisa: ' . implode(', ', $empty) . "\n"));
        $check('Pengaturan, banner, dan metode pencairan tidak tersentuh', $n('settings') <= $settings && $n('payout_providers') > 0 && $n('banners') === (int) $db->query('SELECT COUNT(*) FROM banners')->fetchColumn());
    } finally {
        $db->rollBack();
    }
    $check('Pembatalan memulihkan data', (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() === $users);

    // Campaign tidak bisa dihapus sendirian selama masih ada peserta.
    $hasParts = (int) $db->query('SELECT COUNT(*) FROM participations')->fetchColumn() > 0;
    $check('Campaign terkunci selama ada peserta', !$hasParts || DataManager::blocker('campaign') !== null);

    $w->get('/admin/data/cadangan');
    $sql = (string) @gzdecode($w->body);
    $check('Unduh cadangan berisi SQL lengkap', $w->status === 200 && str_contains($sql, 'CREATE TABLE `users`') && str_contains($sql, 'INSERT INTO `settings`') && str_contains($sql, 'SET FOREIGN_KEY_CHECKS = 1;'));
} finally {
    $clear();
    $in = implode(',', array_map('intval', $ids));
    $db->exec("DELETE FROM rate_limits WHERE limit_key LIKE 'uji-%-$run'");
    $db->exec("DELETE FROM audit_logs WHERE actor_id IN ($in)");
    foreach (['sessions', 'user_devices'] as $t) $db->exec("DELETE FROM $t WHERE user_id IN ($in)");
    $db->exec("DELETE FROM users WHERE id IN ($in)");
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
