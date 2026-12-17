<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Audit;
use App\Models\Ledger;
use App\Models\Withdrawal;

/**
 * Klaim fee: freelancer mengajukan fee yang sudah terhitung, admin menyetujui di menu Pencairan fee,
 * baru setelah itu fee masuk saldo.
 *
 * Alur: utas disetujui, views naik, fee terhitung (diproses) -> freelancer klaim -> menunggu acc admin -> masuk saldo.
 * - Hanya dari utas yang disetujui dan masih ada (fee_total), dikurangi yang sudah masuk saldo.
 * - Satu klaim menunggu per partisipasi; nominal yang dilihat user harus sama persis saat diajukan.
 * - Saat disetujui, nominal dihitung ulang: bila views turun, yang masuk saldo menyesuaikan (tidak pernah lebih dari klaim).
 */
final class EarlyClaim
{
    /** Nominal klaim dibulatkan ke bawah per seribu rupiah. */
    public const ROUND = 1000;
    public const STATUS = ['pending' => 'Menunggu acc', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    /**
     * @return array{amount: int, limit: int, reason: ?string, next: ?int, min: int, pending: int}
     *   amount: nominal yang bisa diklaim sekarang (0 bila ada alasan), pending: klaim yang sedang menunggu acc
     */
    public static function check(array $part, array $campaign = []): array
    {
        $out = ['amount' => 0, 'limit' => 0, 'reason' => null, 'next' => null, 'min' => self::ROUND, 'pending' => 0];
        if ($part['trust_status'] === 'rejected') return ['reason' => 'Fee akun ini di campaign ditolak admin, jadi tidak bisa diklaim.'] + $out;
        $pending = self::pending((int) $part['id']);
        if ($pending) return ['reason' => 'Klaim ' . rupiah((int) $pending['amount']) . ' sedang menunggu acc admin.', 'pending' => (int) $pending['amount']] + $out;
        $limit = intdiv((int) $part['fee_total'], self::ROUND) * self::ROUND;
        $possible = max(0, $limit - (int) $part['fee_credited']);
        $out['limit'] = $limit;
        if ($possible < self::ROUND) return ['reason' => 'Belum ada fee baru yang bisa diklaim. Fee bertambah setiap 1.000 views.'] + $out;
        return ['amount' => $possible] + $out;
    }

    public static function pending(int $participationId): ?array
    {
        $st = Database::pdo()->prepare("SELECT * FROM fee_claims WHERE participation_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
        $st->execute([$participationId]);
        return $st->fetch() ?: null;
    }

    /**
     * Mengajukan klaim. $expected adalah nominal yang dilihat user; bila berubah, batal.
     * @return int nominal yang diajukan
     */
    public static function claim(int $userId, int $participationId, int $expected): int
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $part = FeeCredit::lockRow($participationId);
            // Milik orang lain diperlakukan sama dengan tidak ada.
            if (!$part || $part['user_id'] !== $userId) throw new PayoutException('Campaign tidak ditemukan.');
            $st = $db->prepare('SELECT status FROM users WHERE id = ? FOR UPDATE');
            $st->execute([$userId]);
            if ($st->fetchColumn() !== 'active') throw new PayoutException('Akun tidak aktif.');
            $result = self::check($part);
            if ($result['reason'] !== null) throw new PayoutException($result['reason']);
            if ($result['amount'] !== $expected) throw new PayoutException('Nominal klaim sudah berubah. Periksa lagi lalu klaim ulang.');
            $trx = self::newTrx();
            $db->prepare('INSERT INTO fee_claims (participation_id, user_id, trx_id, amount) VALUES (?, ?, ?, ?)')->execute([$participationId, $userId, $trx, $result['amount']]);
            $db->prepare('UPDATE participations SET claimed_at = NOW() WHERE id = ?')->execute([$participationId]);
            Audit::add($userId, 'fee.claim_requested', "participation:$participationId", ['amount' => $result['amount'], 'trx' => $trx]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        // Bila pengaturan kredit otomatis menyala, akun yang wajar langsung disetujui.
        AutoCredit::run($participationId);
        return $result['amount'];
    }

    /** Partisipasi user yang punya fee atau klaim, dengan hasil pemeriksaannya. */
    public static function forUser(int $userId): array
    {
        $st = Database::pdo()->prepare("SELECT p.*, c.title, c.early_claim, c.early_claim_min, c.early_claim_gap
            FROM participations p JOIN threads_accounts a ON a.id = p.account_id JOIN campaigns c ON c.id = p.campaign_id
            WHERE a.user_id = ? AND (p.fee_total > p.fee_credited OR EXISTS (SELECT 1 FROM fee_claims f WHERE f.participation_id = p.id AND f.status = 'pending'))
            ORDER BY p.id DESC");
        $st->execute([$userId]);
        $rows = [];
        foreach ($st as $row) $rows[] = $row + ['claim' => self::check($row)];
        return $rows;
    }

    /** Riwayat klaim milik user. */
    public static function history(int $userId, int $limit = 100): array
    {
        $st = Database::pdo()->prepare('SELECT f.*, c.title FROM fee_claims f JOIN participations p ON p.id = f.participation_id JOIN campaigns c ON c.id = p.campaign_id
            WHERE f.user_id = ? ORDER BY f.id DESC LIMIT ' . max(1, min(500, $limit)));
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    /** Antrean admin: klaim per status, lengkap dengan data akun untuk penilaian. */
    public static function queue(string $status = 'pending', int $limit = 200): array
    {
        if (!isset(self::STATUS[$status])) $status = 'pending';
        $st = Database::pdo()->prepare("SELECT f.*, f.id AS claim_id, p.id AS part_id, p.total_views, p.fee_total, p.fee_credited, p.fee_secured, p.trust_status, p.account_id, p.campaign_id,
                a.username, c.title, u.name, u.email, l.link_verified_at
            FROM fee_claims f JOIN participations p ON p.id = f.participation_id JOIN threads_accounts a ON a.id = p.account_id
            JOIN campaigns c ON c.id = p.campaign_id JOIN users u ON u.id = f.user_id LEFT JOIN short_links l ON l.account_id = a.id
            WHERE f.status = ? ORDER BY " . ($status === 'pending' ? 'f.id ASC' : 'f.decided_at DESC, f.id DESC') . ' LIMIT ' . max(1, min(500, $limit)));
        $st->execute([$status]);
        $rows = $st->fetchAll();
        foreach ($rows as &$row) {
            $part = ['id' => $row['part_id'], 'account_id' => $row['account_id'], 'campaign_id' => $row['campaign_id'], 'total_views' => $row['total_views'],
                'fee_total' => $row['fee_total'], 'fee_credited' => $row['fee_credited'], 'trust_status' => $row['trust_status']];
            $row['trust'] = AccountTrustEvaluator::evaluate($part);
            $row['payable'] = min((int) $row['amount'], max(0, (int) $row['fee_total'] - (int) $row['fee_credited']));
        }
        unset($row);
        return $rows;
    }

    /** @return array<string, int> */
    public static function counts(): array
    {
        $rows = Database::pdo()->query('SELECT status, COUNT(*) FROM fee_claims GROUP BY status')->fetchAll(\PDO::FETCH_KEY_PAIR);
        return array_map(static fn (string $k): int => (int) ($rows[$k] ?? 0), array_combine(array_keys(self::STATUS), array_keys(self::STATUS)));
    }

    public static function pendingCount(): int
    {
        return (int) Database::pdo()->query("SELECT COUNT(*) FROM fee_claims WHERE status = 'pending'")->fetchColumn();
    }

    /**
     * Menyetujui klaim: fee masuk saldo dan dikunci (tidak ditarik kembali). $adminId null berarti kredit otomatis.
     * @return int nominal yang masuk saldo
     */
    public static function approve(int $claimId, ?int $adminId): int
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $claim = self::lockClaim($claimId);
            $part = FeeCredit::lockRow((int) $claim['participation_id']) ?? throw new PayoutException('Campaign tidak ditemukan.');
            if ($part['trust_status'] === 'rejected') throw new PayoutException('Fee akun ini sudah ditolak. Tolak klaimnya juga.');
            // Views bisa turun setelah klaim diajukan: yang masuk saldo tidak pernah lebih dari fee yang masih ada.
            $amount = min((int) $claim['amount'], max(0, (int) $part['fee_total'] - (int) $part['fee_credited']));
            if ($amount <= 0) throw new PayoutException('Fee untuk klaim ini sudah tidak ada (views turun atau utas hilang). Tolak klaimnya.');
            $total = (int) $part['fee_credited'] + $amount;
            $seq = (int) $part['credit_seq'] + 1;
            Ledger::add((int) $part['user_id'], 'claim', $amount, "claim:{$part['id']}:$seq", (int) $part['id'], null, 'Klaim ' . $claim['trx_id']);
            $db->prepare('UPDATE participations SET fee_credited = ?, fee_secured = GREATEST(fee_secured, ?), credit_seq = ? WHERE id = ?')->execute([$total, $total, $seq, $part['id']]);
            $db->prepare("UPDATE fee_claims SET status = 'approved', credited = ?, decided_by = ?, decided_at = NOW() WHERE id = ?")->execute([$amount, $adminId, $claimId]);
            Audit::add($adminId, 'fee.claim_approved', 'participation:' . (int) $part['id'], ['claim' => $claim['trx_id'], 'amount' => $amount, 'auto' => $adminId === null]);
            $db->commit();
            return $amount;
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    /** Menolak klaim. Fee tetap tercatat dan bisa diklaim lagi, kecuali $account true (seluruh fee akun di campaign ini dibatalkan). */
    public static function reject(int $claimId, int $adminId, string $reason, bool $account = false): void
    {
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 300) throw new PayoutException('Isi alasan penolakan, 3 sampai 300 karakter.');
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $claim = self::lockClaim($claimId);
            $db->prepare("UPDATE fee_claims SET status = 'rejected', reason = ?, decided_by = ?, decided_at = NOW() WHERE id = ?")->execute([$reason, $adminId, $claimId]);
            Audit::add($adminId, 'fee.claim_rejected', 'participation:' . (int) $claim['participation_id'], ['claim' => $claim['trx_id'], 'reason' => $reason, 'account' => $account]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        if ($account) FeeCredit::setTrust((int) $claim['participation_id'], 'rejected', $adminId, $reason);
    }

    private static function lockClaim(int $id): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM fee_claims WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $claim = $st->fetch() ?: throw new PayoutException('Klaim tidak ditemukan.');
        if ($claim['status'] !== 'pending') throw new PayoutException('Klaim ini sudah ' . strtolower(self::STATUS[$claim['status']]) . '.');
        return $claim;
    }

    /** Nomor klaim acak, misalnya KL7KQ2M9XH4WPA. */
    private static function newTrx(): string
    {
        $abc = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        do {
            $trx = 'KL';
            for ($i = 0; $i < 12; $i++) $trx .= $abc[random_int(0, strlen($abc) - 1)];
            $st = Database::pdo()->prepare('SELECT 1 FROM fee_claims WHERE trx_id = ?');
            $st->execute([$trx]);
        } while ($st->fetchColumn());
        return $trx;
    }
}
