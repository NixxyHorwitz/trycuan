<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Contoh kerja campaign: gambar acuan (misalnya screenshot utas yang bagus) dengan keterangan singkat. */
final class CampaignExample
{
    public const MAX = 12;

    public static function forCampaign(int $campaignId): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM campaign_examples WHERE campaign_id = ? ORDER BY sort, id');
        $st->execute([$campaignId]);
        return $st->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM campaign_examples WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function add(int $campaignId, string $image, ?string $caption): int
    {
        Database::pdo()->prepare('INSERT INTO campaign_examples (campaign_id, image, caption, sort) SELECT ?, ?, ?, COALESCE(MAX(sort), 0) + 1 FROM campaign_examples WHERE campaign_id = ?')
            ->execute([$campaignId, $image, $caption, $campaignId]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM campaign_examples WHERE id = ?')->execute([$id]);
    }

    public static function move(array $row, int $step): void
    {
        $rows = self::forCampaign((int) $row['campaign_id']);
        $ids = array_map('intval', array_column($rows, 'id'));
        $at = array_search((int) $row['id'], $ids, true);
        $to = $at + $step;
        if ($at === false || $to < 0 || $to >= count($ids)) return;
        [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
        $st = Database::pdo()->prepare('UPDATE campaign_examples SET sort = ? WHERE id = ?');
        foreach ($ids as $i => $id) $st->execute([$i + 1, $id]);
    }
}
