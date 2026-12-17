<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Http;
use App\Services\Threads\PageParser;
use App\Services\Threads\ProfileData;

/**
 * Profil Threads yang ditampilkan di kartu akun: nama, bio, foto, pengikut, centang biru.
 * Foto diunduh dan disimpan ulang di server, karena tautan CDN Meta kedaluwarsa dan diblokir CSP.
 */
final class ThreadsProfile
{
    /** Pengujian bisa mengganti pengunduh foto. */
    public static ?\Closure $fetch = null;

    public static function save(int $accountId, ProfileData $profile): void
    {
        $db = Database::pdo();
        $st = $db->prepare('SELECT avatar FROM threads_accounts WHERE id = ?');
        $st->execute([$accountId]);
        $old = $st->fetchColumn();
        if ($old === false) return;

        $avatar = $old ?: null;
        if ($profile->avatarUrl !== '' && PageParser::cdn($profile->avatarUrl)) {
            $fresh = SiteImage::avatar(self::download($profile->avatarUrl));
            if ($fresh) $avatar = $fresh;
        }
        $db->prepare('UPDATE threads_accounts SET full_name = ?, bio = ?, avatar = ?, followers = ?, is_verified = ?, profile_at = NOW() WHERE id = ?')->execute([
            $profile->fullName !== '' ? $profile->fullName : null,
            $profile->biography !== '' ? mb_substr($profile->biography, 0, 500) : null,
            $avatar,
            $profile->followers,
            (int) $profile->verified,
            $accountId,
        ]);
        if ($old && $avatar !== $old) SiteImage::delete((string) $old);
    }

    /** Gagal membaca profil tidak boleh menggagalkan verifikasi atau cek link. */
    public static function saveQuietly(int $accountId, ProfileData $profile): void
    {
        try {
            self::save($accountId, $profile);
        } catch (\Throwable $error) {
            error_log('Profil Threads gagal disimpan: ' . $error->getMessage());
        }
    }

    private static function download(string $url): string
    {
        if (self::$fetch) return (string) (self::$fetch)($url);
        $curl = curl_init($url);
        curl_setopt_array($curl, Http::curlHttpsOnly() + [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8,
            CURLOPT_MAXFILESIZE => 2 * 1024 * 1024, CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36',
        ]);
        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        return is_string($body) && $code === 200 ? $body : '';
    }

    /** Pengikut ringkas: 950, 12,3 rb, 1,2 jt. */
    public static function followers(?int $n): string
    {
        if ($n === null) return '-';
        if ($n >= 1_000_000) return rtrim(rtrim(number_format($n / 1_000_000, 1, ',', '.'), '0'), ',') . ' jt';
        if ($n >= 1_000) return rtrim(rtrim(number_format($n / 1_000, 1, ',', '.'), '0'), ',') . ' rb';
        return (string) $n;
    }
}
