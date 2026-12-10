<?php

declare(strict_types=1);

/**
 * Google sign-in could not be completed. $reason tells the caller what
 * happened; getMessage() is always safe to show to the user.
 */
class GoogleAuthException extends RuntimeException
{
    public const NOT_CONFIGURED = 'not_configured';
    public const INVALID_TOKEN = 'invalid_token';
    public const EXPIRED = 'expired';
    public const WRONG_AUDIENCE = 'wrong_audience';
    public const UNVERIFIED_EMAIL = 'unverified_email';
    public const NONCE = 'nonce';
    public const UNAVAILABLE = 'unavailable';
    public const RATE_LIMITED = 'rate_limited';
    public const ACCOUNT_EXISTS = 'account_exists';
    public const ADMIN = 'admin';
    public const CONFLICT = 'conflict';

    public function __construct(string $message, public readonly string $reason, public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
