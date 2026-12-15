<?php
// Tes Threads demo dari sisi tester: php tests/demo_test.php [base_url]
// Data sementara dihapus dan pengaturan dikembalikan di akhir.
declare(strict_types=1);

use App\Core\Database;
use App\Core\RateLimiter;
use App\Models\Campaign;
use App\Models\Participation;
use App\Models\Submission;
use App\Models\ThreadsAccount;
use App\Models\User;
use App\Services\DemoThreads;
use App\Services\Threads\DemoSource;
use App\Services\Threads\Outcome;
use App\Services\Threads\ThreadsException;

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/Client.php';

$base = local_base($argv[1] ?? 'http://trycuan.test');
$failed = 0;
$check = static function (string $label, bool $ok) use (&$failed): void {
    echo ($ok ? 'LULUS ' : 'GAGAL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
};
$db = Database::pdo();
$run = bin2hex(random_bytes(4));
$password = 'Rahasia-' . $run;
$ids = ['t' => User::create("Tester $run", "demo-t-$run@example.test", $password), 'c' => User::create("Admin $run", "demo-c-$run@example.test", $password)];
$db->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$ids['c']]);
$campaign = Campaign::create(['title' => "Demo $run", 'brief' => 'x', 'destination_url' => 'https://example.com/', 'rules_json' => '{"required":["#trycuan"],"banned":[],"min_length":10}', 'rate_per_1k' => 10000,
    'cap_per_account' => 500000, 'target_countries' => 'ID', 'budget' => 10000000, 'starts_at' => date('Y-m-d H:i:s', time() - 3600), 'ends_at' => date('Y-m-d H:i:s', time() + 86400 * 5), 'status' => 'active']);
test_settings(['campaign_mode' => 'one']);
$clear = static function () use ($ids): void {
    foreach (['127.0.0.1', '::1'] as $ip) { RateLimiter::clear("login-ip:$ip"); RateLimiter::clear("admin-login-ip:$ip"); }
    RateLimiter::clear('scrape-global');
    foreach (['verify-start', 'verify-gap', 'verify-check', 'link-gap', 'link-check', 'refresh', 'refresh-post'] as $k) RateLimiter::clear("$k:{$ids['t']}");
};
$clear();
$demoId = 0;

try {
    $check('Aktif di server lokal', DemoThreads::enabled());
    $admin = new Client($base);
    $admin->post('/admin/masuk', ['email' => "demo-c-$run@example.test", 'password' => $password], '/admin/masuk');
    $check('Halaman admin', $admin->get('/admin/threads-demo')->status === 200 && str_contains($admin->body, 'Akun demo baru'));
    $check('Akun demo dibuat', $admin->post('/admin/threads-demo', ['username' => "tes$run"], '/admin/threads-demo')->status === 303);
    $demo = DemoThreads::byUsername("demo.tes$run");
    $demoId = (int) $demo['id'];
    $check('Username diberi awalan demo', $demo !== null && str_starts_with($demo['threads_pk'], '9'));
    $check('Username ganda ditolak', $admin->post('/admin/threads-demo', ['username' => "demo.tes$run"], '/admin/threads-demo')->status === 422);

    // Tester memverifikasi akun demo lewat alur biasa.
    $t = new Client($base);
    $t->post('/masuk', ['email' => "demo-t-$run@example.test", 'password' => $password], '/masuk');
    $t->post('/akun-threads', ['username' => "demo.tes$run"], '/akun-threads');
    $t->post('/akun-threads/verifikasi', [], '/akun-threads');
    $account = ThreadsAccount::forUser($ids['t']);
    $check('Verifikasi lewat bio demo', $account !== null && $account['threads_pk'] === $demo['threads_pk']);
    $t->post("/campaign/$campaign/ikut", [], "/campaign/$campaign");
    $back = $t->post('/akun-threads/link', ['campaign' => (string) $campaign], "/akun-threads?campaign=$campaign");
    $check('Cek link dari campaign kembali ke campaign', $back->status === 303 && str_contains($back->headers, "Location: /campaign/$campaign"));
    $check('Ikut campaign dan link terdeteksi', Participation::find((int) $account['id'], $campaign) !== null && App\Models\ShortLink::forAccount((int) $account['id'])['link_verified_at'] !== null);

    // Utas demo dikirim sebagai tester.
    sleep(1);
    $check('Utas demo dibuat', $admin->post("/admin/threads-demo/$demoId", ['tindakan' => 'utas', 'text' => "Utas uji $run #trycuan cukup panjang", 'views' => '1200', 'growth' => '0', 'like_pct' => '4', 'menit_lalu' => '0'], '/admin/threads-demo')->status === 303);
    $post = DemoThreads::posts($demoId)[0];
    $url = "https://www.threads.com/@demo.tes$run/post/{$post['code']}";
    $check('Link utas tampil di admin', str_contains($admin->get("/admin/threads-demo?akun=$demoId")->body, $post['code']));
    $bad = $t->post("/campaign/$campaign/utas", ['url' => 'https://www.threads.com/@demo.tes/post/AAAAAAAB', 'kembali' => 'utas'], '/utas');
    $check('Gagal dari halaman Utas kembali dengan pesan', $bad->status === 303 && str_contains($bad->headers, '/utas#kirim') && str_contains($t->get('/utas')->body, 'class="error" role="alert"') && !str_contains($t->get('/utas')->body, 'class="error" role="alert"'));
    sleep(5);
    $ok = $t->post("/campaign/$campaign/utas", ['url' => $url, 'kembali' => 'utas'], '/utas');
    $check('Tester mengirim utas dari halaman Utas', $ok->status === 303 && str_contains($ok->headers, 'Location: /utas') && str_contains($t->get('/utas')->body, $post['code']));
    $sub = $db->query("SELECT s.* FROM submissions s JOIN participations p ON p.id = s.participation_id WHERE p.campaign_id = $campaign")->fetch();
    $check('Halaman Utas menampilkan statistik dan tombol Perbarui', str_contains($t->get('/utas')->body, 'p2-stats') && str_contains($t->body, 'data-post-refresh') && str_contains($t->body, 'Ditinjau admin'));
    $check('Views awal terbaca', $sub && (int) $sub['views'] === 1200 && (int) $sub['likes'] === 48);

    // Engagement diatur admin, lalu dibaca lewat refresh tester.
    $db->exec("UPDATE submissions SET status = 'approved', last_checked_at = NOW() - INTERVAL 2 HOUR, last_attempt_at = NULL WHERE id = {$sub['id']}");
    $check('Tambah views', $admin->post("/admin/threads-demo/utas/{$post['id']}", ['tindakan' => 'tambah', 'tambah' => '3.000'], '/admin/threads-demo')->status === 303);
    $refresh = static function () use ($t, $sub, $db, $clear): string {
        $clear();
        $db->exec("UPDATE submissions SET last_checked_at = NOW() - INTERVAL 2 HOUR, last_attempt_at = NULL WHERE id = {$sub['id']}");
        $csrf = $t->get('/dashboard')->csrf();
        return json_decode((string) $t->post("/utas/{$sub['id']}/segarkan", ['_csrf' => $csrf])->body, true)['result'] ?? '';
    };
    $check('Refresh membaca views baru', $refresh() === 'ok' && (int) Submission::find((int) $sub['id'])['views'] === 4200);
    $check('Fee ikut naik', (int) Participation::find((int) $account['id'], $campaign)['fee_total'] === 40000);
    $db->exec("UPDATE demo_posts SET growth_per_hour = 1000, started_at = NOW() - INTERVAL 2 HOUR WHERE id = {$post['id']}");
    $check('Views tumbuh per jam', $refresh() === 'ok' && (int) Submission::find((int) $sub['id'])['views'] === 6200);
    $admin->post("/admin/threads-demo/utas/{$post['id']}", ['tindakan' => 'sembunyikan'], '/admin/threads-demo');
    $check('Views disembunyikan tidak dianggap nol', $refresh() === 'ok' && (int) Submission::find((int) $sub['id'])['views'] === 6200);
    $admin->post("/admin/threads-demo/utas/{$post['id']}", ['tindakan' => 'hapus'], '/admin/threads-demo');
    $check('Utas dihapus terdeteksi hilang', $refresh() === 'missing' && Submission::find((int) $sub['id'])['missing_at'] !== null);
    $error = '';
    try { DemoSource::make()->post($post['code']); } catch (ThreadsException $e) { $error = $e->outcome->value; }
    $check('Sumber demo mengembalikan tidak ditemukan', $error === Outcome::NotFound->value);

    // Klik tiruan
    $check('Kirim klik', $admin->post("/admin/threads-demo/$demoId", ['tindakan' => 'klik', 'jumlah' => '40', 'valid' => '100', 'jam' => '3'], '/admin/threads-demo')->status === 303);
    $valid = (int) $db->query("SELECT COUNT(*) FROM clicks WHERE campaign_id = $campaign AND status = 'valid'")->fetchColumn();
    $check('Klik valid tercatat dan unik', $valid === 40 && (int) $db->query("SELECT COUNT(*) FROM valid_click_keys WHERE campaign_id = $campaign")->fetchColumn() === 40);
    $check('Terlihat di insight tester', str_contains($t->get("/insight/langsung?campaign=$campaign")->body, '40<small>klik</small>'));
    $admin->post("/admin/threads-demo/$demoId", ['tindakan' => 'link'], '/admin/threads-demo');
    $clear();
    $t->post('/akun-threads/link', [], '/akun-threads');
    $check('Link dilepas dari bio terdeteksi', App\Models\ShortLink::forAccount((int) $account['id'])['link_verified_at'] === null);

    // Utas tiruan untuk akun Threads asli, tanpa akun demo.
    $ids['r'] = User::create("Asli $run", "demo-r-$run@example.test", $password);
    $realPk = '7' . str_pad((string) random_int(0, 10 ** 14), 14, '0', STR_PAD_LEFT);
    $db->prepare('INSERT INTO threads_accounts (user_id, threads_pk, username) VALUES (?, ?, ?)')->execute([$ids['r'], $realPk, "asli.$run"]);
    $realId = (int) $db->lastInsertId();
    $check('Akun asli tampil di daftar Threads demo', str_contains($admin->get("/admin/threads-demo?cari=asli.$run")->body, "@asli.$run"));
    $check('Panel akun asli terbuka', $admin->get("/admin/threads-demo?asli=$realId")->status === 200 && str_contains($admin->body, 'Akun freelancer sungguhan'));
    $check('Utas tiruan dibuat untuk akun asli', $admin->post("/admin/threads-demo/asli/$realId", ['tindakan' => 'utas', 'text' => 'Utas tiruan akun asli #trycuan', 'views' => '1200', 'growth' => '0', 'like_pct' => '3', 'menit_lalu' => '0'], "/admin/threads-demo?asli=$realId")->status === 303);
    $fake = DemoThreads::realPosts($realId)[0] ?? null;
    $read = $fake ? DemoSource::make()->post($fake['code']) : null;
    $check('Utas tiruan terbaca sebagai milik akun asli', $read && $read->ownerUsername === "asli.$run" && $read->ownerPk === $realPk && $read->views === 1200);
    $check('Akun demo tidak bisa dipakai lewat rute akun asli', $admin->post('/admin/threads-demo/asli/' . (int) $account['id'], ['tindakan' => 'utas', 'text' => 'abc def'], '/admin/threads-demo')->status === 404);
    $check('Klik tiruan untuk akun asli butuh campaign berjalan', $admin->post("/admin/threads-demo/asli/$realId", ['tindakan' => 'klik', 'jumlah' => '5', 'valid' => '100', 'jam' => '1'], "/admin/threads-demo?asli=$realId")->status === 422);
    $check('Utas tiruan bisa dibuang', $admin->post('/admin/threads-demo/utas/' . (int) $fake['id'], ['tindakan' => 'buang'], "/admin/threads-demo?asli=$realId")->status === 303 && DemoThreads::realPosts($realId) === []);

    // Data uji transfer hanya untuk akun tester (akun Threads demo), tanpa badge di riwayat.
    App\Models\PayoutMethod::save($ids['t'], 'DANA', 'Tester', '081234567890');
    $check('Data uji transfer untuk akun tester', $admin->post('/admin/penarikan/catat', ['email' => "demo-t-$run@example.test", 'nominal' => '30000', 'jenis' => 'test'], '/admin/penarikan')->status === 303);
    $trx = (string) $db->query("SELECT trx_id FROM withdrawals WHERE user_id = {$ids['t']} AND source = 'test'")->fetchColumn();
    $check('Riwayat tester menampilkan transfer tanpa badge', $trx !== '' && str_contains($t->get('/riwayat')->body, $trx) && !str_contains($t->body, 'Data uji'));
    $f = new Client($base);
    $f->post('/masuk', ['email' => "demo-t-$run@example.test", 'password' => $password], '/masuk');
    $check('Freelancer tidak bisa membuka admin demo', $f->get('/admin/threads-demo')->status === 303);
} finally {
    $clear();
    $in = implode(',', array_map('intval', $ids));
    $devices = $db->query("SELECT device_id FROM clicks WHERE campaign_id = $campaign AND device_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $db->exec("DELETE FROM valid_click_keys WHERE campaign_id = $campaign");
    $db->exec("DELETE FROM clicks WHERE campaign_id = $campaign");
    if ($devices) $db->exec('DELETE FROM devices WHERE id IN (' . implode(',', array_map('intval', $devices)) . ')');
    $db->exec("DELETE s FROM submissions s JOIN participations p ON p.id = s.participation_id WHERE p.campaign_id = $campaign");
    $db->exec("DELETE h FROM fee_holds h JOIN participations p ON p.id = h.participation_id WHERE p.campaign_id = $campaign");
    $db->exec("DELETE FROM participations WHERE campaign_id = $campaign");
    $db->exec("DELETE FROM campaigns WHERE id = $campaign");
    if ($demoId) $db->exec("DELETE FROM demo_accounts WHERE id = $demoId");
    $db->exec("DELETE FROM audit_logs WHERE actor_id IN ($in)");
    $db->exec("DELETE l FROM short_links l JOIN threads_accounts a ON a.id = l.account_id WHERE a.user_id IN ($in)");
    $db->exec("DELETE FROM threads_accounts WHERE user_id IN ($in)");
    $db->exec("DELETE FROM threads_verifications WHERE user_id IN ($in)");
    $db->exec("DELETE d FROM devices d JOIN user_devices u ON u.device_id = d.id WHERE u.user_id IN ($in)");
    $db->exec("DELETE FROM withdrawals WHERE user_id IN ($in)");
    $db->exec("DELETE FROM payout_methods WHERE user_id IN ($in)");
    $db->exec("DELETE FROM users WHERE id IN ($in)");
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
