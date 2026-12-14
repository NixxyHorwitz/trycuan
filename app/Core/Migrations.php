<?php
declare(strict_types=1);

namespace App\Core;

/** Membandingkan berkas di database/migrations dengan yang sudah dijalankan, untuk peringatan di panel admin. */
final class Migrations
{
    /** @return list<string> nama migrasi yang belum dijalankan */
    public static function pending(): array
    {
        static $pending = null;
        if ($pending !== null) return $pending;
        try {
            $done = Database::pdo()->query('SELECT name FROM migrations')->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\PDOException) {
            $done = [];
        }
        $files = array_map('basename', glob(ROOT . '/database/migrations/*.sql') ?: []);
        return $pending = array_values(array_diff($files, $done));
    }
}
