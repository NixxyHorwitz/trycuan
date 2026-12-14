<?php
/** Variabel: $provider (kode tujuan), opsional $size ('sm'). Logo unggahan admin atau bawaan; tanpa logo: lencana warna. */
use App\Models\PayoutProvider;
$wallet = PayoutProvider::find($provider) ?? ['code' => $provider, 'name' => $provider, 'color' => '#3a3a43', 'logo' => null];
$src = PayoutProvider::logo($wallet);
?>
<span class="wallet-logo<?= $src ? ' img' : '' ?><?= !empty($size) ? ' ' . e($size) : '' ?>" aria-hidden="true"><?php if ($src): ?><img src="<?= e($src) ?>" alt="" loading="lazy"><?php else: ?><svg viewBox="0 0 10 10" preserveAspectRatio="none"><rect width="10" height="10" fill="<?= e($wallet['color']) ?>"/></svg><b><?= e($wallet['name']) ?></b><?php endif ?></span>
