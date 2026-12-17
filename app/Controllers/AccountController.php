<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\RateLimiter;
use App\Core\Session;
use App\Core\View;
use App\Models\Campaign;
use App\Models\Click;
use App\Models\Participation;
use App\Models\ShortLink;
use App\Models\ThreadsAccount;
use App\Services\AccountVerifier;
use App\Services\LinkVerifier;
use App\Services\ThreadsProfile;
use App\Services\Threads\Identifier;
use App\Services\Threads\ThreadsException;
use App\Services\Threads\DemoSource;
use App\Services\VerificationException;

final class AccountController
{
    public function index(): void
    {
        $this->show();
    }

    public function start(): void
    {
        $id = $this->userId();
        $input = trim(post('username'));
        $username = Identifier::username($input);
        if ($username === null) {
            $this->show(['username' => 'Isi username Threads, misalnya nama.kamu. Hanya huruf, angka, titik, dan garis bawah.'], $input);
            return;
        }
        if (!RateLimiter::hit("verify-start:$id", 10, 3600)) {
            $this->show(['username' => 'Terlalu banyak membuat kode. Coba lagi dalam satu jam.'], $input, 429);
            return;
        }
        if (!AccountVerifier::needsBio()) {
            // Tanpa kode bio: profil langsung dicek, jadi batas percobaannya sama dengan tombol Verifikasi.
            if (!RateLimiter::hit("verify-gap:$id", 1, 10)) {
                $this->show(['username' => 'Tunggu 10 detik sebelum mencoba lagi.'], $input, 429);
                return;
            }
            try {
                $this->verifier()->connect($id, $username);
            } catch (VerificationException $error) {
                $this->show(['username' => $error->getMessage()], $input);
                return;
            } catch (ThreadsException $error) {
                $this->show(['username' => $error->outcome->message()], $input);
                return;
            }
            Session::flash('Akun Threads terhubung.');
            redirect('/akun-threads');
        }
        try {
            $this->verifier()->start($id, $username);
        } catch (VerificationException) {
            // Sudah terverifikasi: halaman akun menampilkan statusnya.
        }
        Session::flash('Kode dibuat. Tempel di bio Threads, lalu tekan Verifikasi sekarang.');
        redirect('/akun-threads');
    }

    public function verify(): void
    {
        $id = $this->userId();
        if (ThreadsAccount::forUser($id) || !AccountVerifier::needsBio()) redirect('/akun-threads');
        if (!RateLimiter::hit("verify-gap:$id", 1, 10)) {
            $this->show(['form' => 'Tunggu 10 detik sebelum mencoba lagi.'], '', 429);
            return;
        }
        if (!RateLimiter::hit("verify-check:$id", 20, 3600)) {
            $this->show(['form' => 'Terlalu banyak percobaan. Coba lagi dalam satu jam.'], '', 429);
            return;
        }
        try {
            $this->verifier()->verify($id);
        } catch (VerificationException $error) {
            $this->show(['form' => $error->getMessage()]);
            return;
        } catch (ThreadsException $error) {
            $this->show(['form' => $error->outcome->message()]);
            return;
        }
        Session::flash('Akun Threads terverifikasi. Kode di bio boleh dihapus.');
        redirect('/akun-threads');
    }

    public function cancel(): void
    {
        $this->verifier()->cancel($this->userId());
        Session::flash('Kode dibatalkan. Isi username Threads yang benar.');
        redirect('/akun-threads');
    }

    /** Membaca ulang foto, nama, bio, dan pengikut dari Threads. */
    public function refreshProfile(): void
    {
        $id = $this->userId();
        $account = ThreadsAccount::forUser($id) ?? redirect('/akun-threads');
        if (!RateLimiter::hit("profile-gap:$id", 1, 60) || !RateLimiter::hit("profile-hour:$id", 10, 3600)) {
            $this->show(['profile' => 'Profil baru saja diperbarui. Coba lagi sebentar lagi.'], '', 429);
            return;
        }
        try {
            $profile = DemoSource::make()->profile($account['username']);
            if ($profile->pk !== $account['threads_pk']) throw new VerificationException('Username @' . $account['username'] . ' sekarang dipakai akun lain. Hubungi admin.');
            ThreadsProfile::save((int) $account['id'], $profile);
        } catch (VerificationException $error) {
            $this->show(['profile' => $error->getMessage()]);
            return;
        } catch (ThreadsException $error) {
            $this->show(['profile' => $error->outcome->message()]);
            return;
        }
        Session::flash('Profil Threads diperbarui.');
        redirect('/akun-threads');
    }

    public function checkLink(): void
    {
        $id = $this->userId();
        $account = ThreadsAccount::forUser($id) ?? redirect('/akun-threads');
        if (!RateLimiter::hit("link-gap:$id", 1, 10) || !RateLimiter::hit("link-check:$id", 30, 3600)) {
            $this->show(['link' => 'Terlalu sering memeriksa. Tunggu sebentar lalu coba lagi.'], '', 429);
            return;
        }
        try {
            (new LinkVerifier(DemoSource::make()))->check($account);
        } catch (VerificationException $error) {
            $this->show(['link' => $error->getMessage()]);
            return;
        } catch (ThreadsException $error) {
            $this->show(['link' => $error->outcome->message()]);
            return;
        }
        // Dari halaman campaign: kembali ke sana supaya bisa langsung kirim utas.
        $from = post('campaign');
        if (preg_match('/^\d{1,12}$/D', $from) && Campaign::find((int) $from)) {
            Session::flash('Link terpasang. Sekarang posting utas, lalu kirim link-nya di sini.');
            redirect("/campaign/$from");
        }
        Session::flash(Participation::current((int) $account['id']) ? 'Link terpasang. Lanjutkan ke campaign kamu.' : 'Link terpasang. Langkah berikutnya: pilih campaign.');
        redirect('/akun-threads#lanjut');
    }

    private function userId(): int
    {
        return (int) Auth::user()['id'];
    }

    private function verifier(): AccountVerifier
    {
        return new AccountVerifier(DemoSource::make());
    }

    private function show(array $errors = [], string $username = '', int $errorStatus = 422): void
    {
        $id = $this->userId();
        $account = ThreadsAccount::forUser($id);
        // Verifikasi bio dimatikan admin: kode yang tersisa tidak dipakai lagi.
        $bio = AccountVerifier::needsBio();
        $pending = $account || !$bio ? null : ThreadsAccount::pending($id);
        $expired = $pending && (int) $pending['expires_at'] <= time();
        $link = $account ? ShortLink::forAccount((int) $account['id']) : null;
        $campaign = $account ? Participation::current((int) $account['id']) : null;
        // Ajakan ikut campaign setelah link terpasang: campaign berjalan yang belum diikuti.
        $offers = [];
        if ($account && !$campaign) {
            foreach (Campaign::visible((int) $account['id']) as $c) {
                if (!$c['participation_id'] && Campaign::state($c) === 'open') $offers[] = $c;
            }
        }
        $from = query('campaign');
        View::render('account', [
            'offers' => array_slice($offers, 0, 3),
            'from' => preg_match('/^\d{1,12}$/D', $from) ? Campaign::find((int) $from) : null,
            'link' => $link,
            'campaign' => $campaign,
            'clicks' => $campaign ? Click::validCount((int) $link['id'], (int) $campaign['id']) : 0,
            'week' => $campaign ? Click::week((int) $link['id'], (int) $campaign['id']) : [],
            'title' => 'Akun Threads',
            'active' => 'account',
            'account' => $account,
            'pending' => $expired ? null : $pending,
            'expired' => $expired,
            'bio' => $bio,
            'errors' => $errors,
            'old' => ['username' => $username ?: ($pending['username'] ?? '')],
        ], 'app', $errors ? $errorStatus : 200);
    }
}
