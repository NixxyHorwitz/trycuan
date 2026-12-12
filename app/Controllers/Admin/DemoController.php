<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Models\Audit;
use App\Services\DemoThreads;
use App\Services\VerificationException;

/** Threads demo: akun dan utas tiruan untuk menguji alur freelancer. */
final class DemoController
{
    public function index(): void
    {
        $this->show();
    }

    public function create(): void
    {
        $this->guard();
        try {
            $id = DemoThreads::createAccount(trim(post('username')));
        } catch (VerificationException $error) {
            $this->show(['username' => $error->getMessage()], ['username' => post('username')]);
            return;
        }
        Audit::add($this->admin(), 'demo.account_created', "demo:$id");
        Session::flash('Akun demo dibuat. Pakai username ini di halaman Akun Threads milik tester.');
        redirect("/admin/threads-demo?akun=$id");
    }

    public function account(int $id): void
    {
        $this->guard();
        $demo = DemoThreads::account($id) ?? throw new HttpException(404, 'Akun demo tidak ditemukan.');
        try {
            switch (post('tindakan')) {
                case 'utas':
                    $text = trim(str_replace("\r\n", "\n", post('text')));
                    if (mb_strlen($text) < 3 || mb_strlen($text) > 500) throw new VerificationException('Isi teks utas, 3 sampai 500 karakter.');
                    $ago = max(0, min(720, (int) post('menit_lalu')));
                    DemoThreads::createPost($id, $text, time() - $ago * 60, $this->int('views', 0, 10_000_000), $this->int('growth', 0, 1_000_000), (float) str_replace(',', '.', post('like_pct') ?: '3'));
                    Session::flash('Utas demo dibuat. Salin link-nya dan kirim sebagai tester.');
                    break;
                case 'klik':
                    $n = DemoThreads::clicks($demo, $this->int('jumlah', 1, 2000), $this->int('valid', 0, 100), $this->int('jam', 1, 168));
                    Session::flash("$n klik demo dikirim ke link bio.");
                    break;
                case 'link':
                    DemoThreads::setLink($id, !$demo['link_on']);
                    Session::flash($demo['link_on'] ? 'Link dilepas dari bio demo.' : 'Link dipasang lagi di bio demo.');
                    break;
                case 'hapus':
                    DemoThreads::delete($id);
                    Session::flash('Akun demo dihapus.');
                    redirect('/admin/threads-demo');
                default:
                    throw new HttpException(400, 'Tindakan tidak dikenal.');
            }
        } catch (VerificationException $error) {
            $this->show(['akun' => $error->getMessage()], $_POST, $id);
            return;
        }
        Audit::add($this->admin(), 'demo.' . post('tindakan'), "demo:$id");
        redirect("/admin/threads-demo?akun=$id");
    }

    public function post(int $id): void
    {
        $this->guard();
        $post = DemoThreads::post($id) ?? throw new HttpException(404, 'Utas demo tidak ditemukan.');
        $change = match (post('tindakan')) {
            'tambah' => ['add_views' => $this->int('tambah', 1, 10_000_000)],
            'atur' => ['growth' => $this->int('growth', 0, 1_000_000), 'like_pct' => (float) str_replace(',', '.', post('like_pct'))],
            'sembunyikan' => ['hide_views' => !$post['hide_views']],
            'hapus' => ['removed' => !$post['removed']],
            default => throw new HttpException(400, 'Tindakan tidak dikenal.'),
        };
        DemoThreads::adjust($id, $change);
        Audit::add($this->admin(), 'demo.post_' . post('tindakan'), "demo-post:$id");
        Session::flash('Utas demo diperbarui. Tekan Refresh views di beranda tester untuk membacanya.');
        redirect('/admin/threads-demo?akun=' . (int) $post['demo_account_id']);
    }

    private function int(string $key, int $min, int $max): int
    {
        return max($min, min($max, (int) preg_replace('/\D/', '', post($key))));
    }

    private function admin(): int
    {
        return (int) Auth::user()['id'];
    }

    private function guard(): void
    {
        if (!DemoThreads::enabled()) throw new HttpException(403, 'Threads demo hanya aktif di server uji.');
    }

    private function show(array $errors = [], array $old = [], ?int $selected = null): void
    {
        $accounts = DemoThreads::enabled() ? DemoThreads::accounts() : [];
        $selected ??= ctype_digit(query('akun')) ? (int) query('akun') : (int) ($accounts[0]['id'] ?? 0);
        $current = null;
        foreach ($accounts as $a) if ((int) $a['id'] === $selected) $current = $a;
        View::render('admin/demo', ['title' => 'Threads demo', 'active' => 'demo', 'enabled' => DemoThreads::enabled(), 'accounts' => $accounts, 'current' => $current,
            'posts' => $current ? DemoThreads::posts((int) $current['id']) : [], 'campaign' => $current && $current['account_id'] ? \App\Models\Participation::current((int) $current['account_id']) : null,
            'errors' => $errors, 'old' => $old], 'admin', $errors ? 422 : 200);
    }
}
