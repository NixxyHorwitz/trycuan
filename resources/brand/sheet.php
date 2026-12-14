<?php
// Lembar referensi ikon: php resources/brand/sheet.php > berkas.html, lalu difoto browser tanpa jendela.
$icons = require __DIR__ . '/icons.php';
$font = 'file:///' . str_replace('\\', '/', dirname(__DIR__, 2)) . '/public/assets/build/font-poppins-latin-';
$cards = '';
$n = 0;
foreach ($icons as $key => $i) {
    $n++;
    $cards .= '<section><b class="no">' . $n . '</b><div class="big">' . ($i['svg'])("a$key") . '</div>'
        . '<div class="sizes"><span class="dark">' . ($i['svg'])("d$key") . '</span><span class="fav32">' . ($i['svg'])("e$key") . '</span><span class="fav16">' . ($i['svg'])("h$key") . '</span>'
        . '<span class="tab"><i>' . ($i['svg'])("t$key") . '</i>TryCuan</span></div>'
        . '<h2>' . $i['name'] . '</h2><p>' . $i['about'] . '</p></section>';
}
echo '<!doctype html><html><head><meta charset="utf-8"><style>'
    . "@font-face{font-family:P;font-weight:500;src:url({$font}500-normal.woff2)}@font-face{font-family:P;font-weight:700;src:url({$font}700-normal.woff2)}"
    . '*{box-sizing:border-box;margin:0}body{width:1800px;height:700px;padding:56px 60px;font-family:P,sans-serif;background:#f4f4f6;color:#16161a}'
    . 'header{display:flex;align-items:baseline;gap:18px;margin-bottom:36px}header h1{font-size:40px;letter-spacing:-.02em}header p{font-size:20px;color:#6b6b76}'
    . 'main{display:grid;grid-template-columns:repeat(5,1fr);gap:22px}section{position:relative;background:#fff;border:1px solid #e4e4ea;border-radius:26px;padding:26px 22px}'
    . '.no{position:absolute;top:16px;left:18px;font-size:18px;color:#9a9aa6}.big svg{display:block;width:200px;height:200px;margin:8px auto 22px;filter:drop-shadow(0 18px 24px rgb(217 64 15/.28))}'
    . '.sizes{display:flex;align-items:center;justify-content:center;gap:14px;margin-bottom:18px}.dark{display:grid;place-items:center;width:84px;height:84px;border-radius:20px;background:#111114}.dark svg{width:58px;height:58px}'
    . '.fav32 svg{width:32px;height:32px;display:block}.fav16 svg{width:16px;height:16px;display:block}.tab{display:flex;align-items:center;gap:6px;padding:6px 10px;border-radius:9px;background:#e9e9ee;font-size:12px}.tab i svg{width:16px;height:16px;display:block}'
    . 'h2{font-size:22px;text-align:center}p{margin-top:6px;font-size:15px;line-height:1.45;color:#5f5f6a;text-align:center}'
    . '</style></head><body><header><h1>Referensi ikon TryCuan</h1><p>Ukuran besar, di atas latar gelap, favicon 32 px dan 16 px, serta tampilan di tab browser.</p></header><main>'
    . $cards . '</main></body></html>';
