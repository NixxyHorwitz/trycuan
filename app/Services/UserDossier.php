<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Semua data satu freelancer untuk panel admin. Hanya membaca. */
final class UserDossier
{
    /** Arti kode tindakan di tab Riwayat. Kode yang belum ada di sini ditampilkan apa adanya. */
    public const ACTIONS = [
        'user.active' => 'Blokir dibuka', 'user.blocked' => 'Diblokir', 'user.updated' => 'Data diri diubah admin', 'user.role' => 'Peran diubah',
        'user.sessions_ended' => 'Dikeluarkan dari semua perangkat', 'user.reset_sent' => 'Link reset password dikirim', 'user.balance_adjusted' => 'Saldo disesuaikan admin',
        'user.note_added' => 'Catatan admin ditambah', 'user.note_deleted' => 'Catatan admin dihapus',
        'threads.verified' => 'Akun Threads terverifikasi', 'threads.connected' => 'Akun Threads terhubung tanpa kode bio', 'threads.renamed' => 'Username Threads diganti', 'threads.detached' => 'Akun Threads dilepas',
        'google.linked' => 'Login Google dihubungkan', 'google.unlinked' => 'Login Google dilepas', 'google.registered' => 'Daftar lewat Google',
        'password.reset' => 'Password diatur ulang', 'session.cleared' => 'Perangkat lain dikeluarkan', 'session.ended' => 'Sesi diakhiri',
        'fee.credited' => 'Fee masuk saldo', 'fee.secured' => 'Klaim awal dikunci', 'fee.forced' => 'Fee di-acc paksa', 'fee.claimed' => 'Klaim awal',
        'fee.clawback' => 'Klaim awal ditarik kembali', 'trust.rejected' => 'Fee campaign ditolak', 'trust.review' => 'Akun dipulihkan',
        'submission.approved' => 'Utas disetujui', 'submission.rejected' => 'Utas ditolak', 'insight.approved' => 'Setoran views disetujui', 'insight.rejected' => 'Setoran views ditolak',
        'user.chat_allowed' => 'Akses live chat dibuka', 'user.chat_blocked' => 'Akses live chat dibatasi', 'chat.closed' => 'Sesi chat ditutup admin', 'chat.deleted' => 'Sesi chat dihapus',
        'withdrawal.paid' => 'Penarikan dibayar', 'withdrawal.rejected' => 'Penarikan ditolak',
    ];

    public const TABS = ['ringkasan' => 'Ringkasan', 'campaign' => 'Campaign', 'utas' => 'Utas', 'keuangan' => 'Keuangan', 'keamanan' => 'Keamanan', 'catatan' => 'Catatan', 'riwayat' => 'Riwayat'];

    /** Angka utama di kepala halaman. */
    public static function stats(int $userId): array
    {
        $db = Database::pdo();
        $st = $db->prepare("SELECT
            COALESCE(SUM(amount), 0) AS balance,
            COALESCE(SUM(CASE WHEN type IN ('fee', 'claim', 'clawback') THEN amount END), 0) AS earned,
            COALESCE(SUM(CASE WHEN type = 'adjust' THEN amount END), 0) AS adjusted
            FROM ledger WHERE user_id = ?");
        $st->execute([$userId]);
        $money = $st->fetch();
        $st = $db->prepare("SELECT COALESCE(SUM(CASE WHEN status = 'paid' THEN amount END), 0) AS paid, COALESCE(SUM(CASE WHEN status = 'pending' THEN amount END), 0) AS pending FROM withdrawals WHERE user_id = ?");
        $st->execute([$userId]);
        $wd = $st->fetch();
        $st = $db->prepare("SELECT COUNT(DISTINCT p.id) AS campaigns, COALESCE(SUM(p.total_views), 0) AS views,
            (SELECT COUNT(*) FROM submissions s JOIN participations q ON q.id = s.participation_id WHERE q.account_id = a.id AND s.status = 'approved') AS approved,
            (SELECT COUNT(*) FROM submissions s JOIN participations q ON q.id = s.participation_id WHERE q.account_id = a.id AND s.status = 'pending') AS pending_posts,
            (SELECT COUNT(*) FROM submissions s JOIN participations q ON q.id = s.participation_id WHERE q.account_id = a.id AND s.status = 'rejected') AS rejected
            FROM threads_accounts a LEFT JOIN participations p ON p.account_id = a.id WHERE a.user_id = ? GROUP BY a.id");
        $st->execute([$userId]);
        $work = $st->fetch() ?: ['campaigns' => 0, 'views' => 0, 'approved' => 0, 'pending_posts' => 0, 'rejected' => 0];
        return array_map('intval', $money + $wd + $work);
    }

    /** Campaign yang diikuti, dengan fee dan status penilaian. */
    public static function participations(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT p.*, c.title, c.status AS campaign_status, c.ends_at,
            (SELECT COUNT(*) FROM submissions s WHERE s.participation_id = p.id) AS posts
            FROM participations p JOIN threads_accounts a ON a.id = p.account_id JOIN campaigns c ON c.id = p.campaign_id
            WHERE a.user_id = ? ORDER BY p.id DESC');
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function submissions(int $userId, int $limit = 200): array
    {
        $st = Database::pdo()->prepare("SELECT s.*, c.title, a.username FROM submissions s JOIN participations p ON p.id = s.participation_id
            JOIN threads_accounts a ON a.id = p.account_id JOIN campaigns c ON c.id = p.campaign_id
            WHERE a.user_id = ? ORDER BY s.id DESC LIMIT $limit");
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function withdrawals(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT 100');
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    /** Sesi login freelancer yang masih berlaku. IP tidak dicatat untuk freelancer. */
    public static function sessions(int $userId): array
    {
        $st = Database::pdo()->prepare("SELECT id, user_agent, login_at, last_seen_at, expires_at FROM sessions WHERE user_id = ? AND area = 'freelancer' AND expires_at > ? ORDER BY last_seen_at DESC");
        $st->execute([$userId, time()]);
        return $st->fetchAll();
    }

    /** Perangkat yang pernah dipakai masuk, dan berapa freelancer lain memakai perangkat yang sama. */
    public static function devices(int $userId): array
    {
        $st = Database::pdo()->prepare("SELECT d.id, d.first_seen_at, ud.last_login_at,
            (SELECT COUNT(*) FROM user_devices o JOIN users u ON u.id = o.user_id AND u.role = 'freelancer' WHERE o.device_id = d.id AND o.user_id <> ud.user_id) AS shared
            FROM user_devices ud JOIN devices d ON d.id = ud.device_id WHERE ud.user_id = ? ORDER BY ud.last_login_at DESC LIMIT 50");
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    /** Freelancer lain yang memakai perangkat atau rekening pencairan yang sama: tanda akun ganda. */
    public static function linked(int $userId): array
    {
        $db = Database::pdo();
        $st = $db->prepare("SELECT DISTINCT u.id, u.name, u.email, u.status, 'perangkat' AS via FROM user_devices m
            JOIN user_devices o ON o.device_id = m.device_id AND o.user_id <> m.user_id JOIN users u ON u.id = o.user_id AND u.role = 'freelancer' WHERE m.user_id = ?
            UNION SELECT DISTINCT u.id, u.name, u.email, u.status, 'rekening' FROM payout_methods m
            JOIN payout_methods o ON o.account_hash = m.account_hash AND o.user_id <> m.user_id JOIN users u ON u.id = o.user_id WHERE m.user_id = ?
            UNION SELECT DISTINCT u.id, u.name, u.email, u.status, 'rekening penarikan' FROM withdrawals m
            JOIN withdrawals o ON o.account_hash = m.account_hash AND o.user_id <> m.user_id JOIN users u ON u.id = o.user_id WHERE m.user_id = ?
            LIMIT 50");
        $st->execute([$userId, $userId, $userId]);
        $rows = [];
        foreach ($st as $row) {
            $rows[$row['id']] ??= $row + ['via_list' => []];
            $rows[$row['id']]['via_list'][] = $row['via'];
        }
        return array_values($rows);
    }

    public static function notes(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT n.*, u.name AS admin_name FROM user_notes n LEFT JOIN users u ON u.id = n.admin_id WHERE n.user_id = ? ORDER BY n.id DESC LIMIT 100');
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    /** Catatan audit tentang user ini dan partisipasinya, ditambah tindakan user sendiri. */
    public static function history(int $userId, int $limit = 100): array
    {
        $parts = array_map(static fn (array $p): string => 'participation:' . $p['id'], self::participations($userId));
        $targets = array_merge(["user:$userId"], $parts);
        $in = implode(',', array_fill(0, count($targets), '?'));
        $st = Database::pdo()->prepare("SELECT l.*, u.name AS actor_name, u.role AS actor_role FROM audit_logs l LEFT JOIN users u ON u.id = l.actor_id
            WHERE l.target IN ($in) OR l.actor_id = ? ORDER BY l.id DESC LIMIT $limit");
        $st->execute([...$targets, $userId]);
        return $st->fetchAll();
    }
}
