<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\ChatController as FreelancerChat;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Models\Audit;
use App\Models\Setting;
use App\Services\ChatTelegram;
use App\Services\LiveChat;
use App\Services\VerificationException;

/** Kotak masuk live chat admin. */
final class ChatController
{
    public const TABS = ['menunggu' => 'Perlu dibalas', 'aktif' => 'Aktif', 'antrean' => 'Antrean', 'selesai' => 'Selesai'];

    public function index(): void
    {
        LiveChat::maintain();
        $tab = isset(self::TABS[query('tab')]) ? query('tab') : 'menunggu';
        View::render('admin/chats', [
            'title' => 'Live chat', 'active' => 'chat', 'tab' => $tab, 'rows' => $tab === 'antrean' ? self::queue() : self::sessions($tab),
            'counts' => self::counts(), 'errors' => [],
        ], 'admin');
    }

    public function view(int $id): void
    {
        $session = LiveChat::find($id) ?? throw new HttpException(404, 'Sesi chat tidak ditemukan.');
        $messages = LiveChat::messages($id, 0, 500);
        if ($messages) Database::pdo()->prepare('UPDATE chat_sessions SET admin_seen_id = ? WHERE id = ?')->execute([end($messages)['id'], $id]);
        $st = Database::pdo()->prepare('SELECT id, status, created_at FROM chat_sessions WHERE user_id = ? AND id <> ? ORDER BY id DESC LIMIT 5');
        $st->execute([$session['user_id'], $id]);
        View::render('admin/chat', [
            'title' => 'Chat #' . $id, 'active' => 'chat', 'session' => $session, 'history' => $st->fetchAll(),
            'messages' => array_map(static fn (array $m): array => FreelancerChat::present($m, '/admin/chat/lampiran/'), $messages),
        ], 'admin');
    }

    /** Pesan baru untuk percakapan yang sedang dibuka admin. */
    public function poll(int $id): void
    {
        $session = LiveChat::find($id) ?? self::json(['ok' => false], 404);
        $after = ctype_digit(query('setelah')) ? (int) query('setelah') : 0;
        $messages = LiveChat::messages($id, $after, 100);
        if ($messages) Database::pdo()->prepare('UPDATE chat_sessions SET admin_seen_id = GREATEST(admin_seen_id, ?) WHERE id = ?')->execute([end($messages)['id'], $id]);
        self::json(['ok' => true, 'status' => $session['status'], 'mode' => $session['mode'], 'messages' => array_map(static fn (array $m): array => FreelancerChat::present($m, '/admin/chat/lampiran/'), $messages)]);
    }

    public function action(int $id): void
    {
        $admin = Auth::user();
        $session = LiveChat::find($id) ?? throw new HttpException(404, 'Sesi chat tidak ditemukan.');
        $ajax = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        try {
            switch (post('tindakan')) {
                case 'balas':
                    $file = ($_FILES['lampiran']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : LiveChat::store($_FILES['lampiran']);
                    // Admin yang membalas otomatis mengambil alih dari AI.
                    $note = $session['mode'] === 'ai' ? LiveChat::switchMode($session, 'admin', 'admin') : [];
                    $msg = LiveChat::reply(LiveChat::find($id), Setting::str('chat_admin_name'), post('pesan'), $file);
                    if ($ajax) self::json(['ok' => true, 'messages' => array_map(static fn (array $m): array => FreelancerChat::present($m, '/admin/chat/lampiran/'), array_values(array_filter([$note, $msg])))]);
                    break;
                case 'mode':
                    LiveChat::switchMode($session, post('mode'), 'admin');
                    Session::flash(post('mode') === 'ai' ? 'Dialihkan ke Asisten AI.' : 'Mode Admin aktif.');
                    break;
                case 'tutup':
                    LiveChat::close($session, trim((string) preg_replace('/[\s\p{C}]+/u', ' ', post('alasan'))), (int) $admin['id']);
                    Session::flash('Sesi ditutup.');
                    break;
                case 'keep':
                    LiveChat::keep($session, (int) $session['is_kept'] !== 1, (int) $admin['id']);
                    Session::flash((int) $session['is_kept'] !== 1 ? 'Sesi tidak akan ditutup otomatis.' : 'Sesi kembali bisa ditutup otomatis.');
                    break;
                case 'hapus':
                    LiveChat::delete($session, (int) $admin['id']);
                    Session::flash('Sesi dan lampirannya dihapus.');
                    redirect('/admin/chat?tab=selesai');
                default:
                    throw new HttpException(400, 'Tindakan tidak dikenal.');
            }
        } catch (VerificationException $e) {
            if ($ajax) self::json(['ok' => false, 'error' => $e->getMessage()], 422);
            Session::flash($e->getMessage());
        }
        redirect("/admin/chat/$id");
    }

    /** Tindakan di kotak masuk: antrean, hapus massal, dan pemasangan webhook Telegram. */
    public function bulk(): void
    {
        $admin = (int) Auth::user()['id'];
        switch (post('tindakan')) {
            case 'masukkan':
                $session = LiveChat::admit((int) post('antrean'));
                Session::flash($session ? 'Freelancer dimasukkan ke sesi chat.' : 'Antrean sudah tidak menunggu.');
                redirect('/admin/chat?tab=antrean');
            case 'batal-antrean':
                Database::pdo()->prepare("UPDATE chat_queue SET status = 'cancelled' WHERE id = ? AND status = 'waiting'")->execute([(int) post('antrean')]);
                Session::flash('Antrean dibatalkan.');
                redirect('/admin/chat?tab=antrean');
            case 'hapus':
                $done = 0;
                foreach (array_slice((array) ($_POST['ids'] ?? []), 0, 200) as $id) {
                    $session = is_string($id) && ctype_digit($id) ? LiveChat::find((int) $id) : null;
                    if ($session && $session['status'] === 'closed') {
                        LiveChat::delete($session, $admin);
                        $done++;
                    }
                }
                Session::flash($done ? "$done sesi selesai dihapus." : 'Pilih sesi yang sudah selesai.');
                redirect('/admin/chat?tab=selesai');
            case 'webhook':
                if (!ChatTelegram::enabled()) {
                    Session::flash('Isi token bot dan ID grup dulu.');
                } else {
                    $result = ChatTelegram::setWebhook();
                    Audit::add($admin, 'chat.webhook', 'settings:livechat-tg', ['ok' => !empty($result['ok'])]);
                    Session::flash(!empty($result['ok']) ? 'Webhook Telegram terpasang.' : 'Telegram menolak: ' . mb_substr((string) ($result['description'] ?? 'tidak ada jawaban'), 0, 150));
                }
                redirect('/admin/pengaturan?grup=livechat-tg');
            case 'tes-telegram':
                if (!ChatTelegram::enabled()) {
                    Session::flash('Isi token bot dan ID grup dulu.');
                } else {
                    // Hasil cek ditampilkan sekali di halaman pengaturan Telegram.
                    $_SESSION['tg_diag'] = ['at' => time(), 'rows' => ChatTelegram::diagnose()];
                }
                redirect('/admin/pengaturan?grup=livechat-tg#tg-cek');
            case 'hapus-log-telegram':
                ChatTelegram::clearErrors();
                Session::flash('Log error Telegram dikosongkan.');
                redirect('/admin/pengaturan?grup=livechat-tg#tg-log');
            default:
                throw new HttpException(400, 'Tindakan tidak dikenal.');
        }
    }

    /** Untuk bunyi notifikasi di semua halaman admin: pesan freelancer baru dan isi antrean. */
    public function notif(): void
    {
        $after = ctype_digit(query('setelah')) ? (int) query('setelah') : 0;
        $new = LiveChat::newForAdmin($after);
        $counts = self::counts();
        self::json(['ok' => true, 'last' => $new['last'], 'waiting' => $counts['menunggu'], 'queue' => $counts['antrean'],
            'items' => array_map(static fn (array $m): array => ['session' => (int) $m['session_id'], 'name' => $m['name'], 'text' => mb_strimwidth($m['message'] !== '' ? $m['message'] : '📎 ' . $m['attachment_name'], 0, 80, '…')], $new['items'])]);
    }

    public function file(int $id): void
    {
        $row = LiveChat::attachment($id) ?? throw new HttpException(404, 'Lampiran tidak ditemukan.');
        LiveChat::sendFile($row);
    }

    /** Jumlah per tab, juga dipakai sebagai lencana di menu admin. */
    public static function counts(): array
    {
        $row = Database::pdo()->query("SELECT
            COALESCE(SUM(s.status = 'open' AND s.mode = 'admin' AND (SELECT m.sender FROM chat_messages m WHERE m.session_id = s.id AND m.sender <> 'system' ORDER BY m.id DESC LIMIT 1) = 'user'), 0) AS menunggu,
            COALESCE(SUM(s.status = 'open'), 0) AS aktif,
            COALESCE(SUM(s.status = 'closed'), 0) AS selesai
            FROM chat_sessions s")->fetch();
        $row['antrean'] = (int) Database::pdo()->query("SELECT COUNT(*) FROM chat_queue WHERE status = 'waiting'")->fetchColumn();
        return array_map('intval', $row);
    }

    private static function sessions(string $tab): array
    {
        $where = ['menunggu' => "s.status = 'open' AND s.mode = 'admin' AND last.sender = 'user'", 'aktif' => "s.status = 'open'", 'selesai' => "s.status = 'closed'"][$tab];
        return Database::pdo()->query("SELECT s.*, u.name, u.email, last.message AS last_message, last.sender AS last_sender, last.id AS last_id
            FROM chat_sessions s JOIN users u ON u.id = s.user_id
            LEFT JOIN chat_messages last ON last.id = (SELECT m.id FROM chat_messages m WHERE m.session_id = s.id AND m.sender <> 'system' ORDER BY m.id DESC LIMIT 1)
            WHERE $where ORDER BY s.last_message_at DESC LIMIT 200")->fetchAll();
    }

    private static function queue(): array
    {
        return Database::pdo()->query("SELECT q.*, u.name, u.email FROM chat_queue q JOIN users u ON u.id = q.user_id WHERE q.status = 'waiting' ORDER BY q.id")->fetchAll();
    }

    private static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
