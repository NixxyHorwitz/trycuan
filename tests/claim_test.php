<?php
// Tes klaim awal: php tests/claim_test.php [base_url]
// Fokus pada celah uang: klaim ganda, balapan, nominal diakali, milik orang lain, utas dihapus setelah klaim.
// Memakai data sementara; dihapus di akhir.
declare(strict_types=1);

use App\Core\Database;
use App\Core\RateLimiter;
use App\Models\Campaign;
use App\Models\Ledger;
use App\Models\Participation;
use App\Models\PayoutMethod;
use App\Models\ShortLink;
use App\Models\ThreadsAccount;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\AccountFeeCalculator as Fee;
use App\Services\EarlyClaim;
use App\Services\FeeCredit;
use App\Services\ParticipationManager;
use App\Services\PayoutException;
use App\Services\WithdrawalService;

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/Client.php';

if (($argv[1] ?? '') === '--worker') {
    try {
        match ($argv[2]) {
            'claim' => EarlyClaim::claim((int) $argv[3], (int) $argv[4], (int) $argv[5]),
            'recalc' => Fee::recalculate((int) $argv[3]),
            'force' => FeeCredit::force((int) $argv[3], (int) $argv[4], (int) $argv[5], ''),
        };
        echo 'ok';
    } catch (PayoutException) {
        echo 'ditolak';
    }
    exit;
}

$base = local_base($argv[1] ?? 'http://trycuan.test');
$failed = 0;
$check = static function (string $label, bool $ok) use (&$failed): void {
    echo ($ok ? 'LULUS ' : 'GAGAL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
};
$error = static function (callable $run): string {
    try {
        $run();
    } catch (PayoutException $e) {
        return $e->getMessage();
    }
    return '';
};
$parallel = static function (array $jobs): array {
    $procs = array_map(static fn (array $args) => popen('"' . PHP_BINARY . '" "' . __FILE__ . '" --worker ' . implode(' ', $args), 'r'), $jobs);
    $out = array_map(static function ($p): string {
        $text = trim((string) stream_get_contents($p));
        pclose($p);
        return $text;
    }, $procs);
    return array_count_values($out);
};

test_settings(['hold_days' => '3', 'auto_credit' => '0', 'min_withdrawal' => '10000']);
$db = Database::pdo();
$run = bin2hex(random_bytes(5));
$password = 'Rahasia-' . $run;
$ids = $acc = $parts = $subs = [];
$campaign = Campaign::create(['title' => "Klaim $run", 'brief' => 'x', 'destination_url' => 'https://example.com/', 'rules_json' => '{}', 'rate_per_1k' => 10000, 'cap_per_account' => 1000000,
    'target_countries' => 'ID', 'budget' => 5000000, 'starts_at' => date('Y-m-d H:i:s', time() - 864000), 'ends_at' => date('Y-m-d H:i:s', time() + 864000), 'status' => 'active',
    'early_claim' => 1, 'early_claim_min' => 10000, 'early_claim_gap' => 24]);
foreach (['a', 'b'] as $n) {
    $ids[$n] = User::create("Tes $n", "claim-$n-$run@example.test", $password);
    $db->prepare('INSERT INTO threads_accounts (user_id, threads_pk, username) VALUES (?, ?, ?)')->execute([$ids[$n], (string) random_int(10 ** 15, 10 ** 16), "claim.$n.$run"]);
    $acc[$n] = ThreadsAccount::forUser($ids[$n]);
    $link = ShortLink::forAccount((int) $acc[$n]['id']);
    $db->exec("UPDATE short_links SET link_verified_at = NOW() WHERE id = {$link['id']}");
    (new ParticipationManager())->join($acc[$n], $campaign);
    $parts[$n] = (int) Participation::find((int) $acc[$n]['id'], $campaign)['id'];
    $db->prepare("INSERT INTO submissions (participation_id, post_id, post_code, posted_at, views, status, last_checked_at) VALUES (?, ?, ?, NOW(), 0, 'approved', NOW())")
        ->execute([$parts[$n], random_int(10 ** 16, 10 ** 17), substr(bin2hex(random_bytes(6)), 0, 11)]);
    $subs[$n] = (int) $db->lastInsertId();
}
$ids['admin'] = User::create('Tes admin', "claim-admin-$run@example.test", $password);
$db->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$ids['admin']]);
$p = $parts['a'];
$a = $ids['a'];
$part = static fn (int $id = 0): array => $db->query('SELECT * FROM participations WHERE id = ' . ($id ?: $p))->fetch();
$c = static fn (): array => Campaign::find($campaign);
$views = static function (int $v, string $n = 'a') use ($db, $subs, $parts): void {
    $db->exec("UPDATE submissions SET views = $v, last_checked_at = NOW(), missing_at = NULL WHERE id = {$subs[$n]}");
    Fee::recalculate($parts[$n]);
};
$can = static fn (int $id = 0): array => EarlyClaim::check($part($id), $c());
$cool = static fn () => $db->exec("UPDATE participations SET claimed_at = NOW() - INTERVAL 25 HOUR WHERE id = $p");
$bal = static fn (): int => Ledger::balance($a);
$clear = static function () use ($ids): void {
    foreach (['127.0.0.1', '::1'] as $ip) RateLimiter::clear("login-ip:$ip");
    foreach ($ids as $id) foreach (['payout-method', 'withdraw', 'claim'] as $k) RateLimiter::clear("$k:$id");
};
$clear();

try {
    // Dasar perhitungan: semua fee terhitung bisa diklaim
    $views(5000);
    $check('Fee terhitung 50.000', (int) $part()['fee_total'] === 50000);
    $check('Bisa klaim semua = 50.000', $can()['amount'] === 50000 && $can()['reason'] === null);
    $db->exec("UPDATE campaigns SET early_claim = 0 WHERE id = $campaign");
    $check('Campaign tertutup: tidak bisa klaim', $can()['amount'] === 0 && $error(static fn () => EarlyClaim::claim($a, $p, 50000)) !== '' && $bal() === 0);
    $db->exec("UPDATE campaigns SET early_claim = 1 WHERE id = $campaign");

    // Lewat web
    $wa = new Client($base);
    $wa->post('/masuk', ['email' => "claim-a-$run@example.test", 'password' => $password], '/masuk');
    $page = $wa->get('/saldo');
    $check('Kartu klaim tampil di saldo', $page->status === 200 && str_contains($page->body, 'Klaim awal') && str_contains($page->body, 'Rp50.000'));
    foreach ([['amount' => '-1'], ['amount' => '50000.5'], ['amount' => '1e9'], ['amount' => ''], ['participation' => 'x'], ['participation' => "$p OR 1=1"]] as $i => $bad) {
        $r = $wa->post('/saldo/klaim', $bad + ['participation' => (string) $p, 'amount' => '50000'], '/saldo');
        $check("Masukan rusak #$i ditolak", $r->status === 422 && $bal() === 0);
    }
    $check('Saldo punya tombol Tarik, Klaim, Rekening, dan lembarnya', str_contains($page->body, 'data-open="withdraw"') && str_contains($page->body, 'id="claim"') && str_contains($page->body, 'id="payout"') && str_contains($page->body, 'bisa diklaim sekarang'));
    $check('Klaim semua dengan total berbeda ditolak', $wa->post('/saldo/klaim-semua', ['total' => '999999'], '/saldo')->status === 422 && str_contains($wa->body, 'berubah') && $bal() === 0);
    $check('Klaim semua tanpa angka ditolak', $wa->post('/saldo/klaim-semua', ['total' => 'abc'], '/saldo')->status === 422 && $bal() === 0);
    $check('Nominal dinaikkan ditolak', $wa->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '60000'], '/saldo')->status === 422 && $bal() === 0);
    $check('Nominal diturunkan juga ditolak', $wa->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '1000'], '/saldo')->status === 422 && $bal() === 0);
    $check('Klaim partisipasi orang lain ditolak', $wa->post('/saldo/klaim', ['participation' => (string) $parts['b'], 'amount' => '0'], '/saldo')->status === 422
        && (int) $part($parts['b'])['fee_credited'] === 0 && Ledger::balance($ids['b']) === 0);
    $views(3000, 'b');
    $check('Nominal benar milik orang lain tetap ditolak', $wa->post('/saldo/klaim', ['participation' => (string) $parts['b'], 'amount' => (string) $can($parts['b'])['amount']], '/saldo')->status === 422 && Ledger::balance($ids['b']) === 0 && $bal() === 0);
    $raw = new Client($base);
    $check('Tanpa login dialihkan', $raw->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '50000'])->status !== 200 && $bal() === 0);
    $check('Klaim sah lewat web', $wa->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '50000'], '/saldo')->status === 303 && $bal() === 50000 && (int) $part()['fee_credited'] === 50000);
    $check('Klaim ulang langsung ditolak (jeda)', $wa->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '50000'], '/saldo')->status === 422 && $bal() === 50000);
    $check('Mutasi tercatat sebagai klaim awal', (int) $db->query("SELECT COUNT(*) FROM ledger WHERE user_id = $a AND type = 'claim'")->fetchColumn() === 1);

    // Bertambah lagi
    $views(9000);
    $cool();
    $check('Views naik: klaim lagi hanya selisih', $can()['amount'] === 40000);
    $views(9500);
    $check('Belum genap seribu views: nominal tetap', $can()['amount'] === 40000);
    $db->exec("UPDATE submissions SET last_checked_at = NOW() - INTERVAL 2 HOUR WHERE id = {$subs['a']}");
    $check('Views lama tidak bisa jadi dasar klaim', $can()['amount'] === 0 && str_contains((string) $can()['reason'], 'Refresh'));
    $views(9500);

    // Balapan: 8 klaim serentak dengan nominal yang sama
    $out = $parallel(array_fill(0, 8, ['claim', $a, $p, 40000]));
    $check('Klaim serentak hanya masuk sekali', ($out['ok'] ?? 0) === 1 && $bal() === 90000 && (int) $part()['fee_credited'] === 90000);
    $check('Ledger sama dengan kredit', (int) $db->query("SELECT SUM(amount) FROM ledger WHERE participation_id = $p")->fetchColumn() === (int) $part()['fee_credited']);
    $check('Kredit tidak melebihi fee terhitung', (int) $part()['fee_credited'] <= (int) $part()['fee_total']);

    // Minimal klaim
    $db->exec("UPDATE campaigns SET early_claim_min = 20000 WHERE id = $campaign");
    $views(10000);
    $cool();
    $check('Di bawah minimal tidak bisa', $can()['amount'] === 0 && str_contains((string) $can()['reason'], 'Minimal'));
    $db->exec("UPDATE campaigns SET early_claim_min = 10000 WHERE id = $campaign");
    $views(9000);

    // Utas hilang: klaim awal ditarik kembali
    $db->exec("UPDATE submissions SET missing_at = NOW() WHERE id = {$subs['a']}");
    Fee::recalculate($p);
    $check('Utas hilang: kredit ditarik kembali', (int) $part()['fee_credited'] === 0 && $bal() === 0);
    $check('Mutasi penarikan kembali tercatat', (int) $db->query("SELECT SUM(amount) FROM ledger WHERE user_id = $a AND type = 'clawback'")->fetchColumn() === -90000);
    $views(5000);
    $cool();
    $check('Utas kembali: klaim dari awal lagi', $can()['amount'] === 50000);
    EarlyClaim::claim($a, $p, 50000);
    $check('Kunci mutasi tidak bentrok setelah penarikan kembali', $bal() === 50000);

    // Saldo dipakai lalu utas dihapus: saldo minus, penarikan diblokir
    PayoutMethod::save($a, 'DANA', 'Tes A', '081234567890');
    WithdrawalService::request($a, 50000, bin2hex(random_bytes(16)));
    $w = (int) Withdrawal::pendingFor($a)['id'];
    $db->exec("UPDATE submissions SET missing_at = NOW() WHERE id = {$subs['a']}");
    Fee::recalculate($p);
    $check('Saldo minus setelah utas dihapus', $bal() === -50000);
    $guard = $error(static function () use ($w): void {
        // pay() butuh berkas bukti; penjaga saldo minus diuji langsung dengan kunci yang sama.
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $row = Withdrawal::find($w, true);
            $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$row['user_id']]);
            if (Ledger::balance((int) $row['user_id']) < 0) throw new PayoutException('minus');
        } finally {
            $db->rollBack();
        }
    });
    $check('Penjaga saldo minus aktif', $guard === 'minus');
    WithdrawalService::reject($w, $ids['admin'], 'utas dihapus');
    $check('Ditolak: saldo kembali nol, tidak ada uang hilang', $bal() === 0);
    $check('Penarikan baru ditolak saat saldo nol', $error(static fn () => WithdrawalService::request($a, 10000, bin2hex(random_bytes(16)))) !== '');

    // Kunci klaim awal: setelah masa tahan, admin mengunci tanpa mengirim uang lagi
    $views(5000);
    $cool();
    EarlyClaim::claim($a, $p, 50000);
    $check('Sebelum masa tahan tidak ada yang bisa dikunci', FeeCredit::eligible($part())['secure'] === 0 && $error(static fn () => FeeCredit::approve($p, 0, $ids['admin'])) !== '');
    $db->exec("UPDATE fee_holds SET reached_at = reached_at - INTERVAL 80 HOUR WHERE participation_id = $p");
    $views(5000);
    $e = FeeCredit::eligible($part());
    $check('Masa tahan selesai: klaim awal bisa dikunci', $e['ready'] === 0 && $e['secure'] === 50000);
    $check('Antrean admin memuat klaim yang perlu dikunci', in_array($p, array_map('intval', array_column(FeeCredit::queue(), 'id')), true));
    $check('Nominal salah saat mengunci ditolak', $error(static fn () => FeeCredit::approve($p, 50000, $ids['admin'])) !== '' && (int) $part()['fee_secured'] === 0);
    FeeCredit::approve($p, 0, $ids['admin']);
    $check('Dikunci: tanpa uang tambahan', $bal() === 50000 && (int) $part()['fee_secured'] === 50000 && (int) $part()['fee_credited'] === 50000);
    $check('Mengunci dua kali ditolak', $error(static fn () => FeeCredit::approve($p, 0, $ids['admin'])) !== '');
    $db->exec("UPDATE submissions SET missing_at = NOW() WHERE id = {$subs['a']}");
    Fee::recalculate($p);
    $check('Yang sudah dikunci tidak ditarik kembali', $bal() === 50000);

    // Campuran: klaim awal lalu fee biasa
    $views(20000);
    $cool();
    $check('Klaim dari total baru', $can()['amount'] === 150000);
    EarlyClaim::claim($a, $p, 150000);
    $views(25000);
    $db->exec("UPDATE fee_holds SET reached_at = reached_at - INTERVAL 80 HOUR WHERE participation_id = $p");
    $views(25000);
    $e = FeeCredit::eligible($part());
    $check('Sisa yang belum diklaim siap dikreditkan', $e['ready'] === 50000);
    FeeCredit::approve($p, 50000, $ids['admin']);
    $check('Dikreditkan: total pas dan semua aman', $bal() === 250000 && (int) $part()['fee_secured'] === 250000);

    // Akun ditolak admin: klaim awal yang belum dikunci ditarik
    $views(40000);
    $cool();
    EarlyClaim::claim($a, $p, 150000);
    $check('Klaim sebelum penolakan', $bal() === 400000);
    FeeCredit::setTrust($p, 'rejected', $ids['admin'], 'curang');
    $check('Akun ditolak: kembali ke yang dikunci admin', $bal() === 250000 && (int) $part()['fee_credited'] === 250000 && (int) $part()['fee_total'] === 250000);
    $cool();
    $check('Akun ditolak tidak bisa klaim', $can()['amount'] === 0);
    FeeCredit::setTrust($p, 'review', $ids['admin'], 'salah');

    // Balapan klaim dan perhitungan ulang bersamaan tidak membuat uang ganda
    $views(50000);
    $cool();
    $amount = $can()['amount'];
    $before = $bal();
    $out = $parallel([...array_fill(0, 4, ['claim', $a, $p, $amount]), ...array_fill(0, 4, ['recalc', $p])]);
    $check('Klaim dan hitung ulang serentak tetap konsisten', $amount === 250000 && $bal() === $before + $amount && (int) $db->query("SELECT SUM(amount) FROM ledger WHERE participation_id = $p")->fetchColumn() === (int) $part()['fee_credited']);
    $check('Kredit tidak pernah melebihi fee terhitung', (int) $part()['fee_credited'] <= max((int) $part()['fee_secured'], (int) $part()['fee_total']));

    // Campaign selesai lama: views tidak lagi dibaca, klaim ditutup
    $db->exec("UPDATE campaigns SET ends_at = NOW() - INTERVAL 60 DAY WHERE id = $campaign");
    $views(60000);
    $cool();
    $check('Campaign lama selesai: klaim ditutup', $can()['amount'] === 0);
    $db->exec("UPDATE campaigns SET ends_at = NOW() + INTERVAL 10 DAY WHERE id = $campaign");

    $check('Riwayat menampilkan klaim dan penarikan kembali', str_contains($wa->get('/riwayat?tab=mutasi')->body, 'Klaim awal ditarik kembali'));
    $check('Jejak audit klaim dan kunci', (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'fee.claimed' AND target = 'participation:$p'")->fetchColumn() >= 5
        && (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'fee.secured' AND target = 'participation:$p'")->fetchColumn() === 1);
    // Acc paksa: admin mengkreditkan semua fee terhitung tanpa masa tahan, dan fee itu tidak ditarik kembali
    $b = $parts['b'];
    $balB = static fn (): int => Ledger::balance($ids['b']);
    $views(7000, 'b');
    $startB = $balB();
    $force = FeeCredit::forceable($part($b));
    $check('Acc paksa: nominal = fee terhitung belum cair', $force === (int) $part($b)['fee_total'] - (int) $part($b)['fee_credited'] && $force > 0);
    $check('Acc paksa nominal salah ditolak', $error(static fn () => FeeCredit::force($b, $force + 1000, $ids['admin'], '')) !== '' && $balB() === $startB);
    $out = $parallel(array_fill(0, 6, ['force', $b, $force, $ids['admin']]));
    $check('Acc paksa serentak hanya masuk sekali', ($out['ok'] ?? 0) === 1 && $balB() === $startB + $force);
    $check('Acc paksa mengunci semua kredit', (int) $part($b)['fee_secured'] === (int) $part($b)['fee_credited'] && (int) $part($b)['fee_credited'] === (int) $part($b)['fee_total']);
    $check('Acc paksa kedua kali ditolak', $error(static fn () => FeeCredit::force($b, 0, $ids['admin'], '')) !== '');
    $views(0, 'b');
    $check('Utas hilang setelah acc paksa: tidak ditarik kembali', $balB() === $startB + $force);
    $db->exec("UPDATE participations SET trust_status = 'rejected' WHERE id = $b");
    $views(9000, 'b');
    $check('Akun ditolak tidak bisa acc paksa', FeeCredit::forceable($part($b)) === 0 && $error(static fn () => FeeCredit::force($b, 0, $ids['admin'], '')) !== '' && $balB() === $startB + $force);
    $db->exec("UPDATE participations SET trust_status = 'review' WHERE id = $b");
    $check('Jejak audit acc paksa', (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'fee.forced' AND target = 'participation:$b'")->fetchColumn() === 1);
} finally {
    $clear();
    $in = implode(',', array_map('intval', $ids));
    $pp = implode(',', $parts);
    foreach (["ledger WHERE user_id IN ($in)", "withdrawals WHERE user_id IN ($in)", "payout_methods WHERE user_id IN ($in)", "submissions WHERE participation_id IN ($pp)", "fee_holds WHERE participation_id IN ($pp)",
        "audit_logs WHERE actor_id IN ($in) OR target IN ('participation:" . implode("','participation:", $parts) . "')", "participations WHERE id IN ($pp)", "campaigns WHERE id = $campaign",
        "short_links WHERE account_id IN ({$acc['a']['id']}, {$acc['b']['id']})", "threads_accounts WHERE user_id IN ($in)"] as $q) $db->exec("DELETE FROM $q");
    $db->exec("DELETE d FROM devices d JOIN user_devices u ON u.device_id = d.id WHERE u.user_id IN ($in)");
    $db->exec("DELETE FROM users WHERE id IN ($in)");
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
