<?php
declare(strict_types=1);

namespace App\Services;

/** Gambar publik situs. Disusun ulang oleh GD, jadi isi selain gambar tidak ikut. */
final class SiteImage
{
    private const MAX = 3 * 1024 * 1024;
    private const SIDE = 1600;

    /** $width dan $height diisi: dipotong di tengah ke ukuran itu persis. */
    public static function store(array $file, ?int $width = null, ?int $height = null): string
    {
        $path = $file['tmp_name'] ?? '';
        if (!is_string($path) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($path) || filesize($path) > self::MAX) throw new PayoutException('Ukuran gambar maksimal 3 MB.');
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) throw new PayoutException('Gambar harus PNG, JPG, atau WebP.');
        if ($info[0] > 4000 || $info[1] > 4000) throw new PayoutException('Sisi gambar maksimal 4.000 piksel.');
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (!$image) throw new PayoutException('Gambar tidak bisa dibaca.');
        imagepalettetotruecolor($image);
        if ($width && $height) {
            $scale = max($width / $info[0], $height / $info[1]);
            $cropW = (int) round($width / $scale);
            $cropH = (int) round($height / $scale);
            $out = imagecreatetruecolor($width, $height);
            imagecopyresampled($out, $image, 0, 0, intdiv($info[0] - $cropW, 2), intdiv($info[1] - $cropH, 2), $width, $height, $cropW, $cropH);
            if (!is_dir(self::dir())) mkdir(self::dir(), 0755);
            $name = bin2hex(random_bytes(10)) . (function_exists('imagewebp') ? '.webp' : '.jpg');
            $ok = function_exists('imagewebp') ? imagewebp($out, self::dir() . "/$name", 82) : imagejpeg($out, self::dir() . "/$name", 85);
            if (!$ok) throw new \RuntimeException('Gagal menyimpan gambar');
            return $name;
        }
        if (max($info[0], $info[1]) > self::SIDE) $image = imagescale($image, $info[0] >= $info[1] ? self::SIDE : (int) round($info[0] * self::SIDE / $info[1]));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $name = bin2hex(random_bytes(10)) . '.png';
        if (!is_dir(self::dir())) mkdir(self::dir(), 0755);
        if (!imagepng($image, self::dir() . "/$name", 8)) throw new \RuntimeException('Gagal menyimpan gambar');
        return $name;
    }

    /** Logo bank atau e-wallet: tepi transparan dibuang, lalu dijadikan persegi 256 piksel dengan latar transparan. */
    public static function logo(array $file): string
    {
        $path = $file['tmp_name'] ?? '';
        if (!is_string($path) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($path) || filesize($path) > self::MAX) throw new PayoutException('Ukuran logo maksimal 3 MB.');
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) throw new PayoutException('Logo harus PNG, JPG, atau WebP.');
        if ($info[0] > 4000 || $info[1] > 4000) throw new PayoutException('Sisi logo maksimal 4.000 piksel.');
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (!$image) throw new PayoutException('Logo tidak bisa dibaca.');
        $name = bin2hex(random_bytes(10)) . '.png';
        if (!is_dir(self::dir())) mkdir(self::dir(), 0755);
        if (!imagepng(self::square($image), self::dir() . "/$name", 8)) throw new \RuntimeException('Gagal menyimpan logo');
        return $name;
    }

    public static function square(\GdImage $image, int $size = 256): \GdImage
    {
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        $trimmed = @imagecropauto($image, IMG_CROP_TRANSPARENT);
        if ($trimmed) $image = $trimmed;
        $w = imagesx($image);
        $h = imagesy($image);
        $out = imagecreatetruecolor($size, $size);
        imagealphablending($out, false);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagesavealpha($out, true);
        imagealphablending($out, true);
        $scale = $size / max($w, $h);
        $dw = (int) round($w * $scale);
        $dh = (int) round($h * $scale);
        imagecopyresampled($out, $image, intdiv($size - $dw, 2), intdiv($size - $dh, 2), 0, 0, $dw, $dh, $w, $h);
        return $out;
    }

    /** Gambar dengan rasio asli (screenshot, contoh kerja): sisi terpanjang dibatasi, disimpan WebP. */
    public static function photo(array $file, int $side = 1400): string
    {
        $path = $file['tmp_name'] ?? '';
        if (!is_string($path) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($path) || filesize($path) > self::MAX) throw new PayoutException('Ukuran gambar maksimal 3 MB.');
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) throw new PayoutException('Gambar harus PNG, JPG, atau WebP.');
        if ($info[0] > 6000 || $info[1] > 6000) throw new PayoutException('Sisi gambar maksimal 6.000 piksel.');
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (!$image) throw new PayoutException('Gambar tidak bisa dibaca.');
        imagepalettetotruecolor($image);
        if (max($info[0], $info[1]) > $side) $image = imagescale($image, $info[0] >= $info[1] ? $side : (int) round($info[0] * $side / $info[1]));
        if (!is_dir(self::dir())) mkdir(self::dir(), 0755);
        $name = bin2hex(random_bytes(10)) . (function_exists('imagewebp') ? '.webp' : '.jpg');
        $ok = function_exists('imagewebp') ? imagewebp($image, self::dir() . "/$name", 82) : imagejpeg($image, self::dir() . "/$name", 85);
        if (!$ok) throw new \RuntimeException('Gagal menyimpan gambar');
        return $name;
    }

    /**
     * Foto profil dari data mentah (unduhan, bukan unggahan): dipotong persegi di tengah lalu disimpan ulang,
     * jadi isi lain selain piksel tidak ikut tersimpan. Null bila bukan gambar yang sah.
     */
    public static function avatar(string $bytes, int $size = 160): ?string
    {
        if ($bytes === '' || strlen($bytes) > 2 * 1024 * 1024) return null;
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || $info[0] > 3000 || $info[1] > 3000) return null;
        $image = @imagecreatefromstring($bytes);
        if (!$image) return null;
        imagepalettetotruecolor($image);
        $side = min($info[0], $info[1]);
        $out = imagecreatetruecolor($size, $size);
        imagecopyresampled($out, $image, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2), $size, $size, $side, $side);
        if (!is_dir(self::dir())) mkdir(self::dir(), 0755);
        $name = bin2hex(random_bytes(10)) . (function_exists('imagewebp') ? '.webp' : '.jpg');
        $ok = function_exists('imagewebp') ? imagewebp($out, self::dir() . "/$name", 84) : imagejpeg($out, self::dir() . "/$name", 86);
        return $ok ? $name : null;
    }

    public static function delete(string $name): void
    {
        if (self::valid($name)) @unlink(self::dir() . "/$name");
    }

    public static function url(string $name): string
    {
        return self::valid($name) ? "/media/$name" : '';
    }

    private static function valid(string $name): bool
    {
        return preg_match('/^[0-9a-f]{20}\.(png|webp|jpg)$/D', $name) === 1;
    }

    private static function dir(): string
    {
        return ROOT . '/public/media';
    }
}
