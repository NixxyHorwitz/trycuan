<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Click;
use App\Models\Submission;

/** Angka insight satu akun di satu campaign, langsung dari tabel klik dan views. */
final class ClickInsight
{
    /** Alasan klik ditahan atau dibuang, dalam bahasa pengguna. */
    public const REASONS = [
        'bot' => 'Terdeteksi bot', 'webdriver' => 'Browser otomatis', 'prefetch' => 'Dibuka otomatis oleh aplikasi',
        'ip_hosting' => 'Dari server atau VPN', 'tor' => 'Jaringan Tor', 'volume_ip' => 'Terlalu banyak dari satu jaringan',
        'volume_subnet' => 'Terlalu banyak dari satu area jaringan', 'lonjakan' => 'Lonjakan mendadak', 'jarak_teratur' => 'Jeda klik terlalu teratur',
        'ciri_dan_ip_sama' => 'Perangkat dan jaringan sama berulang', 'perangkat_seragam' => 'Perangkat terlalu seragam',
        'perangkat_pemilik' => 'Klik dari perangkatmu sendiri', 'perangkat_freelancer_lain' => 'Klik dari perangkat freelancer lain',
        'lintas_akun' => 'Perangkat yang sama di banyak link', 'lintas_situs' => 'Dibuka dari situs lain',
        'negara_di_luar_target' => 'Di luar negara target', 'negara_tidak_terbaca' => 'Negara tidak terbaca',
        'tantangan_gagal' => 'Gagal cek manusia', 'tantangan_kosong' => 'Cek manusia tidak dikerjakan', 'tantangan_mati' => 'Cek manusia tidak tersedia',
    ];

    public static function build(array $link, array $part, array $campaign): array
    {
        $db = Database::pdo();
        $args = [(int) $link['id'], (int) $campaign['id']];
        $where = 'short_link_id = ? AND campaign_id = ?';

        $st = $db->prepare("SELECT status, COUNT(*) FROM clicks WHERE $where GROUP BY status");
        $st->execute($args);
        $count = $st->fetchAll(\PDO::FETCH_KEY_PAIR) + ['valid' => 0, 'held' => 0, 'invalid' => 0];
        $count = array_map('intval', $count);

        $st = $db->prepare("SELECT COALESCE(SUM(status = 'valid' AND created_at >= CURDATE()), 0) AS today, COALESCE(SUM(status = 'valid' AND created_at >= NOW() - INTERVAL 1 HOUR), 0) AS hour,
            COALESCE(SUM(created_at >= NOW() - INTERVAL 15 MINUTE), 0) AS live, MAX(created_at) AS last FROM clicks WHERE $where");
        $st->execute($args);
        $recent = $st->fetch();

        $st = $db->prepare("SELECT COUNT(*) FROM valid_click_keys WHERE $where");
        $st->execute($args);
        $unique = (int) $st->fetchColumn();

        // Per jam, 24 jam terakhir.
        $hours = [];
        for ($i = 23; $i >= 0; $i--) $hours[date('Y-m-d H', strtotime("-$i hours"))] = ['valid' => 0, 'other' => 0];
        $st = $db->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H') AS h, status = 'valid' AS ok, COUNT(*) AS n FROM clicks WHERE $where AND created_at >= ? GROUP BY h, ok");
        $st->execute([...$args, array_key_first($hours) . ':00:00']);
        foreach ($st as $row) if (isset($hours[$row['h']])) $hours[$row['h']][$row['ok'] ? 'valid' : 'other'] += (int) $row['n'];

        // Per hari, 14 hari terakhir.
        $days = [];
        for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = ['valid' => 0, 'other' => 0];
        $st = $db->prepare("SELECT DATE(created_at) AS d, status = 'valid' AS ok, COUNT(*) AS n FROM clicks WHERE $where AND created_at >= ? GROUP BY d, ok");
        $st->execute([...$args, array_key_first($days)]);
        foreach ($st as $row) if (isset($days[$row['d']])) $days[$row['d']][$row['ok'] ? 'valid' : 'other'] += (int) $row['n'];

        $group = static function (string $column) use ($db, $where, $args): array {
            $st = $db->prepare("SELECT COALESCE($column, '-') AS label, COUNT(*) AS n FROM clicks WHERE $where AND status = 'valid' GROUP BY label ORDER BY n DESC LIMIT 6");
            $st->execute($args);
            return $st->fetchAll(\PDO::FETCH_KEY_PAIR);
        };

        $st = $db->prepare("SELECT created_at, device_type, country, status, reasons_json FROM clicks WHERE $where ORDER BY id DESC LIMIT 15");
        $st->execute($args);
        $feed = $st->fetchAll();

        $reasons = [];
        foreach (array_slice(Click::reasons((int) $link['id'], (int) $campaign['id']), 0, 5, true) as $key => $n) $reasons[self::REASONS[$key] ?? str_replace('_', ' ', $key)] = $n;

        // Proyeksi dari laju views tujuh hari terakhir.
        $views = (int) $part['total_views'];
        $viewDays = Submission::viewsByDay((int) $part['id']);
        $daily = max(0, ($viewDays[6] - $viewDays[0]) / 6);
        $left = max(0, (strtotime($campaign['ends_at']) - time()) / 86400);
        $rate = (int) $part['rate_snapshot'];
        $cap = (int) $part['cap_snapshot'];
        $projected = (int) round($views + $daily * $left);
        $trust = AccountTrustEvaluator::evaluate($part);

        return [
            'count' => $count, 'total' => array_sum($count), 'unique' => $unique,
            'today' => (int) $recent['today'], 'hour' => (int) $recent['hour'], 'live' => (int) $recent['live'], 'last' => $recent['last'],
            'hours' => $hours, 'days' => $days, 'devices' => $group('device_type'), 'countries' => $group('country'),
            'feed' => $feed, 'reasons' => $reasons,
            'views' => $views, 'viewDays' => $viewDays, 'dailyViews' => (int) round($daily), 'daysLeft' => (int) ceil($left),
            'fee' => (int) $part['fee_total'], 'credited' => (int) $part['fee_credited'], 'rate' => $rate, 'cap' => $cap,
            'projectedViews' => $projected, 'projectedFee' => AccountFeeCalculator::total($projected, $rate, $cap),
            'ctr' => $views > 0 ? $count['valid'] / $views * 100 : null, 'median' => $trust['median'], 'trust' => $trust,
            'quality' => $count['valid'] + $count['held'] + $count['invalid'] > 0 ? (int) round($count['valid'] / array_sum($count) * 100) : null,
        ];
    }
}
