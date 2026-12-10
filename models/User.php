<?php

declare(strict_types=1);

/**
 * Data access and rules for the users table.
 * Methods that return users never include password_hash, except the
 * private lookup used for login.
 */
class User
{
    /**
     * google_linked / has_password are true or false (1/0) only: the Google id
     * itself and the password hash never leave this class.
     */
    private const PUBLIC_COLUMNS = 'id, name, email, role, created_at, profile_picture, '
        . '(google_id IS NOT NULL) AS google_linked, (password_hash IS NOT NULL) AS has_password';

    /**
     * bcrypt cost, fixed on purpose: PHP 8.2 uses 10 by default but PHP 8.4+ uses 12.
     * A fixed value keeps XAMPP, Docker and CI identical, and keeps DUMMY_HASH below
     * exactly as slow to check as a real password (otherwise the timing protection fails).
     */
    private const HASH_OPTIONS = ['cost' => 12];

    /** A real cost-12 bcrypt hash of a random throwaway string; it matches no account. */
    private const DUMMY_HASH = '$2y$12$b9KDkWCkixc4UyLfR6mohOBb0fMCajrceXZ6ZpT5RuSXc8NQh7Chm';

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * Creates an account and returns its id.
     * The role is not a parameter on purpose: every registration is a 'user'.
     */
    public function register(string $name, string $email, string $password): int
    {
        $name   = UserValidator::normaliseName($name);
        $email  = UserValidator::normaliseEmail($email);
        $errors = UserValidator::registration($name, $email, $password);
        if (!$errors && $this->emailExists($email)) {
            $errors['email'] = 'An account with this email already exists.';
        }
        if ($errors) {
            throw new ValidationException($errors);
        }

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :hash)'
            );
            $stmt->execute([
                'name'  => $name,
                'email' => $email,
                'hash'  => self::hashPassword($password),
            ]);
        } catch (PDOException $e) {
            // Two sign-ups with the same email at the same moment: the UNIQUE key decides.
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new ValidationException(['email' => 'An account with this email already exists.']);
            }
            throw $e;
        }

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Returns the user (without password hash) when email and password match, otherwise null.
     */
    public function authenticate(string $email, string $password): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, password_hash FROM users WHERE email = :email');
        $stmt->execute(['email' => UserValidator::normaliseEmail($email)]);
        $row = $stmt->fetch();

        if ($row === false || $row['password_hash'] === null) {
            // Verify against a dummy hash anyway so a wrong email (or an account
            // created with Google, which has no password) takes as long as a
            // wrong password (prevents discovering emails by timing).
            password_verify($password, self::DUMMY_HASH);
            return null;
        }
        if (!password_verify($password, $row['password_hash'])) {
            return null;
        }

        // Upgrade the hash automatically if the algorithm or cost changes
        // (e.g. old cost-10 hashes are upgraded to cost 12 on the next login).
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT, self::HASH_OPTIONS)) {
            $this->savePasswordHash((int) $row['id'], self::hashPassword($password));
        }

        return $this->findById((int) $row['id']);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** The user connected to this Google account id, or null. */
    public function findByGoogleId(string $googleId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE google_id = :gid');
        $stmt->execute(['gid' => $googleId]);
        return $stmt->fetch() ?: null;
    }

    /** The user with this email (and whether Google is connected), or null. */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::PUBLIC_COLUMNS . ' FROM users WHERE email = :email');
        $stmt->execute(['email' => UserValidator::normaliseEmail($email)]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Creates an account for a verified Google identity and returns its id.
     * There is no password (the student can set one later on the profile page),
     * and like register() the role is always 'user'.
     */
    public function registerWithGoogle(string $name, string $email, string $googleId, ?string $picture): int
    {
        $email = UserValidator::normaliseEmail($email);
        $name = self::nameForGoogleAccount($name, $email);

        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (name, email, password_hash, google_id, profile_picture)
                 VALUES (:name, :email, NULL, :gid, :picture)'
            );
            $stmt->execute(['name' => $name, 'email' => $email, 'gid' => $googleId, 'picture' => $picture]);
        } catch (PDOException $e) {
            // Same email or Google account created at the same moment: the UNIQUE keys decide.
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new ValidationException(['email' => 'An account with this email already exists.']);
            }
            throw $e;
        }

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Connects a Google account to an existing user. Refuses administrators
     * and a Google account that already belongs to someone else.
     */
    public function linkGoogle(int $id, string $googleId, ?string $picture): void
    {
        $user = $this->findById($id);
        if ($user === null) {
            throw new ValidationException(['google' => 'User not found.']);
        }
        if ($user['role'] === 'admin') {
            throw new ValidationException(['google' => 'Google sign-in is not available for administrator accounts.']);
        }
        $owner = $this->findByGoogleId($googleId);
        if ($owner !== null && (int) $owner['id'] !== $id) {
            throw new ValidationException(['google' => 'This Google account is already connected to another CampusCart account.']);
        }

        try {
            $this->pdo->prepare('UPDATE users SET google_id = :gid, profile_picture = :picture WHERE id = :id')
                ->execute(['gid' => $googleId, 'picture' => $picture, 'id' => $id]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new ValidationException(['google' => 'This Google account is already connected to another CampusCart account.']);
            }
            throw $e;
        }
    }

    /**
     * Disconnects Google. Only allowed when the account has a password,
     * otherwise the student could no longer log in at all.
     */
    public function unlinkGoogle(int $id): void
    {
        $user = $this->findById($id);
        if ($user === null || !$user['google_linked']) {
            throw new ValidationException(['google' => 'Google is not connected to this account.']);
        }
        if (!$user['has_password']) {
            throw new ValidationException(['google' => 'Set a password first, so you can still log in without Google.']);
        }
        $this->pdo->prepare('UPDATE users SET google_id = NULL, profile_picture = NULL WHERE id = :id')
            ->execute(['id' => $id]);
    }

    /**
     * Sets the first password of an account created with Google.
     * (Accounts that already have a password use changePassword().)
     */
    public function setFirstPassword(int $id, string $password): void
    {
        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();
        if ($hash !== null) {
            // false: no such user; a string: a password exists and must be confirmed first.
            throw new ValidationException(['new_password' => 'This account already has a password. Use "Change password".']);
        }
        if ($errors = UserValidator::password($password, 'new_password')) {
            throw new ValidationException($errors);
        }
        $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id AND password_hash IS NULL')
            ->execute(['hash' => self::hashPassword($password), 'id' => $id]);
    }

    /** A valid display name: Google's name if it fits our rules, otherwise built from the email. */
    public static function nameForGoogleAccount(string $name, string $email): string
    {
        $name = mb_substr(UserValidator::normaliseName($name), 0, UserValidator::NAME_MAX);
        if (!UserValidator::name($name)) {
            return $name;
        }
        $fromEmail = UserValidator::normaliseName(str_replace(['.', '_', '-', '+'], ' ', strstr($email, '@', true) ?: ''));
        $fromEmail = mb_substr($fromEmail, 0, UserValidator::NAME_MAX);
        return UserValidator::name($fromEmail) ? 'CampusCart student' : $fromEmail;
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email');
        $stmt->execute(['email' => UserValidator::normaliseEmail($email)]);
        return $stmt->fetchColumn() !== false;
    }

    public function updateName(int $id, string $name): void
    {
        $name = UserValidator::normaliseName($name);
        if ($errors = UserValidator::name($name)) {
            throw new ValidationException($errors);
        }
        $stmt = $this->pdo->prepare('UPDATE users SET name = :name WHERE id = :id');
        $stmt->execute(['name' => $name, 'id' => $id]);
    }

    public function changePassword(int $id, string $currentPassword, string $newPassword): void
    {
        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();

        if (!is_string($hash) || !password_verify($currentPassword, $hash)) {
            throw new ValidationException(['current_password' => 'Your current password is incorrect.']);
        }
        if ($errors = UserValidator::password($newPassword, 'new_password')) {
            throw new ValidationException($errors);
        }
        if (password_verify($newPassword, $hash)) {
            throw new ValidationException(['new_password' => 'The new password must be different from the current one.']);
        }

        $this->savePasswordHash($id, self::hashPassword($newPassword));
    }

    /** All users with how many listings each has (admin page). */
    public function getAllWithListingCounts(): array
    {
        return $this->pdo->query(
            'SELECT u.id, u.name, u.email, u.role, u.created_at, COUNT(l.id) AS listing_count
             FROM users u
             LEFT JOIN listings l ON l.seller_id = u.id
             GROUP BY u.id
             ORDER BY u.created_at DESC'
        )->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public function countAdmins(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    }

    /** Changes a user's role. Refuses to remove the last remaining admin. */
    public function setRole(int $id, string $role): void
    {
        if (!in_array($role, ['user', 'admin'], true)) {
            throw new ValidationException(['role' => 'Unknown role.']);
        }
        $user = $this->findById($id);
        if ($user === null) {
            throw new ValidationException(['user' => 'User not found.']);
        }
        if ($user['role'] === 'admin' && $role === 'user' && $this->countAdmins() <= 1) {
            throw new ValidationException(['role' => 'You cannot remove the last administrator.']);
        }
        $this->pdo->prepare('UPDATE users SET role = :role WHERE id = :id')
            ->execute(['role' => $role, 'id' => $id]);
    }

    /**
     * Deletes a user. Their listings, favorites and reports are removed by the
     * database (ON DELETE CASCADE). Returns the image paths of their listings
     * so the caller can delete the files from disk.
     */
    public function delete(int $id): array
    {
        $user = $this->findById($id);
        if ($user === null) {
            throw new ValidationException(['user' => 'User not found.']);
        }
        if ($user['role'] === 'admin' && $this->countAdmins() <= 1) {
            throw new ValidationException(['user' => 'You cannot delete the last administrator.']);
        }

        $stmt = $this->pdo->prepare(
            'SELECT li.file_path FROM listing_images li
             JOIN listings l ON l.id = li.listing_id
             WHERE l.seller_id = :id'
        );
        $stmt->execute(['id' => $id]);
        $paths = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $this->pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
        return $paths;
    }

    private function savePasswordHash(int $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')
            ->execute(['hash' => $hash, 'id' => $id]);
    }

    private static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT, self::HASH_OPTIONS);
    }
}
