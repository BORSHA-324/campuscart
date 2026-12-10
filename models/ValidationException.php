<?php

declare(strict_types=1);

/**
 * Thrown when user input breaks a rule. Carries one message per form field
 * so pages can show the error next to the right input.
 *
 *   throw new ValidationException(['email' => 'This email is already registered.']);
 */
class ValidationException extends RuntimeException
{
    /** @param array<string, string> $errors field => message */
    public function __construct(private array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }

    /** @return array<string, string> */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
