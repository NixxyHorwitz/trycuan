<?php
/**
 * Membuat semua ukuran ikon TryCuan dari satu konsep di icons.php.
 *   php resources/brand/build.php monogram
 * Hasil: public/favicon.ico, public/assets/favicon.svg, icon-48/192/512.png, icon-maskable.png, apple-touch-icon.png.
 * Butuh Microsoft Edge atau Chrome untuk menggambar SVG menjadi PNG.
 */
declare(strict_types=1);

$key = $argv[1] ?? 'monogram';
$icons = require __DIR__ . '/icons.php';
if (!isset($icons[$key])) exit('Konsep tidak dikenal. Pilih: ' . implode(', ', array_keys($icons)) . "\n");
$root = dirname(__DIR__, 2);
$assets = "$root/public/assets";
$tmp = sys_get_temp_dir() . '/trycuan-brand';
@mkdir($tmp, 0777, true);
$browser = null;
foreach (['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'] as $path) {
    if (is_file($path)) { $browser = $path; break; }
}
if (!$browser) exit("Edge atau Chrome tidak ditemukan.\n");

$svg = ($icons[$key]['svg'])('i');
// Versi penuh tanpa sudut membulat: iOS dan Android memotong sendiri bentuknya.
$full = str_replace('rx="116"', 'rx="0"', $svg);

$render = static function (string $svg, int $size, string $out) use ($browser, $tmp): void {
    $html = "$tmp/r.html";
    file_put_contents($html, '<!doctype html><html><head><style>*{margin:0}html,body{width:' . $size . 'px;height:' . $size . 'px;background:transparent;overflow:hidden}svg{display:block;width:' . $size . 'px;height:' . $size . 'px}</style></head><body>' . $svg . '</body></html>');
    $cmd = '"' . $browser . '" --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=1 --default-background-color=00000000'
        . ' --user-data-dir="' . $tmp . '/profil" --window-size=' . $size . ',' . $size . ' --screenshot="' . $out . '" "file:///' . str_replace('\\', '/', $html) . '"';
    exec($cmd . ' 2>&1', $output, $code);
    if (!is_file($out)) exit("Gagal menggambar $out\n");
};
$resize = static function (string $src, int $size, string $out): void {
    $in = imagecreatefrompng($src);
    $img = imagecreatetruecolor($size, $size);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagecopyresampled($img, $in, 0, 0, 0, 0, $size, $size, imagesx($in), imagesy($in));
    imagepng($img, $out, 9);
};

$render($svg, 1024, "$tmp/round.png");
$render($full, 1024, "$tmp/full.png");
file_put_contents("$assets/favicon.svg", $svg);
foreach ([48 => 'icon-48.png', 192 => 'icon-192.png', 512 => 'icon-512.png'] as $size => $name) $resize("$tmp/round.png", $size, "$assets/$name");
$resize("$tmp/full.png", 512, "$assets/icon-maskable.png");
$resize("$tmp/full.png", 180, "$assets/apple-touch-icon.png");

// favicon.ico berisi PNG 16, 32, dan 48 piksel.
$images = [];
foreach ([16, 32, 48] as $size) {
    $resize("$tmp/round.png", $size, "$tmp/f$size.png");
    $images[$size] = file_get_contents("$tmp/f$size.png");
}
$ico = pack('vvv', 0, 1, count($images));
$offset = 6 + 16 * count($images);
$body = '';
foreach ($images as $size => $png) {
    $ico .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($png), $offset + strlen($body));
    $body .= $png;
}
file_put_contents("$root/public/favicon.ico", $ico . $body);
echo "Ikon \"{$icons[$key]['name']}\" dipasang.\n";
