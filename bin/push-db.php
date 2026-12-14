<?php
/**
 * Memindahkan database lokal ke server lewat HTTP SQL API.
 *
 *   php bin/push-db.php buat                  membuat berkas ekspor di storage/backups
 *   php bin/push-db.php kirim [berkas.sql]    mengirim berkas ekspor terbaru (atau yang disebut) ke server
 *
 * Mode kirim membaca kredensial dari variabel lingkungan, tidak pernah dari argumen atau berkas di repo:
 *   SQL_API_URL     alamat endpoint, misalnya https://contoh.com/index.php?sql_api
 *   SQL_API_TOKEN   token API
 *   REMOTE_DB_USER, REMOTE_DB_PASS, REMOTE_DB_NAME   (opsional REMOTE_DB_HOST, REMOTE_DB_PORT)
 *
 * Sebelum menimpa, isi server dicadangkan ke storage/backups/server-<waktu>.json dan kamu diminta mengetik TIMPA.
 */
declare(strict_types=1);

use App\Core\Env;

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';

/** Tabel yang hanya berlaku di komputer ini: strukturnya ikut, isinya tidak. */
const LOCAL_ONLY = ['sessions', 'rate_limits', 'click_tokens'];
const CHUNK = 400_000;

$dir = ROOT . '/storage/backups';
if (!is_dir($dir) && !mkdir($dir, 0700, true)) exit("Folder storage/backups tidak bisa dibuat.\n");
$mode = $argv[1] ?? '';

if ($mode === 'buat') {
    $file = export($dir);
    echo 'Berkas ekspor: storage/backups/' . basename($file) . ' (' . number_format(filesize($file) / 1024, 1) . " KB)\n";
    echo "Kirim ke server dengan: php bin/push-db.php kirim\n";
    exit(0);
}
if ($mode !== 'kirim') exit("Pakai: php bin/push-db.php buat | kirim [berkas.sql]\n");

$file = $argv[2] ?? (glob("$dir/ekspor-*.sql") ? max(glob("$dir/ekspor-*.sql")) : '');
if (!is_file($file)) exit("Berkas ekspor tidak ada. Jalankan dulu: php bin/push-db.php buat\n");
foreach (['SQL_API_URL', 'SQL_API_TOKEN', 'REMOTE_DB_USER', 'REMOTE_DB_PASS', 'REMOTE_DB_NAME'] as $var) {
    if ((string) getenv($var) === '') exit("Variabel $var belum diisi di terminal ini.\n");
}
$api = static function (array $body): array {
    $body += array_filter(['user' => getenv('REMOTE_DB_USER'), 'password' => getenv('REMOTE_DB_PASS'), 'database' => getenv('REMOTE_DB_NAME'),
        'host' => getenv('REMOTE_DB_HOST') ?: null, 'port' => getenv('REMOTE_DB_PORT') ?: null]);
    $curl = curl_init((string) getenv('SQL_API_URL'));
    curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 300, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . getenv('SQL_API_TOKEN'), 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    $raw = curl_exec($curl);
    $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) return ['ok' => false, 'error' => "HTTP $code, jawaban tidak bisa dibaca." . (is_string($raw) ? ' ' . mb_substr(strip_tags($raw), 0, 200) : ' ' . curl_error($curl))];
    return $data;
};

// 1. Koneksi
$check = $api(['action' => 'check']);
if (empty($check['ok'])) exit('Koneksi gagal: ' . ($check['error'] ?? 'tidak diketahui') . "\n");
echo "Koneksi ke server berhasil.\n";

// 2. Isi server sekarang
$tables = $api(['query' => 'SHOW TABLES']);
if (empty($tables['ok'])) exit('Gagal membaca tabel server: ' . ($tables['error'] ?? '') . "\n");
$names = array_map(static fn (array $r): string => (string) reset($r), $tables['results'][0]['rows'] ?? []);
$watch = array_values(array_intersect(['users', 'threads_accounts', 'participations', 'submissions', 'ledger', 'withdrawals', 'campaigns'], $names));
if ($watch) {
    $count = $api(['query' => 'SELECT ' . implode(', ', array_map(static fn (string $t): string => "(SELECT COUNT(*) FROM `$t`) AS `$t`", $watch))]);
    echo "Isi server sekarang:\n";
    foreach (($count['results'][0]['rows'][0] ?? []) as $table => $n) echo "  $table: $n baris\n";
} else {
    echo "Server belum punya tabel aplikasi.\n";
}

// 3. Cadangan isi server, sebelum apa pun ditimpa
if ($names) {
    $backup = [];
    foreach ($names as $table) {
        if (in_array($table, LOCAL_ONLY, true)) continue;
        $rows = $api(['query' => "SELECT * FROM `$table`", 'max_rows' => 50000]);
        if (empty($rows['ok'])) exit("Gagal mencadangkan $table: " . ($rows['error'] ?? '') . "\nTidak ada yang ditimpa.\n");
        if (!empty($rows['results'][0]['truncated'])) exit("Tabel $table lebih dari 50.000 baris, cadangkan lewat panel hosting dulu.\nTidak ada yang ditimpa.\n");
        $backup[$table] = $rows['results'][0]['rows'] ?? [];
    }
    $saved = "$dir/server-" . date('Ymd-His') . '.json';
    file_put_contents($saved, json_encode($backup, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    chmod($saved, 0600);
    echo 'Isi server dicadangkan ke storage/backups/' . basename($saved) . "\n";
}

// 4. Konfirmasi
echo "\nSemua tabel di server akan DITIMPA dengan isi " . basename($file) . ".\nKetik TIMPA untuk lanjut: ";
if (trim((string) fgets(STDIN)) !== 'TIMPA') exit("Dibatalkan. Tidak ada yang ditimpa.\n");

// 5. Kirim bertahap. mysqldump menulis baris baru di dalam data sebagai \n, jadi ";" di akhir baris adalah akhir pernyataan.
$head = "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n";
$handle = fopen($file, 'rb');
$batch = '';
$sent = 0;
$parts = 0;
$flush = static function () use (&$batch, &$sent, &$parts, $api, $head, $file): void {
    if (trim($batch) === '') return;
    $result = $api(['query' => $head . $batch]);
    if (empty($result['ok'])) {
        exit("\nGagal di bagian " . ($parts + 1) . ': ' . ($result['error'] ?? '') . "\nServer mungkin sebagian terisi. Ulangi perintah kirim; tabel ditimpa dari awal.\n");
    }
    $sent += strlen($batch);
    $parts++;
    echo "\r  Terkirim " . number_format($sent / 1024, 0) . ' dari ' . number_format(filesize($file) / 1024, 0) . " KB";
    $batch = '';
};
$statement = '';
while (($line = fgets($handle)) !== false) {
    if ($statement === '' && (str_starts_with($line, '--') || trim($line) === '')) continue;
    $statement .= $line;
    if (str_ends_with(rtrim($line, "\r\n"), ';')) {
        if (strlen($batch) + strlen($statement) > CHUNK) $flush();
        $batch .= $statement;
        $statement = '';
    }
}
$batch .= $statement;
$flush();
fclose($handle);
echo "\nSelesai dalam $parts bagian.\n";

// 6. Cocokkan jumlah baris dengan lokal
$local = App\Core\Database::pdo();
$names = array_map(static fn (array $r): string => (string) reset($r), $api(['query' => 'SHOW TABLES'])['results'][0]['rows'] ?? []);
$mismatch = 0;
foreach ($names as $table) {
    if (in_array($table, LOCAL_ONLY, true)) continue;
    $remote = (int) ($api(['query' => "SELECT COUNT(*) AS n FROM `$table`"])['results'][0]['rows'][0]['n'] ?? -1);
    $mine = (int) $local->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    if ($remote !== $mine) {
        echo "  Beda jumlah di $table: lokal $mine, server $remote\n";
        $mismatch++;
    }
}
echo $mismatch ? "Ada $mismatch tabel yang jumlahnya beda. Periksa sebelum memakai situs.\n" : "Jumlah baris semua tabel sama dengan lokal.\n";

/** Ekspor database lokal ke satu berkas .sql yang bisa diimpor di MySQL maupun MariaDB. */
function export(string $dir): string
{
    $config = tempnam(sys_get_temp_dir(), 'tce');
    $quote = static fn (string $v): string => '"' . addcslashes($v, "\\\"") . '"';
    file_put_contents($config, "[client]\nhost=" . $quote(Env::get('DB_HOST', '127.0.0.1')) . "\nport=" . $quote(Env::get('DB_PORT', '3306')) . "\nuser=" . $quote(Env::get('DB_USER')) . "\npassword=" . $quote(Env::get('DB_PASS')) . "\n");
    $name = Env::get('DB_NAME');
    $common = [Env::get('MYSQLDUMP', 'mysqldump'), "--defaults-extra-file=$config", '--single-transaction', '--no-tablespaces', '--skip-lock-tables', '--skip-add-locks',
        '--set-gtid-purged=OFF', '--default-character-set=utf8mb4', '--net-buffer-length=100000', '--skip-comments'];
    $run = static function (array $args): string {
        $process = proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) exit("mysqldump tidak bisa dijalankan. Isi MYSQLDUMP di .env dengan lokasinya.\n");
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        if (proc_close($process) !== 0) exit("mysqldump gagal: $err\n");
        return (string) $out;
    };
    $ignore = array_map(static fn (string $t): string => "--ignore-table=$name.$t", LOCAL_ONLY);
    $sql = $run([...$common, ...$ignore, $name]) . "\n" . $run([...$common, '--no-data', $name, ...LOCAL_ONLY]);
    unlink($config);
    // Collation MySQL 8 tidak dikenal MariaDB; unicode_ci didukung keduanya.
    $sql = str_replace(['utf8mb4_0900_ai_ci', 'utf8mb4_0900_as_cs'], 'utf8mb4_unicode_ci', $sql);
    $file = "$dir/ekspor-" . date('Ymd-His') . '.sql';
    file_put_contents($file, "-- Ekspor database " . Env::get('APP_NAME', 'TryCuan') . ' ' . date('Y-m-d H:i:s') . "\n" . $sql);
    chmod($file, 0600);
    return $file;
}
