<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Audit;
use App\Models\ThreadsAccount;
use App\Models\User;
use App\Services\Threads\ThreadsSource;

/** Tindakan admin terhadap user. */
final class UserAdmin
{
    public static function setStatus(int $userId, string $status, int $adminId, string $reason): void
    {
        $user = User::find($userId) ?? throw new VerificationException('User tidak ditemukan.');
        if ($user['role'] === 'admin') throw new VerificationException('Admin tidak bisa diblokir dari sini.');
        self::transaction(static function () use ($userId, $status, $adminId, $reason): void {
            Database::pdo()->prepare('UPDATE users SET status = ?, session_version = session_version + 1 WHERE id = ?')->execute([$status, $userId]);
            \App\Core\Session::endUser($userId);
            Audit::add($adminId, "user.$status", "user:$userId", ['reason' => $reason]);
        });
    }

    /** Username berganti: profil baru harus punya ID Threads yang sama. */
    public static function rename(int $userId, string $username, int $adminId, ThreadsSource $source): void
    {
        $account = ThreadsAccount::forUser($userId) ?? throw new VerificationException('User belum punya akun Threads.');
        $profile = $source->profile($username);
        if ($profile->pk !== $account['threads_pk']) throw new VerificationException("@$username adalah akun Threads yang berbeda.");
        self::transaction(static function () use ($account, $profile, $adminId, $userId): void {
            Database::pdo()->prepare('UPDATE threads_accounts SET username = ? WHERE id = ?')->execute([$profile->username, $account['id']]);
            Audit::add($adminId, 'threads.renamed', "user:$userId", ['before' => $account['username'], 'after' => $profile->username]);
        });
    }

    /** Hanya selama belum pernah ikut campaign, supaya riwayat fee tidak terputus. */
    public static function detach(int $userId, int $adminId, string $reason): void
    {
        $account = ThreadsAccount::forUser($userId) ?? throw new VerificationException('User belum punya akun Threads.');
        self::transaction(static function () use ($account, $userId, $adminId, $reason): void {
            $db = Database::pdo();
            $db->prepare('SELECT id FROM threads_accounts WHERE id = ? FOR UPDATE')->execute([$account['id']]);
            $st = $db->prepare('SELECT 1 FROM participations WHERE account_id = ? LIMIT 1');
            $st->execute([$account['id']]);
            if ($st->fetchColumn()) throw new VerificationException('Akun ini sudah ikut campaign, jadi tidak bisa dilepas.');
            $st = $db->prepare('SELECT 1 FROM clicks k JOIN short_links l ON l.id = k.short_link_id WHERE l.account_id = ? LIMIT 1');
            $st->execute([$account['id']]);
            if ($st->fetchColumn()) throw new VerificationException('Link akun ini sudah punya riwayat klik, jadi tidak bisa dilepas.');
            $db->prepare('DELETE FROM short_links WHERE account_id = ?')->execute([$account['id']]);
            $db->prepare('DELETE FROM threads_accounts WHERE id = ?')->execute([$account['id']]);
            Audit::add($adminId, 'threads.detached', "user:$userId", ['username' => $account['username'], 'pk' => $account['threads_pk'], 'reason' => $reason]);
        });
    }

    /** Batas sekali penyesuaian saldo, supaya salah ketik nol tidak jadi bencana. */
    public const ADJUST_MAX = 10_000_000;

    public static function updateProfile(int $userId, string $name, string $email, int $adminId): void
    {
        $user = self::freelancer($userId);
        $name = \App\Core\Validate::cleanName($name);
        $email = strtolower(trim($email));
        $error = \App\Core\Validate::name($name) ?? \App\Core\Validate::email($email);
        if ($error) throw new VerificationException($error);
        $other = User::findByEmail($email);
        if ($other && (int) $other['id'] !== $userId) throw new VerificationException('Email sudah dipakai akun lain.');
        if ($name === $user['name'] && $email === $user['email']) throw new VerificationException('Tidak ada yang berubah.');
        self::transaction(static function () use ($userId, $name, $email, $user, $adminId): void {
            Database::pdo()->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?')->execute([$name, $email, $userId]);
            $changes = [];
            if ($name !== $user['name']) $changes['name'] = ['before' => $user['name'], 'after' => $name];
            if ($email !== $user['email']) $changes['email'] = ['before' => $user['email'], 'after' => $email];
            Audit::add($adminId, 'user.updated', "user:$userId", $changes);
        });
    }

    /** Semua perangkat keluar, termasuk yang memilih "Tetap masuk". */
    public static function endSessions(int $userId, int $adminId): int
    {
        self::freelancer($userId);
        $count = 0;
        self::transaction(static function () use ($userId, $adminId, &$count): void {
            Database::pdo()->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([$userId]);
            $count = \App\Core\Session::endUser($userId);
            Audit::add($adminId, 'user.sessions_ended', "user:$userId", ['count' => $count]);
        });
        return $count;
    }

    /** Link reset dikirim ke email user. Admin tidak pernah melihat atau mengetik password user. */
    public static function sendReset(int $userId, int $adminId, PasswordReset $reset): void
    {
        $user = self::freelancer($userId);
        if ($user['status'] !== 'active') throw new VerificationException('Buka blokir dulu sebelum mengirim link reset.');
        $reset->request($user['email']);
        Audit::add($adminId, 'user.reset_sent', "user:$userId", []);
    }

    /**
     * Menambah atau mengurangi saldo dengan alasan yang terlihat oleh user.
     * $token mencegah klik ganda mencatat dua kali; saldo tidak boleh menjadi minus.
     */
    public static function adjustBalance(int $userId, int $amount, string $reason, string $token, int $adminId): void
    {
        self::freelancer($userId);
        if ($amount === 0 || abs($amount) > self::ADJUST_MAX) throw new VerificationException('Isi nominal selain nol, maksimal ' . rupiah(self::ADJUST_MAX) . '.');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 300) throw new VerificationException('Isi alasan 5 sampai 300 karakter. Alasan ini terlihat oleh user.');
        if (!preg_match('/^[0-9a-f]{32}$/D', $token)) throw new VerificationException('Formulir tidak valid. Muat ulang halaman.');
        self::transaction(static function () use ($userId, $amount, $reason, $token, $adminId): void {
            $db = Database::pdo();
            $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);
            $key = "adjust:$userId:$token";
            $st = $db->prepare('SELECT 1 FROM ledger WHERE idempotency_key = ?');
            $st->execute([$key]);
            if ($st->fetchColumn()) return;
            $balance = \App\Models\Ledger::balance($userId);
            if ($balance + $amount < 0) throw new VerificationException('Saldo tidak cukup. Saldo sekarang ' . rupiah($balance) . '.');
            \App\Models\Ledger::add($userId, 'adjust', $amount, $key, null, null, $reason);
            Audit::add($adminId, 'user.balance_adjusted', "user:$userId", ['amount' => $amount, 'before' => $balance, 'after' => $balance + $amount, 'reason' => $reason]);
        });
    }

    /** Membuka atau membatasi akses live chat. Sesi yang sedang terbuka tetap berjalan sampai ditutup. */
    public static function setChat(int $userId, bool $allow, int $adminId): void
    {
        self::freelancer($userId);
        Database::pdo()->prepare('UPDATE users SET can_chat = ? WHERE id = ?')->execute([(int) $allow, $userId]);
        Audit::add($adminId, $allow ? 'user.chat_allowed' : 'user.chat_blocked', "user:$userId", []);
    }

    public static function addNote(int $userId, string $body, int $adminId): void
    {
        self::freelancer($userId);
        $body = trim(str_replace("\r\n", "\n", $body));
        if (mb_strlen($body) < 2 || mb_strlen($body) > 1000) throw new VerificationException('Isi catatan 2 sampai 1.000 karakter.');
        Database::pdo()->prepare('INSERT INTO user_notes (user_id, admin_id, body) VALUES (?, ?, ?)')->execute([$userId, $adminId, $body]);
        Audit::add($adminId, 'user.note_added', "user:$userId", ['length' => mb_strlen($body)]);
    }

    public static function deleteNote(int $userId, int $noteId, int $adminId): void
    {
        $st = Database::pdo()->prepare('DELETE FROM user_notes WHERE id = ? AND user_id = ?');
        $st->execute([$noteId, $userId]);
        if (!$st->rowCount()) throw new VerificationException('Catatan tidak ditemukan.');
        Audit::add($adminId, 'user.note_deleted', "user:$userId", ['note' => $noteId]);
    }

    /** Blokir atau buka banyak user sekaligus. Admin dan user yang statusnya sudah sama dilewati. */
    public static function bulkStatus(array $ids, string $status, int $adminId, string $reason): int
    {
        $done = 0;
        foreach (array_unique(array_filter(array_map('intval', $ids))) as $id) {
            $user = User::find($id);
            if (!$user || $user['role'] !== 'freelancer' || $user['status'] === $status) continue;
            self::setStatus($id, $status, $adminId, $reason);
            $done++;
        }
        return $done;
    }

    private static function freelancer(int $userId): array
    {
        $user = User::find($userId) ?? throw new VerificationException('User tidak ditemukan.');
        if ($user['role'] !== 'freelancer') throw new VerificationException('Admin dikelola di halaman Tim admin.');
        return $user;
    }

    private static function transaction(callable $run): void
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $run();
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
