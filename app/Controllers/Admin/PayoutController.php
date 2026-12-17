<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Models\Audit;
use App\Models\PayoutChange;
use App\Models\PayoutMethod;
use App\Models\Withdrawal;
use App\Services\Csv;
use App\Services\EarlyClaim;
use App\Services\FeeCredit;
use App\Services\PayoutException;
use App\Services\ProofFile;
use App\Services\WithdrawalService;

final class PayoutController
{
    public function fees(?int $id = null): void
    {
        $this->showFees();
    }

    /** Keputusan atas klaim fee freelancer. $id adalah ID klaim. */
    public function decideFee(int $id): void
    {
        $admin = (int) Auth::user()['id'];
        try {
            switch (post('keputusan')) {
                case 'setujui':
                    $got = EarlyClaim::approve($id, $admin);
                    Session::flash(rupiah($got) . ' masuk ke saldo freelancer.');
                    break;
                case 'tolak':
                    EarlyClaim::reject($id, $admin, self::reason(), post('tolak_akun') === '1');
                    Session::flash(post('tolak_akun') === '1' ? 'Klaim ditolak dan fee akun di campaign ini dibatalkan.' : 'Klaim ditolak. Freelancer bisa mengajukan lagi.');
                    break;
                default:
                    throw new HttpException(400, 'Keputusan tidak dikenal.');
            }
        } catch (PayoutException $error) {
            $this->showFees([$id => $error->getMessage()]);
            return;
        }
        redirect('/admin/fee');
    }

    public function withdrawals(?int $id = null): void
    {
        if ($id !== null) {
            $this->showDetail($id);
            return;
        }
        $this->showWithdrawals();
    }

    public function process(int $id): void
    {
        $admin = (int) Auth::user()['id'];
        try {
            switch (post('keputusan')) {
                case 'bayar':
                    WithdrawalService::pay($id, $admin, is_array($_FILES['bukti'] ?? null) ? $_FILES['bukti'] : []);
                    Session::flash('Penarikan ditandai dibayar.');
                    break;
                case 'tolak':
                    $reason = self::reason();
                    if ($reason === '') throw new PayoutException('Isi alasan, 3 sampai 300 karakter.');
                    WithdrawalService::reject($id, $admin, $reason);
                    Session::flash('Penarikan ditolak dan saldo dikembalikan.');
                    break;
                case 'ubah':
                    WithdrawalService::edit($id, [
                        'amount' => (int) preg_replace('/\D/', '', post('nominal')), 'provider' => post('tujuan'), 'account_name' => post('pemilik'), 'account_no' => post('nomor'),
                        'note' => trim((string) preg_replace('/[\s\p{C}]+/u', ' ', post('catatan'))), 'reason' => trim((string) preg_replace('/[\s\p{C}]+/u', ' ', post('alasan'))), 'processed_at' => post('diproses'),
                    ], is_array($_FILES['bukti'] ?? null) ? $_FILES['bukti'] : [], post('hapus_bukti') === '1', $admin);
                    Session::flash('Data penarikan diperbarui.');
                    break;
                case 'buka':
                    WithdrawalService::reopen($id, $admin);
                    Session::flash('Penarikan dibuka lagi dan kembali ke status Menunggu.');
                    break;
                case 'hapus':
                    $row = WithdrawalService::delete($id, post('kembalikan') === '1', self::reason(), $admin);
                    Session::flash('Penarikan ' . $row['trx_id'] . ' dihapus' . (post('kembalikan') === '1' || $row['status'] === 'pending' ? ' dan nominalnya kembali ke saldo.' : '. Saldo tidak berubah.'));
                    redirect(post('kembali') === 'detail' ? '/admin/penarikan?status=semua' : self::back());
                default:
                    throw new HttpException(400, 'Keputusan tidak dikenal.');
            }
        } catch (PayoutException $error) {
            if (post('kembali') === 'detail') $this->showDetail($id, [$id => $error->getMessage()]);
            else $this->showWithdrawals([$id => $error->getMessage()]);
            return;
        }
        redirect(post('kembali') === 'detail' ? "/admin/penarikan/$id" : self::back());
    }

    /** Aksi massal dari daftar: bayar, tolak, buka lagi, atau hapus banyak penarikan sekaligus. */
    public function bulk(): void
    {
        $admin = (int) Auth::user()['id'];
        $action = post('tindakan');
        $labels = ['bayar' => 'dibayar', 'tolak' => 'ditolak', 'buka' => 'dibuka lagi', 'hapus' => 'dihapus'];
        if (!isset($labels[$action])) throw new HttpException(400, 'Tindakan tidak dikenal.');
        $ids = array_values(array_unique(array_map('intval', array_filter(array_slice((array) ($_POST['ids'] ?? []), 0, 100), static fn ($v): bool => is_string($v) && ctype_digit($v)))));
        $reason = self::reason();
        if (!$ids) {
            Session::flash('Pilih penarikan dulu.');
            redirect(self::back());
        }
        if (($action === 'tolak' || $action === 'hapus') && $reason === '') {
            Session::flash('Isi alasan 3 sampai 300 karakter untuk menolak atau menghapus.');
            redirect(self::back());
        }
        $done = 0;
        $skip = [];
        foreach ($ids as $id) {
            $row = Withdrawal::find($id);
            if (!$row) continue;
            try {
                match ($action) {
                    'bayar' => $row['status'] === 'pending' ? WithdrawalService::pay($id, $admin, []) : throw new PayoutException('bukan menunggu'),
                    'tolak' => $row['status'] === 'pending' ? WithdrawalService::reject($id, $admin, $reason) : throw new PayoutException('bukan menunggu'),
                    'buka' => WithdrawalService::reopen($id, $admin),
                    'hapus' => WithdrawalService::delete($id, false, $reason, $admin),
                };
                $done++;
            } catch (PayoutException $error) {
                $skip[] = $row['trx_id'] . ' (' . rtrim($error->getMessage(), '.') . ')';
            }
        }
        Session::flash("$done penarikan {$labels[$action]}." . ($skip ? ' Dilewati: ' . implode(', ', array_slice($skip, 0, 5)) . (count($skip) > 5 ? ', dan ' . (count($skip) - 5) . ' lainnya.' : '.') : ''));
        redirect(self::back());
    }

    /** Kembali ke daftar dengan saringan yang sama. Hanya jalur daftar penarikan yang diterima. */
    private static function back(): string
    {
        $to = post('ke');
        return preg_match('~^/admin/penarikan(\?[\w%&=.+:-]*)?$~D', $to) ? $to : '/admin/penarikan';
    }

    /** Catat transfer di luar alur pengajuan: transfer manual (memotong saldo) atau data uji (server uji saja). */
    public function record(): void
    {
        $admin = (int) Auth::user()['id'];
        $user = \App\Models\User::findByEmail(mb_strtolower(trim(post('email'))));
        $at = strtotime(str_replace('T', ' ', post('waktu'))) ?: time();
        try {
            if (!$user || $user['role'] !== 'freelancer') throw new PayoutException('Freelancer dengan email itu tidak ditemukan.');
            $trx = WithdrawalService::record((int) $user['id'], (int) preg_replace('/\D/', '', post('nominal')), post('jenis'), $at, trim((string) preg_replace('/[\s\p{C}]+/u', ' ', post('catatan'))),
                is_array($_FILES['bukti'] ?? null) ? $_FILES['bukti'] : [], $admin);
        } catch (PayoutException $error) {
            $this->showWithdrawals(['catat' => $error->getMessage()]);
            return;
        }
        Session::flash("Transfer $trx dicatat untuk {$user['name']}.");
        redirect('/admin/penarikan?status=paid');
    }

    public function proof(int $id): void
    {
        $row = Withdrawal::find($id);
        if (!$row || !$row['proof_file'] || !is_file(ProofFile::path($row['proof_file']))) throw new HttpException(404, 'Bukti tidak ditemukan.');
        ProofFile::send($row['proof_file']);
    }

    /** Nomor rekening tetap disamarkan di berkas ekspor. */
    /** Ekspor CSV mengikuti saringan yang sedang dipakai. Nomor rekening tetap disamarkan. */
    public function export(): void
    {
        $f = Withdrawal::filters($_GET);
        [$rows] = Withdrawal::search($f, 1, 5000);
        Audit::add((int) Auth::user()['id'], 'withdrawal.exported', 'withdrawals', ['rows' => count($rows), 'filter' => array_filter($f)]);
        Csv::send('penarikan', ['ID transaksi', 'Nama', 'Email', 'Threads', 'Nominal', 'Tujuan', 'Nomor', 'Pemilik', 'Status', 'Sumber', 'Diajukan', 'Diproses', 'Diproses oleh', 'Alasan', 'Catatan'], array_map(static fn (array $w): array => [
            $w['trx_id'], $w['name'], $w['email'], $w['username'], $w['amount'], \App\Models\PayoutProvider::name($w['provider']), PayoutMethod::masked($w), $w['account_name'],
            Withdrawal::STATUS[$w['status']], Withdrawal::SOURCES[$w['source']] ?? $w['source'], $w['created_at'], $w['processed_at'], $w['admin_name'], $w['reason'], $w['note'],
        ], $rows));
    }

    /** Permintaan ganti tujuan pencairan dari freelancer. */
    public function changes(?array $errors = null, int $status = 200): void
    {
        $tab = query('status');
        if (!isset(PayoutChange::STATUS[$tab])) $tab = 'pending';
        View::render('admin/payout_changes', ['title' => 'Ganti rekening', 'active' => 'changes', 'tab' => $tab, 'rows' => PayoutChange::list($tab), 'counts' => PayoutChange::counts(), 'errors' => $errors ?? []], 'admin', $errors ? $status : 200);
    }

    public function decideChange(int $id): void
    {
        $admin = (int) Auth::user()['id'];
        try {
            switch (post('keputusan')) {
                case 'setujui':
                    $row = PayoutChange::approve($id, $admin);
                    Session::flash('Tujuan pencairan baru disetujui dan langsung dipakai.');
                    break;
                case 'tolak':
                    $row = PayoutChange::reject($id, $admin, self::reason());
                    Session::flash('Permintaan ditolak. Freelancer melihat alasannya di halaman Saldo.');
                    break;
                default:
                    throw new HttpException(400, 'Keputusan tidak dikenal.');
            }
        } catch (PayoutException $error) {
            $this->changes([$id => $error->getMessage()], 422);
            return;
        }
        redirect('/admin/rekening');
    }

    private static function reason(): string
    {
        $reason = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', post('alasan')));
        return mb_strlen($reason) >= 3 && mb_strlen($reason) <= 300 ? $reason : '';
    }

    private function showFees(array $errors = []): void
    {
        $tab = isset(EarlyClaim::STATUS[query('status')]) ? query('status') : 'pending';
        View::render('admin/fees', ['title' => 'Pencairan fee', 'active' => 'fees', 'rows' => EarlyClaim::queue($tab), 'tab' => $tab, 'counts' => EarlyClaim::counts(), 'errors' => $errors], 'admin', $errors ? 422 : 200);
    }

    private function showWithdrawals(array $errors = []): void
    {
        $f = Withdrawal::filters($_GET);
        $page = ctype_digit(query('halaman')) ? max(1, min(1000, (int) query('halaman'))) : 1;
        [$rows, $total, $sum] = Withdrawal::search($f, $page);
        View::render('admin/withdrawals', ['title' => 'Penarikan', 'active' => 'withdrawals', 'rows' => $rows, 'total' => $total, 'sum' => $sum, 'page' => $page,
            'pages' => max(1, (int) ceil($total / Withdrawal::PER_PAGE)), 'f' => $f, 'tab' => $f['status'], 'counts' => Withdrawal::counts(), 'summary' => Withdrawal::summary(), 'errors' => $errors], 'admin', $errors ? 422 : 200);
    }

    private function showDetail(int $id, array $errors = []): void
    {
        $w = Withdrawal::detail($id) ?? throw new HttpException(404, 'Penarikan tidak ditemukan.');
        View::render('admin/withdrawal', ['title' => 'Penarikan ' . $w['trx_id'], 'active' => 'withdrawals', 'w' => $w, 'errors' => $errors], 'admin', $errors ? 422 : 200);
    }
}
