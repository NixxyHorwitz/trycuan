<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use App\Models\Device;
use App\Models\Participation;
use App\Models\ShortLink;
use App\Services\Threads\Identifier;

/**
 * Akun dan utas Threads tiruan untuk menguji alur dari sisi freelancer.
 * Hanya aktif di server lokal atau bila DEMO_THREADS=1, supaya views tiruan tidak pernah dibayar di situs publik.
 */
final class DemoThreads
{
    public static function enabled(): bool
    {
        return Env::get('DEMO_THREADS') === '1' || !str_starts_with(Env::get('APP_URL'), 'https://');
    }

    public static function accounts(): array
    {
        return Database::pdo()->query('SELECT d.*, a.id AS account_id, u.id AS user_id, u.name, u.email, (SELECT l.link_verified_at FROM short_links l WHERE l.account_id = a.id) AS link_at,
            (SELECT COUNT(*) FROM demo_posts p WHERE p.demo_account_id = d.id) AS posts
            FROM demo_accounts d LEFT JOIN threads_accounts a ON a.threads_pk = d.threads_pk LEFT JOIN users u ON u.id = a.user_id ORDER BY d.id DESC')->fetchAll();
    }

    public static function account(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT d.*, a.id AS account_id, a.user_id FROM demo_accounts d LEFT JOIN threads_accounts a ON a.threads_pk = d.threads_pk WHERE d.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function byUsername(string $username): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM demo_accounts WHERE username = ?');
        $st->execute([$username]);
        return $st->fetch() ?: null;
    }

    public static function createAccount(string $username): int
    {
        $username = Identifier::username($username) ?? throw new VerificationException('Username hanya huruf kecil, angka, titik, atau garis bawah.');
        if (!str_starts_with($username, 'demo')) $username = 'demo.' . $username;
        if (strlen($username) > 30) throw new VerificationException('Username maksimal 30 karakter.');
        $pk = '9' . str_pad((string) random_int(0, 10 ** 15 - 1), 15, '0', STR_PAD_LEFT);
        try {
            Database::pdo()->prepare('INSERT INTO demo_accounts (username, threads_pk) VALUES (?, ?)')->execute([$username, $pk]);
        } catch (\PDOException $error) {
            if (($error->errorInfo[1] ?? 0) === 1062) throw new VerificationException('Username demo itu sudah ada.');
            throw $error;
        }
        return (int) Database::pdo()->lastInsertId();
    }

    public static function posts(int $accountId): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM demo_posts WHERE demo_account_id = ? ORDER BY id DESC');
        $st->execute([$accountId]);
        return array_map(static fn (array $p): array => $p + ['views_now' => self::views($p)], $st->fetchAll());
    }

    public static function post(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT p.*, COALESCE(d.username, a.username) AS username, COALESCE(d.threads_pk, a.threads_pk) AS threads_pk FROM demo_posts p LEFT JOIN demo_accounts d ON d.id = p.demo_account_id LEFT JOIN threads_accounts a ON a.id = p.account_id WHERE p.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function byCode(string $code): ?array
    {
        $st = Database::pdo()->prepare('SELECT p.*, COALESCE(d.username, a.username) AS username, COALESCE(d.threads_pk, a.threads_pk) AS threads_pk FROM demo_posts p LEFT JOIN demo_accounts d ON d.id = p.demo_account_id LEFT JOIN threads_accounts a ON a.id = p.account_id WHERE p.code = ?');
        $st->execute([$code]);
        return $st->fetch() ?: null;
    }

    /** Akun Threads asli yang sudah terhubung, bisa diberi utas tiruan tanpa akun demo. */
    public static function realAccounts(string $search = ''): array
    {
        $st = Database::pdo()->prepare("SELECT a.id, a.username, a.threads_pk, a.avatar, a.full_name, u.id AS user_id, u.name, u.email,
                (SELECT l.link_verified_at FROM short_links l WHERE l.account_id = a.id) AS link_at,
                (SELECT COUNT(*) FROM demo_posts p WHERE p.account_id = a.id) AS posts
            FROM threads_accounts a JOIN users u ON u.id = a.user_id
            WHERE NOT EXISTS (SELECT 1 FROM demo_accounts d WHERE d.threads_pk = a.threads_pk)
              AND (? = '' OR a.username LIKE ? OR u.name LIKE ? OR u.email LIKE ?)
            ORDER BY posts DESC, a.id DESC LIMIT 100");
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $st->execute([$search, $like, $like, $like]);
        return $st->fetchAll();
    }

    public static function realAccount(int $id): ?array
    {
        $st = Database::pdo()->prepare("SELECT a.id, a.username, a.threads_pk, a.avatar, a.full_name, u.id AS user_id, u.name, u.email,
                (SELECT l.link_verified_at FROM short_links l WHERE l.account_id = a.id) AS link_at,
                (SELECT COUNT(*) FROM demo_posts p WHERE p.account_id = a.id) AS posts
            FROM threads_accounts a JOIN users u ON u.id = a.user_id WHERE a.id = ?
              AND NOT EXISTS (SELECT 1 FROM demo_accounts d WHERE d.threads_pk = a.threads_pk)");
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Utas tiruan milik akun Threads asli. */
    public static function realPosts(int $accountId): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM demo_posts WHERE account_id = ? ORDER BY id DESC');
        $st->execute([$accountId]);
        return array_map(static fn (array $p): array => $p + ['views_now' => self::views($p)], $st->fetchAll());
    }

    /**
     * Membuat utas tiruan. Pemiliknya akun demo ($accountId) atau akun Threads asli ($realId), salah satu saja.
     */
    public static function createPost(int $accountId, string $text, int $postedAt, int $views, int $growth, float $likePct, ?int $realId = null): int
    {
        // Kode acak 11 karakter yang dibaca seperti kode utas asli.
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        do {
            $code = $alphabet[random_int(1, 15)];
            for ($i = 1; $i < 11; $i++) $code .= $alphabet[random_int(0, 63)];
        } while (self::byCode($code) || Identifier::postId($code) === null);
        Database::pdo()->prepare('INSERT INTO demo_posts (demo_account_id, account_id, code, text, base_views, growth_per_hour, like_pct, posted_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$realId ? null : $accountId, $realId, $code, $text, $views, $growth, max(0, min(100, $likePct)), date('Y-m-d H:i:s', $postedAt)]);
        return (int) Database::pdo()->lastInsertId();
    }

    /** Views sekarang: awal ditambah pertumbuhan per jam sejak dibuat. */
    public static function views(array $post): ?int
    {
        if ($post['hide_views']) return null;
        $hours = max(0, (time() - strtotime($post['started_at'])) / 3600);
        return (int) $post['base_views'] + (int) floor((int) $post['growth_per_hour'] * $hours);
    }

    /** Mengubah engagement. Views yang sudah tumbuh dibekukan dulu ke angka awal supaya tidak melompat. */
    public static function adjust(int $id, array $change): void
    {
        $post = self::post($id) ?? throw new VerificationException('Utas demo tidak ditemukan.');
        $now = self::views(['hide_views' => 0] + $post);
        $data = [
            'base_views' => max(0, min(100_000_000, $now + (int) ($change['add_views'] ?? 0))),
            'growth_per_hour' => array_key_exists('growth', $change) ? max(0, min(1_000_000, (int) $change['growth'])) : (int) $post['growth_per_hour'],
            'like_pct' => array_key_exists('like_pct', $change) ? max(0, min(100, (float) $change['like_pct'])) : (float) $post['like_pct'],
            'hide_views' => array_key_exists('hide_views', $change) ? (int) (bool) $change['hide_views'] : (int) $post['hide_views'],
            'removed' => array_key_exists('removed', $change) ? (int) (bool) $change['removed'] : (int) $post['removed'],
        ];
        Database::pdo()->prepare('UPDATE demo_posts SET base_views = ?, growth_per_hour = ?, like_pct = ?, hide_views = ?, removed = ?, started_at = NOW() WHERE id = ?')
            ->execute([$data['base_views'], $data['growth_per_hour'], $data['like_pct'], $data['hide_views'], $data['removed'], $id]);
    }

    public static function setLink(int $id, bool $on): void
    {
        Database::pdo()->prepare('UPDATE demo_accounts SET link_on = ? WHERE id = ?')->execute([(int) $on, $id]);
    }

    public static function deletePost(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM demo_posts WHERE id = ?')->execute([$id]);
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM demo_accounts WHERE id = ?')->execute([$id]);
    }

    /**
     * Klik tiruan ke link bio akun demo yang sudah dipakai freelancer, disebar dalam beberapa jam terakhir.
     * Klik valid memakai perangkat baru masing-masing, jadi terhitung sebagai pengunjung unik.
     *
     * @return int jumlah klik yang dibuat
     */
    public static function clicks(array $demo, int $total, int $validPct, int $hours): int
    {
        if (!$demo['account_id']) throw new VerificationException('Akun demo ini belum dipakai freelancer mana pun.');
        $campaign = Participation::current((int) $demo['account_id']) ?? throw new VerificationException('Akun demo belum ikut campaign yang berjalan.');
        $link = ShortLink::forAccount((int) $demo['account_id']);
        $db = Database::pdo();
        $total = max(1, min(2000, $total));
        $validPct = max(0, min(100, $validPct));
        $hours = max(1, min(168, $hours));
        $click = $db->prepare('INSERT INTO clicks (short_link_id, campaign_id, device_id, country, device_type, risk_score, status, reasons_json, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $key = $db->prepare('INSERT IGNORE INTO valid_click_keys (short_link_id, campaign_id, device_id) VALUES (?, ?, ?)');
        $db->beginTransaction();
        try {
            for ($i = 0; $i < $total; $i++) {
                $roll = random_int(1, 100);
                $status = $roll <= $validPct ? 'valid' : ($roll <= $validPct + intdiv(100 - $validPct, 2) ? 'held' : 'invalid');
                $device = Device::touch(Device::create());
                $why = ['valid' => [], 'held' => [['lonjakan', 'volume_ip', 'jarak_teratur'][random_int(0, 2)]], 'invalid' => [['bot', 'ip_hosting', 'prefetch'][random_int(0, 2)]]][$status];
                $at = date('Y-m-d H:i:s', time() - random_int(0, $hours * 3600));
                $click->execute([$link['id'], $campaign['id'], $device, random_int(1, 10) <= 9 ? 'ID' : 'MY', random_int(1, 10) <= 8 ? 'mobile' : 'desktop', $status === 'valid' ? random_int(0, 20) : random_int(40, 90), $status, json_encode($why), $at]);
                if ($status === 'valid') $key->execute([$link['id'], $campaign['id'], $device]);
            }
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        return $total;
    }
}
