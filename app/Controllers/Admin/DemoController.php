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

    /** Utas tiruan untuk akun Threads asli yang sudah terhubung, tanpa akun demo. */
    public function real(int $id): void
    {
        $this->guard();
        $account = DemoThreads::realAccount($id) ?? throw new HttpException(404, 'Akun Threads tidak ditemukan.');
        if (post('tindakan') === 'klik') {
            try {
                $n = DemoThreads::clicks(['account_id' => $id], $this->int('jumlah', 1, 2000), $this->int('valid', 0, 100), $this->int('jam', 1, 168));
            } catch (VerificationException $error) {
                $this->show(['asli' => $error->getMessage()], $_POST, null, $id);
                return;
            }
            Audit::add($this->admin(), 'demo.real_clicks', 'account:' . $id, ['count' => $n, 'username' => $account['username']]);
            Session::flash("$n klik tiruan dikirim ke link bio @{$account['username']}.");
            redirect("/admin/threads-demo?asli=$id");
        }
        if (post('tindakan') !== 'utas') throw new HttpException(400, 'Tindakan tidak dikenal.');
        try {
            $text = trim(str_replace("\r\n", "\n", post('text')));
            if (mb_strlen($text) < 3 || mb_strlen($text) > 500) throw new VerificationException('Isi teks utas, 3 sampai 500 karakter.');
            $ago = max(0, min(720, (int) post('menit_lalu')));
            DemoThreads::createPost(0, $text, time() - $ago * 60, $this->int('views', 0, 10_000_000), $this->int('growth', 0, 1_000_000), (float) str_replace(',', '.', post('like_pct') ?: '3'), $id);
        } catch (VerificationException $error) {
            $this->show(['asli' => $error->getMessage()], $_POST, null, $id);
            return;
        }
        Audit::add($this->admin(), 'demo.real_post', 'account:' . $id, ['username' => $account['username']]);
        Session::flash('Utas tiruan dibuat untuk @' . $account['username'] . '. Salin link-nya dan kirim dari akun freelancer itu.');
        redirect("/admin/threads-demo?asli=$id");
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
            'buang' => null,
            default => throw new HttpException(400, 'Tindakan tidak dikenal.'),
        };
        $back = $post['account_id'] ? '/admin/threads-demo?asli=' . (int) $post['account_id'] : '/admin/threads-demo?akun=' . (int) $post['demo_account_id'];
        Audit::add($this->admin(), 'demo.post_' . post('tindakan'), "demo-post:$id");
        if ($change === null) {
            DemoThreads::deletePost($id);
            Session::flash('Utas tiruan dihapus dari daftar. Utas yang sudah dikirim freelancer akan terbaca hilang saat views di-refresh.');
            redirect($back);
        }
        DemoThreads::adjust($id, $change);
        Session::flash('Utas demo diperbarui. Tekan Refresh views di beranda tester untuk membacanya.');
        redirect($back);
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

    private function show(array $errors = [], array $old = [], ?int $selected = null, ?int $realId = null): void
    {
        $accounts = DemoThreads::enabled() ? DemoThreads::accounts() : [];
        $realId ??= ctype_digit(query('asli')) ? (int) query('asli') : null;
        $real = $realId && DemoThreads::enabled() ? DemoThreads::realAccount($realId) : null;
        $selected ??= $real ? 0 : (ctype_digit(query('akun')) ? (int) query('akun') : (int) ($accounts[0]['id'] ?? 0));
        $current = null;
        foreach ($accounts as $a) if ((int) $a['id'] === $selected) $current = $a;
        View::render('admin/demo', ['title' => 'Threads demo', 'active' => 'demo', 'enabled' => DemoThreads::enabled(), 'accounts' => $accounts, 'current' => $current,
            'posts' => $current ? DemoThreads::posts((int) $current['id']) : [], 'campaign' => $current && $current['account_id'] ? \App\Models\Participation::current((int) $current['account_id']) : null,
            'real' => $real, 'realPosts' => $real ? DemoThreads::realPosts((int) $real['id']) : [], 'realCampaign' => $real ? \App\Models\Participation::current((int) $real['id']) : null,
            'realList' => DemoThreads::enabled() ? DemoThreads::realAccounts(mb_substr(trim(query('cari')), 0, 60)) : [], 'search' => mb_substr(trim(query('cari')), 0, 60),
            'errors' => $errors, 'old' => $old], 'admin', $errors ? 422 : 200);
    }
}
