<?php

declare(strict_types=1);

/**
 * An AI request could not be completed. $reason lets callers choose a
 * fallback; getMessage() is always safe to show to the user.
 */
class AIException extends RuntimeException
{
    public const NOT_CONFIGURED = 'not_configured';
    public const RATE_LIMITED = 'rate_limited';
    public const TIMEOUT = 'timeout';
    public const UNAVAILABLE = 'unavailable';
    public const INVALID_RESPONSE = 'invalid_response';
    public const BLOCKED = 'blocked';

    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}
