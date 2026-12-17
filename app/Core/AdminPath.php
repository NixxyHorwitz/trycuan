<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Alamat panel admin bisa diganti lewat ADMIN_PATH di .env, misalnya ADMIN_PATH=setan menjadikan /setan.
 * Di dalam aplikasi panel tetap beralamat /admin: alamat publik diterjemahkan saat request masuk,
 * dan semua tautan /admin di respons diterjemahkan balik saat keluar. Alamat /admin asli lalu 404.
 */
final class AdminPath
{
    /** Awalan alamat halaman freelancer dan publik yang tidak boleh dipakai. */
    private const RESERVED = ['assets', 'media', 'build', 'api', 'campaign', 'program', 'utas', 'views', 'insight', 'saldo', 'profil', 'akun-threads', 'penarikan', 'materi',
        'masuk', 'daftar', 'keluar', 'dashboard', 'panduan', 'tutorial', 'pengumuman', 'privasi', 'syarat', 'lupa-password', 'reset-password', 'segarkan', 'banner', 'chat', 'robots.txt', 'sitemap.xml'];

    public static function slug(): string
    {
        $slug = strtolower(trim(Env::get('ADMIN_PATH', 'admin'), " /\t"));
        return preg_match('/^[a-z0-9][a-z0-9-]{2,39}$/D', $slug) && !in_array($slug, self::RESERVED, true) ? $slug : 'admin';
    }

    public static function custom(): bool
    {
        return self::slug() !== 'admin';
    }

    /** Alamat publik panel, misalnya /setan. */
    public static function base(): string
    {
        return '/' . self::slug();
    }

    /** Dipanggil sebelum sesi dan router: menerjemahkan alamat publik ke /admin. */
    public static function inbound(): void
    {
        if (!self::custom()) return;
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = explode('?', $uri, 2)[0];
        if (self::under($path, '/admin')) {
            // Alamat lama disembunyikan: sama seperti halaman yang tidak ada.
            $_SERVER['REQUEST_URI'] = '/halaman-tidak-ada';
            return;
        }
        if (!self::under(strtolower($path), self::base())) return;
        $_SERVER['REQUEST_URI'] = '/admin' . substr($uri, strlen(self::base()));
        ob_start(static fn (string $buffer): string => self::textual() ? self::outward($buffer) : $buffer);
    }

    /** Mengganti tautan /admin menjadi alamat publik. Juga untuk header Location. */
    public static function outward(string $text): string
    {
        if (!self::custom()) return $text;
        // Hanya /admin sebagai awal jalur: bukan bagian kata lain, domain, atau jalur lain.
        return (string) preg_replace('~(?<![\w.\-/])/admin(?=[/?#"\'\s<)&\\\\]|$)~', self::base(), $text);
    }

    private static function under(string $path, string $base): bool
    {
        return $path === $base || str_starts_with($path, $base . '/');
    }

    /** Berkas unduhan (CSV, gambar, PDF) tidak diubah. */
    private static function textual(): bool
    {
        $type = 'text/html';
        foreach (headers_list() as $header) {
            if (stripos($header, 'Content-Disposition:') === 0) return false;
            if (stripos($header, 'Content-Type:') === 0) $type = $header;
        }
        return (bool) preg_match('~text/html|application/json~i', $type);
    }
}
