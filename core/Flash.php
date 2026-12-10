<?php

declare(strict_types=1);

/** One-time messages shown after a redirect ("Listing created"). */
class Flash
{
    /** @param 'success'|'error'|'info'|'warning' $type */
    public static function set(string $type, string $message): void
    {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    /** Returns and clears all pending messages. */
    public static function pull(): array
    {
        $messages = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $messages;
    }
}
