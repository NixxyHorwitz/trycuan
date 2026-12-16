<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Setting;

/**
 * Menyetujui klaim fee tanpa admin untuk akun berstatus wajar, bila diaktifkan di pengaturan.
 * Fee tidak pernah masuk saldo tanpa diklaim freelancer lebih dulu.
 */
final class AutoCredit
{
    public static function run(int $participationId): bool
    {
        if (!Setting::int('auto_credit')) return false;
        $claim = EarlyClaim::pending($participationId);
        if (!$claim) return false;
        $st = Database::pdo()->prepare('SELECT * FROM participations WHERE id = ?');
        $st->execute([$participationId]);
        $part = $st->fetch();
        if (!$part || AccountTrustEvaluator::evaluate($part)['status'] !== 'wajar') return false;
        try {
            EarlyClaim::approve((int) $claim['id'], null);
        } catch (PayoutException) {
            return false;
        }
        return true;
    }
}
