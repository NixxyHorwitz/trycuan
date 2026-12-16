<?php
// Tes banner dan pengumuman: php tests/content_test.php [base_url]
// Data sementara dihapus di akhir.
declare(strict_types=1);

use App\Core\Database;
use App\Core\RateLimiter;
use App\Models\Banner;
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
$db = Database::pdo();
$run = bin2hex(random_bytes(5));
$password = 'Rahasia-' . $run;
$ids = [];
foreach (['a', 'b', 'c'] as $n) $ids[$n] = User::create("Isi $n", "konten-$n-$run@example.test", $password);
$db->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$ids['c']]);
$beforeBanner = (int) $db->query('SELECT COALESCE(MAX(id), 0) FROM banners')->fetchColumn();
$beforeNote = (int) $db->query('SELECT COALESCE(MAX(id), 0) FROM announcements')->fetchColumn();
foreach (['127.0.0.1', '::1'] as $ip) RateLimiter::clear("login-ip:$ip");
$image = static function (int $w, int $h): string {
    $file = tempnam(sys_get_temp_dir(), 'bn');
    imagepng(imagecreatetruecolor($w, $h), $file);
    return $file;
};

try {
    $admin = new Client($base);
    $admin->post('/admin/masuk', ['email' => "konten-c-$run@example.test", 'password' => $password], '/admin/masuk');
    $a = new Client($base);
    $a->post('/masuk', ['email' => "konten-a-$run@example.test", 'password' => $password], '/masuk');
    $b = new Client($base);
    $b->post('/masuk', ['email' => "konten-b-$run@example.test", 'password' => $password], '/masuk');

    // Banner
    $form = ['tindakan' => 'simpan', 'title' => "Banner $run", 'link_url' => '/campaign', 'place' => 'both', 'status' => 'active'];
    $check('Halaman banner admin', $admin->get('/admin/banner')->status === 200);
    $check('Tanpa gambar ditolak', $admin->post('/admin/banner', $form, '/admin/banner')->status === 422);
    $wide = $image(2000, 900);
    $tall = $image(800, 1200);
    $check('Tautan berbahaya ditolak', $admin->post('/admin/banner', ['link_url' => 'javascript:alert(1)', 'image_desktop' => new CURLFile($wide, 'image/png', 'a.png')] + $form, '/admin/banner', true)->status === 422
        && $admin->post('/admin/banner', ['link_url' => '//evil.test'] + $form + ['image_desktop' => new CURLFile($wide, 'image/png', 'a.png')], '/admin/banner', true)->status === 422);
    $check('Banner tersimpan', $admin->post('/admin/banner', $form + ['image_desktop' => new CURLFile($wide, 'image/png', 'a.png'), 'image_mobile' => new CURLFile($tall, 'image/png', 'b.png')], '/admin/banner', true)->status === 303);
    $row = $db->query("SELECT * FROM banners WHERE id > $beforeBanner ORDER BY id DESC LIMIT 1")->fetch();
    $desktop = getimagesize(ROOT . '/public/media/' . $row['image_desktop']);
    $mobile = getimagesize(ROOT . '/public/media/' . $row['image_mobile']);
    $check('Gambar dipotong ke ukuran tetap', [$desktop[0], $desktop[1]] === Banner::DESKTOP && [$mobile[0], $mobile[1]] === Banner::MOBILE);
    $check('Tampil di beranda freelancer, tidak di halaman depan', str_contains($a->get('/dashboard')->body, "/banner/{$row['id']}") && str_contains($a->body, 'data-slider') && !str_contains((new Client($base))->get('/')->body, "/banner/{$row['id']}"));
    $go = (new Client($base))->get("/banner/{$row['id']}");
    $check('Klik dicatat lalu diteruskan', $go->status === 303 && str_contains($go->headers, 'Location: /campaign') && (int) Banner::find((int) $row['id'])['clicks'] === 1);
    $check('Disembunyikan tidak tampil', $admin->post("/admin/banner/{$row['id']}", ['tindakan' => 'sembunyikan'], '/admin/banner')->status === 303 && !str_contains($a->get('/dashboard')->body, "/banner/{$row['id']}") && (new Client($base))->get("/banner/{$row['id']}")->status === 303);
    $check('Banner dihapus beserta gambar', $admin->post("/admin/banner/{$row['id']}", ['tindakan' => 'hapus'], '/admin/banner')->status === 303 && !is_file(ROOT . '/public/media/' . $row['image_desktop']) && !Banner::find((int) $row['id']));
    unlink($wide);
    unlink($tall);
    $check('Freelancer tidak bisa mengelola banner', $a->get('/admin/banner')->status === 303);

    // Gambar campaign
    $camp = App\Models\Campaign::create(['title' => "Gambar $run", 'brief' => 'x', 'destination_url' => 'https://example.com/', 'rules_json' => '{}', 'rate_per_1k' => 12500, 'cap_per_account' => 500000, 'target_countries' => 'ID', 'budget' => 1000000, 'starts_at' => date('Y-m-d H:i:s', time() - 60), 'ends_at' => date('Y-m-d H:i:s', time() + 86400 * 5), 'status' => 'active']);
    $wide = $image(1800, 700);
    $check('Gambar campaign tanpa berkas ditolak', $admin->post("/admin/campaign/$camp/gambar", ['title' => 'Sampul'], "/admin/campaign/$camp/gambar")->status === 422);
    $check('Gambar campaign diunggah', $admin->post("/admin/campaign/$camp/gambar", ['title' => 'Sampul', 'image_desktop' => new CURLFile($wide, 'image/png', 'a.png')], "/admin/campaign/$camp/gambar", true)->status === 303);
    unlink($wide);
    $img = App\Models\CampaignImage::forCampaign($camp)[0] ?? null;
    $check('Ukuran gambar campaign tetap', $img && [getimagesize(ROOT . '/public/media/' . $img['image_desktop'])[0], getimagesize(ROOT . '/public/media/' . $img['image_desktop'])[1]] === Banner::DESKTOP);
    test_settings(['campaign_mode' => 'one']);
    $detail = $a->get("/campaign/$camp")->body;
    $check('Detail campaign menampilkan gambar dan fee', str_contains($detail, 'data-slider') && str_contains($detail, $img['image_desktop']) && str_contains($detail, 'fee-amount') && str_contains($detail, '12.500'));
    $check('Gambar campaign dihapus', $admin->post("/admin/gambar/{$img['id']}", ['tindakan' => 'hapus'], "/admin/campaign/$camp/gambar")->status === 303 && !is_file(ROOT . '/public/media/' . $img['image_desktop']));
    $db->exec("DELETE FROM campaigns WHERE id = $camp");

    // Pengumuman
    $check('Pengumuman terbit', $admin->post('/admin/pengumuman', ['title' => "Kabar $run", 'body' => "## Jadwal\n\nIsi **penting** <script>x</script>", 'level' => 'penting'], '/admin/pengumuman')->status === 303);
    $note = (int) $db->query("SELECT MAX(id) FROM announcements WHERE id > $beforeNote")->fetchColumn();
    $check('Tampil di daftar dengan tanda belum dibaca', str_contains($a->get('/pengumuman')->body, "/pengumuman/$note") && str_contains($a->body, 'unread'));
    $page = $a->get("/pengumuman/$note");
    $check('Halaman pengumuman dan isi aman', $page->status === 200 && str_contains($page->body, '<strong>penting</strong>') && !str_contains($page->body, '<script>x'));
    $a->get("/pengumuman/$note");
    $b->get("/pengumuman/$note");
    $check('Pembaca dihitung sekali per orang', (int) $db->query("SELECT COUNT(*) FROM announcement_views WHERE announcement_id = $note")->fetchColumn() === 2);
    $check('Admin melihat jumlah pembaca', str_contains($admin->get('/admin/pengumuman')->body, '<strong>2</strong> dibaca'));
    $check('Diarsipkan tidak bisa dibuka', $admin->post("/admin/pengumuman/$note", ['tindakan' => 'arsipkan'], '/admin/pengumuman')->status === 303 && $a->get("/pengumuman/$note")->status === 404);
    $check('Tamu diarahkan masuk', (new Client($base))->get("/pengumuman/$note")->status === 303);
} finally {
    foreach ($db->query("SELECT image_desktop, image_mobile FROM banners WHERE id > $beforeBanner")->fetchAll() as $r) foreach ($r as $f) if ($f) @unlink(ROOT . '/public/media/' . $f);
    $db->exec("DELETE FROM banners WHERE id > $beforeBanner");
    $db->exec("DELETE FROM announcements WHERE id > $beforeNote");
    $in = implode(',', array_map('intval', $ids));
    $db->exec("DELETE FROM audit_logs WHERE actor_id IN ($in)");
    $db->exec("DELETE FROM user_devices WHERE user_id IN ($in)");
    $db->exec("DELETE FROM users WHERE id IN ($in)");
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
