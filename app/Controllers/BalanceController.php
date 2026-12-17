<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Session;
use App\Core\Validate;
use App\Core\View;
use App\Models\Ledger;
use App\Models\PayoutChange;
use App\Models\PayoutMethod;
use App\Models\PayoutProvider;
use App\Models\Setting;
use App\Models\Withdrawal;
use App\Services\EarlyClaim;
use App\Services\PayoutException;
use App\Services\ProofFile;
use App\Services\WithdrawalService;

final class BalanceController
{
    public function index(): void
    {
        $this->show();
    }

    public function method(): void
    {
        $user = Auth::user();
        $id = (int) $user['id'];
        $provider = post('provider');
        $name = Validate::cleanName(post('account_name'));
        $number = (string) preg_replace('/[\s.-]+/', '', post('account_no'));
        $old = ['provider' => $provider, 'account_name' => $name, 'account_no' => post('account_no')];
        if (!RateLimiter::hit("payout-method:$id", 10, 3600)) {
            $this->show(['provider' => 'Terlalu banyak percobaan. Coba lagi dalam satu jam.'], $old, 429);
            return;
        }
        $errors = array_filter([
            'provider' => PayoutProvider::usable($provider) ? null : 'Pilih bank atau e-wallet yang tersedia.',
            'account_name' => Validate::name($name),
            'account_no' => PayoutProvider::isEwallet($provider)
                ? (preg_match('/^(\+?62|0)8\d{7,12}$/D', $number) ? null : 'Isi nomor HP yang terdaftar di e-wallet, misalnya 081234567890.')
                : (preg_match('/^\d{6,20}$/D', $number) ? null : 'Nomor rekening harus 6 sampai 20 angka.'),
        ]);
        if ($errors) {
            $this->show($errors, $old);
            return;
        }
        $current = PayoutMethod::forUser($id);
        if (!$current) {
            // Tujuan pertama langsung dipakai.
            PayoutMethod::save($id, $provider, $name, $number);
            Session::flash('Rekening disimpan. Sekarang kamu bisa menarik saldo.');
            // Langsung lanjut ke lembar Tarik, supaya tidak perlu mencari tombolnya lagi.
            redirect('/saldo#tarik');
        }
        if ($current['provider'] === $provider && $current['account_name'] === $name && PayoutChange::number($current) === $number) {
            PayoutChange::cancel($id);
            Session::flash('Tujuan ini sama dengan yang sedang dipakai.');
            redirect('/saldo#rekening');
        }
        // Mengganti tujuan uang butuh persetujuan admin; sampai itu penarikan tetap ke tujuan lama.
        PayoutChange::request($id, $provider, $name, $number);
        Session::flash('Permintaan ganti tujuan dikirim ke admin. Tujuan lama tetap dipakai sampai disetujui.');
        redirect('/saldo#rekening');
    }

    public function cancelChange(): void
    {
        $done = PayoutChange::cancel((int) Auth::user()['id']);
        Session::flash($done ? 'Permintaan ganti tujuan dibatalkan.' : 'Tidak ada permintaan yang menunggu.');
        redirect('/saldo#rekening');
    }

    public function withdraw(): void
    {
        $id = (int) Auth::user()['id'];
        $raw = post('amount');
        if (!RateLimiter::hit("withdraw:$id", 20, 3600)) {
            $this->show(['amount' => 'Terlalu banyak percobaan. Coba lagi dalam satu jam.'], ['amount' => $raw], 429);
            return;
        }
        if (!preg_match('/^\d{1,12}$/D', $raw)) {
            $this->show(['amount' => 'Isi nominal dalam angka bulat.'], ['amount' => $raw]);
            return;
        }
        try {
            WithdrawalService::request($id, (int) $raw, post('token'));
        } catch (PayoutException $error) {
            $this->show(['amount' => $error->getMessage()], ['amount' => $raw]);
            return;
        }
        Session::flash('Penarikan diajukan. Perkiraan selesai ' . Setting::str('withdraw_eta') . '.');
        redirect('/saldo');
    }

    /** Klaim awal satu partisipasi. Nominal yang dilihat user ikut dikirim dan harus sama persis. */
    public function claim(): void
    {
        $id = (int) Auth::user()['id'];
        $part = post('participation');
        $amount = post('amount');
        if (!RateLimiter::hit("claim:$id", 20, 3600)) {
            $this->show(['claim' => 'Terlalu banyak percobaan. Coba lagi dalam satu jam.'], [], 429);
            return;
        }
        if (!preg_match('/^\d{1,12}$/D', $part) || !preg_match('/^\d{1,12}$/D', $amount)) {
            $this->show(['claim' => 'Formulir tidak valid. Muat ulang halaman.']);
            return;
        }
        try {
            $got = EarlyClaim::claim($id, (int) $part, (int) $amount);
        } catch (PayoutException $error) {
            $this->show(['claim' => $error->getMessage()]);
            return;
        }
        Session::flash('Klaim ' . rupiah($got) . ' diajukan. Masuk saldo setelah di-acc admin.');
        // Klaim dari halaman campaign kembali ke sana. Hanya alamat campaign sendiri, bukan URL bebas.
        $back = post('kembali');
        redirect(preg_match('#^/campaign/\d{1,12}$#D', $back) ? $back : '/saldo');
    }

    /** Klaim semua campaign sekaligus. Total yang dilihat user ikut dikirim dan harus sama persis. */
    public function claimAll(): void
    {
        $id = (int) Auth::user()['id'];
        $total = post('total');
        if (!RateLimiter::hit("claim:$id", 20, 3600)) {
            $this->show(['claim' => 'Terlalu banyak percobaan. Coba lagi dalam satu jam.'], [], 429);
            return;
        }
        $rows = array_filter(EarlyClaim::forUser($id), static fn (array $c): bool => $c['claim']['amount'] > 0);
        $sum = array_sum(array_map(static fn (array $c): int => $c['claim']['amount'], $rows));
        if (!preg_match('/^\d{1,12}$/D', $total) || (int) $total !== $sum || !$rows) {
            $this->show(['claim' => 'Nominal klaim berubah. Periksa lagi lalu klaim ulang.']);
            return;
        }
        $got = 0;
        $failed = [];
        foreach ($rows as $c) {
            try {
                $got += EarlyClaim::claim($id, (int) $c['id'], (int) $c['claim']['amount']);
            } catch (PayoutException $error) {
                $failed[] = $c['title'] . ': ' . $error->getMessage();
            }
        }
        if (!$got) {
            $this->show(['claim' => implode(' ', $failed) ?: 'Klaim gagal. Coba lagi.']);
            return;
        }
        Session::flash('Klaim ' . rupiah($got) . ' diajukan. Masuk saldo setelah di-acc admin.' . ($failed ? ' Sebagian gagal: ' . implode(' ', $failed) : ''));
        redirect('/saldo');
    }

    /** Bukti transfer dibuka lewat nomor transaksi acak, bukan ID baris. */
    public function proof(): void
    {
        $user = Auth::user();
        $row = Withdrawal::forUserTrx((int) $user['id'], query('trx'));
        // 404 juga untuk milik orang lain supaya keberadaannya tidak bocor.
        if (!$row || !$row['proof_file'] || !is_file(ProofFile::path($row['proof_file']))) {
            throw new HttpException(404, 'Bukti tidak ditemukan.');
        }
        ProofFile::send($row['proof_file']);
    }

    /** Halaman Riwayat: penarikan lengkap dan semua mutasi saldo. */
    public function history(): void
    {
        $id = (int) Auth::user()['id'];
        $tab = in_array(query('tab'), ['mutasi', 'klaim'], true) ? query('tab') : 'penarikan';
        $withdrawals = Withdrawal::forUser($id);
        View::render('history', [
            'title' => 'Riwayat', 'active' => 'history', 'tab' => $tab,
            'withdrawals' => $withdrawals,
            'claimsLog' => EarlyClaim::history($id),
            'entries' => Ledger::forUser($id, 300),
            'paid' => (int) self::sum("SELECT COALESCE(SUM(amount), 0) FROM withdrawals WHERE user_id = ? AND status = 'paid' AND source <> 'test'", $id),
            'requested' => (int) self::sum("SELECT COALESCE(SUM(amount), 0) FROM withdrawals WHERE user_id = ? AND status = 'pending'", $id),
            'earned' => (int) self::sum("SELECT COALESCE(SUM(amount), 0) FROM ledger WHERE user_id = ? AND type IN ('fee', 'claim', 'clawback')", $id),
        ], 'app');
    }

    private static function sum(string $sql, int $userId): int
    {
        $st = \App\Core\Database::pdo()->prepare($sql);
        $st->execute([$userId]);
        return (int) $st->fetchColumn();
    }

    private function show(array $errors = [], array $old = [], int $errorStatus = 422): void
    {
        $id = (int) Auth::user()['id'];
        View::render('balance', [
            'title' => 'Saldo',
            'active' => 'balance',
            'balance' => Ledger::balance($id),
            'method' => PayoutMethod::forUser($id),
            'change' => PayoutChange::pendingFor($id),
            'lastChange' => PayoutChange::lastFor($id),
            'pending' => Withdrawal::pendingFor($id),
            'recent' => Withdrawal::forUser($id, 3),
            'entries' => Ledger::forUser($id),
            'flow' => \App\Services\FeeFlow::forUser($id),
            'earned' => (int) self::sum("SELECT COALESCE(SUM(amount), 0) FROM ledger WHERE user_id = ? AND type IN ('fee', 'claim', 'clawback')", $id),
            'claims' => EarlyClaim::forUser($id),
            'paid' => (int) self::sum("SELECT COALESCE(SUM(amount), 0) FROM withdrawals WHERE user_id = ? AND status = 'paid' AND source <> 'test'", $id),
            'held' => (int) self::sum('SELECT COALESCE(SUM(IF(p.fee_total > p.fee_credited, p.fee_total - p.fee_credited, 0)), 0) FROM participations p JOIN threads_accounts a ON a.id = p.account_id WHERE a.user_id = ?', $id),
            'needsRefresh' => WithdrawalService::needsRefresh($id),
            'token' => bin2hex(random_bytes(16)),
            'errors' => $errors,
            'old' => $old,
        ], 'app', $errors ? $errorStatus : 200);
    }
}
