<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Audit;
use PDO;

/**
 * Pembersihan data dari panel admin: log, trafik, data contoh, sampai reset total.
 * Yang tidak pernah disentuh: akun admin, pengaturan, banner, pengumuman, metode pencairan, dan riwayat migrasi.
 */
final class DataManager
{
    /**
     * kunci => [judul, ikon, keterangan, tingkat, butuh password].
     * Tingkat: aman (log dan sampah), sedang (data tampilan), bahaya (data uang dan akun).
     */
    public const GROUPS = [
        'sampah' => ['Sampah sistem', 'refresh', 'Sesi login kedaluwarsa, batas percobaan habis, kode verifikasi dan reset password yang sudah lewat, token klik terpakai. Aman dijalankan kapan saja.', 'aman', false],
        'trafik' => ['Trafik pengunjung', 'chart', 'Semua kunjungan halaman di menu Trafik: sumber, perangkat, negara, halaman.', 'sedang', false],
        'klik' => ['Log klik link', 'click', 'Klik link pendek, kunci klik valid, token, dan perangkat yang tidak dipakai lagi. Angka klik di campaign ikut kembali ke nol.', 'sedang', false],
        'scraper' => ['Log scraper', 'activity', 'Riwayat pengambilan data Threads dan status pemutus sirkuit.', 'aman', false],
        'audit' => ['Log audit', 'history', 'Jejak tindakan admin dan sistem. Satu catatan baru tentang pembersihan ini tetap ditulis.', 'sedang', false],
        'chat' => ['Live chat selesai', 'chat', 'Sesi chat yang sudah ditutup beserta pesan dan lampirannya. Sesi aktif dan antrean berjalan tidak disentuh.', 'aman', false],
        'demo' => ['Threads demo', 'threads', 'Akun dan postingan tiruan untuk uji coba tanpa Threads asli.', 'aman', false],
        'freelancer' => ['Semua freelancer', 'users', 'Akun freelancer beserta akun Threads, link, utas, setoran views, saldo, penarikan, metode pencairan, bukti transfer, catatan, chat, dan sesi login. Akun admin tetap ada.', 'bahaya', true],
        'campaign' => ['Semua campaign', 'campaign', 'Campaign beserta dokumen, gambar, dan berkas. Freelancer yang sudah ikut campaign harus dibersihkan dulu.', 'bahaya', true],
    ];

    /** Urutan untuk reset total: anak lebih dulu daripada induk. */
    public const TOTAL = ['chat', 'freelancer', 'campaign', 'klik', 'trafik', 'scraper', 'demo', 'sampah', 'audit'];

    /** Gambar public/media milik baris yang sudah dihapus, menunggu transaksi selesai. */
    private static array $media = [];

    /** Tabel yang dikosongkan tiap kelompok, untuk hitungan dan reset nomor urut. */
    private const TABLES = [
        'trafik' => ['visits'],
        'klik' => ['clicks', 'valid_click_keys', 'click_tokens'],
        'scraper' => ['scrape_logs'],
        'audit' => ['audit_logs'],
        'demo' => ['demo_posts', 'demo_accounts'],
        'freelancer' => ['ledger', 'withdrawals', 'view_snapshots', 'view_reports', 'submissions', 'fee_holds', 'participations', 'short_links', 'threads_accounts', 'payout_methods', 'payout_method_changes', 'fee_claims', 'user_notes'],
        'campaign' => ['campaigns', 'campaign_docs', 'campaign_images', 'campaign_files', 'campaign_examples'],
    ];

    /** @return array<string, int> jumlah baris yang akan terhapus per kelompok */
    public static function counts(): array
    {
        $db = Database::pdo();
        $n = static fn (string $sql): int => (int) $db->query($sql)->fetchColumn();
        $now = time();
        return [
            'sampah' => $n("SELECT COUNT(*) FROM sessions WHERE expires_at < $now") + $n("SELECT COUNT(*) FROM rate_limits WHERE expires_at < $now")
                + $n("SELECT COUNT(*) FROM password_resets WHERE expires_at < $now") + $n("SELECT COUNT(*) FROM threads_verifications WHERE expires_at < $now")
                + $n('SELECT COUNT(*) FROM click_tokens WHERE used_at < NOW() - INTERVAL 1 DAY'),
            'trafik' => $n('SELECT COUNT(*) FROM visits'),
            'klik' => $n('SELECT COUNT(*) FROM clicks') + $n('SELECT COUNT(*) FROM valid_click_keys'),
            'scraper' => $n('SELECT COUNT(*) FROM scrape_logs'),
            'audit' => $n('SELECT COUNT(*) FROM audit_logs'),
            'chat' => $n("SELECT COUNT(*) FROM chat_sessions WHERE status = 'closed'"),
            'demo' => $n('SELECT COUNT(*) FROM demo_accounts') + $n('SELECT COUNT(*) FROM demo_posts'),
            'freelancer' => $n("SELECT COUNT(*) FROM users WHERE role <> 'admin'"),
            'campaign' => $n('SELECT COUNT(*) FROM campaigns'),
        ];
    }

    /** Ukuran berkas di storage yang ikut dibersihkan, untuk ditampilkan. */
    public static function storage(): array
    {
        $size = static function (string $dir): array {
            $bytes = 0;
            $files = 0;
            if (is_dir($dir)) {
                foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                    if ($f->isFile() && $f->getFilename()[0] !== '.') { $bytes += $f->getSize(); $files++; }
                }
            }
            return ['files' => $files, 'bytes' => $bytes];
        };
        return ['proofs' => $size(ROOT . '/storage/proofs'), 'chat' => $size(ROOT . '/storage/chat')];
    }

    /** Alasan sebuah kelompok belum bisa dibersihkan, atau null bila bisa. */
    public static function blocker(string $key): ?string
    {
        if ($key === 'campaign' && (int) Database::pdo()->query('SELECT COUNT(*) FROM participations')->fetchColumn() > 0) {
            return 'Masih ada freelancer yang ikut campaign. Bersihkan Semua freelancer dulu, atau pakai Reset total.';
        }
        return null;
    }

    /**
     * Menjalankan satu kelompok, atau 'total' untuk semuanya. Mengembalikan jumlah baris terhapus per kelompok.
     *
     * @return array<string, int>
     */
    public static function clean(string $key, int $adminId): array
    {
        $keys = $key === 'total' ? self::TOTAL : [$key];
        foreach ($keys as $k) if (!isset(self::GROUPS[$k])) throw new \InvalidArgumentException("Kelompok $k tidak dikenal");
        if ($key !== 'total' && ($why = self::blocker($key))) throw new VerificationException($why);

        $done = [];
        self::$media = [];
        foreach ($keys as $k) $done[$k] = self::run($k);
        foreach (self::$media as $name) SiteImage::delete($name);
        self::$media = [];
        // Nomor urut kembali dari 1 bila tabelnya benar-benar kosong. ALTER memutus transaksi, jadi dijalankan setelahnya.
        foreach ($keys as $k) foreach (self::TABLES[$k] ?? [] as $table) self::rewind($table);
        if (in_array('chat', $keys, true) || in_array('freelancer', $keys, true)) self::rewind('chat_sessions');
        self::sweep();
        Audit::add($adminId, 'data.cleaned', "data:$key", $done);
        return $done;
    }

    public static function run(string $key): int
    {
        $db = Database::pdo();
        $x = static function (string $sql, array $args = []) use ($db): int {
            $st = $db->prepare($sql);
            $st->execute($args);
            return $st->rowCount();
        };
        // Di dalam transaksi luar (tes), ikut transaksi itu supaya bisa dibatalkan.
        $own = !$db->inTransaction();
        if ($own) $db->beginTransaction();
        try {
            $now = time();
            $count = match ($key) {
                'sampah' => $x('DELETE FROM sessions WHERE expires_at < ?', [$now]) + $x('DELETE FROM rate_limits WHERE expires_at < ?', [$now])
                    + $x('DELETE FROM password_resets WHERE expires_at < ?', [$now]) + $x('DELETE FROM threads_verifications WHERE expires_at < ?', [$now])
                    + $x('DELETE FROM click_tokens WHERE used_at < NOW() - INTERVAL 1 DAY'),
                'trafik' => $x('DELETE FROM visits'),
                'klik' => $x('DELETE FROM valid_click_keys') + $x('DELETE FROM clicks') + $x('DELETE FROM click_tokens')
                    + $x('DELETE d FROM devices d WHERE NOT EXISTS (SELECT 1 FROM user_devices u WHERE u.device_id = d.id)'),
                'scraper' => $x('DELETE FROM scrape_logs') + 0 * $x('UPDATE scrape_state SET failures = 0, open_until = 0'),
                'audit' => $x('DELETE FROM audit_logs'),
                'chat' => 0 * $x("DELETE FROM chat_queue WHERE status <> 'waiting'") + $x("DELETE FROM chat_sessions WHERE status = 'closed'"),
                'demo' => $x('DELETE FROM demo_posts') + $x('DELETE FROM demo_accounts'),
                'freelancer' => self::freelancers($x),
                'campaign' => self::campaigns($x),
            };
            if ($own) $db->commit();
            return $count;
        } catch (\Throwable $error) {
            if ($own && $db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    /** Semua data milik akun non-admin, anak lebih dulu supaya kunci asing tidak menolak. */
    private static function freelancers(callable $x): int
    {
        $users = "SELECT id FROM users WHERE role <> 'admin'";
        $accounts = "SELECT id FROM threads_accounts WHERE user_id IN ($users)";
        $parts = "SELECT id FROM participations WHERE account_id IN ($accounts)";
        $links = "SELECT id FROM short_links WHERE account_id IN ($accounts)";
        // MySQL menolak subquery ke tabel yang sedang dihapus, jadi id dibungkus tabel turunan.
        $wrap = static fn (string $q): string => "SELECT id FROM ($q) t";
        $x("DELETE FROM valid_click_keys WHERE short_link_id IN ({$wrap($links)})");
        $x("DELETE FROM clicks WHERE short_link_id IN ({$wrap($links)})");
        $x("DELETE FROM ledger WHERE user_id IN ({$wrap($users)}) OR participation_id IN ({$wrap($parts)})");
        $x("DELETE FROM withdrawals WHERE user_id IN ({$wrap($users)})");
        $x("DELETE FROM submissions WHERE participation_id IN ({$wrap($parts)})");
        $x("DELETE FROM participations WHERE account_id IN ({$wrap($accounts)})");
        $x("DELETE FROM short_links WHERE account_id IN ({$wrap($accounts)})");
        $x("DELETE FROM threads_accounts WHERE user_id IN ({$wrap($users)})");
        $x("DELETE FROM payout_methods WHERE user_id IN ({$wrap($users)})");
        $x("DELETE FROM sessions WHERE user_id IN ({$wrap($users)})");
        // Sisanya (chat, catatan, perangkat, pengumuman dibaca, reset password) ikut terhapus lewat CASCADE.
        $gone = $x("DELETE FROM users WHERE role <> 'admin'");
        $x('DELETE d FROM devices d WHERE NOT EXISTS (SELECT 1 FROM user_devices u WHERE u.device_id = d.id) AND NOT EXISTS (SELECT 1 FROM clicks c WHERE c.device_id = d.id) AND NOT EXISTS (SELECT 1 FROM valid_click_keys v WHERE v.device_id = d.id)');
        return $gone;
    }

    private static function campaigns(callable $x): int
    {
        $db = Database::pdo();
        // Gambar campaign ada di public/media; dicatat dulu sebelum barisnya hilang.
        $images = array_merge(
            $db->query('SELECT image_desktop, image_mobile FROM campaign_images')->fetchAll(PDO::FETCH_NUM),
            $db->query('SELECT cover, icon FROM campaigns')->fetchAll(PDO::FETCH_NUM),
            array_map(static fn (string $x): array => [$x], $db->query('SELECT image FROM campaign_examples')->fetchAll(PDO::FETCH_COLUMN)),
        );
        $x('DELETE FROM valid_click_keys');
        $x('DELETE FROM clicks');
        $gone = $x('DELETE FROM campaigns');
        // Berkas baru dihapus setelah transaksi selesai (lihat clean), supaya pembatalan tidak menyisakan gambar hilang.
        foreach ($images as $pair) foreach ($pair as $name) if ($name) self::$media[] = (string) $name;
        // Campaign utama yang sudah tidak ada dikembalikan ke bawaan.
        $db->exec("DELETE FROM settings WHERE setting_key = 'campaign_focus'");
        return $gone;
    }

    private static function rewind(string $table): void
    {
        $db = Database::pdo();
        if ((int) $db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn() !== 0) return;
        $has = $db->query("SHOW COLUMNS FROM `$table` WHERE Extra LIKE '%auto_increment%'")->fetch();
        if ($has) $db->exec("ALTER TABLE `$table` AUTO_INCREMENT = 1");
    }

    /** Menghapus berkas bukti dan lampiran chat yang tidak lagi dirujuk database. */
    public static function sweep(): int
    {
        $db = Database::pdo();
        $removed = 0;
        $keep = array_flip(array_filter(array_merge(
            $db->query('SELECT proof_file FROM view_reports')->fetchAll(PDO::FETCH_COLUMN),
            $db->query('SELECT proof_file FROM withdrawals WHERE proof_file IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN),
            $db->query('SELECT file FROM campaign_files')->fetchAll(PDO::FETCH_COLUMN),
        )));
        foreach (glob(ROOT . '/storage/proofs/*') ?: [] as $file) {
            if (is_file($file) && basename($file)[0] !== '.' && !isset($keep[basename($file)]) && @unlink($file)) $removed++;
        }
        $chat = array_flip($db->query('SELECT attachment FROM chat_messages WHERE attachment IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN));
        foreach (glob(ROOT . '/storage/chat/*/*') ?: [] as $file) {
            $name = basename(dirname($file)) . '/' . basename($file);
            if (is_file($file) && !isset($chat[$name]) && @unlink($file)) $removed++;
        }
        return $removed;
    }

    /**
     * Cadangan SQL lengkap tanpa mysqldump (hosting bersama sering tidak mengizinkannya), ditulis bertahap ke $out.
     * Berisi hash password dan data pencairan terenkripsi: hanya untuk admin, simpan di tempat aman.
     *
     * @param resource $out
     */
    public static function export($out): int
    {
        $db = Database::pdo();
        $write = static function (string $text) use ($out): void { fwrite($out, $text); };
        $write('-- Cadangan ' . date('Y-m-d H:i:s') . " WIB\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
        $rows = 0;
        foreach ($db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $create = $db->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
            $write("DROP TABLE IF EXISTS `$table`;\n$create;\n");
            // Urut kunci utama supaya potongan LIMIT/OFFSET tidak melompat atau berulang.
            for ($offset = 0; ; $offset += 500) {
                $chunk = $db->query("SELECT * FROM `$table` ORDER BY 1 LIMIT 500 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
                if (!$chunk) break;
                $values = array_map(static fn (array $r): string => '(' . implode(',', array_map(static fn ($v): string => $v === null ? 'NULL' : $db->quote((string) $v), $r)) . ')', $chunk);
                $write("INSERT INTO `$table` (`" . implode('`,`', array_keys($chunk[0])) . "`) VALUES\n" . implode(",\n", $values) . ";\n");
                $rows += count($chunk);
                if (count($chunk) < 500) break;
            }
            $write("\n");
        }
        $write("SET FOREIGN_KEY_CHECKS = 1;\n");
        return $rows;
    }
}
