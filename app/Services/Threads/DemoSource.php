<?php
declare(strict_types=1);

namespace App\Services\Threads;

use App\Core\Database;
use App\Models\ShortLink;
use App\Services\DemoThreads;

/** Membaca akun dan utas demo dari database; selain itu diteruskan ke sumber asli. */
final class DemoSource implements ThreadsSource
{
    public function __construct(private readonly ThreadsSource $real)
    {
    }

    /** Sumber yang dipakai aplikasi. Demo hanya ikut bila diaktifkan. */
    public static function make(): ThreadsSource
    {
        return DemoThreads::enabled() ? new self(new ThreadsScraper()) : new ThreadsScraper();
    }

    public function post(string $code): PostData
    {
        $post = DemoThreads::byCode($code);
        if (!$post) return $this->real->post($code);
        if ($post['removed']) throw new ThreadsException(Outcome::NotFound, 'Utas demo dihapus');
        $views = DemoThreads::views($post);
        return new PostData($code, $post['threads_pk'], $post['username'], strtotime($post['posted_at']), $post['text'], $views,
            $views === null ? null : (int) floor($views * (float) $post['like_pct'] / 100), false);
    }

    public function profile(string $username): ProfileData
    {
        $demo = DemoThreads::byUsername($username);
        if (!$demo) return $this->real->profile($username);
        // Bio otomatis memuat kode verifikasi yang sedang diminta untuk username ini.
        $st = Database::pdo()->prepare('SELECT code FROM threads_verifications WHERE username = ? AND expires_at > ? ORDER BY expires_at DESC LIMIT 1');
        $st->execute([$username, time()]);
        $code = (string) $st->fetchColumn();
        $st = Database::pdo()->prepare('SELECT id FROM threads_accounts WHERE threads_pk = ?');
        $st->execute([$demo['threads_pk']]);
        $account = $st->fetchColumn();
        $links = $account && $demo['link_on'] ? ['https://' . ShortLink::url(ShortLink::forAccount((int) $account))] : [];
        return new ProfileData($demo['threads_pk'], $username, trim("Akun demo untuk uji. $code"), $links, false);
    }
}
