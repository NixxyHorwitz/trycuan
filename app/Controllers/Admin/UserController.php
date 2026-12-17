<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\View;
use App\Models\Audit;
use App\Models\Ledger;
use App\Models\PayoutMethod;
use App\Models\ShortLink;
use App\Models\ThreadsAccount;
use App\Models\User;
use App\Services\Csv;
use App\Services\Mail\Mailer;
use App\Services\PasswordReset;
use App\Services\Threads\DemoSource;
use App\Services\Threads\Identifier;
use App\Services\Threads\ThreadsException;
use App\Services\UserAdmin;
use App\Services\UserDossier;
use App\Services\VerificationException;

final class UserController
{
    public function index(): void
    {
        $this->list();
    }

    /** Tindakan massal dari daftar: blokir atau buka blokir user yang dicentang. */
    public function bulk(): void
    {
        $admin = (int) Auth::user()['id'];
        $ids = array_slice(array_filter((array) ($_POST['ids'] ?? []), 'is_string'), 0, 200);
        $do = post('tindakan');
        $reason = self::reason();
        $error = match (true) {
            !in_array($do, ['blokir', 'buka'], true) => 'Pilih tindakan.',
            !$ids => 'Centang minimal satu user.',
            $reason === '' => 'Isi alasan, 3 sampai 300 karakter.',
            default => null,
        };
        if ($error) {
            $this->list($error);
            return;
        }
        $done = UserAdmin::bulkStatus($ids, $do === 'blokir' ? 'blocked' : 'active', $admin, $reason);
        Session::flash($done ? "$done user " . ($do === 'blokir' ? 'diblokir.' : 'dibuka blokirnya.') : 'Tidak ada user yang berubah.');
        redirect('/admin/user' . (query('kembali') !== '' && preg_match('/^\?[\w=&%.\-]{0,300}$/D', query('kembali')) ? query('kembali') : ''));
    }

    public function export(): void
    {
        [$query, $status, $sort, $filter] = self::filter();
        [$users] = User::search($query, $status, $sort, 1, 10000, $filter);
        Audit::add((int) Auth::user()['id'], 'user.exported', 'users', ['rows' => count($users), 'filter' => $filter]);
        Csv::send('freelancer', ['ID', 'Nama', 'Email', 'Status', 'Daftar', 'Masuk terakhir', 'Threads', 'Saldo', 'Views', 'Campaign'], array_map(
            static fn (array $u): array => [$u['id'], $u['name'], $u['email'], $u['status'], $u['created_at'], $u['last_login_at'], $u['username'], $u['balance'], $u['views'], $u['campaigns']],
            $users
        ));
    }

    public function detail(int $id): void
    {
        $this->show($id, self::tab(query('tab')));
    }

    public function action(int $id): void
    {
        $admin = (int) Auth::user()['id'];
        $reason = self::reason();
        $do = post('tindakan');
        $tab = self::tab(post('tab'));
        try {
            if (in_array($do, ['blokir', 'buka', 'lepas'], true) && $reason === '') throw new VerificationException('Isi alasan, 3 sampai 300 karakter.');
            switch ($do) {
                case 'blokir':
                    UserAdmin::setStatus($id, 'blocked', $admin, $reason);
                    Session::flash('User diblokir. Semua sesinya berakhir dan link bio-nya mati.');
                    break;
                case 'buka':
                    UserAdmin::setStatus($id, 'active', $admin, $reason);
                    Session::flash('Blokir dibuka.');
                    break;
                case 'lepas':
                    UserAdmin::detach($id, $admin, $reason);
                    Session::flash('Akun Threads dilepas.');
                    break;
                case 'username':
                    $username = Identifier::username(post('username')) ?? throw new VerificationException('Username tidak valid.');
                    UserAdmin::rename($id, $username, $admin, DemoSource::make());
                    Session::flash('Username diperbarui.');
                    break;
                case 'profil':
                    UserAdmin::updateProfile($id, post('name'), post('email'), $admin);
                    Session::flash('Profil diperbarui.');
                    break;
                case 'keluarkan':
                    $count = UserAdmin::endSessions($id, $admin);
                    Session::flash($count ? "$count sesi diakhiri. User harus masuk lagi." : 'User dikeluarkan dari semua perangkat.');
                    break;
                case 'reset':
                    UserAdmin::sendReset($id, $admin, new PasswordReset(Mailer::make()));
                    Session::flash('Link atur ulang password dikirim ke email user. Berlaku 30 menit.');
                    break;
                case 'saldo':
                    $raw = (string) preg_replace('/\D/', '', post('nominal'));
                    if ($raw === '' || strlen($raw) > 9) throw new VerificationException('Isi nominal dalam angka.');
                    $amount = (int) $raw * (post('arah') === 'kurang' ? -1 : 1);
                    UserAdmin::adjustBalance($id, $amount, trim((string) preg_replace('/[\s\p{C}]+/u', ' ', post('catatan_saldo'))), post('token'), $admin);
                    Session::flash('Saldo ' . ($amount > 0 ? 'ditambah ' : 'dikurangi ') . rupiah(abs($amount)) . '.');
                    break;
                case 'chat':
                    UserAdmin::setChat($id, post('izin') === '1', $admin);
                    Session::flash(post('izin') === '1' ? 'Akses live chat dibuka.' : 'Akses live chat dibatasi.');
                    break;
                case 'catatan':
                    UserAdmin::addNote($id, post('catatan'), $admin);
                    Session::flash('Catatan disimpan.');
                    break;
                case 'hapus-catatan':
                    UserAdmin::deleteNote($id, (int) post('catatan_id'), $admin);
                    Session::flash('Catatan dihapus.');
                    break;
                default:
                    throw new HttpException(400, 'Tindakan tidak dikenal.');
            }
        } catch (VerificationException $error) {
            $this->show($id, $tab, $error->getMessage());
            return;
        } catch (ThreadsException $error) {
            $this->show($id, $tab, $error->outcome->message());
            return;
        }
        redirect("/admin/user/$id" . ($tab === 'ringkasan' ? '' : "?tab=$tab"));
    }

    private static function reason(): string
    {
        $reason = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', post('alasan')));
        return mb_strlen($reason) >= 3 && mb_strlen($reason) <= 300 ? $reason : '';
    }

    private static function tab(string $tab): string
    {
        return isset(UserDossier::TABS[$tab]) ? $tab : 'ringkasan';
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} kata kunci, status, urutan, filter tambahan */
    private static function filter(): array
    {
        return [
            mb_substr(query('cari'), 0, 80),
            in_array(query('status'), ['active', 'blocked'], true) ? query('status') : '',
            in_array(query('urut'), ['saldo', 'views', 'lama', 'masuk'], true) ? query('urut') : '',
            isset(User::FILTERS[query('f')]) ? query('f') : '',
        ];
    }

    private function list(?string $error = null): void
    {
        [$query, $status, $sort, $filter] = self::filter();
        $page = max(1, min(100000, (int) query('halaman')));
        [$users, $total] = User::search($query, $status, $sort, $page, User::PAGE, $filter);
        View::render('admin/users', ['title' => 'Freelancer', 'active' => 'users', 'users' => $users, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / User::PAGE)),
            'query' => $query, 'status' => $status, 'sort' => $sort, 'filter' => $filter, 'counts' => User::counts(), 'errors' => $error ? ['form' => $error] : []], 'admin', $error ? 422 : 200);
    }

    private function show(int $id, string $tab, ?string $error = null): void
    {
        $row = User::find($id) ?? throw new HttpException(404, 'User tidak ditemukan.');
        if ($row['role'] === 'admin') throw new HttpException(404, 'Admin dikelola di halaman Tim admin.');
        $account = ThreadsAccount::forUser($id);
        $data = [
            'title' => $row['name'],
            'active' => 'users',
            'row' => $row,
            'tab' => $tab,
            'account' => $account,
            'link' => $account ? ShortLink::forAccount((int) $account['id']) : null,
            'stats' => UserDossier::stats($id),
            'linked' => UserDossier::linked($id),
            'method' => PayoutMethod::forUser($id),
            'noteCount' => count(UserDossier::notes($id)),
            'errors' => $error ? ['form' => $error] : [],
        ];
        // Hanya data tab yang sedang dibuka yang diambil.
        $data += match ($tab) {
            'ringkasan' => ['parts' => UserDossier::participations($id)],
            'campaign' => ['parts' => UserDossier::participations($id)],
            'utas' => ['posts' => UserDossier::submissions($id)],
            'keuangan' => ['entries' => Ledger::forUser($id, 200), 'withdrawals' => UserDossier::withdrawals($id), 'token' => bin2hex(random_bytes(16))],
            'keamanan' => ['sessions' => UserDossier::sessions($id), 'devices' => UserDossier::devices($id)],
            'catatan' => ['notes' => UserDossier::notes($id)],
            'riwayat' => ['history' => UserDossier::history($id)],
        };
        View::render('admin/user', $data, 'admin', $error ? 422 : 200);
    }
}
