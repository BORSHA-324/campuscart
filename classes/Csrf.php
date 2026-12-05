<?php

declare(strict_types=1);

/**
 * Cross-Site Request Forgery protection.
 *
 * Every form includes a secret token stored in the session; every POST must
 * send it back. A malicious site cannot read the token, so it cannot make the
 * user's browser submit our forms. Fetch requests send it in a header.
 */
class Csrf
{
    private const SESSION_KEY = 'csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function regenerate(): void
    {
        $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
    }

    /** Hidden input for HTML forms. */
    public static function field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(self::token()) . '">';
    }

    public static function isValid(?string $token): bool
    {
        $expected = $_SESSION[self::SESSION_KEY] ?? '';
        // hash_equals compares in constant time, so timing reveals nothing.
        return is_string($token) && $expected !== '' && hash_equals($expected, $token);
    }

    /** Token from a form field or the X-CSRF-Token header (fetch requests). */
    public static function fromRequest(): ?string
    {
        return $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    }
}
