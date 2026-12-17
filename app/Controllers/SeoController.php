<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Campaign;
use App\Models\Setting;
use App\Services\Seo;

final class SeoController
{
    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        if (!Setting::int('seo_index')) {
            echo "User-agent: *\nDisallow: /\n";
            return;
        }
        echo "User-agent: *\nAllow: /\n";
        foreach (['/admin', '/dashboard', '/campaign', '/utas', '/saldo', '/profil', '/akun-threads', '/penarikan', '/insight', '/materi', '/chat', '/masuk/google', '/reset-password', '/lupa-password'] as $path) echo "Disallow: $path\n";
        echo "\nSitemap: " . Seo::base() . "/sitemap.xml\n";
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        // Tanggal ubah diambil dari berkas tampilan halaman itu, jadi berubah hanya bila isinya berubah.
        $view = static fn (string $file): string => date('Y-m-d', (int) @filemtime(ROOT . "/app/Views/$file.php") ?: time());
        $tutorial = array_map(static fn (string $f): string => '/assets/tutorial/' . basename($f), glob(ROOT . '/public/assets/tutorial/*.webp') ?: []);
        $urls = [
            ['/', '1.0', $view('home'), ['/assets/og.png']],
            ['/tutorial', '0.9', $view('tutorial'), $tutorial],
            ['/panduan', '0.8', $view('guide'), []],
            ['/daftar', '0.7', $view('auth/register'), []],
            ['/masuk', '0.3', $view('auth/login'), []],
            ['/privasi', '0.2', $view('privacy'), []],
        ];
        if (Setting::int('public_campaigns')) {
            $urls[] = ['/program', '0.9', date('Y-m-d'), []];
            foreach (Campaign::visible(null) as $c) $urls[] = ["/program/{$c['id']}", '0.7', date('Y-m-d', strtotime($c['created_at'])), []];
        }
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        if (Setting::int('seo_index')) {
            foreach ($urls as [$path, $priority, $modified, $images]) {
                echo '  <url><loc>' . e(Seo::base() . $path) . "</loc><lastmod>$modified</lastmod><priority>$priority</priority>";
                foreach ($images as $image) echo '<image:image><image:loc>' . e(Seo::base() . $image) . '</image:loc></image:image>';
                echo "</url>\n";
            }
        }
        echo "</urlset>\n";
    }

    public function manifest(): void
    {
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo json_encode([
            'id' => '/', 'name' => Setting::str('site_name'), 'short_name' => Setting::str('site_name'), 'description' => Setting::str('seo_description'), 'lang' => 'id', 'dir' => 'ltr',
            'start_url' => '/dashboard', 'scope' => '/', 'display' => 'standalone', 'orientation' => 'portrait',
            'background_color' => '#0F0F12', 'theme_color' => '#E8501A', 'categories' => ['business', 'finance', 'social'],
            'icons' => [
                ['src' => '/assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/assets/icon-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => 'Campaign', 'url' => '/campaign', 'icons' => [['src' => '/assets/icon-192.png', 'sizes' => '192x192']]],
                ['name' => 'Saldo', 'url' => '/saldo', 'icons' => [['src' => '/assets/icon-192.png', 'sizes' => '192x192']]],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
