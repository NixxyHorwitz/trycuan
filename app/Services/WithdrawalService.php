<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Audit;
use App\Models\Ledger;
use App\Models\PayoutMethod;
use App\Models\PayoutProvider;
use App\Models\Setting;
use App\Models\Withdrawal;

final class WithdrawalService
{
    private const FRESH = 3600;

    /** Saldo langsung ditahan. Token yang sama hanya membuat satu penarikan. */
    public static function request(int $userId, int $amount, string $token): void
    {
        if (!Setting::int('withdraw_open')) throw new PayoutException('Penarikan sedang ditutup sementara.');
        if (!preg_match('/^[0-9a-f]{32}$/D', $token)) throw new PayoutException('Formulir tidak valid. Muat ulang halaman.');
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            // Baris user dikunci: dua permintaan tidak bisa memakai saldo yang sama.
            $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);
            $st = $db->prepare('SELECT 1 FROM withdrawals WHERE user_id = ? AND request_token = ?');
            $st->execute([$userId, $token]);
            if ($st->fetchColumn()) {
                $db->commit();
                return;
            }
            $method = PayoutMethod::forUser($userId) ?? throw new PayoutException('Isi rekening pencairan dulu.');
            if (Withdrawal::pendingFor($userId)) throw new PayoutException('Masih ada penarikan yang diproses.');
            if (!PayoutProvider::usable($method['provider'])) throw new PayoutException(PayoutProvider::name($method['provider']) . ' sedang tidak tersedia. Ganti tujuan pencairan dulu.');
            $minimum = Setting::int('min_withdrawal');
            if ($amount < $minimum) throw new PayoutException('Minimum penarikan ' . rupiah($minimum) . '.');
            $maximum = Setting::int('max_withdrawal');
            if ($maximum > 0 && $amount > $maximum) throw new PayoutException('Maksimum sekali tarik ' . rupiah($maximum) . '.');
            if ($amount > Ledger::balance($userId)) throw new PayoutException('Saldo tidak cukup.');
            $daily = Setting::int('withdraw_daily');
            if ($daily > 0 && self::lastDay($userId) >= $daily) throw new PayoutException("Batas $daily penarikan per 24 jam tercapai. Coba lagi besok.");
            if (Setting::int('withdraw_need_refresh') && self::needsRefresh($userId)) throw new PayoutException('Buka dashboard dan tekan Refresh dulu supaya views terbaru terbaca.');
            $db->prepare('INSERT INTO withdrawals (user_id, request_token, trx_id, amount, provider, account_name, account_enc, account_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$userId, $token, Withdrawal::newTrx(), $amount, $method['provider'], $method['account_name'], $method['account_enc'], $method['account_hash']]);
            $id = (int) $db->lastInsertId();
            Ledger::add($userId, 'withdrawal', -$amount, "wd:$id", null, $id);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    /** @param array $file entri $_FILES */
    /** Bukti transfer opsional: tanpa berkas, penarikan tetap bisa ditandai dibayar. */
    public static function pay(int $id, int $adminId, array $file): void
    {
        $proof = ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : ProofFile::store($file);
        try {
            self::process($id, static function (array $row) use ($adminId, $proof): void {
                // Saldo minus berarti fee klaim awal ditarik kembali setelah penarikan diajukan: uangnya tidak lagi didukung views.
                $db = Database::pdo();
                $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$row['user_id']]);
                $balance = Ledger::balance((int) $row['user_id']);
                if ($balance < 0) throw new PayoutException('Saldo user minus ' . rupiah(-$balance) . ' karena fee klaim awal ditarik kembali. Tolak penarikan ini supaya dananya dikembalikan ke saldo.');
                Database::pdo()->prepare("UPDATE withdrawals SET status = 'paid', proof_file = ?, processed_by = ?, processed_at = NOW() WHERE id = ?")->execute([$proof, $adminId, $row['id']]);
            }, $adminId, 'withdrawal.paid');
        } catch (\Throwable $error) {
            if ($proof) ProofFile::delete($proof);
            throw $error;
        }
    }

    /**
     * Admin mencatat transfer yang dilakukan di luar alur pengajuan.
     * 'manual': transfer sungguhan, saldo freelancer dipotong lewat ledger.
     * 'test': data uji tanpa uang, hanya di server uji, ditandai Data uji di riwayat freelancer dan tidak ikut total.
     */
    public static function record(int $userId, int $amount, string $source, int $paidAt, string $note, array $file, int $adminId): string
    {
        if (!in_array($source, ['manual', 'test'], true)) throw new PayoutException('Jenis catatan tidak dikenal.');
        if ($source === 'test' && !DemoThreads::enabled()) throw new PayoutException('Data uji hanya bisa dibuat di server uji (DEMO_THREADS=1).');
        if ($source === 'test' && !self::tester($userId)) throw new PayoutException('Data uji hanya untuk akun tester (akun Threads demo), bukan freelancer sungguhan.');
        if ($amount < 1000 || $amount > 100_000_000) throw new PayoutException('Nominal 1.000 sampai 100.000.000.');
        if ($paidAt > time() + 300 || $paidAt < time() - 365 * 86400) throw new PayoutException('Waktu transfer harus dalam setahun terakhir.');
        if (mb_strlen($note) > 200) throw new PayoutException('Catatan maksimal 200 karakter.');
        $method = PayoutMethod::forUser($userId) ?? throw new PayoutException('Freelancer ini belum menyimpan rekening pencairan.');
        $proof = ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : ProofFile::store($file);
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$userId]);
            if ($source === 'manual' && $amount > Ledger::balance($userId)) throw new PayoutException('Saldo freelancer tidak cukup untuk dicatat sebagai transfer.');
            $trx = Withdrawal::newTrx();
            $at = date('Y-m-d H:i:s', $paidAt);
            $db->prepare("INSERT INTO withdrawals (user_id, request_token, trx_id, amount, provider, account_name, account_enc, account_hash, status, proof_file, processed_by, processed_at, created_at, source, note)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?, ?, ?, ?, ?, ?)")
                ->execute([$userId, bin2hex(random_bytes(16)), $trx, $amount, $method['provider'], $method['account_name'], $method['account_enc'], $method['account_hash'], $proof, $adminId, $at, $at, $source, $note !== '' ? $note : null]);
            $id = (int) $db->lastInsertId();
            if ($source === 'manual') Ledger::add($userId, 'withdrawal', -$amount, "wd:$id", null, $id, $note !== '' ? $note : 'Transfer dicatat admin');
            Audit::add($adminId, "withdrawal.recorded_$source", "user:$userId", ['withdrawal' => $id, 'amount' => $amount]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            if ($proof) ProofFile::delete($proof);
            throw $error;
        }
        return $trx;
    }

    /** Akun tester: akun Threads-nya adalah akun demo. */
    private static function tester(int $userId): bool
    {
        $st = Database::pdo()->prepare('SELECT 1 FROM threads_accounts a JOIN demo_accounts d ON d.threads_pk = a.threads_pk WHERE a.user_id = ?');
        $st->execute([$userId]);
        return (bool) $st->fetchColumn();
    }

    public static function reject(int $id, int $adminId, string $reason): void
    {
        self::process($id, static function (array $row) use ($adminId, $reason): void {
            Database::pdo()->prepare("UPDATE withdrawals SET status = 'rejected', reason = ?, processed_by = ?, processed_at = NOW() WHERE id = ?")->execute([$reason, $adminId, $row['id']]);
            Ledger::add((int) $row['user_id'], 'refund', (int) $row['amount'], "wd-refund:{$row['id']}", null, (int) $row['id']);
        }, $adminId, 'withdrawal.rejected');
    }

    /** Pengajuan 24 jam terakhir yang tidak ditolak. */
    public static function lastDay(int $userId): int
    {
        $st = Database::pdo()->prepare("SELECT COUNT(*) FROM withdrawals WHERE user_id = ? AND status <> 'rejected' AND created_at > NOW() - INTERVAL 1 DAY");
        $st->execute([$userId]);
        return (int) $st->fetchColumn();
    }

    /** Ada utas yang dihitung tetapi belum dicoba baca dalam satu jam terakhir. */
    public static function needsRefresh(int $userId): bool
    {
        $st = Database::pdo()->prepare("SELECT s.last_checked_at, s.last_attempt_at, c.status, c.ends_at FROM submissions s
            JOIN participations p ON p.id = s.participation_id JOIN campaigns c ON c.id = p.campaign_id JOIN threads_accounts a ON a.id = p.account_id
            WHERE a.user_id = ? AND s.status = 'approved'");
        $st->execute([$userId]);
        foreach ($st as $row) {
            if (!ViewRefresher::allowed($row)) continue;
            if (max(strtotime($row['last_checked_at']), strtotime($row['last_attempt_at'] ?? '1970-01-02')) < time() - self::FRESH) return true;
        }
        return false;
    }

    private static function process(int $id, callable $run, int $adminId, string $action): void
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $row = Withdrawal::find($id, true) ?? throw new PayoutException('Penarikan tidak ditemukan.');
            if ($row['status'] !== 'pending') throw new PayoutException('Penarikan ini sudah diproses.');
            $run($row);
            $db->prepare('INSERT INTO audit_logs (actor_id, action, target, meta_json) VALUES (?, ?, ?, ?)')
                ->execute([$adminId, $action, "withdrawal:$id", json_encode(['amount' => (int) $row['amount']], JSON_THROW_ON_ERROR)]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
