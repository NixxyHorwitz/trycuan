<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Models\Audit;
use App\Models\LoginSession;

/** Perangkat tempat admin sedang masuk, dan tombol untuk mengakhirinya. */
final class SessionController
{
    public function index(): void
    {
        View::render('admin/sessions', ['title' => 'Sesi login', 'active' => 'sessions', 'rows' => LoginSession::admins(), 'current' => Session::key()], 'admin');
    }

    public function action(): void
    {
        $admin = (int) Auth::user()['id'];
        $current = Session::key();
        switch (post('tindakan')) {
            case 'akhiri':
                $row = LoginSession::find(post('sesi'));
                if (!$row || $row['area'] !== 'admin') throw new HttpException(404, 'Sesi tidak ditemukan atau sudah berakhir.');
                LoginSession::end($row['id']);
                Audit::add($admin, 'session.ended', 'user:' . (int) $row['user_id'], ['device' => implode(' · ', array_slice(LoginSession::device($row['user_agent']), 0, 2))]);
                if ($row['id'] === $current) {
                    // Sesi ini sendiri: sama dengan keluar.
                    Auth::logout();
                    redirect('/admin/masuk');
                }
                Session::flash('Sesi diakhiri. Perangkat itu harus masuk lagi.');
                break;
            case 'akhiri-lain':
                $count = Session::endUser($admin, $current);
                Audit::add($admin, 'session.cleared', "user:$admin", ['count' => $count]);
                Session::flash($count ? "$count sesi lain diakhiri." : 'Tidak ada sesi lain.');
                break;
            default:
                throw new HttpException(400, 'Tindakan tidak dikenal.');
        }
        redirect('/admin/sesi');
    }
}
