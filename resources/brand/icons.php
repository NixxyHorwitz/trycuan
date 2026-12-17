<?php
/**
 * Konsep ikon TryCuan dalam SVG 512 x 512. Dipakai untuk lembar referensi dan untuk membuat semua ukuran ikon.
 * Jalankan: php resources/brand/build.php <konsep>
 */
$grad = static fn (string $id): string => '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF8A3D"/><stop offset="1" stop-color="#D9400F"/></linearGradient></defs>';
$tile = static fn (string $id): string => '<rect width="512" height="512" rx="116" fill="url(#' . $id . ')"/><rect width="512" height="512" rx="116" fill="url(#' . $id . 's)" opacity=".5"/>'
    . '<defs><radialGradient id="' . $id . 's" cx=".3" cy=".2" r=".8"><stop offset="0" stop-color="#fff" stop-opacity=".45"/><stop offset=".6" stop-color="#fff" stop-opacity="0"/></radialGradient></defs>';

return [
    'koin' => [
        'name' => 'Koin grafik',
        'about' => 'Koin berisi batang grafik naik: fee bertambah dari views.',
        'svg' => fn (string $id = 'k'): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">' . $grad($id) . $tile($id)
            . '<circle cx="256" cy="256" r="148" fill="none" stroke="#fff" stroke-width="34"/>'
            . '<rect x="180" y="270" width="38" height="70" rx="13" fill="#fff"/><rect x="237" y="226" width="38" height="114" rx="13" fill="#fff"/><rect x="294" y="178" width="38" height="162" rx="13" fill="#fff"/></svg>',
    ],
    'monogram' => [
        'name' => 'Monogram T',
        'about' => 'Huruf T yang palang atasnya naik jadi panah: Try + Cuan.',
        'svg' => fn (string $id = 'm'): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">' . $grad($id) . $tile($id)
            . '<g fill="none" stroke="#fff" stroke-width="56" stroke-linecap="round" stroke-linejoin="round"><path d="M132 214H276L376 132"/><path d="M216 214V384"/><path d="M300 132H376V208"/></g></svg>',
    ],
    'maskot' => [
        'name' => 'Maskot koin',
        'about' => 'Wajah maskot koin yang sudah ada di halaman masuk: ramah dan mudah diingat.',
        'svg' => fn (string $id = 'f'): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><defs><radialGradient id="' . $id . '" cx=".35" cy=".3" r=".8"><stop offset="0" stop-color="#FFB37A"/><stop offset=".55" stop-color="#FF7A2E"/><stop offset="1" stop-color="#D9480F"/></radialGradient></defs>'
            . '<rect width="512" height="512" rx="116" fill="#17171C"/><circle cx="256" cy="262" r="186" fill="url(#' . $id . ')"/>'
            . '<circle cx="256" cy="262" r="150" fill="none" stroke="#fff" stroke-opacity=".25" stroke-width="10" stroke-dasharray="6 22" stroke-linecap="round"/>'
            . '<ellipse cx="196" cy="246" rx="30" ry="36" fill="#fff"/><ellipse cx="316" cy="246" rx="30" ry="36" fill="#fff"/><circle cx="204" cy="254" r="17" fill="#1B1512"/><circle cx="324" cy="254" r="17" fill="#1B1512"/>'
            . '<path d="M214 318c22 26 62 26 84 0" fill="none" stroke="#1B1512" stroke-width="16" stroke-linecap="round"/><ellipse cx="160" cy="306" rx="22" ry="13" fill="#FF4F6D" opacity=".45"/><ellipse cx="352" cy="306" rx="22" ry="13" fill="#FF4F6D" opacity=".45"/></svg>',
    ],
    'benang' => [
        'name' => 'Utas jadi cuan',
        'about' => 'Garis utas yang berputar lalu naik jadi panah: dari posting ke penghasilan.',
        'svg' => fn (string $id = 'b'): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">' . $grad($id) . $tile($id)
            . '<g fill="none" stroke="#fff" stroke-width="42" stroke-linecap="round" stroke-linejoin="round"><path d="M110 372C160 372 196 344 196 300C196 262 170 244 146 252C118 262 122 312 176 330C232 348 300 300 380 150"/><path d="M302 150H380V228"/></g></svg>',
    ],
    'bubble' => [
        'name' => 'Gelembung utas',
        'about' => 'Gelembung percakapan dengan panah naik: posting yang menghasilkan.',
        'svg' => fn (string $id = 'g'): string => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">' . $grad($id) . $tile($id)
            . '<path d="M140 128H372A44 44 0 0 1 416 172V318A44 44 0 0 1 372 362H238L168 414V362H140A44 44 0 0 1 96 318V172A44 44 0 0 1 140 128Z" fill="#fff"/>'
            . '<g fill="none" stroke="#E8501A" stroke-width="34" stroke-linecap="round" stroke-linejoin="round"><path d="M168 300L232 236L272 272L344 198"/><path d="M296 198H344V246"/></g></svg>',
    ],
];
