<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Audit;
use App\Models\Campaign;
use App\Models\Ledger;

/** Fee dihitung dari jumlah views semua utas akun, baru dibulatkan. */
final class AccountFeeCalculator
{
    public const STEP = 1000;

    public static function total(int $views, int $rate, int $cap): int
    {
        $steps = intdiv(max(0, $views), self::STEP);
        // Dibatasi sebelum dikali supaya tidak melewati batas integer.
        return min(min($steps, intdiv($cap, $rate) + 1) * $rate, $cap);
    }

    /** Hanya selisih di atas kredit; views turun tidak menagih balik. */
    public static function fresh(int $total, int $credited): int
    {
        return max(0, $total - $credited);
    }

    /** Menghitung ulang total views dan estimasi fee satu partisipasi. */
    public static function recalculate(int $participationId): void
    {
        $db = Database::pdo();
        // campaign_id tidak pernah berubah. Dibaca di luar transaksi agar snapshot baru dibuat setelah kunci didapat.
        $st = $db->prepare('SELECT campaign_id FROM participations WHERE id = ?');
        $st->execute([$participationId]);
        $campaignId = $st->fetchColumn();
        if ($campaignId === false) return;
        $db->beginTransaction();
        try {
            $campaign = Campaign::find((int) $campaignId, true);
            $st = $db->prepare('SELECT * FROM participations WHERE id = ? FOR UPDATE');
            $st->execute([$participationId]);
            $part = $st->fetch();

            $st = $db->prepare("SELECT COALESCE(SUM(views), 0) FROM submissions WHERE participation_id = ? AND status = 'approved' AND missing_at IS NULL");
            $st->execute([$participationId]);
            $views = (int) $st->fetchColumn();

            $rate = (int) $part['rate_snapshot'];
            $fee = self::total($views, $rate, (int) $part['cap_snapshot']);
            // Anggaran: estimasi akun lain sudah dipesan lebih dulu.
            $st = $db->prepare('SELECT COALESCE(SUM(GREATEST(fee_total, fee_credited)), 0) FROM participations WHERE campaign_id = ? AND id <> ?');
            $st->execute([$campaignId, $participationId]);
            $left = max(0, (int) $campaign['budget'] - (int) $st->fetchColumn());
            if ($fee > $left) $fee = intdiv($left, $rate) * $rate;

            // Batas bawah kredit yang tidak pernah ditarik kembali: hanya yang sudah disetujui admin.
            // Klaim awal di atasnya ikut aman begitu admin menyetujui sisa fee setelah masa tahan.
            $credited = (int) $part['fee_credited'];
            $floor = (int) $part['fee_secured'];

            // Partisipasi yang ditolak melepas anggaran di atas yang aman.
            if ($part['trust_status'] === 'rejected') $fee = min($fee, $floor);

            // Klaim awal yang tidak lagi didukung views (utas hilang, ditolak, akun ditolak) ditarik kembali dari saldo.
            $back = $credited - max($fee, $floor);
            $seq = (int) $part['credit_seq'];
            if ($back > 0) {
                $st = $db->prepare('SELECT user_id FROM threads_accounts WHERE id = ?');
                $st->execute([$part['account_id']]);
                $userId = (int) $st->fetchColumn();
                // Baris user dikunci seperti penarikan, supaya saldo tidak dipakai bersamaan.
                $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);
                $seq++;
                Ledger::add($userId, 'clawback', -$back, "clawback:$participationId:$seq", $participationId);
                Audit::add(null, 'fee.clawback', "participation:$participationId", ['amount' => $back, 'fee' => $fee, 'credited' => $credited]);
                $credited -= $back;
            }

            // Masa tahan tiap level dimulai saat level pertama tercapai; turun berarti mulai ulang.
            $db->prepare('DELETE FROM fee_holds WHERE participation_id = ? AND level > ?')->execute([$participationId, $fee]);
            $st = $db->prepare('SELECT COALESCE(MAX(level), 0) FROM fee_holds WHERE participation_id = ?');
            $st->execute([$participationId]);
            if ($fee > (int) $st->fetchColumn()) {
                $db->prepare('INSERT INTO fee_holds (participation_id, level, reached_at) VALUES (?, ?, NOW())')->execute([$participationId, $fee]);
            }
            $db->prepare('UPDATE participations SET total_views = ?, fee_total = ?, fee_credited = ?, credit_seq = ? WHERE id = ?')->execute([$views, $fee, $credited, $seq, $participationId]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
