<?php

declare(strict_types=1);

/** Profile changes for the logged-in user: name and password. */
class ProfileController
{
    private User $users;

    public function __construct(PDO $pdo)
    {
        $this->users = new User($pdo);
    }

    public function updateName(int $userId, array $input): void
    {
        $this->users->updateName($userId, (string) ($input['name'] ?? ''));
    }

    public function changePassword(int $userId, array $input): void
    {
        $new = (string) ($input['new_password'] ?? '');
        if ($new !== (string) ($input['new_password_confirm'] ?? '')) {
            throw new ValidationException(['new_password_confirm' => 'The new passwords do not match.']);
        }
        $this->users->changePassword($userId, (string) ($input['current_password'] ?? ''), $new);
        // A new session id after a password change logs out anyone who stole the old one.
        session_regenerate_id(true);
        Csrf::regenerate();
    }
}
