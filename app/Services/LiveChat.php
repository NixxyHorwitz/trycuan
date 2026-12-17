<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Audit;
use App\Models\Setting;

/**
 * Live chat freelancer: satu sesi terbuka per user, mode Asisten AI atau Admin,
 * antrean saat sesi aktif penuh, dan penutupan otomatis saat sesi lama diam.
 */
final class LiveChat
{
    public const MAX_TEXT = 2000;
    public const MAX_FILE = 5 * 1024 * 1024;
    /** Jenis lampiran yang diterima, dicek dari isi berkas, bukan nama. */
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'application/zip' => 'zip', 'application/x-rar' => 'rar', 'application/vnd.rar' => 'rar'];

    public static function enabled(): bool
    {
        return Setting::int('livechat_enabled') === 1 && self::modes() !== [];
    }

    /** @return list<'ai'|'admin'> mode yang sedang dibuka */
    public static function modes(): array
    {
        $modes = [];
        if (Setting::int('chat_ai_enabled') === 1) $modes[] = 'ai';
        if (Setting::int('chat_admin_enabled') === 1) $modes[] = 'admin';
        return $modes;
    }

    public static function attachments(): bool
    {
        return Setting::int('lc_attachment_enabled') === 1;
    }

    /** Sesi terbuka milik user. */
    public static function current(int $userId): ?array
    {
        $st = Database::pdo()->prepare("SELECT * FROM chat_sessions WHERE user_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
        $st->execute([$userId]);
        return $st->fetch() ?: null;
    }

    public static function find(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT s.*, u.name, u.email FROM chat_sessions s JOIN users u ON u.id = s.user_id WHERE s.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /**
     * Memulai chat. Kalau sudah ada sesi terbuka, itu yang dipakai.
     * @return array{session?: array, queue?: array{position: int}}
     */
    public static function start(array $user, string $mode): array
    {
        self::maintain();
        $id = (int) $user['id'];
        if ($open = self::current($id)) return ['session' => $open];
        if (!self::enabled()) throw new VerificationException(Setting::str('lc_offline_msg'));
        if ((int) ($user['can_chat'] ?? 1) !== 1) throw new VerificationException('Akses live chat untuk akun ini dibatasi admin.');
        if (!in_array($mode, self::modes(), true)) $mode = self::modes()[0];

        $max = Setting::int('lc_max_active');
        $db = Database::pdo();
        if ($max > 0 && self::openCount() >= $max) {
            $st = $db->prepare("SELECT id FROM chat_queue WHERE user_id = ? AND status = 'waiting' LIMIT 1");
            $st->execute([$id]);
            $queueId = (int) $st->fetchColumn();
            if (!$queueId) {
                $db->prepare('INSERT INTO chat_queue (user_id, mode) VALUES (?, ?)')->execute([$id, $mode]);
                $queueId = (int) $db->lastInsertId();
            }
            return ['queue' => self::queuePosition($queueId)];
        }
        return ['session' => self::open($id, $mode)];
    }

    /** Status antrean user. @return array{status: string, position?: int, session?: array} */
    public static function queue(int $userId): array
    {
        self::maintain();
        if ($open = self::current($userId)) return ['status' => 'ready', 'session' => $open];
        $st = Database::pdo()->prepare("SELECT id FROM chat_queue WHERE user_id = ? AND status = 'waiting' ORDER BY id DESC LIMIT 1");
        $st->execute([$userId]);
        $queueId = (int) $st->fetchColumn();
        if (!$queueId) return ['status' => 'cancelled'];
        Database::pdo()->prepare('UPDATE chat_queue SET last_ping_at = NOW() WHERE id = ?')->execute([$queueId]);
        return ['status' => 'waiting'] + self::queuePosition($queueId);
    }

    public static function cancelQueue(int $userId): void
    {
        Database::pdo()->prepare("UPDATE chat_queue SET status = 'cancelled' WHERE user_id = ? AND status = 'waiting'")->execute([$userId]);
    }

    /** @return list<array> pesan setelah ID tertentu */
    public static function messages(int $sessionId, int $after = 0, int $limit = 200): array
    {
        $st = Database::pdo()->prepare("SELECT id, sender, admin_name, message, attachment_name, IF(attachment IS NULL, 0, 1) AS has_file, created_at FROM chat_messages WHERE session_id = ? AND id > ? ORDER BY id LIMIT $limit");
        $st->execute([$sessionId, $after]);
        return $st->fetchAll();
    }

    /**
     * Pesan dari freelancer. Di mode AI, balasan AI langsung dibuat.
     * @param array|null $file entri $_FILES
     * @return list<array> pesan baru (pesan user, lalu balasan AI bila ada)
     */
    public static function send(array $session, string $text, ?array $file): array
    {
        if ($session['status'] !== 'open') throw new VerificationException('Sesi ini sudah ditutup. Mulai chat baru.');
        $text = self::clean($text);
        $stored = $file ? self::store($file) : null;
        if ($text === '' && !$stored) throw new VerificationException('Tulis pesan atau pilih lampiran.');
        $userMsg = self::add((int) $session['id'], 'user', $text, null, $stored);
        ChatTelegram::forward($session, 'user', $text, $stored);
        $new = [$userMsg];
        if ($session['mode'] === 'ai' && Setting::int('chat_ai_enabled') === 1) {
            $reply = ChatAi::reply((int) $session['id'], $text === '' ? 'Saya mengirim lampiran.' : null);
            $new[] = self::add((int) $session['id'], 'ai', $reply);
            ChatTelegram::forward($session, 'ai', $reply);
        }
        return $new;
    }

    /** Balasan admin dari panel atau Telegram. */
    public static function reply(array $session, string $adminName, string $text, ?array $stored = null, bool $fromTelegram = false): array
    {
        if ($session['status'] !== 'open') throw new VerificationException('Sesi ini sudah ditutup.');
        $text = self::clean($text);
        if ($text === '' && !$stored) throw new VerificationException('Tulis balasan atau pilih lampiran.');
        $msg = self::add((int) $session['id'], 'admin', $text, $adminName, $stored);
        if (!$fromTelegram) ChatTelegram::forward($session, 'admin', $text, $stored, $adminName);
        return $msg;
    }

    public static function switchMode(array $session, string $mode, string $by): array
    {
        if (!in_array($mode, ['ai', 'admin'], true)) throw new VerificationException('Mode tidak dikenal.');
        if ($by === 'user' && !in_array($mode, self::modes(), true)) throw new VerificationException('Mode ini sedang tidak tersedia.');
        if ($session['status'] !== 'open') throw new VerificationException('Sesi ini sudah ditutup.');
        if ($session['mode'] === $mode) return [];
        Database::pdo()->prepare('UPDATE chat_sessions SET mode = ? WHERE id = ?')->execute([$mode, $session['id']]);
        $note = $mode === 'admin'
            ? ($by === 'admin' ? 'Admin mengambil alih percakapan.' : 'Beralih ke Mode Admin. Tim kami akan segera membalas.')
            : ($by === 'admin' ? 'Admin mengalihkan ke Asisten AI.' : 'Beralih ke Mode Asisten AI.');
        $msg = self::add((int) $session['id'], 'system', $note);
        ChatTelegram::forward($session, 'system', $note);
        return $msg;
    }

    public static function close(array $session, string $reason = '', ?int $adminId = null): void
    {
        if ($session['status'] !== 'open') return;
        $reason = mb_substr(self::clean($reason), 0, 300);
        $note = $reason !== '' ? "Sesi chat ditutup. Alasan: $reason" : 'Sesi chat ditutup.';
        Database::pdo()->prepare("UPDATE chat_sessions SET status = 'closed', close_reason = ?, closed_at = NOW() WHERE id = ?")->execute([$reason ?: null, $session['id']]);
        self::add((int) $session['id'], 'system', $note);
        ChatTelegram::closeTopic($session, $note);
        if ($adminId) Audit::add($adminId, 'chat.closed', 'chat:' . $session['id'], ['reason' => $reason]);
        self::admit();
    }

    public static function keep(array $session, bool $keep, int $adminId): void
    {
        Database::pdo()->prepare('UPDATE chat_sessions SET is_kept = ? WHERE id = ?')->execute([(int) $keep, $session['id']]);
        Audit::add($adminId, $keep ? 'chat.kept' : 'chat.unkept', 'chat:' . $session['id'], []);
    }

    /** Menghapus sesi beserta pesan dan lampirannya. */
    public static function delete(array $session, ?int $adminId): void
    {
        $st = Database::pdo()->prepare('SELECT attachment FROM chat_messages WHERE session_id = ? AND attachment IS NOT NULL');
        $st->execute([$session['id']]);
        $files = $st->fetchAll(\PDO::FETCH_COLUMN);
        ChatTelegram::deleteTopic($session);
        Database::pdo()->prepare('DELETE FROM chat_sessions WHERE id = ?')->execute([$session['id']]);
        foreach ($files as $name) @unlink(self::path($name));
        Audit::add($adminId, 'chat.deleted', 'chat:' . $session['id'], ['user' => (int) $session['user_id']]);
        self::admit();
    }

    /** Masukkan antrean terdepan ke sesi bila ada tempat. Dipakai juga oleh tombol admin. */
    public static function admit(?int $queueId = null): ?array
    {
        $db = Database::pdo();
        $max = Setting::int('lc_max_active');
        if ($queueId === null && $max > 0 && self::openCount() >= $max) return null;
        $st = $db->prepare("SELECT * FROM chat_queue WHERE status = 'waiting'" . ($queueId ? ' AND id = ?' : '') . ' ORDER BY id LIMIT 1');
        $st->execute($queueId ? [$queueId] : []);
        $row = $st->fetch();
        if (!$row) return null;
        $session = self::current((int) $row['user_id']) ?? self::open((int) $row['user_id'], $row['mode']);
        $db->prepare("UPDATE chat_queue SET status = 'ready', session_id = ? WHERE id = ?")->execute([$session['id'], $row['id']]);
        return $session;
    }

    /** Pembersihan ringan: dijalankan saat chat dimulai atau diperiksa, tanpa perlu cron. */
    public static function maintain(): void
    {
        $db = Database::pdo();
        $idle = Setting::int('lc_max_idle');
        if ($idle > 0) {
            $st = $db->prepare("SELECT * FROM chat_sessions WHERE status = 'open' AND is_kept = 0 AND last_message_at < NOW() - INTERVAL ? MINUTE LIMIT 50");
            $st->execute([$idle]);
            foreach ($st->fetchAll() as $stale) self::close($stale, "tidak ada aktivitas selama $idle menit");
        }
        // Tab ditutup saat antre: tidak lagi memeriksa antrean.
        $db->exec("UPDATE chat_queue SET status = 'cancelled' WHERE status = 'waiting' AND last_ping_at < NOW() - INTERVAL 60 SECOND");
        self::admit();
    }

    /** Freelancer sudah melihat pesan sampai ID ini. */
    public static function markUserSeen(int $sessionId, int $messageId): void
    {
        if ($messageId > 0) Database::pdo()->prepare('UPDATE chat_sessions SET user_seen_id = GREATEST(user_seen_id, ?) WHERE id = ?')->execute([$messageId, $sessionId]);
    }

    /** @return array{unread: int, last: int} balasan admin yang belum dilihat freelancer */
    public static function unreadForUser(int $userId): array
    {
        $st = Database::pdo()->prepare("SELECT COUNT(m.id) AS unread, COALESCE(MAX(m.id), 0) AS last FROM chat_sessions s
            LEFT JOIN chat_messages m ON m.session_id = s.id AND m.sender = 'admin' AND m.id > s.user_seen_id
            WHERE s.user_id = ? AND s.status = 'open'");
        $st->execute([$userId]);
        return array_map('intval', $st->fetch() ?: ['unread' => 0, 'last' => 0]);
    }

    /**
     * Pesan freelancer baru sejak ID tertentu, untuk bunyi notifikasi admin.
     * @return array{last: int, items: list<array>}
     */
    public static function newForAdmin(int $after): array
    {
        $db = Database::pdo();
        $last = (int) $db->query("SELECT COALESCE(MAX(id), 0) FROM chat_messages WHERE sender = 'user'")->fetchColumn();
        if ($after <= 0 || $last <= $after) return ['last' => $last, 'items' => []];
        $st = $db->prepare("SELECT m.id, m.session_id, m.message, m.attachment_name, u.name FROM chat_messages m JOIN chat_sessions s ON s.id = m.session_id JOIN users u ON u.id = s.user_id
            WHERE m.sender = 'user' AND m.id > ? ORDER BY m.id DESC LIMIT 5");
        $st->execute([$after]);
        return ['last' => $last, 'items' => $st->fetchAll()];
    }

    public static function openCount(): int
    {
        return (int) Database::pdo()->query("SELECT COUNT(*) FROM chat_sessions WHERE status = 'open'")->fetchColumn();
    }

    /** Lampiran milik sebuah pesan, untuk diunduh pemilik sesi atau admin. */
    public static function attachment(int $messageId): ?array
    {
        $st = Database::pdo()->prepare('SELECT m.attachment, m.attachment_name, s.user_id FROM chat_messages m JOIN chat_sessions s ON s.id = m.session_id WHERE m.id = ? AND m.attachment IS NOT NULL');
        $st->execute([$messageId]);
        return $st->fetch() ?: null;
    }

    public static function sendFile(array $row): never
    {
        $path = self::path($row['attachment']);
        if (!is_file($path)) throw new \App\Core\HttpException(404, 'Lampiran tidak ditemukan.');
        $ext = pathinfo($row['attachment'], PATHINFO_EXTENSION);
        $type = array_search($ext, self::TYPES, true) ?: 'application/octet-stream';
        $inline = str_starts_with($type, 'image/') && $ext !== 'svg';
        header('Content-Type: ' . $type);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'");
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\w.\-]+/', '_', (string) ($row['attachment_name'] ?: basename($path))) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }

    /**
     * Menyimpan lampiran di luar folder publik. Jenis dicek dari isi berkas.
     * @return array{name: string, original: string}
     */
    public static function store(array $file): array
    {
        if (!self::attachments()) throw new VerificationException('Lampiran sedang dinonaktifkan.');
        $tmp = $file['tmp_name'] ?? '';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) throw new VerificationException('Lampiran gagal diunggah.');
        return self::keepFile($tmp, (string) ($file['name'] ?? 'lampiran'), true);
    }

    /** @return array{name: string, original: string} */
    public static function keepFile(string $tmp, string $original, bool $uploaded): array
    {
        if (filesize($tmp) > self::MAX_FILE) throw new VerificationException('Ukuran lampiran maksimal 5 MB.');
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $ext = self::TYPES[$mime] ?? null;
        if (!$ext) throw new VerificationException('Lampiran harus gambar, PDF, ZIP, atau RAR.');
        $dir = ROOT . '/storage/chat/' . date('Y-m');
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $name = date('Y-m') . '/' . bin2hex(random_bytes(12)) . ".$ext";
        $ok = $uploaded ? move_uploaded_file($tmp, ROOT . "/storage/chat/$name") : rename($tmp, ROOT . "/storage/chat/$name");
        if (!$ok) throw new \RuntimeException('Gagal menyimpan lampiran');
        $clean = trim((string) preg_replace('/[^\p{L}\p{N}._\- ]+/u', '', mb_substr($original, 0, 100)));
        return ['name' => $name, 'original' => $clean !== '' ? $clean : "lampiran.$ext"];
    }

    public static function path(string $name): string
    {
        if (!preg_match('#^\d{4}-\d{2}/[0-9a-f]{24}\.[a-z]{3,4}$#D', $name)) return ROOT . '/storage/chat/tidak-ada';
        return ROOT . '/storage/chat/' . $name;
    }

    public static function add(int $sessionId, string $sender, string $text, ?string $adminName = null, ?array $file = null): array
    {
        $db = Database::pdo();
        $db->prepare('INSERT INTO chat_messages (session_id, sender, admin_name, message, attachment, attachment_name) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$sessionId, $sender, $adminName, $text, $file['name'] ?? null, $file['original'] ?? null]);
        $id = (int) $db->lastInsertId();
        $db->prepare('UPDATE chat_sessions SET last_message_at = NOW() WHERE id = ?')->execute([$sessionId]);
        return ['id' => $id, 'sender' => $sender, 'admin_name' => $adminName, 'message' => $text, 'attachment_name' => $file['original'] ?? null, 'has_file' => $file ? 1 : 0, 'created_at' => date('Y-m-d H:i:s')];
    }

    private static function open(int $userId, string $mode): array
    {
        $db = Database::pdo();
        $db->prepare('INSERT INTO chat_sessions (user_id, mode) VALUES (?, ?)')->execute([$userId, $mode]);
        $id = (int) $db->lastInsertId();
        self::add($id, 'system', Setting::str('chat_welcome_msg'));
        $session = self::find($id);
        ChatTelegram::openTopic($session);
        return $session;
    }

    /** @return array{position: int, ahead: int} */
    private static function queuePosition(int $queueId): array
    {
        $st = Database::pdo()->prepare("SELECT COUNT(*) FROM chat_queue WHERE status = 'waiting' AND id <= ?");
        $st->execute([$queueId]);
        $position = max(1, (int) $st->fetchColumn());
        return ['position' => $position, 'ahead' => $position - 1];
    }

    private static function clean(string $text): string
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        $text = (string) preg_replace('/[^\P{C}\n\t]+/u', '', $text);
        if (mb_strlen($text) > self::MAX_TEXT) throw new VerificationException('Pesan maksimal ' . self::MAX_TEXT . ' karakter.');
        return $text;
    }
}
