<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Announcement
{
    public static function published(int $limit = 30): array
    {
        return Database::pdo()->query("SELECT * FROM announcements WHERE status = 'published' ORDER BY id DESC LIMIT $limit")->fetchAll();
    }

    public static function all(): array
    {
        return Database::pdo()->query('SELECT a.*, u.name, (SELECT COUNT(*) FROM announcement_views v WHERE v.announcement_id = a.id) AS readers
            FROM announcements a LEFT JOIN users u ON u.id = a.created_by ORDER BY a.id DESC LIMIT 100')->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $st = Database::pdo()->prepare("SELECT * FROM announcements WHERE id = ? AND status = 'published'");
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Dibaca satu kali per user; membuka ulang tidak menambah hitungan. */
    public static function view(int $id, int $userId): void
    {
        Database::pdo()->prepare('INSERT IGNORE INTO announcement_views (announcement_id, user_id) VALUES (?, ?)')->execute([$id, $userId]);
    }

    /** ID pengumuman yang sudah dibuka user. */
    public static function readBy(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT announcement_id FROM announcement_views WHERE user_id = ?');
        $st->execute([$userId]);
        return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Pembaca per hari untuk satu pengumuman, 14 hari sejak terbit. */
    public static function daily(int $id): array
    {
        $st = Database::pdo()->prepare('SELECT DATE(viewed_at) AS d, COUNT(*) FROM announcement_views WHERE announcement_id = ? GROUP BY d');
        $st->execute([$id]);
        return $st->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public static function unread(array $user): int
    {
        $st = Database::pdo()->prepare("SELECT COUNT(*) FROM announcements WHERE status = 'published' AND id > ?");
        $st->execute([$user['seen_announcement']]);
        return (int) $st->fetchColumn();
    }

    public static function markSeen(int $userId): void
    {
        Database::pdo()->prepare('UPDATE users SET seen_announcement = (SELECT COALESCE(MAX(id), 0) FROM announcements) WHERE id = ?')->execute([$userId]);
    }

    public static function create(string $title, string $body, string $level, int $adminId): int
    {
        Database::pdo()->prepare('INSERT INTO announcements (title, body, level, created_by) VALUES (?, ?, ?, ?)')->execute([$title, $body, $level, $adminId]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function setStatus(int $id, string $status): bool
    {
        $st = Database::pdo()->prepare('UPDATE announcements SET status = ? WHERE id = ?');
        $st->execute([$status, $id]);
        return $st->rowCount() === 1;
    }
}
