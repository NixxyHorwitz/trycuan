<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Keputusan admin atas utas yang belum dibaca freelancer. Tetap tampil sampai ditutup. */
final class PostNews
{
    public static function forUser(int $userId): array
    {
        $st = Database::pdo()->prepare("SELECT s.id, s.status, s.reject_reason, s.post_code, c.id AS campaign_id, c.title FROM submissions s
            JOIN participations p ON p.id = s.participation_id JOIN threads_accounts a ON a.id = p.account_id JOIN campaigns c ON c.id = p.campaign_id
            WHERE a.user_id = ? AND s.status <> 'pending' AND s.reviewed_at IS NOT NULL AND s.decision_seen_at IS NULL ORDER BY s.reviewed_at DESC LIMIT 20");
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function dismiss(int $userId): void
    {
        Database::pdo()->prepare('UPDATE submissions s JOIN participations p ON p.id = s.participation_id JOIN threads_accounts a ON a.id = p.account_id
            SET s.decision_seen_at = NOW() WHERE a.user_id = ? AND s.decision_seen_at IS NULL AND s.reviewed_at IS NOT NULL')->execute([$userId]);
    }
}
