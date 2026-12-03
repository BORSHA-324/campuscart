<?php

declare(strict_types=1);

/**
 * Pure validation rules for user data (no database access).
 * Each method returns [field => message], or an empty array when valid.
 */
class UserValidator
{
    public const NAME_MIN = 2;
    public const NAME_MAX = 100;
    public const EMAIL_MAX = 150;
    public const PASSWORD_MIN = 8;
    public const PASSWORD_MAX = 72; // bcrypt only uses the first 72 bytes

    public static function normaliseEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function normaliseName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    public static function name(string $name): array
    {
        $length = mb_strlen(self::normaliseName($name));
        if ($length < self::NAME_MIN || $length > self::NAME_MAX) {
            return ['name' => 'Name must be between ' . self::NAME_MIN . ' and ' . self::NAME_MAX . ' characters.'];
        }
        return [];
    }

    public static function email(string $email): array
    {
        $email = self::normaliseEmail($email);
        if (strlen($email) > self::EMAIL_MAX || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['email' => 'Please enter a valid email address.'];
        }
        return [];
    }

    public static function password(string $password, string $field = 'password'): array
    {
        if (strlen($password) < self::PASSWORD_MIN) {
            return [$field => 'Password must be at least ' . self::PASSWORD_MIN . ' characters.'];
        }
        if (strlen($password) > self::PASSWORD_MAX) {
            return [$field => 'Password must be ' . self::PASSWORD_MAX . ' characters or fewer.'];
        }
        return [];
    }

    /** All registration rules at once, so the form can show every problem together. */
    public static function registration(string $name, string $email, string $password): array
    {
        return array_merge(self::name($name), self::email($email), self::password($password));
    }
}
