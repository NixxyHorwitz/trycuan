<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Gambar dan banner campaign, tampil sebagai slider di halaman detail. Ukurannya sama dengan banner. */
final class CampaignImage
{
    public static function forCampaign(int $campaignId): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM campaign_images WHERE campaign_id = ? ORDER BY sort, id');
        $st->execute([$campaignId]);
        return $st->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM campaign_images WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function add(int $campaignId, string $title, string $desktop, ?string $mobile): int
    {
        Database::pdo()->prepare('INSERT INTO campaign_images (campaign_id, title, image_desktop, image_mobile, sort) SELECT ?, ?, ?, ?, COALESCE(MAX(sort), 0) + 1 FROM campaign_images WHERE campaign_id = ?')
            ->execute([$campaignId, $title, $desktop, $mobile, $campaignId]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM campaign_images WHERE id = ?')->execute([$id]);
    }

    public static function move(array $image, int $step): void
    {
        $rows = self::forCampaign((int) $image['campaign_id']);
        $at = array_search((int) $image['id'], array_map('intval', array_column($rows, 'id')), true);
        if ($at === false || !isset($rows[$at + $step])) return;
        [$rows[$at], $rows[$at + $step]] = [$rows[$at + $step], $rows[$at]];
        $st = Database::pdo()->prepare('UPDATE campaign_images SET sort = ? WHERE id = ?');
        foreach ($rows as $i => $row) $st->execute([$i + 1, $row['id']]);
    }
}
