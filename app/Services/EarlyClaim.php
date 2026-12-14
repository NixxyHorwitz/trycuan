<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Audit;
use App\Models\Campaign;
use App\Models\Ledger;

/**
 * Klaim awal: fee yang sudah terhitung boleh masuk saldo sebelum masa tahan selesai.
 *
 * Pengaman:
 * - Hanya dari utas yang disetujui dan masih ada (fee_total).
 * - Views harus baru dibaca, akun tidak sedang ditinjau, dan ada jeda antar klaim.
 * - Semua dihitung ulang di dalam kunci baris; nominal yang dilihat user harus sama persis.
 * - Bila views pendukungnya hilang sebelum admin mengunci fee itu, AccountFeeCalculator menarik kembali dari saldo.
 */
final class EarlyClaim
{
    /** Nominal klaim dibulatkan ke bawah per seribu rupiah. */
    public const ROUND = 1000;

    /**
     * @return array{amount: int, limit: int, reason: ?string, next: ?int, min: int}
     *   amount: nominal yang bisa diklaim sekarang (0 bila ada alasan), limit: total kredit maksimum dari klaim awal
     */
    public static function check(array $part, array $campaign): array
    {
        $min = (int) $campaign['early_claim_min'];
        $out = ['amount' => 0, 'limit' => 0, 'reason' => null, 'next' => null, 'min' => $min];
        if (!(int) $campaign['early_claim']) return ['reason' => 'Campaign ini tidak membuka klaim awal.'] + $out;

        $limit = intdiv((int) $part['fee_total'], self::ROUND) * self::ROUND;
        $out['limit'] = $limit;
        $possible = max(0, $limit - (int) $part['fee_credited']);

        if ($part['trust_status'] === 'rejected') return ['reason' => 'Akun ini ditolak di campaign, fee tidak bisa diklaim.'] + $out;
        $trust = AccountTrustEvaluator::evaluate($part);
        if (in_array($trust['status'], ['review', 'ditolak'], true)) {
            return ['reason' => 'Akunmu sedang diperiksa admin, jadi klaim awal ditutup sementara. Fee tetap aman dan cair lewat jalur biasa.'] + $out;
        }
        if ($part['claimed_at'] !== null) {
            $next = strtotime($part['claimed_at']) + (int) $campaign['early_claim_gap'] * 3600;
            if ($next > time()) return ['reason' => 'Klaim berikutnya bisa ' . date('d/m/Y H:i', $next) . ' WIB.', 'next' => $next] + $out;
        }
        if ($possible < $min) {
            return ['reason' => $possible > 0
                ? 'Minimal sekali klaim ' . rupiah($min) . '. Tambah views dulu.'
                : 'Belum ada fee baru yang bisa diklaim. Fee bertambah setiap 1.000 views.'] + $out;
        }
        $stale = self::stale((int) $part['id']);
        if ($stale !== null) return ['reason' => $stale] + $out;
        return ['amount' => $possible] + $out;
    }

    /**
     * Mengkreditkan klaim awal. $expected adalah nominal yang dilihat user; bila berubah, batal.
     * @return int nominal yang masuk saldo
     */
    public static function claim(int $userId, int $participationId, int $expected): int
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            // Urutan kunci sama dengan perhitungan ulang fee: campaign, partisipasi, lalu user.
            $st = $db->prepare('SELECT campaign_id FROM participations WHERE id = ?');
            $st->execute([$participationId]);
            $campaignId = $st->fetchColumn();
            $campaign = $campaignId === false ? null : Campaign::find((int) $campaignId, true);
            $part = $campaign ? FeeCredit::lockRow($participationId) : null;
            // Milik orang lain diperlakukan sama dengan tidak ada.
            if (!$part || $part['user_id'] !== $userId) throw new PayoutException('Campaign tidak ditemukan.');
            $st = $db->prepare('SELECT status FROM users WHERE id = ? FOR UPDATE');
            $st->execute([$userId]);
            if ($st->fetchColumn() !== 'active') throw new PayoutException('Akun tidak aktif.');

            $result = self::check($part, $campaign);
            if ($result['reason'] !== null) throw new PayoutException($result['reason']);
            if ($result['amount'] !== $expected) throw new PayoutException('Nominal klaim sudah berubah. Periksa lagi lalu klaim ulang.');

            $seq = (int) $part['credit_seq'] + 1;
            Ledger::add($userId, 'claim', $result['amount'], "claim:$participationId:$seq", $participationId);
            $db->prepare('UPDATE participations SET fee_credited = fee_credited + ?, claimed_at = NOW(), credit_seq = ? WHERE id = ?')
                ->execute([$result['amount'], $seq, $participationId]);
            Audit::add($userId, 'fee.claimed', "participation:$participationId", ['amount' => $result['amount'], 'fee_total' => (int) $part['fee_total']]);
            $db->commit();
            return $result['amount'];
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    /** Partisipasi user di campaign yang membuka klaim awal, dengan hasil pemeriksaannya. */
    public static function forUser(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT p.*, c.title, c.early_claim, c.early_claim_min, c.early_claim_gap
            FROM participations p JOIN threads_accounts a ON a.id = p.account_id JOIN campaigns c ON c.id = p.campaign_id
            WHERE a.user_id = ? AND c.early_claim = 1 ORDER BY p.id DESC');
        $st->execute([$userId]);
        $rows = [];
        foreach ($st as $row) $rows[] = $row + ['claim' => self::check($row, $row)];
        return $rows;
    }

    /**
     * Klaim hanya dari views yang baru terbaca. Utas yang tidak bisa dibaca ulang lagi (campaign lama selesai)
     * tidak bisa dipastikan masih ada, jadi tidak boleh jadi dasar klaim awal.
     */
    private static function stale(int $participationId): ?string
    {
        $st = Database::pdo()->prepare("SELECT s.last_checked_at, c.status, c.ends_at FROM submissions s
            JOIN participations p ON p.id = s.participation_id JOIN campaigns c ON c.id = p.campaign_id
            WHERE s.participation_id = ? AND s.status = 'approved' AND s.missing_at IS NULL");
        $st->execute([$participationId]);
        foreach ($st as $row) {
            if (!ViewRefresher::allowed($row)) return 'Views utas campaign ini tidak lagi dibaca ulang. Sisa fee cair lewat masa tahan biasa.';
            if (strtotime($row['last_checked_at']) < time() - 3600) return 'Views belum terbaca ulang dalam satu jam terakhir. Tekan Refresh di beranda dulu.';
        }
        return null;
    }
}
