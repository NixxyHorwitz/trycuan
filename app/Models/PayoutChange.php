<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Crypto;
use App\Core\Database;
use App\Services\PayoutException;

/**
 * Permintaan ganti tujuan pencairan. Tujuan pertama langsung tersimpan; setiap penggantian
 * menunggu persetujuan admin, dan selama itu penarikan tetap ke tujuan lama.
 */
final class PayoutChange
{
    public const STATUS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    public static function pendingFor(int $userId): ?array
    {
        $st = Database::pdo()->prepare("SELECT * FROM payout_method_changes WHERE user_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
        $st->execute([$userId]);
        return $st->fetch() ?: null;
    }

    /** Keputusan terakhir yang belum lama, supaya freelancer tahu kalau permintaannya ditolak. */
    public static function lastFor(int $userId): ?array
    {
        $st = Database::pdo()->prepare("SELECT * FROM payout_method_changes WHERE user_id = ? AND status IN ('approved', 'rejected') AND reviewed_at > NOW() - INTERVAL 14 DAY ORDER BY id DESC LIMIT 1");
        $st->execute([$userId]);
        return $st->fetch() ?: null;
    }

    public static function find(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT c.*, u.name, u.email, u.status AS user_status FROM payout_method_changes c JOIN users u ON u.id = c.user_id WHERE c.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function pendingCount(): int
    {
        return (int) Database::pdo()->query("SELECT COUNT(*) FROM payout_method_changes WHERE status = 'pending'")->fetchColumn();
    }

    /** @return array<string, int> */
    public static function counts(): array
    {
        $rows = Database::pdo()->query('SELECT status, COUNT(*) FROM payout_method_changes GROUP BY status')->fetchAll(\PDO::FETCH_KEY_PAIR);
        return array_map(static fn (string $k): int => (int) ($rows[$k] ?? 0), array_combine(array_keys(self::STATUS), array_keys(self::STATUS)));
    }

    /**
     * Daftar untuk admin, beserta tujuan lama dan tanda bila nomor baru sudah dipakai akun lain.
     *
     * @return list<array>
     */
    public static function list(string $status, int $limit = 100): array
    {
        $st = Database::pdo()->prepare("SELECT c.*, u.name, u.email, u.status AS user_status,
                m.provider AS old_provider, m.account_name AS old_name, m.account_enc AS old_enc,
                (SELECT COUNT(DISTINCT x.user_id) FROM payout_methods x WHERE x.account_hash = c.account_hash AND x.user_id <> c.user_id)
                  + (SELECT COUNT(DISTINCT w.user_id) FROM withdrawals w WHERE w.account_hash = c.account_hash AND w.user_id <> c.user_id) AS shared
            FROM payout_method_changes c JOIN users u ON u.id = c.user_id LEFT JOIN payout_methods m ON m.user_id = c.user_id
            WHERE c.status = ? ORDER BY " . ($status === 'pending' ? 'c.id ASC' : 'c.reviewed_at DESC, c.id DESC') . ' LIMIT ' . max(1, min(500, $limit)));
        $st->execute([$status]);
        return $st->fetchAll();
    }

    /** Satu permintaan aktif per freelancer: yang lama diganti permintaan baru. */
    public static function request(int $userId, string $provider, string $name, string $number): void
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE payout_method_changes SET status = 'cancelled', reviewed_at = NOW() WHERE user_id = ? AND status = 'pending'")->execute([$userId]);
            $db->prepare('INSERT INTO payout_method_changes (user_id, provider, account_name, account_enc, account_hash) VALUES (?, ?, ?, ?, ?)')
                ->execute([$userId, $provider, $name, Crypto::encrypt($number), Crypto::fingerprint("$provider:$number")]);
            Audit::add($userId, 'payout.change_requested', "user:$userId", ['provider' => $provider]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public static function cancel(int $userId): bool
    {
        $st = Database::pdo()->prepare("UPDATE payout_method_changes SET status = 'cancelled', reviewed_at = NOW() WHERE user_id = ? AND status = 'pending'");
        $st->execute([$userId]);
        if ($st->rowCount()) Audit::add($userId, 'payout.change_cancelled', "user:$userId");
        return $st->rowCount() > 0;
    }

    /** Menyetujui: tujuan baru menggantikan yang lama dalam satu transaksi. */
    public static function approve(int $id, int $adminId): array
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $row = self::lock($id);
            $db->prepare('INSERT INTO payout_methods (user_id, provider, account_name, account_enc, account_hash) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE provider = VALUES(provider), account_name = VALUES(account_name), account_enc = VALUES(account_enc), account_hash = VALUES(account_hash)')
                ->execute([$row['user_id'], $row['provider'], $row['account_name'], $row['account_enc'], $row['account_hash']]);
            $db->prepare("UPDATE payout_method_changes SET status = 'approved', reviewed_by = ?, reviewed_at = NOW(), reason = NULL WHERE id = ?")->execute([$adminId, $id]);
            Audit::add($adminId, 'payout.change_approved', 'user:' . (int) $row['user_id'], ['change' => $id, 'provider' => $row['provider']]);
            $db->commit();
            return $row;
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public static function reject(int $id, int $adminId, string $reason): array
    {
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 300) throw new PayoutException('Isi alasan penolakan, 3 sampai 300 karakter.');
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $row = self::lock($id);
            $db->prepare("UPDATE payout_method_changes SET status = 'rejected', reviewed_by = ?, reviewed_at = NOW(), reason = ? WHERE id = ?")->execute([$adminId, $reason, $id]);
            Audit::add($adminId, 'payout.change_rejected', 'user:' . (int) $row['user_id'], ['change' => $id, 'reason' => $reason]);
            $db->commit();
            return $row;
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    private static function lock(int $id): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM payout_method_changes WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) throw new PayoutException('Permintaan tidak ditemukan.');
        if ($row['status'] !== 'pending') throw new PayoutException('Permintaan ini sudah ' . strtolower(self::STATUS[$row['status']]) . '.');
        return $row;
    }

    public static function number(array $row, string $column = 'account_enc'): string
    {
        return Crypto::decrypt((string) $row[$column]);
    }
}
