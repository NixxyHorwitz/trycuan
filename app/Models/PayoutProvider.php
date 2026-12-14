<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\SiteImage;

/** Bank dan e-wallet tujuan pencairan. Admin mengatur mana yang aktif, urutannya, dan logonya. */
final class PayoutProvider
{
    public const KINDS = ['ewallet' => 'E-wallet', 'bank' => 'Bank'];

    private static ?array $all = null;

    /** @return array<string, array> kode => baris, e-wallet dulu lalu sesuai urutan */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            foreach (Database::pdo()->query("SELECT * FROM payout_providers ORDER BY kind = 'bank', sort, name") as $row) self::$all[$row['code']] = $row;
        }
        return self::$all;
    }

    public static function find(string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    public static function name(string $code): string
    {
        return self::find($code)['name'] ?? $code;
    }

    public static function isEwallet(string $code): bool
    {
        return (self::find($code)['kind'] ?? '') === 'ewallet';
    }

    /** Jenis tujuan dibuka dari pengaturan penarikan. */
    public static function kindOpen(string $kind): bool
    {
        return Setting::int($kind === 'bank' ? 'payout_bank' : 'payout_ewallet') === 1;
    }

    /** Bisa dipilih atau dipakai menarik sekarang. */
    public static function usable(string $code): bool
    {
        $row = self::find($code);
        return $row !== null && (int) $row['enabled'] === 1 && self::kindOpen($row['kind']);
    }

    /** @return array<string, array> pilihan freelancer untuk satu jenis */
    public static function choices(string $kind): array
    {
        if (!self::kindOpen($kind)) return [];
        return array_filter(self::all(), static fn (array $row): bool => $row['kind'] === $kind && (int) $row['enabled'] === 1);
    }

    /** Logo unggahan admin, lalu logo bawaan di public/assets/wallets, lalu kosong (lencana warna). */
    public static function logo(array $row): string
    {
        if ($row['logo']) return SiteImage::url($row['logo']);
        $file = 'wallets/' . strtolower($row['code']) . '.png';
        return is_file(ROOT . "/public/assets/$file") ? asset($file) : '';
    }

    /** Tujuan aktif yang punya logo, untuk etalase di halaman daftar. */
    public static function showcase(int $limit = 6): array
    {
        $rows = [];
        foreach (self::all() as $row) if (self::usable($row['code']) && self::logo($row) !== '') $rows[] = $row;
        return array_slice($rows, 0, $limit);
    }

    public static function save(string $code, array $data, bool $create): void
    {
        $db = Database::pdo();
        if ($create) {
            $sort = (int) $db->query('SELECT COALESCE(MAX(sort), 0) + 10 FROM payout_providers')->fetchColumn();
            $db->prepare('INSERT INTO payout_providers (code, name, kind, color, logo, enabled, sort) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$code, $data['name'], $data['kind'], $data['color'], $data['logo'], $data['enabled'], $sort]);
        } else {
            $db->prepare('UPDATE payout_providers SET name = ?, kind = ?, color = ?, logo = ?, enabled = ? WHERE code = ?')
                ->execute([$data['name'], $data['kind'], $data['color'], $data['logo'], $data['enabled'], $code]);
        }
        self::$all = null;
    }

    public static function setEnabled(string $code, bool $on): void
    {
        Database::pdo()->prepare('UPDATE payout_providers SET enabled = ? WHERE code = ?')->execute([(int) $on, $code]);
        self::$all = null;
    }

    /** Tukar urutan dengan tetangga sejenis. */
    public static function move(string $code, int $direction): void
    {
        $row = self::find($code);
        if (!$row) return;
        $same = array_values(array_filter(self::all(), static fn (array $r): bool => $r['kind'] === $row['kind']));
        $index = array_search($code, array_column($same, 'code'), true);
        $other = $same[$index + $direction] ?? null;
        if (!$other) return;
        $db = Database::pdo();
        // Urutan bisa sama setelah tambah atau ganti jenis, jadi pakai posisi, bukan nilai lama.
        foreach ($same as $i => $r) {
            $pos = $i === $index ? $index + $direction : ($i === $index + $direction ? $index : $i);
            $db->prepare('UPDATE payout_providers SET sort = ? WHERE code = ?')->execute([($pos + 1) * 10, $r['code']]);
        }
        self::$all = null;
    }

    /** Jumlah freelancer yang menyimpan tujuan ini. */
    public static function users(string $code): int
    {
        $st = Database::pdo()->prepare('SELECT COUNT(*) FROM payout_methods WHERE provider = ?');
        $st->execute([$code]);
        return (int) $st->fetchColumn();
    }

    public static function delete(string $code): void
    {
        Database::pdo()->prepare('DELETE FROM payout_providers WHERE code = ?')->execute([$code]);
        self::$all = null;
    }
}
