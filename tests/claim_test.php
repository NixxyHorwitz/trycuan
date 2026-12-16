<?php
// Tes klaim fee: php tests/claim_test.php [base_url]
// Alur: fee terhitung -> freelancer klaim -> menunggu acc admin -> masuk saldo.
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
            'approve' => EarlyClaim::approve((int) $argv[3], (int) $argv[4]),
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
    // Dasar: fee terhitung bisa diklaim, tapi belum masuk saldo
    $views(5000);
    $check('Fee terhitung 50.000', (int) $part()['fee_total'] === 50000);
    $check('Bisa klaim 50.000', $can()['amount'] === 50000 && $can()['reason'] === null);
    $check('Antrean admin kosong sebelum klaim', !in_array($p, array_map('intval', array_column(EarlyClaim::queue(), 'participation_id')), true));
    $db->exec("UPDATE campaigns SET early_claim = 0 WHERE id = $campaign");
    $check('Klaim berlaku untuk semua campaign', $can()['amount'] === 50000);
    $db->exec("UPDATE campaigns SET early_claim = 1 WHERE id = $campaign");

    // Lewat web
    $wa = new Client($base);
    $wa->post('/masuk', ['email' => "claim-a-$run@example.test", 'password' => $password], '/masuk');
    $page = $wa->get('/saldo');
    $check('Lembar klaim tampil di saldo', $page->status === 200 && str_contains($page->body, 'Klaim fee') && str_contains($page->body, 'Rp50.000') && str_contains($page->body, 'Acc admin'));
    foreach ([['amount' => '-1'], ['amount' => '50000.5'], ['amount' => '1e9'], ['amount' => ''], ['participation' => 'x'], ['participation' => "$p OR 1=1"]] as $i => $bad) {
        $r = $wa->post('/saldo/klaim', $bad + ['participation' => (string) $p, 'amount' => '50000'], '/saldo');
        $check("Masukan rusak #$i ditolak", $r->status === 422 && EarlyClaim::pending($p) === null);
    }
    $check('Klaim semua dengan total berbeda ditolak', $wa->post('/saldo/klaim-semua', ['total' => '999999'], '/saldo')->status === 422 && str_contains($wa->body, 'berubah') && EarlyClaim::pending($p) === null);
    $check('Nominal diubah ditolak', $wa->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '60000'], '/saldo')->status === 422 && EarlyClaim::pending($p) === null);
    $views(3000, 'b');
    $check('Klaim partisipasi orang lain ditolak', $wa->post('/saldo/klaim', ['participation' => (string) $parts['b'], 'amount' => (string) $can($parts['b'])['amount']], '/saldo')->status === 422 && EarlyClaim::pending($parts['b']) === null);
    $raw = new Client($base);
    $check('Tanpa login dialihkan', $raw->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '50000'])->status !== 200 && EarlyClaim::pending($p) === null);
    $check('Klaim sah: menunggu acc, saldo belum bertambah', $wa->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '50000'], '/saldo')->status === 303 && $bal() === 0
        && (int) EarlyClaim::pending($p)['amount'] === 50000 && preg_match('/^KL[2-9A-HJKMNP-Z]{12}$/', EarlyClaim::pending($p)['trx_id']) === 1);
    $check('Klaim kedua ditolak selama menunggu', $wa->post('/saldo/klaim', ['participation' => (string) $p, 'amount' => '50000'], '/saldo')->status === 422 && $can()['pending'] === 50000);
    $check('Riwayat klaim tampil menunggu acc', str_contains($wa->get('/riwayat?tab=klaim')->body, EarlyClaim::pending($p)['trx_id']) && str_contains($wa->body, 'Menunggu acc'));

    // Admin
    $wc = new Client($base);
    $wc->post('/admin/masuk', ['email' => "claim-admin-$run@example.test", 'password' => $password], '/admin/masuk');
    $claim = (int) EarlyClaim::pending($p)['id'];
    $check('Klaim muncul di antrean Pencairan fee', $wc->get('/admin/fee')->status === 200 && str_contains($wc->body, "@claim.a.$run") && str_contains($wc->body, 'Setujui Rp50.000'));
    $check('Freelancer tidak bisa menyetujui', $wa->post("/admin/fee/$claim", ['keputusan' => 'setujui'], '/saldo')->status !== 303 && $bal() === 0);
    $out = $parallel(array_fill(0, 6, ['approve', $claim, $ids['admin']]));
    $check('Setujui serentak hanya masuk sekali', ($out['ok'] ?? 0) === 1 && $bal() === 50000 && (int) $part()['fee_credited'] === 50000 && (int) $part()['fee_secured'] === 50000);
    $check('Mutasi tercatat sebagai klaim', (int) $db->query("SELECT COUNT(*) FROM ledger WHERE user_id = $a AND type = 'claim'")->fetchColumn() === 1);
    $check('Disetujui dua kali ditolak', $wc->post("/admin/fee/$claim", ['keputusan' => 'setujui'], '/admin/fee')->status === 422 && $bal() === 50000);

    // Views naik: klaim hanya selisih
    $views(9000);
    $check('Views naik: klaim lagi hanya selisih', $can()['amount'] === 40000);
    $views(9500);
    $check('Belum genap seribu views: nominal tetap', $can()['amount'] === 40000);
    $out = $parallel(array_fill(0, 8, ['claim', $a, $p, 40000]));
    $check('Klaim serentak hanya tercatat sekali', ($out['ok'] ?? 0) === 1 && (int) $db->query("SELECT COUNT(*) FROM fee_claims WHERE participation_id = $p AND status = 'pending'")->fetchColumn() === 1);

    // Ditolak admin: fee tetap ada dan bisa diklaim lagi
    $claim = (int) EarlyClaim::pending($p)['id'];
    $check('Tolak tanpa alasan ditolak', $wc->post("/admin/fee/$claim", ['keputusan' => 'tolak', 'alasan' => ''], '/admin/fee')->status === 422 && EarlyClaim::pending($p) !== null);
    $check('Klaim ditolak dengan alasan', $wc->post("/admin/fee/$claim", ['keputusan' => 'tolak', 'alasan' => 'Klik mencurigakan'], '/admin/fee')->status === 303 && $bal() === 50000 && EarlyClaim::pending($p) === null);
    $check('Freelancer melihat alasan penolakan', str_contains($wa->get('/riwayat?tab=klaim')->body, 'Klik mencurigakan'));
    $check('Setelah ditolak bisa klaim lagi', $can()['amount'] === 40000);

    // Views turun setelah klaim: yang masuk menyesuaikan
    EarlyClaim::claim($a, $p, 40000);
    $views(7000);
    $claim = (int) EarlyClaim::pending($p)['id'];
    $check('Views turun: yang disetujui hanya fee yang masih ada', EarlyClaim::approve($claim, $ids['admin']) === 20000 && $bal() === 70000);
    $check('Kredit tidak melebihi fee terhitung', (int) $part()['fee_credited'] <= (int) $part()['fee_total']);
    $check('Ledger sama dengan kredit', (int) $db->query("SELECT SUM(amount) FROM ledger WHERE participation_id = $p")->fetchColumn() === (int) $part()['fee_credited']);

    // Utas hilang setelah disetujui: fee yang sudah di-acc tidak ditarik kembali
    $db->exec("UPDATE submissions SET missing_at = NOW() WHERE id = {$subs['a']}");
    Fee::recalculate($p);
    $check('Yang sudah di-acc tidak ditarik kembali', $bal() === 70000);
    $views(10000);

    // Tolak sekaligus batalkan akun
    $amount = $can()['amount'];
    EarlyClaim::claim($a, $p, $amount);
    $claim = (int) EarlyClaim::pending($p)['id'];
    EarlyClaim::reject($claim, $ids['admin'], 'curang', true);
    $check('Akun ditolak: klaim tertutup', $part()['trust_status'] === 'rejected' && $can()['amount'] === 0 && $bal() === 70000);
    FeeCredit::setTrust($p, 'review', $ids['admin'], 'salah');

    // Kredit otomatis hanya setelah klaim
    test_settings(['auto_credit' => '1']);
    $views(12000);
    $check('Kredit otomatis tidak jalan tanpa klaim', !App\Services\AutoCredit::run($p) && $bal() === 70000);

    $check('Jejak audit klaim', (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'fee.claim_requested' AND target = 'participation:$p'")->fetchColumn() >= 3
        && (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'fee.claim_approved' AND target = 'participation:$p'")->fetchColumn() >= 2);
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
