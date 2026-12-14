<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AdminPath;
use App\Core\Database;
use App\Core\Env;
use App\Core\Http;
use App\Models\Audit;
use App\Models\Setting;

/**
 * Live chat lewat grup forum Telegram: satu topik per sesi, admin membalas di topik itu.
 * Hanya pesan dari grup yang terdaftar yang diproses, dan webhook dilindungi token rahasia.
 */
final class ChatTelegram
{
    /** @var ?\Closure untuk tes: menerima (metode, parameter), mengembalikan jawaban API */
    public static ?\Closure $fake = null;

    public static function enabled(): bool
    {
        return Setting::secret('lc_tg_token') !== '' && Setting::str('lc_tg_chat_id') !== '';
    }

    /** Token rahasia webhook, diturunkan dari APP_KEY supaya tidak perlu disimpan. */
    public static function secret(): string
    {
        return substr(hash_hmac('sha256', 'telegram-livechat', Env::get('APP_KEY')), 0, 48);
    }

    public static function webhookUrl(): string
    {
        return Seo::base() . '/chat/telegram';
    }

    public static function setWebhook(): array
    {
        return self::api('setWebhook', ['url' => self::webhookUrl(), 'secret_token' => self::secret(), 'allowed_updates' => ['message', 'callback_query'], 'drop_pending_updates' => true]);
    }

    public static function openTopic(array $session): void
    {
        if (!self::enabled()) return;
        $chat = Setting::str('lc_tg_chat_id');
        $topic = self::api('createForumTopic', ['chat_id' => $chat, 'name' => mb_substr("{$session['name']} #{$session['id']}", 0, 120)]);
        $thread = $topic['result']['message_thread_id'] ?? null;
        if ($thread) Database::pdo()->prepare('UPDATE chat_sessions SET tg_thread_id = ? WHERE id = ?')->execute([$thread, $session['id']]);
        $intro = "💬 Sesi chat baru #{$session['id']}\n👤 {$session['name']}\n✉️ {$session['email']}\n🤖 Mode: " . ($session['mode'] === 'admin' ? 'Admin' : 'Asisten AI')
            . ($thread ? "\n\nBalas di topik ini untuk menjawab sebagai admin." : "\n\nGrup ini tidak memakai Topik: reply pesan yang berawalan #{$session['id']} untuk menjawab.");
        self::api('sendMessage', array_filter(['chat_id' => $chat, 'message_thread_id' => $thread, 'text' => $intro, 'reply_markup' => self::keyboard((int) $session['id'])]));
    }

    /** Meneruskan pesan ke topik sesi. */
    public static function forward(array $session, string $sender, string $text, ?array $file = null, ?string $adminName = null): void
    {
        if (!self::enabled()) return;
        $thread = self::thread((int) $session['id']);
        $label = ['user' => '👤 ' . ($session['name'] ?? 'User'), 'ai' => '🤖 AI', 'admin' => '👨‍💼 ' . ($adminName ?? 'Admin'), 'system' => 'ℹ️'][$sender] ?? $sender;
        $body = mb_substr($label . ($text !== '' ? "\n" . $text : ''), 0, 3900);
        $base = array_filter(['chat_id' => Setting::str('lc_tg_chat_id'), 'message_thread_id' => $thread]);
        if (!$thread) $body = "#{$session['id']} " . $body;
        if ($file) {
            $path = LiveChat::path($file['name']);
            $photo = (bool) preg_match('/\.(jpg|png|gif|webp)$/', $file['name']);
            self::api($photo ? 'sendPhoto' : 'sendDocument', $base + ['caption' => mb_substr($body, 0, 1000), $photo ? 'photo' : 'document' => new \CURLFile($path, '', $file['original'])], true);
            return;
        }
        self::api('sendMessage', $base + ['text' => $body]);
    }

    public static function closeTopic(array $session, string $note): void
    {
        if (!self::enabled() || !($thread = self::thread((int) $session['id']))) return;
        $chat = Setting::str('lc_tg_chat_id');
        self::api('sendMessage', ['chat_id' => $chat, 'message_thread_id' => $thread, 'text' => '🔒 ' . $note]);
        self::api('closeForumTopic', ['chat_id' => $chat, 'message_thread_id' => $thread]);
    }

    public static function deleteTopic(array $session): void
    {
        if (!self::enabled() || !($thread = self::thread((int) $session['id']))) return;
        self::api('deleteForumTopic', ['chat_id' => Setting::str('lc_tg_chat_id'), 'message_thread_id' => $thread]);
    }

    /** Pembaruan dari webhook Telegram. */
    public static function handle(array $update): void
    {
        $chat = Setting::str('lc_tg_chat_id');
        if (isset($update['callback_query'])) {
            $cb = $update['callback_query'];
            if ((string) ($cb['message']['chat']['id'] ?? '') !== $chat) return;
            self::api('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => self::callback((string) ($cb['data'] ?? ''), $cb['from'] ?? [])]);
            return;
        }
        $msg = $update['message'] ?? null;
        if (!is_array($msg) || (string) ($msg['chat']['id'] ?? '') !== $chat || !empty($msg['from']['is_bot'])) return;
        $text = trim((string) ($msg['text'] ?? $msg['caption'] ?? ''));
        $thread = $msg['message_thread_id'] ?? null;
        if ($text === '/lcpanel' || str_starts_with($text, '/lcpanel@')) {
            self::panel($thread);
            return;
        }
        if (str_starts_with($text, '/')) return;
        $session = null;
        if ($thread) {
            $st = Database::pdo()->prepare("SELECT id FROM chat_sessions WHERE tg_thread_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
            $st->execute([$thread]);
            $session = ($id = (int) $st->fetchColumn()) ? LiveChat::find($id) : null;
        }
        // Grup tanpa topik (atau topik umum): admin me-reply pesan bot yang memuat nomor sesi, misalnya "#123".
        $quoted = $msg['reply_to_message'] ?? null;
        if (!$session && is_array($quoted) && !empty($quoted['from']['is_bot'])
            && preg_match('/#(\d{1,18})\b/', (string) ($quoted['text'] ?? $quoted['caption'] ?? ''), $m)) {
            $found = LiveChat::find((int) $m[1]);
            $session = $found && $found['status'] === 'open' ? $found : null;
        }
        if (!$session) return;
        $file = self::download($msg);
        if ($text === '' && !$file) return;
        $name = trim((string) ($msg['from']['first_name'] ?? '')) ?: Setting::str('chat_admin_name');
        // Balasan admin otomatis mengambil alih dari AI.
        if ($session['mode'] === 'ai') LiveChat::switchMode($session, 'admin', 'admin');
        LiveChat::reply(LiveChat::find((int) $session['id']), mb_substr($name, 0, 40), $text, $file, true);
    }

    private static function callback(string $data, array $from): string
    {
        if (!preg_match('/^lc:(keep|close|ai|admin|del|toggle|stats):(\d{1,18})$/D', $data, $m)) return 'Tombol tidak dikenal.';
        [, $action, $id] = $m;
        $who = ['telegram' => (int) ($from['id'] ?? 0), 'name' => mb_substr((string) ($from['first_name'] ?? ''), 0, 40)];
        if ($action === 'toggle') {
            $on = Setting::int('livechat_enabled') !== 1;
            Setting::set('livechat_enabled', $on ? 1 : 0);
            Audit::add(null, 'settings.updated', 'settings:livechat', ['livechat_enabled' => ['after' => $on ? '1' : '0']] + $who);
            self::panel(null);
            return $on ? 'Live chat dibuka.' : 'Live chat ditutup.';
        }
        if ($action === 'stats') {
            self::panel(null);
            return 'Diperbarui.';
        }
        $session = LiveChat::find((int) $id);
        if (!$session) return 'Sesi tidak ditemukan.';
        try {
            switch ($action) {
                case 'keep':
                    Database::pdo()->prepare('UPDATE chat_sessions SET is_kept = 1 WHERE id = ?')->execute([$session['id']]);
                    Audit::add(null, 'chat.kept', "chat:$id", $who);
                    return 'Sesi tidak akan ditutup otomatis.';
                case 'close':
                    LiveChat::close($session, 'ditutup admin');
                    Audit::add(null, 'chat.closed', "chat:$id", $who);
                    return 'Sesi ditutup.';
                case 'ai':
                case 'admin':
                    LiveChat::switchMode($session, $action, 'admin');
                    return $action === 'ai' ? 'Dialihkan ke Asisten AI.' : 'Mode Admin aktif.';
                case 'del':
                    LiveChat::delete($session, null);
                    return 'Sesi dihapus.';
            }
        } catch (VerificationException $e) {
            return $e->getMessage();
        }
        return 'Selesai.';
    }

    private static function panel(?int $thread): void
    {
        $on = Setting::int('livechat_enabled') === 1;
        $queue = (int) Database::pdo()->query("SELECT COUNT(*) FROM chat_queue WHERE status = 'waiting'")->fetchColumn();
        $max = Setting::int('lc_max_active');
        $idle = Setting::int('lc_max_idle');
        $text = "🛠 Panel live chat\nStatus: " . ($on ? '🟢 Buka' : '🔴 Tutup')
            . "\nSesi aktif: " . LiveChat::openCount() . ($max ? " dari $max" : ' (tanpa batas)')
            . "\nAntrean: $queue\nTutup otomatis: " . ($idle ? "$idle menit diam" : 'tidak');
        self::api('sendMessage', array_filter(['chat_id' => Setting::str('lc_tg_chat_id'), 'message_thread_id' => $thread, 'text' => $text,
            'reply_markup' => ['inline_keyboard' => [[['text' => $on ? '🔴 Tutup live chat' : '🟢 Buka live chat', 'callback_data' => 'lc:toggle:0']], [['text' => '🔄 Perbarui', 'callback_data' => 'lc:stats:0']]]]]));
    }

    /** Foto atau dokumen dari admin di Telegram disimpan sebagai lampiran. */
    private static function download(array $msg): ?array
    {
        $fileId = isset($msg['photo']) ? (end($msg['photo'])['file_id'] ?? null) : ($msg['document']['file_id'] ?? null);
        if (!$fileId) return null;
        $info = self::api('getFile', ['file_id' => $fileId]);
        $path = $info['result']['file_path'] ?? '';
        if (!$path || (int) ($info['result']['file_size'] ?? 0) > LiveChat::MAX_FILE || !preg_match('#^[\w/.\-]+$#D', $path)) return null;
        $tmp = tempnam(sys_get_temp_dir(), 'tgc');
        $curl = curl_init('https://api.telegram.org/file/bot' . Setting::secret('lc_tg_token') . '/' . $path);
        $out = fopen($tmp, 'wb');
        curl_setopt_array($curl, Http::curlHttpsOnly() + [CURLOPT_FILE => $out, CURLOPT_TIMEOUT => 30, CURLOPT_MAXFILESIZE => LiveChat::MAX_FILE]);
        $ok = curl_exec($curl) && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200;
        fclose($out);
        if (!$ok) {
            @unlink($tmp);
            return null;
        }
        try {
            return LiveChat::keepFile($tmp, (string) ($msg['document']['file_name'] ?? basename($path)), false);
        } catch (VerificationException) {
            @unlink($tmp);
            return null;
        }
    }

    private static function keyboard(int $id): array
    {
        $rows = [];
        $panel = Seo::base() . AdminPath::base() . "/chat/$id";
        if (str_starts_with($panel, 'https://')) $rows[] = [['text' => '🖥 Buka di panel', 'url' => $panel]];
        $rows[] = [['text' => '📌 Keep', 'callback_data' => "lc:keep:$id"], ['text' => '🔒 Tutup', 'callback_data' => "lc:close:$id"], ['text' => '🗑 Hapus', 'callback_data' => "lc:del:$id"]];
        $rows[] = [['text' => '🤖 Mode AI', 'callback_data' => "lc:ai:$id"], ['text' => '👨‍💼 Mode Admin', 'callback_data' => "lc:admin:$id"]];
        return ['inline_keyboard' => $rows];
    }

    private static function thread(int $sessionId): ?int
    {
        $st = Database::pdo()->prepare('SELECT tg_thread_id FROM chat_sessions WHERE id = ?');
        $st->execute([$sessionId]);
        $id = $st->fetchColumn();
        return $id ? (int) $id : null;
    }

    private static function api(string $method, array $params, bool $multipart = false): array
    {
        if (self::$fake) {
            $data = (self::$fake)($method, $params);
            if (empty($data['ok'])) self::log($method, (string) ($data['description'] ?? 'tidak ada jawaban'));
            return $data;
        }
        $token = Setting::secret('lc_tg_token');
        if ($token === '') return ['ok' => false];
        $curl = curl_init("https://api.telegram.org/bot$token/$method");
        curl_setopt_array($curl, Http::curlHttpsOnly() + [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => $multipart ? 30 : 10,
            CURLOPT_HTTPHEADER => $multipart ? [] : ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $multipart ? $params : json_encode($params, JSON_UNESCAPED_UNICODE),
        ]);
        $raw = curl_exec($curl);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || empty($data['ok'])) {
            $why = (string) ($data['description'] ?? (curl_error($curl) ?: 'tidak ada jawaban'));
            error_log("Telegram $method gagal: " . mb_substr($why, 0, 120));
            self::log($method, $why);
        }
        return is_array($data) ? $data : ['ok' => false, 'description' => curl_error($curl) ?: 'Tidak ada jawaban dari Telegram'];
    }

    private const LOG_KEY = 'lc_tg_log';

    /** Menyimpan 20 kegagalan terakhir supaya terlihat di Pengaturan, grup Telegram. */
    public static function log(string $method, string $error): void
    {
        try {
            $rows = self::errors();
            array_unshift($rows, ['at' => time(), 'method' => $method, 'error' => mb_substr($error, 0, 300)]);
            Database::pdo()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
                ->execute([self::LOG_KEY, json_encode(array_slice($rows, 0, 20), JSON_UNESCAPED_UNICODE)]);
        } catch (\PDOException) {
            // Log gagal disimpan tidak boleh menggagalkan chat.
        }
    }

    /** @return list<array{at:int, method:string, error:string}> */
    public static function errors(): array
    {
        $st = Database::pdo()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $st->execute([self::LOG_KEY]);
        $rows = json_decode((string) $st->fetchColumn(), true);
        return is_array($rows) ? $rows : [];
    }

    public static function clearErrors(): void
    {
        Database::pdo()->prepare('DELETE FROM settings WHERE setting_key = ?')->execute([self::LOG_KEY]);
    }

    /**
     * Memeriksa setiap syarat topik satu per satu, termasuk membuat lalu menghapus topik uji.
     *
     * @return list<array{0:bool, 1:string, 2:string}> [lulus, syarat, keterangan]
     */
    public static function diagnose(): array
    {
        $out = [];
        $me = self::api('getMe', []);
        $out[] = [!empty($me['ok']), 'Token bot', !empty($me['ok']) ? '@' . ($me['result']['username'] ?? '?') : (string) ($me['description'] ?? 'Token ditolak')];
        if (empty($me['ok'])) return $out;
        $chatId = Setting::str('lc_tg_chat_id');
        $chat = self::api('getChat', ['chat_id' => $chatId]);
        $out[] = [!empty($chat['ok']), 'Grup ditemukan', !empty($chat['ok']) ? (string) ($chat['result']['title'] ?? $chatId) : (string) ($chat['description'] ?? 'Bot belum ada di grup atau ID salah') . '. ID grup harus diawali -100.'];
        if (empty($chat['ok'])) return $out;
        $forum = !empty($chat['result']['is_forum']);
        $out[] = [$forum, 'Topik aktif di grup', $forum ? 'Grup forum' : 'Aktifkan Topics di pengaturan grup. Tanpa topik, admin membalas dengan reply pesan bot.'];
        $member = self::api('getChatMember', ['chat_id' => $chatId, 'user_id' => $me['result']['id']]);
        $m = $member['result'] ?? [];
        $admin = in_array($m['status'] ?? '', ['administrator', 'creator'], true);
        $out[] = [$admin, 'Bot menjadi admin', $admin ? 'Ya' : 'Jadikan bot admin grup.'];
        $manage = ($m['status'] ?? '') === 'creator' || !empty($m['can_manage_topics']);
        if ($admin) $out[] = [$manage, 'Izin kelola topik', $manage ? 'Ya' : 'Edit admin bot, nyalakan Manage Topics.'];
        if ($forum && $admin && $manage) {
            $topic = self::api('createForumTopic', ['chat_id' => $chatId, 'name' => 'Tes koneksi TryCuan']);
            $id = $topic['result']['message_thread_id'] ?? null;
            $out[] = [(bool) $id, 'Membuat topik uji', $id ? 'Berhasil, topik uji langsung dihapus.' : (string) ($topic['description'] ?? 'Gagal')];
            if ($id) self::api('deleteForumTopic', ['chat_id' => $chatId, 'message_thread_id' => $id]);
        }
        $hook = self::api('getWebhookInfo', []);
        $url = (string) ($hook['result']['url'] ?? '');
        $hookOk = $url === self::webhookUrl();
        $last = (string) ($hook['result']['last_error_message'] ?? '');
        $out[] = [$hookOk && $last === '', 'Webhook', $hookOk ? ($last !== '' ? 'Terpasang, error terakhir: ' . $last : 'Terpasang') : ($url === '' ? 'Belum dipasang' : 'Mengarah ke alamat lain: ' . $url)];
        return $out;
    }
}
