<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Contoh kerja campaign: gambar acuan (misalnya screenshot utas yang bagus) dengan keterangan singkat. */
final class CampaignExample
{
    public const MAX = 12;

    /** Pilihan rasio kotak grid. 'auto' mengikuti rata-rata gambar, 'asli' tanpa potong (tinggi mengikuti gambar). */
    public const RATIOS = ['asli' => 'Pinterest: tinggi asli, tanpa dipotong', 'auto' => 'Kotak seragam, rasio rata-rata gambar', '1/1' => '1:1 persegi', '4/5' => '4:5 potret', '3/4' => '3:4', '2/3' => '2:3',
        '9/16' => '9:16 story', '4/3' => '4:3', '16/9' => '16:9 lanskap'];
    public const COLS = [2, 3, 4];
    public const FOCUS = ['top' => 'Atas (cocok untuk screenshot utas)', 'center' => 'Tengah'];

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
        [$w, $h] = self::size($image);
        Database::pdo()->prepare('INSERT INTO campaign_examples (campaign_id, image, caption, width, height, sort) SELECT ?, ?, ?, ?, ?, COALESCE(MAX(sort), 0) + 1 FROM campaign_examples WHERE campaign_id = ?')
            ->execute([$campaignId, $image, $caption, $w, $h, $campaignId]);
        return (int) Database::pdo()->lastInsertId();
    }

    /** @return array{0: ?int, 1: ?int} */
    private static function size(string $image): array
    {
        $info = preg_match('/^[0-9a-f]{20}\.(png|webp|jpg)$/D', $image) ? @getimagesize(ROOT . '/public/media/' . $image) : false;
        return $info ? [min(65535, $info[0]), min(65535, $info[1])] : [null, null];
    }

    /** Rasio lebar/tinggi tiap gambar; ukuran yang belum tercatat (data lama) dibaca dan disimpan sekali. */
    private static function ratios(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!$row['width'] || !$row['height']) {
                [$row['width'], $row['height']] = self::size($row['image']);
                if ($row['width']) Database::pdo()->prepare('UPDATE campaign_examples SET width = ?, height = ? WHERE id = ?')->execute([$row['width'], $row['height'], $row['id']]);
            }
            if ($row['width'] && $row['height']) $out[] = $row['width'] / $row['height'];
        }
        return $out;
    }

    /** Rasio standar terdekat dari rata-rata gambar, misalnya '4/5'. */
    public static function averageRatio(array $rows): string
    {
        $ratios = self::ratios($rows);
        if (!$ratios) return '4/5';
        $avg = array_sum($ratios) / count($ratios);
        $best = '4/5';
        $gap = INF;
        foreach (array_keys(self::RATIOS) as $key) {
            if (!str_contains($key, '/')) continue;
            [$w, $h] = explode('/', $key);
            // Dibandingkan dalam skala log supaya 1:2 dan 2:1 sama jauhnya dari 1:1.
            $d = abs(log($avg) - log($w / $h));
            if ($d < $gap) { $gap = $d; $best = $key; }
        }
        return $best;
    }

    /** Tampilan grid yang dipakai: rasio terpakai, kolom, dan fokus potongan. */
    public static function layout(array $campaign, array $rows): array
    {
        $ratio = isset(self::RATIOS[$campaign['ex_ratio'] ?? '']) ? $campaign['ex_ratio'] : 'asli';
        $used = $ratio === 'auto' ? self::averageRatio($rows) : $ratio;
        $cols = in_array((int) ($campaign['ex_cols'] ?? 3), self::COLS, true) ? (int) $campaign['ex_cols'] : 3;
        $focus = isset(self::FOCUS[$campaign['ex_focus'] ?? '']) ? $campaign['ex_focus'] : 'top';
        return ['setting' => $ratio, 'ratio' => $used, 'cols' => $cols, 'focus' => $focus,
            'class' => 'ex-r-' . str_replace('/', '-', $used) . " ex-c-$cols ex-f-$focus"];
    }

    public static function setLayout(int $campaignId, string $ratio, int $cols, string $focus): void
    {
        if (!isset(self::RATIOS[$ratio]) || !in_array($cols, self::COLS, true) || !isset(self::FOCUS[$focus])) throw new \InvalidArgumentException('Tampilan tidak dikenal');
        Database::pdo()->prepare('UPDATE campaigns SET ex_ratio = ?, ex_cols = ?, ex_focus = ? WHERE id = ?')->execute([$ratio, $cols, $focus, $campaignId]);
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
