<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Campaign;
use App\Models\Setting;

/** Posisi fee seorang freelancer di tiap tahap, supaya jelas kenapa belum semuanya bisa ditarik. */
final class FeeFlow
{
    /** @return array{estimate: int, holding: int, review: int, credited: int, next: ?int, running: bool, days: int, views: int} */
    public static function forUser(int $userId): array
    {
        $st = Database::pdo()->prepare('SELECT p.* FROM participations p JOIN threads_accounts a ON a.id = p.account_id WHERE a.user_id = ?');
        $st->execute([$userId]);
        $out = ['estimate' => 0, 'holding' => 0, 'review' => 0, 'credited' => 0, 'next' => null, 'running' => false, 'days' => Setting::int('hold_days'), 'views' => 0];
        foreach ($st as $part) self::add($out, $part);
        return $out;
    }

    /** Posisi fee satu partisipasi (halaman campaign). */
    public static function forPart(array $part): array
    {
        $out = ['estimate' => 0, 'holding' => 0, 'review' => 0, 'credited' => 0, 'next' => null, 'running' => false, 'days' => Setting::int('hold_days'), 'views' => 0];
        self::add($out, $part);
        return $out;
    }

    private static function add(array &$out, array $part): void
    {
        $total = (int) $part['fee_total'];
        $credited = (int) $part['fee_credited'];
        $ready = FeeCredit::eligible($part);
        $out['estimate'] += max($total, $credited);
        $out['credited'] += $credited;
        $out['review'] += $ready['ready'];
        $out['holding'] += max(0, $total - $credited - $ready['ready']);
        $out['views'] += (int) $part['total_views'];
        if ($ready['next'] !== null) $out['next'] = $out['next'] === null ? $ready['next'] : min($out['next'], $ready['next']);
        $campaign = Campaign::find((int) $part['campaign_id']);
        if ($campaign && in_array(Campaign::state($campaign), ['open', 'paused'], true)) $out['running'] = true;
    }
}
