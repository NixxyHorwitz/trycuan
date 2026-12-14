<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\User;

final class Auth
{

    private static array|false|null $user = null;

    public static function user(): ?array
    {
        if (self::$user === null) {
            $id = $_SESSION['uid'] ?? null;
            $user = $id ? User::find((int) $id) : null;
            // Dicek tiap request: blokir atau ganti password langsung memutus sesi lain.
            $valid = $user && $user['status'] === 'active' && (int) $user['session_version'] === ($_SESSION['sv'] ?? 0)
                && $user['role'] === Area::role()
                && ($_SESSION['seen'] ?? 0) > time() - Session::ttl();
            if ($id && !$valid) unset($_SESSION['uid'], $_SESSION['sv']);
            if ($valid) $_SESSION['seen'] = time();
            self::$user = $valid ? $user : false;
        }
        return self::$user ?: null;
    }

    public static function login(array $user, ?bool $remember = null): void
    {
        $remember ??= !empty($_SESSION['remember']);
        session_regenerate_id(true);
        // "Tetap masuk" hanya untuk freelancer; admin selalu memakai batas tanpa aktivitas dari pengaturan.
        $_SESSION['remember'] = $remember && $user['role'] === 'freelancer';
        unset($_SESSION['csrf'], $_SESSION['device_day'], $_SESSION['cookie_until']);
        $_SESSION['uid'] = (int) $user['id'];
        $_SESSION['seen'] = $_SESSION['login_at'] = time();
        $_SESSION['sv'] = (int) $user['session_version'];
        if (Session::lasting()) Session::persist(Session::ttl());
        self::$user = null;
    }

    /** Halaman yang dituju sebelum diminta masuk. */
    public static function intended(): string
    {
        $to = $_SESSION['to'] ?? '';
        unset($_SESSION['to']);
        return $to !== '' ? $to : Area::home();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = false;
    }
}
