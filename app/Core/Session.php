<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (bool) config('app.https', false);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        ini_set('session.gc_maxlifetime', (string) ((int) config('app.session_absolute_hours', 12) * 3600));
        $sessDir = STORAGE_DIR . '/sessions';
        if (!is_dir($sessDir)) {
            @mkdir($sessDir, 0700, true);
        }
        if (is_dir($sessDir) && is_writable($sessDir)) {
            session_save_path($sessDir);
        }
        session_name($https ? '__Host-ictdms' : 'ictdms');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        // Move one-request "old input" so it survives exactly one redirect.
        $_SESSION['_old_current'] = $_SESSION['_old'] ?? [];
        $_SESSION['_errors_current'] = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_old'], $_SESSION['_errors']);

        if (isset($_SESSION['uid'])) {
            $idle = (int) config('app.session_idle_minutes', 30) * 60;
            $absolute = (int) config('app.session_absolute_hours', 12) * 3600;
            $now = time();
            if (($now - (int) ($_SESSION['last_seen'] ?? $now)) > $idle || ($now - (int) ($_SESSION['login_at'] ?? $now)) > $absolute) {
                self::destroy();
                session_start();
                session_regenerate_id(true);
                $_SESSION['_flash'][] = ['type' => 'info', 'message' => 'You were signed out after a period of inactivity. Sign in again.'];
                return;
            }
            $_SESSION['last_seen'] = $now;
        }
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
        unset($_SESSION['_csrf']);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
}
