<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Models\ThreadsAccount;
use App\Models\ViewReport;
use App\Services\ViewReports;

/** Update views: semua utas yang bisa disetor screenshot insight-nya, dalam satu halaman. */
final class ViewsController
{
    public function index(): void
    {
        $account = ThreadsAccount::forUser((int) Auth::user()['id']);
        $posts = [];
        if ($account) {
            $st = Database::pdo()->prepare("SELECT s.*, c.id AS campaign_id, c.title, c.status AS campaign_status, c.starts_at, c.ends_at,
                (SELECT r.status FROM view_reports r WHERE r.submission_id = s.id ORDER BY r.id DESC LIMIT 1) AS report_status,
                (SELECT r.reason FROM view_reports r WHERE r.submission_id = s.id ORDER BY r.id DESC LIMIT 1) AS report_reason,
                (SELECT r.claimed_views FROM view_reports r WHERE r.submission_id = s.id ORDER BY r.id DESC LIMIT 1) AS report_views
                FROM submissions s JOIN participations p ON p.id = s.participation_id JOIN campaigns c ON c.id = p.campaign_id
                WHERE p.account_id = ? AND s.status <> 'rejected' ORDER BY s.views IS NOT NULL, s.posted_at DESC LIMIT 100");
            $st->execute([$account['id']]);
            foreach ($st as $row) {
                $row['open'] = ViewReports::open(['status' => $row['campaign_status'], 'starts_at' => $row['starts_at'], 'ends_at' => $row['ends_at']]);
                $posts[] = $row;
            }
        }
        $form = $_SESSION['views_form'] ?? null;
        unset($_SESSION['views_form']);
        View::render('views', [
            'title' => 'Update views', 'active' => 'views', 'account' => $account, 'posts' => $posts, 'form' => $form,
            'reports' => $account ? ViewReport::forAccount((int) $account['id']) : [],
        ], 'app');
    }
}
