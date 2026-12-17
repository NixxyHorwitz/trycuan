<?php
/** Maskot TryCuan: koin oranye yang memegang HP berisi grafik views. Variabel opsional: $mascotId (unik per halaman), $mascotClass. */
$m = 'm' . ($mascotId ?? 'a');
?>
<svg class="mascot <?= e($mascotClass ?? '') ?>" viewBox="0 0 220 210" role="img" aria-label="Maskot TryCuan">
  <defs>
    <radialGradient id="<?= $m ?>-body" cx="35%" cy="30%" r="75%"><stop offset="0" stop-color="#ffb37a"/><stop offset=".55" stop-color="#ff7a2e"/><stop offset="1" stop-color="#d9480f"/></radialGradient>
    <linearGradient id="<?= $m ?>-phone" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2b2b33"/><stop offset="1" stop-color="#141418"/></linearGradient>
    <linearGradient id="<?= $m ?>-bar" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffb37a"/><stop offset="1" stop-color="#ff6a1f"/></linearGradient>
  </defs>
  <ellipse cx="100" cy="196" rx="62" ry="9" fill="#000" opacity=".28"/>
  <path d="M100 18c3 9 12 14 22 12-6 8-6 18 0 25-10-2-19 3-22 12-3-9-12-14-22-12 6-7 6-17 0-25 10 2 19-3 22-12z" fill="#ffd166" opacity=".9" transform="translate(58 -6) scale(.42)"/>
  <circle cx="100" cy="112" r="74" fill="url(#<?= $m ?>-body)"/>
  <circle cx="100" cy="112" r="60" fill="none" stroke="#fff" stroke-opacity=".22" stroke-width="4" stroke-dasharray="3 9" stroke-linecap="round"/>
  <ellipse cx="72" cy="72" rx="22" ry="12" fill="#fff" opacity=".28" transform="rotate(-30 72 72)"/>
  <ellipse cx="78" cy="108" rx="11" ry="13" fill="#fff"/>
  <ellipse cx="120" cy="108" rx="11" ry="13" fill="#fff"/>
  <circle cx="81" cy="111" r="6" fill="#1b1512"/>
  <circle cx="123" cy="111" r="6" fill="#1b1512"/>
  <circle cx="83" cy="108" r="2" fill="#fff"/>
  <circle cx="125" cy="108" r="2" fill="#fff"/>
  <ellipse cx="64" cy="130" rx="9" ry="5" fill="#ff4f6d" opacity=".45"/>
  <ellipse cx="136" cy="130" rx="9" ry="5" fill="#ff4f6d" opacity=".45"/>
  <path d="M88 134c6 8 18 8 24 0" fill="none" stroke="#1b1512" stroke-width="4.5" stroke-linecap="round"/>
  <path d="M38 140c-14 4-20 16-14 26" fill="none" stroke="#d9480f" stroke-width="9" stroke-linecap="round"/>
  <g transform="rotate(10 178 128)">
    <rect x="150" y="78" width="54" height="94" rx="11" fill="url(#<?= $m ?>-phone)" stroke="#3a3a44" stroke-width="2"/>
    <rect x="156" y="86" width="42" height="72" rx="6" fill="#1f1f26"/>
    <rect x="161" y="134" width="7" height="18" rx="2" fill="url(#<?= $m ?>-bar)"/>
    <rect x="171" y="124" width="7" height="28" rx="2" fill="url(#<?= $m ?>-bar)"/>
    <rect x="181" y="112" width="7" height="40" rx="2" fill="url(#<?= $m ?>-bar)"/>
    <path d="M161 116l10-8 9 5 12-14" fill="none" stroke="#3ddc97" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
    <rect x="161" y="92" width="22" height="4" rx="2" fill="#5a5a66"/>
  </g>
  <path d="M168 150c-12 2-20 -2-26 -10" fill="none" stroke="#d9480f" stroke-width="9" stroke-linecap="round"/>
</svg>
