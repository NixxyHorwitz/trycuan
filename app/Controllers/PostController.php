<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Session;
use App\Core\View;
use App\Models\Campaign;
use App\Models\Participation;
use App\Models\ShortLink;
use App\Models\Submission;
use App\Models\ThreadsAccount;

/** Semua utas milik akun, lintas campaign. */
final class PostController
{
    public function index(): void
    {
        $account = ThreadsAccount::forUser((int) Auth::user()['id']);
        $id = (int) ($account['id'] ?? 0);
        $status = in_array(query('status'), ['pending', 'approved', 'rejected', 'kosong'], true) ? query('status') : '';
        $campaign = ctype_digit(query('campaign')) ? (int) query('campaign') : 0;
        $text = mb_substr(query('cari'), 0, 60);
        $page = ctype_digit(query('halaman')) ? max(1, min(1000, (int) query('halaman'))) : 1;
        [$posts, $total] = Submission::forAccount($id, $status, $campaign, $text, $page);
        $form = $_SESSION['post_form'] ?? null;
        unset($_SESSION['post_form']);
        $current = $account ? Participation::current($id) : null;
        $link = $account ? ShortLink::forAccount($id) : null;
        View::render('posts', [
            'title' => 'Utas', 'active' => 'posts', 'account' => $account, 'posts' => $posts, 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / Submission::PAGE),
            'stats' => Submission::accountStats($id), 'current' => $current, 'open' => $current && Campaign::state($current) === 'open', 'linked' => $link && $link['link_verified_at'] !== null, 'form' => $form, 'campaigns' => $account ? Participation::forAccount($id) : [], 'status' => $status, 'campaign' => $campaign, 'text' => $text,
        ], 'app');
    }

    /** Menutup kabar keputusan utas. */
    public function dismissNews(): void
    {
        \App\Services\PostNews::dismiss((int) Auth::user()['id']);
        $back = post('kembali');
        redirect(preg_match('#^/[a-z0-9/-]{0,60}$#D', $back) && !str_starts_with($back, '//') ? $back : '/dashboard');
    }
}
