<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = $_SESSION['uid'] ?? null;
        if (!$id) {
            return null;
        }
        $u = Database::one(
            'SELECT u.*, d.name AS department_name, un.name AS unit_name, di.name AS district_name
               FROM users u
          LEFT JOIN departments d ON d.id = u.department_id
          LEFT JOIN units un ON un.id = u.unit_id
          LEFT JOIN districts di ON di.id = u.district_id
              WHERE u.id = ? AND u.is_active = 1',
            [(int) $id]
        );
        if (!$u) {
            Session::destroy();
            return null;
        }
        unset($u['password_hash']);
        $u['roles'] = Database::pairs('SELECT r.code, r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.id', [(int) $id]);
        self::$user = $u;
        return $u;
    }

    public static function hasRole(string $code): bool
    {
        return isset((self::user()['roles'] ?? [])[$code]);
    }

    /**
     * @return string|null error message, or null on success
     */
    public static function attempt(string $username, string $password): ?string
    {
        $generic = 'The username or password is incorrect.';
        $u = Database::one('SELECT id, password_hash, is_active, failed_logins, locked_until FROM users WHERE username = ?', [$username]);
        if (!$u) {
            password_verify($password, password_hash('timing-equaliser', PASSWORD_DEFAULT)); // equalise timing
            Audit::log('login.failed', 'user', null, ['username' => $username, 'reason' => 'unknown user'], null);
            return $generic;
        }
        if (!(int) $u['is_active']) {
            Audit::log('login.failed', 'user', (int) $u['id'], ['reason' => 'inactive'], null);
            return $generic;
        }
        if ($u['locked_until'] && strtotime($u['locked_until']) > time()) {
            Audit::log('login.failed', 'user', (int) $u['id'], ['reason' => 'locked'], null);
            return 'This account is locked after too many failed attempts. Try again after ' . date('H:i', strtotime($u['locked_until'])) . ' or ask the System Administrator to unlock it.';
        }
        if (!password_verify($password, $u['password_hash'])) {
            $fails = (int) $u['failed_logins'] + 1;
            $max = (int) config('app.max_failed_logins', 5);
            $lock = $fails >= $max ? date('Y-m-d H:i:s', time() + 60 * (int) config('app.lockout_minutes', 15)) : null;
            Database::run('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?', [$lock ? 0 : $fails, $lock, $u['id']]);
            Audit::log($lock ? 'login.locked' : 'login.failed', 'user', (int) $u['id'], ['reason' => 'bad password', 'attempt' => $fails], null);
            return $lock ? 'Too many failed attempts. This account is locked for ' . (int) config('app.lockout_minutes', 15) . ' minutes.' : $generic;
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        Database::run('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$u['id']]);
        Session::regenerate();
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['login_at'] = time();
        $_SESSION['last_seen'] = time();
        self::$loaded = false;
        Audit::log('login.success', 'user', (int) $u['id'], null, (int) $u['id']);
        return null;
    }

    public static function logout(): void
    {
        if (isset($_SESSION['uid'])) {
            Audit::log('logout', 'user', (int) $_SESSION['uid']);
        }
        Session::destroy();
        self::$user = null;
        self::$loaded = true;
    }

    public static function validatePassword(string $password, ?array $user = null): ?string
    {
        $min = (int) config('app.password_min_length', 10);
        if (mb_strlen($password) < $min) {
            return "Use at least {$min} characters.";
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'Use both letters and numbers.';
        }
        if ($user && (stripos($password, (string) $user['username']) !== false)) {
            return 'The password must not contain your username.';
        }
        return null;
    }
}
