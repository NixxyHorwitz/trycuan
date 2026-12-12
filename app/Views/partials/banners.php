<?php
/** Variabel: $place ('dashboard' atau 'home') */
$slides = array_map(static fn (array $b): array => $b + ['href' => $b['link_url'] ? '/banner/' . (int) $b['id'] : null], App\Models\Banner::active($place));
$label = 'Banner';
require ROOT . '/app/Views/partials/slider.php';
