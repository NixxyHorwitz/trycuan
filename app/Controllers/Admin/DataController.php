<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Session;
use App\Core\View;
use App\Models\Audit;
use App\Services\DataManager;
use App\Services\VerificationException;

/** Data manager: membersihkan log, trafik, data contoh, sampai reset total, plus unduh cadangan. */
final class DataController
{
    /** Kata yang harus diketik untuk tiap tingkat, supaya tidak terhapus karena salah klik. */
    public const WORD = 'HAPUS';
    public const WORD_TOTAL = 'RESET TOTAL';

    public function index(array $errors = [], ?string $open = null, int $status = 200): void
    {
        View::render('admin/data', [
            'title' => 'Data manager',
            'active' => 'data',
            'counts' => DataManager::counts(),
            'storage' => DataManager::storage(),
            'errors' => $errors,
            'open' => $open,
        ], 'admin', $errors ? $status : 200);
    }

    public function clean(): void
    {
        $admin = Auth::user();
        $key = post('kelompok');
        $total = $key === 'total';
        if (!$total && !isset(DataManager::GROUPS[$key])) throw new HttpException(400, 'Kelompok data tidak dikenal.');
        $needsPassword = $total || DataManager::GROUPS[$key][4];

        if (!RateLimiter::hit('data-clean:' . (int) $admin['id'], 10, 600)) {
            $this->index([$key => 'Terlalu sering. Tunggu beberapa menit.'], $key, 429);
            return;
        }
        $word = $total ? self::WORD_TOTAL : self::WORD;
        if (trim(post('konfirmasi')) !== $word) {
            $this->index([$key => "Ketik $word persis untuk melanjutkan."], $key, 422);
            return;
        }
        if ($needsPassword && !password_verify(post('password'), (string) $admin['password_hash'])) {
            $this->index([$key => 'Password kamu salah.'], $key, 422);
            return;
        }
        try {
            $done = DataManager::clean($key, (int) $admin['id']);
        } catch (VerificationException $error) {
            $this->index([$key => $error->getMessage()], $key, 422);
            return;
        }
        $sum = array_sum($done);
        $label = $total ? 'Reset total selesai' : DataManager::GROUPS[$key][0] . ' dibersihkan';
        Session::flash($sum ? "$label: " . number_format($sum, 0, ',', '.') . ' data dihapus.' : "$label. Tidak ada data yang perlu dihapus.");
        redirect('/admin/data');
    }

    /** Unduhan .sql.gz yang dibuat langsung oleh PHP. */
    public function backup(): void
    {
        $admin = (int) Auth::user()['id'];
        if (!RateLimiter::hit("data-backup:$admin", 5, 600)) throw new HttpException(429, 'Terlalu sering mengunduh cadangan. Tunggu beberapa menit.');
        Audit::add($admin, 'data.backup', 'data:all');
        @set_time_limit(300);
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="trycuan-' . date('Ymd-His') . '.sql.gz"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'wb');
        stream_filter_append($out, 'zlib.deflate', STREAM_FILTER_WRITE, ['window' => 31, 'level' => 6]);
        DataManager::export($out);
        fclose($out);
        exit;
    }
}
