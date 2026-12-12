<?php
// Tes mode satu campaign, kit posting, dan insight: php tests/focus_test.php [base_url]
// Data sementara dihapus dan pengaturan dikembalikan di akhir.
declare(strict_types=1);

use App\Core\Database;
use App\Core\RateLimiter;
use App\Models\Campaign;
use App\Models\CampaignDoc;
use App\Models\Participation;
use App\Models\Setting;
use App\Models\ShortLink;
use App\Models\ThreadsAccount;
use App\Models\User;
use App\Services\ClickInsight;
use App\Services\ProofFile;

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
$run = bin2hex(random_bytes(5));
$password = 'Rahasia-' . $run;
$ids = $campaigns = $files = [];
foreach (['a', 'b'] as $n) {
    $ids[$n] = User::create("Fokus $n", "focus-$n-$run@example.test", $password);
    $db->prepare('INSERT INTO threads_accounts (user_id, threads_pk, username) VALUES (?, ?, ?)')->execute([$ids[$n], (string) random_int(10 ** 15, 10 ** 16), "focus.$n.$run"]);
}
$acc = ThreadsAccount::forUser($ids['a']);
$make = static function (string $title) use (&$campaigns): int {
    return $campaigns[] = Campaign::create(['title' => $title, 'brief' => 'Brief fokus', 'destination_url' => 'https://example.com/', 'rules_json' => '{}', 'rate_per_1k' => 10000, 'cap_per_account' => 500000,
        'target_countries' => 'ID', 'budget' => 10000000, 'starts_at' => date('Y-m-d H:i:s', time() - 3600), 'ends_at' => date('Y-m-d H:i:s', time() + 86400 * 10), 'status' => 'active']);
};
$clear = static function (): void { foreach (['127.0.0.1', '::1'] as $ip) RateLimiter::clear("login-ip:$ip"); };
$clear();

try {
    $main = $make("Utama $run");
    $other = $make("Lain $run");
    test_settings(['campaign_mode' => 'focus', 'campaign_focus' => (string) $main]);
    CampaignDoc::save(null, $main, ['kind' => 'panduan', 'title' => "Tutorial $run", 'body' => '## Langkah', 'status' => 'published']);
    CampaignDoc::save(null, $main, ['kind' => 'materi', 'title' => "Contoh $run", 'body' => "```Contoh\nTeks utas $run\n```", 'status' => 'published']);
    $name = bin2hex(random_bytes(16)) . '.png';
    imagepng(imagecreatetruecolor(8, 8), ProofFile::path($name));
    $files[] = $name;
    $fileId = CampaignDoc::addFile($main, 'Aset saldo.png', $name, (int) filesize(ProofFile::path($name)));

    $w = new Client($base);
    $w->post('/masuk', ['email' => "focus-a-$run@example.test", 'password' => $password], '/masuk');
    $check('Daftar campaign langsung ke campaign utama', $w->get('/campaign')->status === 303 && str_contains($w->headers, "/campaign/$main"));
    $check('Campaign lain tidak terbuka', $w->get("/campaign/$other")->status === 404);
    $page = $w->get("/campaign/$main")->body;
    $check('Tanpa tautan semua campaign', !str_contains($page, 'Semua campaign') && str_contains($page, 'Kit posting'));
    $check('Beranda tanpa ubin banyak campaign', !str_contains($w->get('/dashboard')->body, 'Campaign terbuka') && str_contains($w->body, "Utama $run"));
    $guest = new Client($base);
    $check('Halaman publik langsung ke campaign utama', $guest->get('/program')->status === 303 && str_contains($guest->headers, "/program/$main"));

    // Kit posting
    $kit = $w->get("/campaign/$main/panduan")->body;
    $check('Kit terkunci sebelum ikut', str_contains($kit, 'Ikut campaign untuk membuka') && !str_contains($kit, "Teks utas $run"));
    $check('Aset terkunci sebelum ikut', $w->get("/materi/$fileId")->status === 403);
    $check('Ikut membuka kit', $w->post("/campaign/$main/ikut", [], "/campaign/$main")->status === 303 && str_contains($w->headers, "/campaign/$main/panduan"));
    $kit = $w->get("/campaign/$main/panduan")->body;
    $code = ShortLink::forAccount((int) $acc['id'])['code'];
    $check('Kit berisi tutorial, contoh, aset, dan link', str_contains($kit, "Tutorial $run") && str_contains($kit, "Teks utas $run") && str_contains($kit, "/materi/$fileId") && str_contains($kit, $code));
    $check('Aset terbuka setelah ikut', $w->get("/materi/$fileId")->status === 200 && str_contains($w->headers, 'image/png'));
    $b = new Client($base);
    $b->post('/masuk', ['email' => "focus-b-$run@example.test", 'password' => $password], '/masuk');
    $check('Peserta lain belum ikut tetap terkunci', $b->get("/materi/$fileId")->status === 403);

    // Insight
    $part = Participation::find((int) $acc['id'], $main);
    $link = ShortLink::forAccount((int) $acc['id']);
    $db->prepare('UPDATE participations SET total_views = 4200, fee_total = 40000 WHERE id = ?')->execute([$part['id']]);
    $click = $db->prepare('INSERT INTO clicks (short_link_id, campaign_id, device_type, country, risk_score, status, reasons_json, created_at) VALUES (?, ?, ?, ?, 0, ?, ?, ?)');
    $plan = [['valid', 'mobile', 'ID', '[]', 0], ['valid', 'mobile', 'ID', '[]', 1], ['valid', 'desktop', 'MY', '[]', 30], ['held', 'mobile', 'ID', '["lonjakan"]', 2], ['invalid', 'mobile', null, '["bot"]', 3], ['valid', 'mobile', 'ID', '[]', 60 * 26]];
    foreach ($plan as [$status, $device, $country, $why, $minutes]) $click->execute([$link['id'], $main, $device, $country, $status, $why, date('Y-m-d H:i:s', time() - $minutes * 60)]);
    $db->prepare('INSERT INTO clicks (short_link_id, campaign_id, device_type, risk_score, status, reasons_json) VALUES (?, ?, ?, 0, ?, ?)')->execute([$link['id'], $other, 'mobile', 'valid', '[]']);
    $i = ClickInsight::build($link, Participation::find((int) $acc['id'], $main), Campaign::find($main));
    $check('Hitungan per status sesuai database', $i['count'] === ['valid' => 4, 'held' => 1, 'invalid' => 1] && $i['total'] === 6);
    $check('Klik campaign lain tidak ikut', array_sum(array_column($i['days'], 'valid')) === 4);
    $check('Hari ini dan satu jam terakhir', $i['hour'] === 3 && $i['today'] >= 3 && $i['today'] <= 4);
    $check('Perangkat, negara, dan alasan', $i['devices'] === ['mobile' => 3, 'desktop' => 1] && ($i['countries']['ID'] ?? 0) === 3 && isset($i['reasons']['Lonjakan mendadak'], $i['reasons']['Terdeteksi bot']));
    $check('Kualitas dan CTR', $i['quality'] === 67 && abs($i['ctr'] - 4 / 4200 * 100) < 0.0001);
    $check('Jam per jam lengkap 24 slot', count($i['hours']) === 24 && array_sum(array_column($i['hours'], 'valid')) === 3);
    $check('Proyeksi tidak melebihi batas', $i['projectedFee'] <= 500000 && $i['projectedFee'] >= $i['fee']);
    $html = $w->get('/insight')->body;
    $check('Halaman insight', str_contains($html, 'insight-live') && str_contains($html, '/insight/langsung?campaign=' . $main) && str_contains($html, $code));
    $live = $w->get("/insight/langsung?campaign=$main");
    $check('Potongan langsung', $live->status === 200 && str_contains($live->body, 'class="panel"') && !str_contains($live->body, '<html') && str_contains($live->body, '4.200 views'));
    $check('Campaign orang lain tidak bisa diintip', !str_contains($b->get("/insight/langsung?campaign=$main")->body, '4.200'));
    $check('Tamu diarahkan masuk', $guest->get('/insight')->status === 303 && $guest->get('/insight/langsung')->status === 303);
} finally {
    $clear();
    foreach ($files as $f) ProofFile::delete($f);
    $in = implode(',', array_map('intval', $ids));
    $cin = implode(',', $campaigns) ?: '0';
    $db->exec("DELETE FROM clicks WHERE campaign_id IN ($cin)");
    $db->exec("DELETE FROM participations WHERE campaign_id IN ($cin)");
    $db->exec("DELETE FROM campaigns WHERE id IN ($cin)");
    $db->exec("DELETE FROM audit_logs WHERE actor_id IN ($in)");
    $db->exec("DELETE l FROM short_links l JOIN threads_accounts a ON a.id = l.account_id WHERE a.user_id IN ($in)");
    $db->exec("DELETE FROM threads_accounts WHERE user_id IN ($in)");
    $db->exec("DELETE FROM user_devices WHERE user_id IN ($in)");
    $db->exec("DELETE FROM users WHERE id IN ($in)");
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
