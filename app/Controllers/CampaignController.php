<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Session;
use App\Core\View;
use App\Models\Campaign;
use App\Models\CampaignDoc;
use App\Models\CampaignImage;
use App\Models\Participation;
use App\Models\Setting;
use App\Models\ShortLink;
use App\Models\Submission;
use App\Models\ThreadsAccount;
use App\Services\ParticipationManager;
use App\Services\SubmissionException;
use App\Services\SubmissionVerifier;
use App\Services\Threads\PostLink;
use App\Services\Threads\ThreadsException;
use App\Services\Threads\DemoSource;
use App\Services\VerificationException;
use App\Services\ViewReports;

final class CampaignController
{
    public function index(): void
    {
        // Mode satu campaign: langsung ke campaign utama.
        if ($focus = Campaign::focus()) redirect("/campaign/$focus");
        $account = $this->account();
        View::render('campaigns/index', [
            'title' => 'Campaign',
            'active' => 'campaign',
            'campaigns' => Campaign::visible($account ? (int) $account['id'] : null),
        ], 'app');
    }

    public function detail(int $id): void
    {
        $this->show($id);
    }

    public function join(int $id): void
    {
        $account = $this->requireAccount();
        try {
            (new ParticipationManager())->join($account, $id);
        } catch (SubmissionException $error) {
            $this->show($id, ['form' => $error->getMessage()]);
            return;
        }
        Session::flash('Kamu ikut campaign ini. Ini bahan untuk mulai posting.');
        redirect("/campaign/$id/panduan");
    }

    public function leave(int $id): void
    {
        $account = $this->requireAccount();
        try {
            (new ParticipationManager())->leave($account, $id);
        } catch (SubmissionException $error) {
            $this->show($id, ['form' => $error->getMessage()]);
            return;
        }
        Session::flash('Kamu keluar dari campaign.');
        redirect('/campaign');
    }

    public function submit(int $id): void
    {
        $account = $this->requireAccount();
        $url = trim(post('url'));
        $back = post('kembali') === 'utas' ? '/utas' : "/campaign/$id";
        $fail = function (string $message, int $status = 422) use ($id, $url, $back): void {
            if ($back === '/utas') {
                // Halaman Utas menampilkan pesan dan isian ini setelah dialihkan.
                $_SESSION['post_form'] = ['error' => $message, 'url' => $url];
                redirect('/utas#kirim');
            }
            $this->show($id, ['url' => $message], $url, $status);
        };
        if (!RateLimiter::hit("submit-gap:{$account['id']}", 1, 5)) {
            $fail('Tunggu 5 detik sebelum mengirim lagi.', 429);
            return;
        }
        if (!RateLimiter::hit("submit:{$account['id']}", 30, 3600)) {
            $fail('Terlalu banyak percobaan. Coba lagi dalam satu jam.', 429);
            return;
        }
        try {
            (new SubmissionVerifier(DemoSource::make()))->submit($account, $id, $url);
        } catch (SubmissionException | VerificationException $error) {
            $fail($error->getMessage());
            return;
        } catch (ThreadsException $error) {
            $fail(PostLink::failure($error));
            return;
        }
        Session::flash('Utas berhasil dikirim. Statusnya menunggu persetujuan admin.');
        redirect($back === '/utas' ? $back : "$back#utas");
    }

    private function account(): ?array
    {
        return ThreadsAccount::forUser((int) Auth::user()['id']);
    }

    private function requireAccount(): array
    {
        return $this->account() ?? redirect('/akun-threads');
    }

    private function show(int $id, array $errors = [], string $url = '', int $errorStatus = 422): void
    {
        $account = $this->account();
        $campaign = Campaign::find($id);
        $part = $account ? Participation::find((int) $account['id'], $id) : null;
        $state = $campaign ? Campaign::state($campaign) : 'draft';
        if ($state === 'draft' || (!$part && in_array($state, ['ended', 'paused'], true))) {
            throw new HttpException(404, 'Campaign tidak ditemukan atau sudah ditutup.');
        }
        if (!$part && !Campaign::offered($id)) throw new HttpException(404, 'Campaign tidak ditemukan atau sudah ditutup.');
        $current = $account && Setting::str('campaign_mode') !== 'multi' ? Participation::current((int) $account['id']) : null;
        View::render('campaigns/show', [
            'title' => $campaign['title'],
            'active' => 'campaign',
            'campaign' => $campaign,
            'state' => $state,
            'rules' => Campaign::rules($campaign),
            'account' => $account,
            'part' => $part,
            'linked' => $part && ShortLink::forAccount((int) $account['id'])['link_verified_at'] !== null,
            'reportable' => $part && ViewReports::open($campaign),
            'busy' => $current && (int) $current['id'] !== $id ? $current : null,
            'docs' => count(CampaignDoc::forCampaign($id, true)),
            'images' => CampaignImage::forCampaign($id),
            'examples' => \App\Models\CampaignExample::forCampaign($id),
            'posts' => $part ? Submission::forParticipation((int) $part['id']) : [],
            'errors' => $errors,
            'old' => ['url' => $url],
        ], 'app', $errors ? $errorStatus : 200);
    }
}
