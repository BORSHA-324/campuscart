<?php

declare(strict_types=1);

/**
 * Validation for chat messages (no database access).
 *
 * Messages are stored as plain text. They are never turned into HTML on the
 * server or in the browser (PHP escapes with e(), JavaScript uses textContent),
 * so "<script>" in a message is just shown as text.
 */
class MessageValidator
{
    public const BODY_MAX = 2000;

    /** Returns the cleaned message or throws ValidationException(['body' => ...]). */
    public static function validate(mixed $body): string
    {
        if (!is_string($body)) {
            throw new ValidationException(['body' => 'Please type a message.']);
        }
        if (!mb_check_encoding($body, 'UTF-8')) {
            throw new ValidationException(['body' => 'The message contains invalid characters.']);
        }

        $body = str_replace(["\r\n", "\r"], "\n", $body);
        // Remove invisible control/format characters (e.g. NUL, text-direction overrides),
        // but keep new lines, tabs and the zero-width joiner used inside emoji.
        $body = (string) preg_replace('/(?![\n\t\x{200D}])[\p{Cc}\p{Cf}]/u', '', $body);
        // At most one empty line in a row.
        $body = trim((string) preg_replace("/\n{3,}/", "\n\n", $body));

        if ($body === '') {
            throw new ValidationException(['body' => 'Please type a message.']);
        }
        if (mb_strlen($body) > self::BODY_MAX) {
            throw new ValidationException(['body' => 'Messages can be at most ' . number_format(self::BODY_MAX) . ' characters.']);
        }
        return $body;
    }
}
