<?php
// Aset ikon, gambar berbagi, sitemap, manifest, dan noindex: php tests/seo_test.php [base_url]
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/Client.php';

$base = local_base($argv[1] ?? 'http://trycuan.test');
$failed = 0;
$check = static function (string $label, bool $ok) use (&$failed): void {
    echo ($ok ? 'LULUS ' : 'GAGAL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
};
$c = new Client($base);
$size = static fn (string $file): array => (getimagesize(ROOT . "/public/$file") ?: [0, 0]);

// Berkas ikon dan gambar berbagi
foreach (['assets/icon-48.png' => 48, 'assets/icon-192.png' => 192, 'assets/icon-512.png' => 512, 'assets/icon-maskable.png' => 512, 'assets/apple-touch-icon.png' => 180] as $file => $px) {
    [$w, $h] = $size($file);
    $check("Ikon $file $px px", $w === $px && $h === $px);
}
foreach (['og', 'og-tutorial', 'og-panduan', 'og-program', 'og-daftar'] as $og) {
    [$w, $h] = $size("assets/$og.png");
    $check("Gambar berbagi $og 1200x630", $w === 1200 && $h === 630);
}
$ico = (string) file_get_contents(ROOT . '/public/favicon.ico');
$check('favicon.ico berisi 3 ukuran', strlen($ico) > 6 && unpack('v3', substr($ico, 0, 6))[3] === 3);
$check('favicon.ico tersaji', $c->get('/favicon.ico')->status === 200 && str_contains($c->headers, 'image/x-icon'));

// Head halaman publik
$home = $c->get('/')->body;
$check('Tag ikon lengkap', str_contains($home, 'rel="icon" href="/favicon.ico"') && str_contains($home, 'favicon.svg') && str_contains($home, 'icon-48.png') && str_contains($home, 'apple-touch-icon.png'));
$check('Logo header memakai ikon merek', (bool) preg_match('~<img class="mark" src="[^"]*favicon\.svg~', $home) || str_contains($home, '/media/'));
$check('Beranda memakai og.png dengan ukuran', str_contains($home, '/assets/og.png"') && str_contains($home, 'og:image:width" content="1200"'));
$check('Banner pertama berprioritas tinggi', !str_contains($home, 'class="slider') || str_contains($home, 'fetchpriority="high"'));
foreach (['/tutorial' => 'og-tutorial', '/panduan' => 'og-panduan', '/daftar' => 'og-daftar'] as $path => $og) {
    $check("Gambar berbagi $path", str_contains($c->get($path)->body, "/assets/$og.png"));
}
$check('Hreflang x-default', str_contains($home, 'hreflang="x-default"'));
foreach (['/', '/tutorial', '/panduan', '/daftar', '/masuk', '/privasi'] as $path) {
    $body = $c->get($path)->body;
    preg_match('~<title>([^<]*)</title>~', $body, $t);
    preg_match('~<meta name="description" content="([^"]*)"~', $body, $d);
    $title = html_entity_decode($t[1] ?? '');
    $desc = html_entity_decode($d[1] ?? '');
    $check("Judul dan deskripsi $path", mb_strlen($title) >= 10 && mb_strlen($title) <= 65 && mb_strlen($desc) >= 100 && mb_strlen($desc) <= 165 && substr_count($body, '<h1') === 1);
}

// Sitemap, manifest, robots
$map = $c->get('/sitemap.xml')->body;
$xml = @simplexml_load_string($map);
$check('Sitemap XML sah dengan lastmod', $xml !== false && str_contains($map, '<lastmod>') && str_contains($map, 'sitemap-image/1.1'));
$check('Sitemap memuat gambar tutorial', str_contains($map, '/assets/tutorial/'));
$manifest = json_decode($c->get('/site.webmanifest')->body, true);
$check('Manifest punya ikon maskable', in_array('maskable', array_column($manifest['icons'] ?? [], 'purpose'), true) && ($manifest['id'] ?? '') === '/');
$check('Robots menunjuk sitemap', str_contains($c->get('/robots.txt')->body, 'Sitemap:'));

// Noindex
$check('Halaman 404 noindex lewat header', $c->get('/tidak-ada-halaman-ini')->status === 404 && str_contains($c->headers, 'X-Robots-Tag: noindex'));
$check('Halaman masuk admin noindex', str_contains($c->get('/admin/masuk')->headers, 'X-Robots-Tag: noindex') && str_contains($c->body, 'noindex'));
$check('Halaman publik tidak noindex', !str_contains($c->get('/tutorial')->headers, 'X-Robots-Tag'));

echo $failed ? "\n$failed tes gagal.\n" : "\nSemua tes lulus.\n";
exit($failed ? 1 : 0);
