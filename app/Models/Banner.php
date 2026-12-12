<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Banner slider. Gambar dipotong ke ukuran tetap, jadi selalu rapi di HP dan desktop. */
final class Banner
{
    /** Ukuran simpan: desktop 3:1, HP 16:9. */
    public const DESKTOP = [1500, 500];
    public const MOBILE = [1080, 608];
    public const PLACES = ['dashboard' => 'Beranda freelancer', 'home' => 'Halaman depan', 'both' => 'Keduanya'];

    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM banners ORDER BY sort, id')->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM banners WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @param 'dashboard'|'home' $place */
    public static function active(string $place): array
    {
        $st = Database::pdo()->prepare("SELECT * FROM banners WHERE status = 'active' AND place IN (?, 'both') ORDER BY sort, id LIMIT 8");
        $st->execute([$place]);
        return $st->fetchAll();
    }

    public static function save(?int $id, array $data): int
    {
        $db = Database::pdo();
        if ($id === null) {
            $db->prepare('INSERT INTO banners (title, image_desktop, image_mobile, link_url, place, status, sort) SELECT ?, ?, ?, ?, ?, ?, COALESCE(MAX(sort), 0) + 1 FROM banners')
                ->execute([$data['title'], $data['image_desktop'], $data['image_mobile'], $data['link_url'], $data['place'], $data['status']]);
            return (int) $db->lastInsertId();
        }
        $db->prepare('UPDATE banners SET title = ?, image_desktop = ?, image_mobile = ?, link_url = ?, place = ?, status = ? WHERE id = ?')
            ->execute([$data['title'], $data['image_desktop'], $data['image_mobile'], $data['link_url'], $data['place'], $data['status'], $id]);
        return $id;
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM banners WHERE id = ?')->execute([$id]);
    }

    public static function move(int $id, int $step): void
    {
        $rows = self::all();
        $at = array_search($id, array_map('intval', array_column($rows, 'id')), true);
        if ($at === false || !isset($rows[$at + $step])) return;
        [$rows[$at], $rows[$at + $step]] = [$rows[$at + $step], $rows[$at]];
        $st = Database::pdo()->prepare('UPDATE banners SET sort = ? WHERE id = ?');
        foreach ($rows as $i => $row) $st->execute([$i + 1, $row['id']]);
    }

    public static function click(int $id): ?string
    {
        $banner = self::find($id);
        if (!$banner || $banner['status'] !== 'active' || !$banner['link_url']) return null;
        Database::pdo()->prepare('UPDATE banners SET clicks = clicks + 1 WHERE id = ?')->execute([$id]);
        return $banner['link_url'];
    }
}
