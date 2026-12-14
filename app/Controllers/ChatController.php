<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\View;
use App\Models\Setting;
use App\Services\ChatTelegram;
use App\Services\LiveChat;
use App\Services\VerificationException;

/** Live chat freelancer. Halaman memuat pesan awal; sisanya lewat JSON. */
final class ChatController
{
    public function page(): void
    {
        $user = Auth::user();
        $session = LiveChat::current((int) $user['id']);
        $messages = $session ? LiveChat::messages((int) $session['id']) : [];
        if ($messages) LiveChat::markUserSeen((int) $session['id'], (int) end($messages)['id']);
        View::render('chat', [
            'title' => 'Live chat', 'active' => 'chat',
            'enabled' => LiveChat::enabled() || $session !== null,
            'blocked' => (int) ($user['can_chat'] ?? 1) !== 1 && $session === null,
            'modes' => LiveChat::modes(),
            'session' => $session,
            'messages' => array_map([self::class, 'present'], $messages),
            'offline' => Setting::str('lc_offline_msg'),
        ], 'app');
    }

    public function start(): void
    {
        $user = Auth::user();
        try {
            $result = LiveChat::start($user, post('mode'));
        } catch (VerificationException $e) {
            self::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        if (isset($result['queue'])) self::json(['ok' => true, 'queued' => true] + $result['queue']);
        self::json(['ok' => true] + self::session($result['session']));
    }

    public function queue(): void
    {
        $state = LiveChat::queue((int) Auth::user()['id']);
        if ($state['status'] === 'ready') self::json(['ok' => true, 'status' => 'ready'] + self::session($state['session']));
        self::json(['ok' => true] + $state);
    }

    public function cancel(): void
    {
        LiveChat::cancelQueue((int) Auth::user()['id']);
        self::json(['ok' => true]);
    }

    public function send(): void
    {
        $user = Auth::user();
        $session = self::own();
        if (!RateLimiter::hit('chat-send:' . $user['id'], 30, 60)) self::json(['ok' => false, 'error' => 'Terlalu cepat. Tunggu sebentar sebelum mengirim lagi.'], 429);
        $file = ($_FILES['lampiran']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : $_FILES['lampiran'];
        try {
            $new = LiveChat::send($session, post('pesan'), $file);
        } catch (VerificationException $e) {
            self::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        self::json(['ok' => true, 'messages' => array_map([self::class, 'present'], $new)]);
    }

    public function poll(): void
    {
        $session = LiveChat::current((int) Auth::user()['id']);
        $after = ctype_digit(query('setelah')) ? (int) query('setelah') : 0;
        if (!$session) {
            // Sesi baru saja ditutup: kirim pesan terakhirnya supaya alasan penutupan terlihat.
            $last = \App\Core\Database::pdo()->prepare('SELECT id FROM chat_sessions WHERE user_id = ? ORDER BY id DESC LIMIT 1');
            $last->execute([(int) Auth::user()['id']]);
            $id = (int) $last->fetchColumn();
            self::json(['ok' => true, 'status' => 'closed', 'messages' => $id ? array_map([self::class, 'present'], LiveChat::messages($id, $after, 50)) : []]);
        }
        if (random_int(1, 20) === 1) LiveChat::maintain();
        $messages = LiveChat::messages((int) $session['id'], $after, 50);
        if ($messages) LiveChat::markUserSeen((int) $session['id'], (int) end($messages)['id']);
        self::json(['ok' => true, 'status' => 'open', 'mode' => $session['mode'], 'messages' => array_map([self::class, 'present'], $messages)]);
    }

    /** Untuk tombol chat mengambang: jumlah balasan admin yang belum dilihat. */
    public function notif(): void
    {
        self::json(['ok' => true] + LiveChat::unreadForUser((int) Auth::user()['id']));
    }

    public function mode(): void
    {
        try {
            $msg = LiveChat::switchMode(self::own(), post('mode'), 'user');
        } catch (VerificationException $e) {
            self::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        self::json(['ok' => true, 'mode' => post('mode'), 'messages' => $msg ? [self::present($msg)] : []]);
    }

    public function close(): void
    {
        $session = LiveChat::current((int) Auth::user()['id']);
        if ($session) LiveChat::close($session, 'ditutup oleh freelancer');
        self::json(['ok' => true]);
    }

    public function file(int $id): void
    {
        $row = LiveChat::attachment($id);
        if (!$row || (int) $row['user_id'] !== (int) Auth::user()['id']) throw new HttpException(404, 'Lampiran tidak ditemukan.');
        LiveChat::sendFile($row);
    }

    /** Webhook Telegram. Hanya diterima dengan token rahasia yang dipasang saat setWebhook. */
    public function telegram(): void
    {
        $token = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
        if (!ChatTelegram::enabled() || !hash_equals(ChatTelegram::secret(), $token)) throw new HttpException(403, 'Ditolak.');
        $update = json_decode((string) file_get_contents('php://input'), true);
        if (is_array($update)) {
            try {
                ChatTelegram::handle($update);
            } catch (\Throwable $e) {
                // Telegram mengulang kiriman bila tidak dijawab 200; kesalahan cukup dicatat.
                error_log('Webhook Telegram gagal: ' . $e);
            }
        }
        self::json(['ok' => true]);
    }

    /** Bentuk pesan untuk tampilan. Lampiran lewat alamat yang memeriksa pemiliknya. */
    public static function present(array $m, string $files = '/chat/lampiran/'): array
    {
        $name = (string) ($m['attachment_name'] ?? '');
        return [
            'id' => (int) $m['id'], 'sender' => $m['sender'], 'name' => $m['admin_name'] ?? null, 'text' => $m['message'],
            'file' => !empty($m['has_file']) ? $files . (int) $m['id'] : null, 'file_name' => $name ?: null,
            'image' => (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', $name), 'time' => date('H:i', strtotime($m['created_at'])),
        ];
    }

    private static function session(array $session): array
    {
        return ['session' => (int) $session['id'], 'mode' => $session['mode'], 'messages' => array_map([self::class, 'present'], LiveChat::messages((int) $session['id']))];
    }

    private static function own(): array
    {
        return LiveChat::current((int) Auth::user()['id']) ?? self::json(['ok' => false, 'error' => 'Sesi chat sudah berakhir. Mulai chat baru.', 'closed' => true], 409);
    }

    private static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
