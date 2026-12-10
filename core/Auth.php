<?php

declare(strict_types=1);

/**
 * Session-based authentication and authorization.
 *
 * Only the user id is stored in the session. The user row (including the
 * role) is re-read from the database on each request, so a role change or a
 * deleted account takes effect immediately instead of when the session ends.
 */
class Auth
{
    private const IDLE_TIMEOUT_SECONDS = 7200; // 2 hours without activity logs the user out

    private static ?array $user = null;
    private static bool $loaded = false;

    /** Starts the session with secure cookie settings. Called once per web request. */
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        ini_set('session.use_strict_mode', '1');  // reject session ids we did not create
        ini_set('session.use_only_cookies', '1'); // never accept ids from the URL
        session_name('campuscart_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => self::cookiePath(),
            'secure'   => $https,
            'httponly' => true,     // JavaScript cannot read the cookie
            'samesite' => 'Lax',    // not sent on cross-site POSTs
        ]);
        session_start();

        $now = time();
        if (isset($_SESSION['last_activity']) && $now - $_SESSION['last_activity'] > self::IDLE_TIMEOUT_SECONDS) {
            self::logout();
            session_start();
            Flash::set('info', 'You were logged out after a period of inactivity.');
        }
        $_SESSION['last_activity'] = $now;
    }

    /** Logs a user in. A new session id prevents session fixation attacks. */
    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['last_activity'] = time();
        Csrf::regenerate();
        self::$user = null;
        self::$loaded = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => $p['path'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'],
            ]);
        }
        session_destroy();
        self::$user = null;
        self::$loaded = true;
    }

    /** The logged-in user (id, name, email, role, created_at, profile_picture, google_linked, has_password) or null. */
    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = (int) ($_SESSION['user_id'] ?? 0);
            if ($id > 0) {
                self::$user = (new User(Database::connection()))->findById($id);
                if (self::$user === null) {
                    unset($_SESSION['user_id']); // account was deleted
                }
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    /** For pages: sends guests to the login page and comes back afterwards. */
    public static function requireLogin(): array
    {
        $user = self::user();
        if ($user === null) {
            Flash::set('info', 'Please log in to continue.');
            $back = $_SERVER['REQUEST_URI'] ?? '';
            redirect('login.php' . ($back !== '' ? '?next=' . rawurlencode($back) : ''));
        }
        return $user;
    }

    /** For admin pages: guests go to login, normal users get 403. */
    public static function requireAdmin(): array
    {
        $user = self::requireLogin();
        if ($user['role'] !== 'admin') {
            http_response_code(403);
            render_error_page(403, 'Access denied', 'This page is only available to administrators.');
        }
        return $user;
    }

    private static function cookiePath(): string
    {
        $path = parse_url(Env::get('APP_URL', '/'), PHP_URL_PATH) ?: '/';
        return rtrim($path, '/') . '/';
    }
}
