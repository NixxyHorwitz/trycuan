<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\Setting;

final class Session
{
    public static function start(): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.lazy_write', '1');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '200');
        session_set_save_handler(new DbSessionHandler(), true);
        $admin = Area::isAdmin();
        session_name($admin ? 'trycuan_admin' : 'trycuan_session');
        session_set_cookie_params([
            'path' => $admin ? AdminPath::base() : '/',
            'httponly' => true,
            'samesite' => $admin ? 'Strict' : 'Lax',
            'secure' => Http::secure(),
        ]);
        session_start();
        // Cookie yang tetap ada setelah browser ditutup diperpanjang selama sesi dipakai.
        if (!empty($_SESSION['uid']) && self::lasting() && ($_SESSION['cookie_until'] ?? 0) < time() + intdiv(self::ttl(), 2)) self::persist(self::ttl());
    }

    /** Lama sesi bertahan tanpa aktivitas, dalam detik. Diatur admin di Pengaturan > Sesi dan password. */
    public static function ttl(): int
    {
        if (empty($_SESSION['uid'])) return 7200;
        if (Area::isAdmin()) return max(1, Setting::int('session_admin_hours')) * 3600;
        return !empty($_SESSION['remember']) ? max(1, Setting::int('session_remember_days')) * 86400 : max(1, Setting::int('session_user_hours')) * 3600;
    }

    /** Admin dan freelancer yang memilih "Tetap masuk" memakai cookie yang bertahan setelah browser ditutup. */
    public static function lasting(): bool
    {
        return Area::isAdmin() || !empty($_SESSION['remember']);
    }

    public static function persist(int $seconds): void
    {
        $params = session_get_cookie_params();
        setcookie(session_name(), session_id(), ['expires' => time() + $seconds, 'path' => $params['path'], 'secure' => $params['secure'], 'httponly' => true, 'samesite' => $params['samesite']]);
        $_SESSION['cookie_until'] = time() + $seconds;
    }

    /** Hash ID sesi yang sedang dipakai, sama dengan kolom sessions.id. */
    public static function key(): string
    {
        return DbSessionHandler::key(session_id());
    }

    /** Mengakhiri semua sesi user, kecuali $keep (hash sesi). */
    public static function endUser(int $userId, ?string $keep = null): int
    {
        $st = Database::pdo()->prepare('DELETE FROM sessions WHERE user_id = ? AND id <> ?');
        $st->execute([$userId, $keep ?? '']);
        return $st->rowCount();
    }

    public static function flash(string $message): void
    {
        $_SESSION['flash'] = $message;
    }

    public static function takeFlash(): ?string
    {
        $message = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $message;
    }
}
