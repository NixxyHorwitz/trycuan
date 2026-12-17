<?php
// Live chat freelancer dan admin: php tests/chat_test.php [base_url]
declare(strict_types=1);

use App\Core\Database;
use App\Core\RateLimiter;
use App\Models\Setting;
use App\Models\User;
use App\Services\ChatAi;
use App\Services\ChatTelegram;
use App\Services\LiveChat;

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
$mail = static fn (string $k): string => "chat-$k-$run@example.test";
$clear = static function () use ($mail, &$ids): void {
    foreach (['127.0.0.1', '::1'] as $ip) {
        RateLimiter::clear("login-ip:$ip");
        foreach (['adm', 'a', 'b'] as $k) RateLimiter::clear("login:$ip:" . $mail($k));
    }
    foreach ($ids ?? [] as $id) RateLimiter::clear("chat-send:$id");
};
$password = 'Obrolan-Uji-' . bin2hex(random_bytes(4)) . 'Q8';
$ids = [];
foreach (['adm', 'a', 'b'] as $k) $ids[$k] = User::create("Chat $k $run", $mail($k), $password);
$db->exec("UPDATE users SET role = 'admin' WHERE id = {$ids['adm']}");
$clear();
// Tanpa kunci AI dan tanpa Telegram: tidak ada panggilan ke layanan luar.
test_settings(['livechat_enabled' => '1', 'chat_ai_enabled' => '1', 'chat_admin_enabled' => '1', 'lc_attachment_enabled' => '1', 'lc_max_active' => '0', 'lc_max_idle' => '30', 'ai_api_key' => '', 'lc_tg_token' => '', 'lc_tg_chat_id' => '']);
$json = static fn (Client $c): array => json_decode($c->body, true) ?: [];

try {
    $a = new Client($base);
    $a->post('/masuk', ['email' => $mail('a'), 'password' => $password], '/masuk');
    $check('Halaman chat', $a->get('/chat')->status === 200 && str_contains($a->body, 'data-chat="user"') && str_contains($a->body, 'Butuh bantuan?') && str_contains($a->body, 'data-chat-back'));
    $csrf = $a->csrf();
    // Halaman offline atau dibatasi tidak memuat panel chat, jadi token diambil dari form lain di halaman itu.
    $post = static fn (Client $c, string $path, array $data) => $c->post($path, $data + ['_csrf' => preg_match('/data-csrf="(\w+)"/', $c->get('/chat')->body, $m) ? $m[1] : $c->csrf()]);

    // Mulai, kirim, AI menjawab
    $start = $json($post($a, '/chat/mulai', ['mode' => 'ai']));
    $check('Mulai chat mode AI', ($start['ok'] ?? false) && ($start['mode'] ?? '') === 'ai' && ($start['messages'][0]['sender'] ?? '') === 'system');
    $session = (int) ($start['session'] ?? 0);
    $again = $json($post($a, '/chat/mulai', ['mode' => 'admin']));
    $check('Mulai lagi memakai sesi yang sama', ($again['session'] ?? 0) === $session);
    $sent = $json($post($a, '/chat/kirim', ['pesan' => 'Halo, cara pasang link? </script><img src=x onerror=alert(1)>']));
    $check('Pesan terkirim dan AI menjawab', ($sent['ok'] ?? false) && count($sent['messages'] ?? []) === 2 && $sent['messages'][1]['sender'] === 'ai');
    $check('Isi berbahaya tidak keluar mentah di halaman', !str_contains($a->get('/chat')->body, '</script><img'));
    $check('Pesan kosong ditolak', $post($a, '/chat/kirim', ['pesan' => '   '])->status === 422);
    $check('Pesan terlalu panjang ditolak', $post($a, '/chat/kirim', ['pesan' => str_repeat('a', 2001)])->status === 422);
    $last = max(array_column($sent['messages'], 'id'));
    $check('Ambil pesan setelah ID terakhir kosong', ($json($a->get("/chat/pesan?setelah=$last"))['messages'] ?? null) === []);

    // Beralih ke admin, admin membalas
    $mode = $json($post($a, '/chat/mode', ['mode' => 'admin']));
    $check('Beralih ke Mode Admin', ($mode['mode'] ?? '') === 'admin' && ($mode['messages'][0]['sender'] ?? '') === 'system');
    $post($a, '/chat/kirim', ['pesan' => 'Tolong cek akun saya']);
    $w = new Client($base);
    $w->post('/admin/masuk', ['email' => $mail('adm'), 'password' => $password], '/admin/masuk');
    $check('Kotak masuk: menunggu balasan', $w->get('/admin/chat')->status === 200 && str_contains($w->body, "Chat a $run") && str_contains($w->body, 'unread'));
    $notifA = $json($w->get('/admin/chat/notif?setelah=0'));
    $check('Notif admin: hitung menunggu, garis dasar tanpa item', ($notifA['waiting'] ?? 0) >= 1 && ($notifA['items'] ?? null) === [] && ($notifA['last'] ?? 0) > 0);
    $notifB = $json($w->get('/admin/chat/notif?setelah=' . ((int) $notifA['last'] - 1)));
    $check('Notif admin: pesan baru terdaftar', in_array('Tolong cek akun saya', array_column($notifB['items'] ?? [], 'text'), true));
    $check('Shell admin memasang pemantau notif', $w->get('/admin/chat')->status === 200 && str_contains($w->body, 'data-notify-role="admin"') && str_contains($w->body, 'data-sound-toggle'));
    $check('Halaman percakapan admin', $w->get("/admin/chat/$session")->status === 200 && str_contains($w->body, 'data-chat="admin"'));
    $token = preg_match('/data-csrf="(\w+)"/', $w->body, $m) ? $m[1] : '';
    $reply = $w->post("/admin/chat/$session", ['tindakan' => 'balas', 'pesan' => 'Sudah kami cek ya', '_csrf' => $token]);
    $check('Balasan admin lewat form biasa', $reply->status === 303);
    $poll = $json($a->get('/chat/pesan?setelah=0'));
    $check('Freelancer menerima balasan admin', in_array('Sudah kami cek ya', array_column($poll['messages'] ?? [], 'text'), true) && ($poll['mode'] ?? '') === 'admin');
    $check('Notif freelancer: balasan terbaca setelah chat dibuka', ($json($a->get('/chat/notif'))['unread'] ?? 0) === 0);
    $check('Kotak masuk: tidak lagi menunggu', !str_contains($w->get('/admin/chat?tab=menunggu')->body, "Chat a $run"));

    // Lampiran
    $png = tempnam(sys_get_temp_dir(), 'png');
    $img = imagecreatetruecolor(4, 4);
    imagepng($img, $png);
    $fake = tempnam(sys_get_temp_dir(), 'php');
    file_put_contents($fake, "<?php echo 'x';");
    $up = static fn (string $file, string $name) => $a->post('/chat/kirim', ['pesan' => '', 'lampiran' => new CURLFile($file, '', $name), '_csrf' => preg_match('/data-csrf="(\w+)"/', $a->get('/chat')->body, $m) ? $m[1] : ''], null, true);
    $check('Berkas berkedok gambar ditolak', $up($fake, 'foto.png')->status === 422);
    $file = $json($up($png, 'bukti.png'));
    $url = $file['messages'][0]['file'] ?? '';
    $check('Gambar diterima', ($file['ok'] ?? false) && str_starts_with($url, '/chat/lampiran/') && ($file['messages'][0]['image'] ?? false) === true);
    $check('Pemilik bisa membuka lampiran', $a->get($url)->status === 200 && str_contains($a->headers, 'image/png'));
    $b = new Client($base);
    $b->post('/masuk', ['email' => $mail('b'), 'password' => $password], '/masuk');
    $check('User lain tidak bisa membuka lampiran', $b->get($url)->status === 404);
    $msgId = (int) substr($url, strlen('/chat/lampiran/'));
    $check('Admin bisa membuka lampiran', $w->get("/admin/chat/lampiran/$msgId")->status === 200);
    $stored = (string) $db->query("SELECT attachment FROM chat_messages WHERE id = $msgId")->fetchColumn();
    $check('Lampiran di luar folder publik', is_file(LiveChat::path($stored)) && !str_contains(LiveChat::path($stored), '/public/'));

    // Antrean
    test_settings(['lc_max_active' => '1']);
    $q = $json($post($b, '/chat/mulai', ['mode' => 'admin']));
    $check('Penuh: masuk antrean nomor 1', ($q['queued'] ?? false) && ($q['position'] ?? 0) === 1);
    $check('Status antrean menunggu', ($json($b->get('/chat/antrean'))['status'] ?? '') === 'waiting');
    $check('Antrean terlihat di admin', str_contains($w->get('/admin/chat?tab=antrean')->body, "Chat b $run"));
    $w->post("/admin/chat/$session", ['tindakan' => 'tutup', 'alasan' => 'selesai dibantu', '_csrf' => $token]);
    $ready = $json($b->get('/chat/antrean'));
    $check('Sesi ditutup: antrean berikutnya masuk', ($ready['status'] ?? '') === 'ready' && ($ready['mode'] ?? '') === 'admin');
    $closed = $json($a->get('/chat/pesan?setelah=0'));
    $check('Freelancer melihat sesi ditutup beserta alasan', ($closed['status'] ?? '') === 'closed' && str_contains(implode(' ', array_column($closed['messages'] ?? [], 'text')), 'selesai dibantu'));
    $check('Kirim ke sesi tertutup ditolak', $post($a, '/chat/kirim', ['pesan' => 'halo'])->status === 409);
    test_settings(['lc_max_active' => '0']);

    // Pembatasan dan penutupan layanan
    $db->exec("UPDATE users SET can_chat = 0 WHERE id = {$ids['a']}");
    $check('Akses dibatasi: tidak bisa mulai', $post($a, '/chat/mulai', ['mode' => 'ai'])->status === 422 && str_contains($a->get('/chat')->body, 'dibatasi'));
    $db->exec("UPDATE users SET can_chat = 1 WHERE id = {$ids['a']}");
    test_settings(['livechat_enabled' => '0']);
    $check('Live chat tutup: halaman offline', str_contains($a->get('/chat')->body, 'sedang tutup') && $post($a, '/chat/mulai', ['mode' => 'ai'])->status === 422);
    test_settings(['livechat_enabled' => '1']);

    // Tutup otomatis karena diam, kecuali keep
    $bSession = LiveChat::current($ids['b']);
    $db->exec("UPDATE chat_sessions SET last_message_at = NOW() - INTERVAL 2 HOUR, is_kept = 1 WHERE id = {$bSession['id']}");
    LiveChat::maintain();
    $check('Sesi keep tidak ditutup otomatis', LiveChat::current($ids['b']) !== null);
    $db->exec("UPDATE chat_sessions SET is_kept = 0 WHERE id = {$bSession['id']}");
    LiveChat::maintain();
    $check('Sesi diam ditutup otomatis', LiveChat::current($ids['b']) === null);

    // Webhook Telegram dan Asisten AI dengan tiruan, tanpa jaringan
    $check('Webhook tanpa token rahasia ditolak', (new Client($base))->post('/chat/telegram', ['x' => '1'])->status === 403);
    test_settings(['lc_tg_token' => 'uji-token', 'lc_tg_chat_id' => '-100123456789']);
    $calls = [];
    ChatTelegram::$fake = static function (string $method, array $params) use (&$calls): array {
        $calls[] = $method;
        return $method === 'createForumTopic' ? ['ok' => true, 'result' => ['message_thread_id' => 777]] : ['ok' => true, 'result' => []];
    };
    ChatAi::$fake = static fn (array $messages): string => 'Jawaban AI uji: ' . count($messages);
    $user = User::find($ids['a']);
    $tg = LiveChat::start($user, 'ai')['session'];
    $check('Sesi baru membuat topik Telegram', in_array('createForumTopic', $calls, true) && (int) LiveChat::find((int) $tg['id'])['tg_thread_id'] === 777);
    $new = LiveChat::send(LiveChat::find((int) $tg['id']), 'Halo AI', null);
    $check('AI tiruan menjawab dengan riwayat', str_starts_with($new[1]['message'], 'Jawaban AI uji:') && in_array('sendMessage', $calls, true));
    ChatTelegram::handle(['message' => ['chat' => ['id' => -100999], 'message_thread_id' => 777, 'from' => ['first_name' => 'Penyusup'], 'text' => 'bukan admin']]);
    $check('Pesan dari grup lain diabaikan', !in_array('bukan admin', array_column(LiveChat::messages((int) $tg['id']), 'message'), true));
    ChatTelegram::handle(['message' => ['chat' => ['id' => -100123456789], 'message_thread_id' => 777, 'from' => ['first_name' => 'Rina'], 'text' => 'Dibalas dari Telegram']]);
    $rows = LiveChat::messages((int) $tg['id']);
    $check('Balasan Telegram masuk sebagai admin dan mengambil alih', end($rows)['sender'] === 'admin' && end($rows)['admin_name'] === 'Rina' && LiveChat::find((int) $tg['id'])['mode'] === 'admin');
    // Grup biasa (bukan forum): admin me-reply pesan bot yang memuat #ID sesi.
    ChatTelegram::handle(['message' => ['chat' => ['id' => -100123456789], 'from' => ['first_name' => 'Rina'], 'text' => 'Balas lewat reply', 'reply_to_message' => ['from' => ['is_bot' => true], 'text' => "Chat baru #{$tg['id']}
Halo AI"]]]);
    $rows = LiveChat::messages((int) $tg['id']);
    $check('Reply pesan bot di grup tanpa topik ikut masuk', end($rows)['message'] === 'Balas lewat reply');
    $saved = ChatTelegram::$fake;
    ChatTelegram::clearErrors();
    ChatTelegram::$fake = static fn (string $method, array $params): array => ['ok' => false, 'description' => 'Bad Request: the chat is not a forum'];
    ChatTelegram::openTopic(LiveChat::find((int) $tg['id']));
    $check('Gagal buat topik tercatat di log admin', (ChatTelegram::errors()[0]['method'] ?? '') === 'sendMessage' && in_array('createForumTopic', array_column(ChatTelegram::errors(), 'method'), true));
    $diag = ChatTelegram::diagnose();
    $check('Cek koneksi berhenti di token yang ditolak', count($diag) === 1 && $diag[0][0] === false);
    ChatTelegram::clearErrors();
    ChatTelegram::$fake = $saved;
    ChatTelegram::handle(['callback_query' => ['id' => 'cb1', 'data' => 'lc:close:' . $tg['id'], 'from' => ['id' => 5, 'first_name' => 'Rina'], 'message' => ['chat' => ['id' => -100123456789]]]]);
    $check('Tombol Tutup di Telegram menutup sesi', LiveChat::find((int) $tg['id'])['status'] === 'closed' && in_array('closeForumTopic', $calls, true));
    ChatTelegram::$fake = null;
    ChatAi::$fake = null;
    test_settings(['lc_tg_token' => '', 'lc_tg_chat_id' => '']);

    // Hapus sesi beserta lampiran, dan akses
    $w->post('/admin/chat', ['tindakan' => 'hapus', 'ids' => [(string) $session], '_csrf' => $token]);
    $check('Hapus sesi selesai beserta lampirannya', !LiveChat::find($session) && !is_file(LiveChat::path($stored)));
    $check('Freelancer ditolak di kotak masuk admin', $a->get('/admin/chat')->status === 303);
    $check('Tanpa CSRF ditolak', (new Client($base))->post('/chat/kirim', ['pesan' => 'x'])->status === 403);
} finally {
    ChatTelegram::$fake = null;
    ChatAi::$fake = null;
    $in = implode(',', array_map('intval', $ids));
    foreach ($db->query("SELECT m.attachment FROM chat_messages m JOIN chat_sessions s ON s.id = m.session_id WHERE s.user_id IN ($in) AND m.attachment IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $f) @unlink(LiveChat::path($f));
    foreach (['chat_sessions', 'chat_queue', 'sessions', 'user_devices'] as $t) $db->exec("DELETE FROM $t WHERE user_id IN ($in)");
    $db->exec("DELETE FROM audit_logs WHERE actor_id IN ($in) OR target LIKE 'chat:%' AND actor_id IS NULL");
    $db->exec("DELETE FROM users WHERE id IN ($in)");
    $clear();
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
