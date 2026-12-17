<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Sesi login yang masih berlaku, dari tabel sessions. */
final class LoginSession
{
    /** Sesi admin yang masih berlaku, terbaru dipakai lebih dulu. */
    public static function admins(): array
    {
        $st = Database::pdo()->prepare("SELECT s.id, s.user_id, s.ip, s.user_agent, s.created_at, s.login_at, s.last_seen_at, s.expires_at, u.name, u.email
            FROM sessions s JOIN users u ON u.id = s.user_id
            WHERE s.area = 'admin' AND u.role = 'admin' AND s.expires_at > ? ORDER BY s.last_seen_at DESC LIMIT 300");
        $st->execute([time()]);
        return $st->fetchAll();
    }

    public static function find(string $id): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/D', $id)) return null;
        $st = Database::pdo()->prepare('SELECT * FROM sessions WHERE id = ? AND expires_at > ?');
        $st->execute([$id, time()]);
        return $st->fetch() ?: null;
    }

    public static function end(string $id): void
    {
        Database::pdo()->prepare('DELETE FROM sessions WHERE id = ?')->execute([$id]);
    }

    /** @return array{browser: string, os: string, mobile: bool} dibaca dari user agent */
    public static function device(string $agent): array
    {
        $browser = 'Browser lain';
        foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'CriOS' => 'Chrome', 'FxiOS' => 'Firefox', 'Safari/' => 'Safari'] as $needle => $name) {
            if (str_contains($agent, $needle)) {
                $browser = $name;
                break;
            }
        }
        $os = 'Sistem lain';
        foreach (['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'] as $needle => $name) {
            if (str_contains($agent, $needle)) {
                $os = $name;
                break;
            }
        }
        return ['browser' => $browser, 'os' => $os, 'mobile' => (bool) preg_match('/Mobile|Android|iPhone|iPad/', $agent)];
    }
}
