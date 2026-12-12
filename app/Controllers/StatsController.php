<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\View;
use App\Models\Campaign;
use App\Models\Participation;
use App\Models\ShortLink;
use App\Models\ThreadsAccount;
use App\Services\ClickInsight;

/** Insight klik dan views milik freelancer, diperbarui otomatis. */
final class StatsController
{
    public function index(): void
    {
        View::render('insight', $this->data() + ['title' => 'Insight', 'active' => 'insight'], 'app');
    }

    /** Potongan halaman yang diambil ulang tiap beberapa detik. */
    public function live(): void
    {
        $data = $this->data();
        // Lepas kunci sesi supaya tab lain tidak menunggu.
        session_write_close();
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        extract($data);
        if ($insight) require ROOT . '/app/Views/partials/insight_live.php';
    }

    private function data(): array
    {
        $account = ThreadsAccount::forUser((int) Auth::user()['id']);
        $parts = $account ? Participation::forAccount((int) $account['id']) : [];
        $part = $parts[0] ?? null;
        foreach ($parts as $row) if ((string) $row['campaign_id'] === query('campaign')) $part = $row;
        $campaign = $part ? Campaign::find((int) $part['campaign_id']) : null;
        $link = $account ? ShortLink::forAccount((int) $account['id']) : null;
        return [
            'account' => $account, 'parts' => $parts, 'part' => $part, 'campaign' => $campaign, 'link' => $link,
            'insight' => $part ? ClickInsight::build($link, $part, $campaign) : null,
        ];
    }
}
