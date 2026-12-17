<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Withdrawal
{
    public static function find(int $id, bool $lock = false): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM withdrawals WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function pendingFor(int $userId): ?array
    {
        $st = Database::pdo()->prepare("SELECT * FROM withdrawals WHERE user_id = ? AND status = 'pending' LIMIT 1");
        $st->execute([$userId]);
        return $st->fetch() ?: null;
    }

    /** Nomor transaksi acak, misalnya TC7KQ2M9XH4WPA. Tanpa 0/O dan 1/I/L supaya mudah dibaca. */
    public static function newTrx(): string
    {
        $abc = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        do {
            $trx = 'TC';
            for ($i = 0; $i < 12; $i++) $trx .= $abc[random_int(0, strlen($abc) - 1)];
            $st = Database::pdo()->prepare('SELECT 1 FROM withdrawals WHERE trx_id = ?');
            $st->execute([$trx]);
        } while ($st->fetchColumn());
        return $trx;
    }

    /** Penarikan milik user berdasarkan nomor transaksi; null bila bukan miliknya. */
    public static function forUserTrx(int $userId, string $trx): ?array
    {
        if (!preg_match('/^TC[0-9A-Z]{10,14}$/D', $trx)) return null;
        $st = Database::pdo()->prepare('SELECT * FROM withdrawals WHERE user_id = ? AND trx_id = ?');
        $st->execute([$userId, $trx]);
        return $st->fetch() ?: null;
    }

    /** Semua penarikan milik user, terbaru dulu. */
    public static function forUser(int $userId, int $limit = 200): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM withdrawals WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)));
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function pendingCount(): int
    {
        return (int) Database::pdo()->query("SELECT COUNT(*) FROM withdrawals WHERE status = 'pending'")->fetchColumn();
    }

    /** Status kosong berarti semua: yang menunggu dulu, lalu yang terakhir diproses. */
    public static function forAdmin(string $status = '', int $limit = 100): array
    {
        $st = Database::pdo()->prepare("SELECT w.*, u.name, u.status AS user_status, a.username,
            (SELECT COUNT(DISTINCT m.user_id) FROM payout_methods m WHERE m.account_hash = w.account_hash AND m.user_id <> w.user_id) +
            (SELECT COUNT(DISTINCT x.user_id) FROM withdrawals x WHERE x.account_hash = w.account_hash AND x.user_id <> w.user_id) AS shared
            FROM withdrawals w JOIN users u ON u.id = w.user_id LEFT JOIN threads_accounts a ON a.user_id = u.id
            WHERE (? = '' OR w.status = ?) ORDER BY w.status = 'pending' DESC, CASE WHEN w.status = 'pending' THEN w.id END, w.processed_at DESC LIMIT $limit");
        $st->execute([$status, $status]);
        return $st->fetchAll();
    }

    public const STATUS = ['pending' => 'Menunggu', 'paid' => 'Dibayar', 'rejected' => 'Ditolak'];
    public const SOURCES = ['request' => 'Pengajuan freelancer', 'manual' => 'Dicatat admin', 'test' => 'Data uji'];
    public const SORTS = ['baru' => 'Terbaru', 'lama' => 'Terlama', 'besar' => 'Nominal terbesar', 'kecil' => 'Nominal terkecil'];
    public const PER_PAGE = 30;

    /** Saringan dari query string, sudah dibersihkan. */
    public static function filters(array $q): array
    {
        $date = static fn (string $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) && strtotime($v) ? $v : '';
        $status = (string) ($q['status'] ?? 'pending');
        return [
            'status' => isset(self::STATUS[$status]) || $status === 'semua' ? $status : 'pending',
            'q' => mb_substr(trim((string) ($q['cari'] ?? '')), 0, 60),
            'provider' => preg_match('/^[A-Z0-9_]{2,20}$/D', (string) ($q['tujuan'] ?? '')) ? (string) $q['tujuan'] : '',
            'source' => isset(self::SOURCES[$q['sumber'] ?? '']) ? (string) $q['sumber'] : '',
            'from' => $date((string) ($q['dari'] ?? '')),
            'to' => $date((string) ($q['sampai'] ?? '')),
            'sort' => isset(self::SORTS[$q['urut'] ?? '']) ? (string) $q['urut'] : 'baru',
        ];
    }

    /** @return array{0: string, 1: list<mixed>} klausa WHERE dan argumennya */
    private static function where(array $f): array
    {
        $sql = ['1 = 1'];
        $args = [];
        if ($f['status'] !== 'semua') { $sql[] = 'w.status = ?'; $args[] = $f['status']; }
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $sql[] = '(u.name LIKE ? OR u.email LIKE ? OR a.username LIKE ? OR w.trx_id LIKE ? OR w.account_name LIKE ?)';
            array_push($args, $like, $like, $like, $like, $like);
        }
        if ($f['provider'] !== '') { $sql[] = 'w.provider = ?'; $args[] = $f['provider']; }
        if ($f['source'] !== '') { $sql[] = 'w.source = ?'; $args[] = $f['source']; }
        if ($f['from'] !== '') { $sql[] = 'w.created_at >= ?'; $args[] = $f['from'] . ' 00:00:00'; }
        if ($f['to'] !== '') { $sql[] = 'w.created_at <= ?'; $args[] = $f['to'] . ' 23:59:59'; }
        return [implode(' AND ', $sql), $args];
    }

    /** @return array{0: list<array>, 1: int, 2: int} baris, jumlah semua yang cocok, total nominal yang cocok */
    public static function search(array $f, int $page = 1, int $per = self::PER_PAGE): array
    {
        [$where, $args] = self::where($f);
        $from = 'FROM withdrawals w JOIN users u ON u.id = w.user_id LEFT JOIN threads_accounts a ON a.user_id = u.id';
        $st = Database::pdo()->prepare("SELECT COUNT(*), COALESCE(SUM(w.amount), 0) $from WHERE $where");
        $st->execute($args);
        [$total, $sum] = $st->fetch(\PDO::FETCH_NUM);
        $order = ['baru' => 'w.id DESC', 'lama' => 'w.id ASC', 'besar' => 'w.amount DESC, w.id DESC', 'kecil' => 'w.amount ASC, w.id DESC'][$f['sort']];
        if ($f['status'] === 'pending' && $f['sort'] === 'baru') $order = 'w.id ASC';
        $offset = (max(1, $page) - 1) * $per;
        $st = Database::pdo()->prepare("SELECT w.*, u.name, u.email, u.status AS user_status, a.username, ad.name AS admin_name,
            (SELECT COUNT(DISTINCT m.user_id) FROM payout_methods m WHERE m.account_hash = w.account_hash AND m.user_id <> w.user_id) +
            (SELECT COUNT(DISTINCT x.user_id) FROM withdrawals x WHERE x.account_hash = w.account_hash AND x.user_id <> w.user_id) AS shared
            $from LEFT JOIN users ad ON ad.id = w.processed_by WHERE $where ORDER BY $order LIMIT $per OFFSET $offset");
        $st->execute($args);
        return [$st->fetchAll(), (int) $total, (int) $sum];
    }

    /** Angka ringkas untuk kepala halaman admin. Data uji tidak dihitung sebagai uang keluar. */
    public static function summary(): array
    {
        $row = Database::pdo()->query("SELECT
            COALESCE(SUM(status = 'pending'), 0) AS pending_n, COALESCE(SUM(IF(status = 'pending', amount, 0)), 0) AS pending_sum,
            COALESCE(SUM(status = 'paid' AND source <> 'test' AND processed_at >= CURDATE()), 0) AS today_n,
            COALESCE(SUM(IF(status = 'paid' AND source <> 'test' AND processed_at >= CURDATE(), amount, 0)), 0) AS today_sum,
            COALESCE(SUM(IF(status = 'paid' AND source <> 'test' AND processed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01'), amount, 0)), 0) AS month_sum,
            COALESCE(SUM(IF(status = 'paid' AND source <> 'test', amount, 0)), 0) AS paid_sum,
            COALESCE(SUM(status = 'rejected'), 0) AS rejected_n,
            MIN(IF(status = 'pending', created_at, NULL)) AS oldest_pending
            FROM withdrawals")->fetch();
        return array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $row);
    }

    /** Satu penarikan lengkap untuk halaman detail admin. */
    public static function detail(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT w.*, u.name, u.email, u.status AS user_status, u.created_at AS user_since, a.username, a.id AS account_id, ad.name AS admin_name
            FROM withdrawals w JOIN users u ON u.id = w.user_id LEFT JOIN threads_accounts a ON a.user_id = u.id LEFT JOIN users ad ON ad.id = w.processed_by WHERE w.id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) return null;
        $st = Database::pdo()->prepare("SELECT DISTINCT u.id, u.name, u.email FROM users u WHERE u.id <> ? AND (
            u.id IN (SELECT user_id FROM payout_methods WHERE account_hash = ?) OR u.id IN (SELECT user_id FROM withdrawals WHERE account_hash = ?)) LIMIT 10");
        $st->execute([$row['user_id'], $row['account_hash'], $row['account_hash']]);
        $row['shared_users'] = $st->fetchAll();
        $st = Database::pdo()->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(IF(status = 'paid' AND source <> 'test', amount, 0)), 0) AS paid, COALESCE(SUM(status = 'rejected'), 0) AS rejected
            FROM withdrawals WHERE user_id = ?");
        $st->execute([$row['user_id']]);
        $row['user_stats'] = array_map('intval', $st->fetch());
        $row['user_balance'] = Ledger::balance((int) $row['user_id']);
        $row['history'] = self::forUser((int) $row['user_id'], 10);
        $st = Database::pdo()->prepare('SELECT l.*, u.name FROM audit_logs l LEFT JOIN users u ON u.id = l.actor_id WHERE l.target = ? ORDER BY l.id DESC LIMIT 20');
        $st->execute(["withdrawal:$id"]);
        $row['audit'] = $st->fetchAll();
        return $row;
    }

    public static function counts(): array
    {
        return Database::pdo()->query('SELECT status, COUNT(*) FROM withdrawals GROUP BY status')->fetchAll(\PDO::FETCH_KEY_PAIR) + ['pending' => 0, 'paid' => 0, 'rejected' => 0];
    }
}
