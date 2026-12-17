<?php
// Alamat panel admin dari ADMIN_PATH: php tests/admin_path_test.php
declare(strict_types=1);

use App\Core\AdminPath;
use App\Core\Env;

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';

$failed = 0;
$check = static function (string $label, bool $ok) use (&$failed): void {
    echo ($ok ? 'LULUS ' : 'GAGAL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
};
$values = new ReflectionProperty(Env::class, 'values');
$original = $values->getValue();
$use = static function (?string $path) use ($values, $original): void {
    $next = $original;
    if ($path === null) unset($next['ADMIN_PATH']);
    else $next['ADMIN_PATH'] = $path;
    $values->setValue(null, $next);
};

try {
    $use(null);
    $check('Bawaan /admin', AdminPath::base() === '/admin' && !AdminPath::custom() && AdminPath::outward('href="/admin/fee"') === 'href="/admin/fee"');
    foreach (['ab', 'Bad Path', '../x', 'campaign', 'saldo', '-abc', str_repeat('a', 41)] as $bad) {
        $use($bad);
        $check("Nilai tidak sah jatuh ke /admin: $bad", AdminPath::base() === '/admin');
    }
    $use('/Setan/');
    $check('Huruf besar dan garis miring dirapikan', AdminPath::base() === '/setan' && AdminPath::custom());
    $html = '<a href="/admin">x</a><a href="/admin/fee?status=1">y</a><form action="/admin/utas/5"><a href="/campaign/admin">z</a><a href="/administrasi">w</a><a href="https://x.test/admin">u</a>';
    $out = AdminPath::outward($html);
    $check('Tautan panel diterjemahkan', str_contains($out, 'href="/setan"') && str_contains($out, 'href="/setan/fee?status=1"') && str_contains($out, 'action="/setan/utas/5"'));
    $check('Jalur lain tidak tersentuh', str_contains($out, '/campaign/admin') && str_contains($out, '/administrasi') && str_contains($out, 'https://x.test/admin'));
    $check('JSON dengan garis miring di-escape', AdminPath::outward('{"url":"\/admin\/user\/3"}') === '{"url":"\/setan\/user\/3"}');
    $check('Header Location', AdminPath::outward('/admin/masuk') === '/setan/masuk');

    $_SERVER['REQUEST_URI'] = '/setan/fee?status=1';
    AdminPath::inbound();
    ob_end_clean();
    $check('Alamat publik masuk sebagai /admin', $_SERVER['REQUEST_URI'] === '/admin/fee?status=1');
    $_SERVER['REQUEST_URI'] = '/admin/fee';
    AdminPath::inbound();
    $check('Alamat /admin asli disembunyikan', $_SERVER['REQUEST_URI'] === '/halaman-tidak-ada');
    $_SERVER['REQUEST_URI'] = '/setanx';
    AdminPath::inbound();
    $check('Awalan mirip tidak dianggap panel', $_SERVER['REQUEST_URI'] === '/setanx');
} finally {
    $values->setValue(null, $original);
}
echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
