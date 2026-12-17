<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Campaign
{
    private const FIELDS = ['title', 'brief', 'destination_url', 'rules_json', 'rate_per_1k', 'cap_per_account', 'target_countries', 'budget', 'starts_at', 'ends_at', 'status',
        'early_claim', 'early_claim_min', 'early_claim_gap'];

    public static function find(int $id, bool $lock = false): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM campaigns WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Campaign yang sedang atau akan berjalan, ditambah yang pernah diikuti akun. */
    public static function visible(?int $accountId): array
    {
        $focus = self::focus();
        $st = Database::pdo()->prepare("SELECT c.*, p.id AS participation_id, (SELECT COUNT(*) FROM campaign_docs d WHERE d.campaign_id = c.id AND d.status = 'published') AS docs FROM campaigns c
            LEFT JOIN participations p ON p.campaign_id = c.id AND p.account_id = ?
            WHERE c.status <> 'draft' AND (p.id IS NOT NULL OR (c.status = 'active' AND c.archived_at IS NULL AND c.ends_at > NOW() AND (? = 0 OR c.id = ?)))
            ORDER BY (c.status IN ('active','paused') AND c.ends_at > NOW()) DESC, p.id IS NULL, c.ends_at");
        $st->execute([$accountId ?? 0, $focus, $focus]);
        return $st->fetchAll();
    }

    /** Campaign utama pada mode fokus; 0 berarti semua campaign terbuka. */
    public static function focus(): int
    {
        return Setting::str('campaign_mode') === 'focus' ? Setting::int('campaign_focus') : 0;
    }

    /** Campaign ini ditawarkan ke akun yang belum ikut. */
    public static function offered(int $id): bool
    {
        return in_array(self::focus(), [0, $id], true);
    }

    /** Daftar admin lengkap dengan angka ringkas per campaign. */
    public static function all(): array
    {
        return Database::pdo()->query("SELECT c.*,
            (SELECT COUNT(*) FROM participations p WHERE p.campaign_id = c.id) AS accounts,
            (SELECT COUNT(*) FROM submissions s JOIN participations p ON p.id = s.participation_id WHERE p.campaign_id = c.id) AS posts,
            (SELECT COUNT(*) FROM submissions s JOIN participations p ON p.id = s.participation_id WHERE p.campaign_id = c.id AND s.status = 'pending') AS pending,
            (SELECT COALESCE(SUM(p.total_views), 0) FROM participations p WHERE p.campaign_id = c.id) AS views,
            (SELECT COALESCE(SUM(p.fee_total), 0) FROM participations p WHERE p.campaign_id = c.id) AS fee
            FROM campaigns c ORDER BY c.archived_at IS NOT NULL, c.id DESC")->fetchAll();
    }

    /** $field hanya 'cover' atau 'icon'; null menghapus. */
    public static function setMedia(int $id, string $field, ?string $name): void
    {
        if (!in_array($field, ['cover', 'icon'], true)) throw new \InvalidArgumentException('Kolom tidak dikenal');
        Database::pdo()->prepare("UPDATE campaigns SET $field = ? WHERE id = ?")->execute([$name, $id]);
    }

    public static function setArchived(int $id, bool $archived, int $adminId): void
    {
        Database::pdo()->prepare('UPDATE campaigns SET archived_at = ' . ($archived ? 'NOW()' : 'NULL') . ' WHERE id = ?')->execute([$id]);
        Audit::add($adminId, $archived ? 'campaign.archived' : 'campaign.restored', "campaign:$id");
    }

    /** Alasan campaign belum boleh dihapus permanen, atau null. */
    public static function deleteBlocker(int $id): ?string
    {
        if (self::hasAccounts($id)) return 'Sudah ada freelancer yang ikut, jadi fee dan saldo mereka terikat ke campaign ini. Akhiri lalu arsipkan saja.';
        return null;
    }

    /**
     * Hapus permanen campaign tanpa peserta, beserta materi, gambar, berkas, dan log kliknya.
     * Berkas di disk dihapus setelah transaksi selesai.
     */
    public static function delete(int $id, int $adminId): array
    {
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $campaign = self::find($id, true) ?? throw new \App\Services\VerificationException('Campaign tidak ditemukan.');
            if ($why = self::deleteBlocker($id)) throw new \App\Services\VerificationException($why);
            $st = $db->prepare('SELECT image_desktop, image_mobile FROM campaign_images WHERE campaign_id = ?');
            $st->execute([$id]);
            $images = array_filter(array_merge(...array_map('array_values', $st->fetchAll(\PDO::FETCH_NUM) ?: [[]])));
            $st = $db->prepare('SELECT image FROM campaign_examples WHERE campaign_id = ?');
            $st->execute([$id]);
            $images = array_merge($images, $st->fetchAll(\PDO::FETCH_COLUMN), array_filter([$campaign['cover'], $campaign['icon']]));
            $st = $db->prepare('SELECT file FROM campaign_files WHERE campaign_id = ?');
            $st->execute([$id]);
            $files = $st->fetchAll(\PDO::FETCH_COLUMN);
            foreach (['valid_click_keys', 'clicks'] as $table) $db->prepare("DELETE FROM $table WHERE campaign_id = ?")->execute([$id]);
            // Materi, gambar, dan berkas ikut terhapus lewat CASCADE.
            $db->prepare('DELETE FROM campaigns WHERE id = ?')->execute([$id]);
            if (Setting::int('campaign_focus') === $id) $db->prepare("DELETE FROM settings WHERE setting_key = 'campaign_focus'")->execute();
            Audit::add($adminId, 'campaign.deleted', "campaign:$id", ['title' => $campaign['title']]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        foreach ($images as $name) \App\Services\SiteImage::delete((string) $name);
        foreach ($files as $name) \App\Services\ProofFile::delete((string) $name);
        return $campaign;
    }

    public static function hasAccounts(int $id): bool
    {
        $st = Database::pdo()->prepare('SELECT 1 FROM participations WHERE campaign_id = ? LIMIT 1');
        $st->execute([$id]);
        return (bool) $st->fetchColumn();
    }

    public static function create(array $data): int
    {
        $fields = implode(', ', self::FIELDS);
        $marks = implode(', ', array_fill(0, count(self::FIELDS), '?'));
        Database::pdo()->prepare("INSERT INTO campaigns ($fields) VALUES ($marks)")->execute(self::values($data));
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $set = implode(' = ?, ', self::FIELDS) . ' = ?';
        Database::pdo()->prepare("UPDATE campaigns SET $set WHERE id = ?")->execute([...self::values($data), $id]);
    }

    /** @return 'draft'|'upcoming'|'open'|'paused'|'ended' */
    public static function state(array $campaign): string
    {
        $status = $campaign['status'];
        if ($status === 'draft') return 'draft';
        if ($status === 'ended' || strtotime($campaign['ends_at']) <= time()) return 'ended';
        if ($status === 'paused') return 'paused';
        return strtotime($campaign['starts_at']) > time() ? 'upcoming' : 'open';
    }

    public static function label(string $state): string
    {
        return ['draft' => 'Draf', 'upcoming' => 'Segera mulai', 'open' => 'Berjalan', 'paused' => 'Dijeda', 'ended' => 'Selesai'][$state];
    }

    /** @return array{required: string[], banned: string[], min_length: int} */
    public static function rules(array $campaign): array
    {
        return json_decode($campaign['rules_json'], true, 8, JSON_THROW_ON_ERROR) + ['required' => [], 'banned' => [], 'min_length' => 0];
    }

    private static function values(array $data): array
    {
        // Klaim awal tidak wajib diisi pemanggil lama: bawaannya tertutup.
        $data += ['early_claim' => 0, 'early_claim_min' => 10000, 'early_claim_gap' => 24];
        return array_map(static fn (string $field) => $data[$field], self::FIELDS);
    }
}
