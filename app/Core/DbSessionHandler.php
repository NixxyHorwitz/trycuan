<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Penyimpan sesi di tabel sessions. Umur sesi ditentukan Session::ttl(), bukan gc_maxlifetime,
 * jadi sesi tidak hilang karena pembersihan berkas sesi oleh PHP atau aplikasi lain di server.
 */
final class DbSessionHandler implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $st = Database::pdo()->prepare('SELECT data FROM sessions WHERE id = ? AND expires_at > ?');
        $st->execute([self::key($id), time()]);
        $data = $st->fetchColumn();
        return $data === false ? '' : (string) $data;
    }

    public function write(string $id, string $data): bool
    {
        // Pengunjung tanpa isi sesi tidak perlu baris.
        if ($data === '' && !$this->validateId($id)) return true;
        $login = (int) ($_SESSION['login_at'] ?? 0);
        Database::pdo()->prepare('INSERT INTO sessions (id, area, user_id, data, ip, user_agent, login_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), data = VALUES(data), ip = VALUES(ip), user_agent = VALUES(user_agent), login_at = VALUES(login_at), expires_at = VALUES(expires_at), last_seen_at = NOW()')
            ->execute([self::key($id), Area::role(), isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : null, $data, self::ip(), self::agent(), $login ? date('Y-m-d H:i:s', $login) : null, time() + Session::ttl()]);
        return true;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        Database::pdo()->prepare('UPDATE sessions SET expires_at = ?, ip = ?, last_seen_at = NOW() WHERE id = ?')->execute([time() + Session::ttl(), self::ip(), self::key($id)]);
        return true;
    }

    public function validateId(string $id): bool
    {
        $st = Database::pdo()->prepare('SELECT 1 FROM sessions WHERE id = ? AND expires_at > ?');
        $st->execute([self::key($id), time()]);
        return (bool) $st->fetchColumn();
    }

    public function destroy(string $id): bool
    {
        Database::pdo()->prepare('DELETE FROM sessions WHERE id = ?')->execute([self::key($id)]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $st = Database::pdo()->prepare('DELETE FROM sessions WHERE expires_at < ?');
        $st->execute([time()]);
        return $st->rowCount();
    }

    public static function key(string $id): string
    {
        return hash('sha256', $id);
    }

    /** IP hanya dicatat untuk sesi admin, supaya admin bisa mengenali perangkatnya. */
    private static function ip(): string
    {
        return Area::isAdmin() ? ClientIp::current() : '';
    }

    private static function agent(): string
    {
        return mb_strcut(preg_replace('/[\p{C}]+/u', ' ', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) ?? '', 0, 255);
    }
}
