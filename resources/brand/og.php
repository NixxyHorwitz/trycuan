<?php
/**
 * Gambar berbagi (Open Graph) 1200 x 630 untuk halaman publik.
 *   php resources/brand/og.php monogram
 * Hasil: public/assets/og.png (bawaan) dan public/assets/og-<halaman>.png.
 */
declare(strict_types=1);

$_SERVER['HTTP_HOST'] = 'x';
require dirname(__DIR__, 2) . '/app/bootstrap.php';
$key = $argv[1] ?? 'monogram';
$icons = require __DIR__ . '/icons.php';
$root = ROOT;
$assets = "$root/public/assets";
$tmp = sys_get_temp_dir() . '/trycuan-brand';
@mkdir($tmp, 0777, true);
$browser = is_file('C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe') ? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' : 'C:/Program Files/Google/Chrome/Application/chrome.exe';
$font = 'file:///' . str_replace('\\', '/', $root) . '/public/assets/build/font-poppins-latin-';
$logo = ($icons[$key]['svg'])('o');
$mascot = static function (): string {
    ob_start();
    $mascotId = 'og';
    require ROOT . '/app/Views/partials/mascot.php';
    return (string) ob_get_clean();
};
$check = '<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
$site = setting('site_name');

$pages = [
    'og' => ['#ff5a1f', 'Posting utas,', 'dapat fee dari views', 'Ikut campaign Threads, tarik saldo ke e-wallet.', '<div class="art">' . $mascot() . '<div class="card c1"><small>Views utas</small><b>12.400</b><div class="bars"><i style="height:35%"></i><i style="height:50%"></i><i style="height:44%"></i><i style="height:70%"></i><i style="height:95%"></i></div></div></div>'],
    'og-tutorial' => ['#7c4dff', 'Tutorial bergambar', 'daftar sampai cair', 'Langkah demi langkah, selesai kurang dari 5 menit.', '<div class="art steps"><div class="s done"><span>' . $check . '</span>Verifikasi akun</div><div class="s done"><span>' . $check . '</span>Pasang link bio</div><div class="s now"><span>3</span>Kirim utas</div><div class="s"><span>4</span>Tarik saldo</div></div>'],
    'og-panduan' => ['#0ea5e9', 'Panduan lengkap', 'cara kerja ' . $site, 'Aturan campaign, cara fee dihitung, dan pencairan.', '<div class="art doc"><div class="page"><i class="h"></i><i></i><i></i><i class="s"></i><i class="h"></i><i></i><i class="s"></i></div></div>'],
    'og-program' => ['#16a34a', 'Campaign Threads', 'yang sedang buka', 'Lihat tarif, batas per akun, dan periode tiap campaign.', '<div class="art camps"><div class="k"><b>Campaign aplikasi</b><small>Berjalan</small></div><div class="k"><b>Campaign kuliner</b><small>Berjalan</small></div><div class="k dim"><b>Campaign fashion</b><small>Segera mulai</small></div></div>'],
    'og-daftar' => ['#ff5a1f', 'Daftar gratis,', 'mulai dapat fee', 'Hubungkan akun Threads dan ikut campaign pertamamu.', '<div class="art">' . $mascot() . '<div class="card c2"><span class="ok">' . $check . '</span><div><b>Akun dibuat</b><small>Gratis, tanpa biaya</small></div></div></div>'],
];

$css = "@font-face{font-family:P;font-weight:500;src:url({$font}500-normal.woff2)}@font-face{font-family:P;font-weight:700;src:url({$font}700-normal.woff2)}"
    . '*{box-sizing:border-box;margin:0}html,body{width:1200px;height:630px;overflow:hidden}body{position:relative;font-family:P,sans-serif;color:#f4f4f6;background:#0c0c10}'
    . '.glow{position:absolute;inset:0;background:radial-gradient(45% 80% at 85% 70%,color-mix(in srgb,var(--g) 55%,transparent),transparent 70%),radial-gradient(35% 55% at 100% 0,color-mix(in srgb,var(--g) 30%,transparent),transparent 70%)}'
    . '.dots{position:absolute;inset:0;background-image:radial-gradient(rgb(255 255 255/.07) 1.4px,transparent 1.4px);background-size:26px 26px;mask-image:linear-gradient(90deg,#000,transparent 60%)}'
    . '.brand{position:absolute;left:72px;top:64px;display:flex;align-items:center;gap:16px;font-size:32px;font-weight:700}.brand svg{width:64px;height:64px}'
    . 'main{position:absolute;left:72px;top:190px;width:640px}h1{font-size:60px;line-height:1.04;letter-spacing:-.035em;font-weight:700}h1 span{color:var(--g)}p{margin-top:22px;font-size:25px;line-height:1.4;color:rgb(244 244 246/.72)}'
    . '.url{position:absolute;left:72px;bottom:56px;font-size:20px;color:rgb(244 244 246/.5);font-weight:500}'
    . '.art{position:absolute;right:56px;top:0;bottom:0;width:440px}.art .mascot{position:absolute;width:320px;right:60px;top:170px;filter:drop-shadow(0 30px 40px rgb(0 0 0/.5))}'
    . '.card{position:absolute;border-radius:22px;background:linear-gradient(160deg,rgb(40 40 48/.94),rgb(20 20 26/.94));border:1px solid rgb(255 255 255/.1);box-shadow:0 30px 60px -30px rgb(0 0 0/.9);padding:22px 26px}'
    . '.card small{display:block;color:rgb(244 244 246/.6);font-size:17px}.card b{display:block;font-size:24px;font-weight:700}.c1{right:0;top:90px;width:230px}.c1 b{font-size:42px}'
    . '.bars{display:flex;align-items:flex-end;gap:8px;height:60px;margin-top:12px}.bars i{flex:1;border-radius:6px;background:var(--g)}'
    . '.c2{left:0;bottom:90px;display:flex;align-items:center;gap:14px}.ok{display:grid;place-items:center;width:44px;height:44px;border-radius:50%;background:#22c55e}.ok svg{width:24px;height:24px}'
    . '.steps{display:flex;flex-direction:column;justify-content:center;gap:16px}.s{display:flex;align-items:center;gap:16px;padding:20px 24px;border-radius:20px;background:rgb(32 32 40/.92);border:1px solid rgb(255 255 255/.08);font-size:24px;font-weight:700}'
    . '.s span{display:grid;place-items:center;width:44px;height:44px;border-radius:50%;background:rgb(255 255 255/.1);font-size:20px}.s span svg{width:24px;height:24px}.s.done span{background:#22c55e}.s.done{color:rgb(244 244 246/.65)}.s.now{border-color:var(--g);background:color-mix(in srgb,var(--g) 28%,#18181f)}.s.now span{background:var(--g)}'
    . '.doc .page{position:absolute;right:40px;top:110px;width:330px;height:410px;border-radius:26px;background:#f7f7fa;transform:rotate(5deg);box-shadow:0 40px 70px -30px rgb(0 0 0/.9);padding:44px 38px;display:grid;align-content:start;gap:18px}'
    . '.doc i{display:block;height:14px;border-radius:7px;background:#d6d6de}.doc i.h{height:22px;width:70%;background:var(--g)}.doc i.s{width:60%}'
    . '.camps{display:flex;flex-direction:column;justify-content:center;gap:18px}.k{padding:24px 28px;border-radius:22px;background:rgb(32 32 40/.92);border:1px solid rgb(255 255 255/.1)}.k b{display:block;font-size:26px}.k small{display:inline-block;margin-top:8px;padding:4px 12px;border-radius:999px;background:color-mix(in srgb,var(--g) 30%,transparent);color:#bbf7d0;font-size:16px}.k.dim{opacity:.55}';

// Alamat yang tertulis di gambar adalah situs online, bukan alamat lokal pengembangan. Bisa diganti lewat argumen kedua.
$host = $argv[2] ?? (parse_url(App\Services\Seo::base(), PHP_URL_HOST) ?: '');
if ($host === '' || preg_match('/(\.test|localhost|\d+\.\d+\.\d+\.\d+)$/', $host)) $host = 'trycuan.online';
foreach ($pages as $file => [$color, $h1, $h2, $lead, $art]) {
    $html = "$tmp/$file.html";
    file_put_contents($html, '<!doctype html><html><head><meta charset="utf-8"><style>' . $css . ':root{--g:' . $color . '}</style></head><body><div class="glow"></div><div class="dots"></div>'
        . '<div class="brand">' . $logo . e($site) . '</div><main><h1>' . e($h1) . '<br><span>' . e($h2) . '</span></h1><p>' . str_replace('e-wallet', 'e&#8209;wallet', e($lead)) . '</p></main><div class="url">' . e($host) . '</div>' . $art . '</body></html>');
    $out = "$assets/$file.png";
    exec('"' . $browser . '" --headless=new --disable-gpu --hide-scrollbars --force-device-scale-factor=1 --allow-file-access-from-files --user-data-dir="' . $tmp . '/profil" --window-size=1200,630 --screenshot="' . $out . '" "file:///' . str_replace('\\', '/', $html) . '" 2>&1');
    echo is_file($out) ? "$file.png\n" : "Gagal $file\n";
}
